<?php

declare(strict_types=1);

namespace TzPipeline\Stage;

use DateTimeImmutable;
use TzPipeline\Error\ErrorCode;
use TzPipeline\Error\OutputException;
use TzPipeline\Model\ConversionReport;
use TzPipeline\Model\LocalTimeKind;
use TzPipeline\Model\VerifiedConversion;
use TzPipeline\Model\ZonedTimeView;
use TzPipeline\Time\SupportedYears;

/**
 * Stufe 4 – ausgeben.
 *
 *  (b) validate(): beide Zeitpunkte sind als vierstelliges ISO-8601-Jahr darstellbar
 *  (a) compute():  ausgabefertigen Report (ISO 8601 mit Offset, Abkürzung,
 *                  Sommerzeit-Flag, Tagesverschiebung, Zusammenfassung) erzeugen
 *
 * Bewusst ohne I/O: Die Stufe liefert einen Report, das Schreiben nach STDOUT
 * übernimmt der Aufrufer (demo.php). So bleibt sie ohne Mocks testbar.
 */
final class OutputFormattingStage
{
    private const string ISO_8601 = 'Y-m-d\TH:i:sP';

    /** @throws OutputException */
    public function apply(VerifiedConversion $input): ConversionReport
    {
        $this->validate($input);

        return $this->compute($input);
    }

    /** @throws OutputException */
    public function validate(VerifiedConversion $input): void
    {
        foreach (['Quellzeit' => $input->sourceTime, 'Zielzeit' => $input->targetTime] as $label => $time) {
            if (!SupportedYears::contains($time)) {
                throw new OutputException(
                    ErrorCode::YearOutOfRange,
                    sprintf('%s mit Jahr %s ist in ISO 8601 (%s) nicht darstellbar.', $label, $time->format('Y'), SupportedYears::describe()),
                );
            }
        }
    }

    private function compute(VerifiedConversion $input): ConversionReport
    {
        $source = $this->view($input->sourceTime);
        $target = $this->view($input->targetTime);

        $parts = [
            sprintf('%s → %s', $this->describe($source), $this->describe($target)),
            $this->describeDayShift($input->dayShift),
        ];
        $ambiguityNote = $this->describeAmbiguity($input->localTimeKind);
        if ($ambiguityNote !== null) {
            $parts[] = $ambiguityNote;
        }

        return new ConversionReport($source, $target, $input->dayShift, $input->localTimeKind, implode(' · ', $parts));
    }

    private function view(DateTimeImmutable $time): ZonedTimeView
    {
        return new ZonedTimeView(
            iso8601: $time->format(self::ISO_8601),
            zone: $time->getTimezone()->getName(),
            abbreviation: $time->format('T'),
            utcOffset: $time->format('P'),
            isDaylightSavingTime: $time->format('I') === '1',
        );
    }

    private function describe(ZonedTimeView $view): string
    {
        $details = $view->abbreviation !== $view->zone ? [$view->abbreviation] : [];
        if ($view->isDaylightSavingTime) {
            $details[] = 'Sommerzeit';
        }

        $suffix = $details !== [] ? sprintf(' (%s)', implode(', ', $details)) : '';

        return sprintf('%s %s%s', $view->iso8601, $view->zone, $suffix);
    }

    private function describeDayShift(int $dayShift): string
    {
        return match (true) {
            $dayShift === 0 => 'gleicher Kalendertag',
            $dayShift === 1 => 'Folgetag (+1 Tag)',
            $dayShift === -1 => 'Vortag (-1 Tag)',
            default => sprintf('%+d Tage', $dayShift),
        };
    }

    private function describeAmbiguity(LocalTimeKind $kind): ?string
    {
        return match ($kind) {
            LocalTimeKind::Unique => null,
            LocalTimeKind::AmbiguousEarlier => 'mehrdeutige Ortszeit: frühere Variante gewählt',
            LocalTimeKind::AmbiguousLater => 'mehrdeutige Ortszeit: spätere Variante gewählt',
        };
    }
}
