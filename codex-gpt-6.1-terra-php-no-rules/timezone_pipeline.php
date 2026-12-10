<?php
declare(strict_types=1);

final class PipelineException extends RuntimeException {}

final readonly class TimeRequest
{
    public function __construct(public string $timestamp, public string $sourceZone, public string $targetZone) {}
}

final readonly class ZonedTime
{
    public function __construct(public DateTimeImmutable $time, public DateTimeZone $targetZone) {}
}

/** Validates the request and resolves its wall time to exactly one instant. */
final class ValidateInput
{
    public function __invoke(TimeRequest $request): ZonedTime
    {
        if (trim($request->timestamp) === '' || trim($request->sourceZone) === '' || trim($request->targetZone) === '') {
            throw new PipelineException('Zeitstempel und Zeitzonen dürfen nicht leer sein.');
        }
        $zones = DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC);
        foreach ([$request->sourceZone, $request->targetZone] as $zone) {
            if (!in_array($zone, $zones, true) && $zone !== 'UTC') {
                throw new PipelineException("Ungültige Zeitzone: $zone");
            }
        }
        $source = new DateTimeZone($request->sourceZone);
        $target = new DateTimeZone($request->targetZone);
        $utc = new DateTimeZone('UTC');
        $wall = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $request->timestamp, $utc);
        $errors = DateTimeImmutable::getLastErrors();
        if ($wall === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $wall->format('Y-m-d H:i:s') !== $request->timestamp) {
            throw new PipelineException('Zeitstempel muss ein gültiges Datum im Format YYYY-MM-DD HH:MM:SS sein.');
        }
        // Treat wall-clock fields as UTC to enumerate offsets surrounding the local date.
        $wallSeconds = $wall->getTimestamp();
        $transitions = $source->getTransitions($wallSeconds - 172800, $wallSeconds + 172800);
        if ($transitions === false) {
            throw new PipelineException('Zeitzonenübergänge sind nicht verfügbar.');
        }
        $offsets = array_unique(array_column($transitions, 'offset'));
        $matches = [];
        foreach ($offsets as $offset) {
            $candidate = (new DateTimeImmutable('@' . ($wallSeconds - $offset)))->setTimezone($source);
            if ($candidate->format('Y-m-d H:i:s') === $request->timestamp) {
                $matches[$candidate->getTimestamp()] = $candidate;
            }
        }
        if (count($matches) !== 1) {
            throw new PipelineException(count($matches) === 0
                ? 'Diese Ortszeit existiert wegen eines Zeitzonenübergangs nicht.'
                : 'Diese Ortszeit ist wegen eines Zeitzonenübergangs mehrdeutig.');
        }
        return new ZonedTime(array_values($matches)[0], $target);
    }
}

final class ConvertTime
{
    public function __invoke(ZonedTime $input): ZonedTime
    {
        if ($input->time->getTimezone() === false) {
            throw new PipelineException('Der Eingabezeit fehlt eine Zeitzone.');
        }
        return new ZonedTime($input->time->setTimezone($input->targetZone), $input->targetZone);
    }
}

final class VerifyResult
{
    public function __invoke(ZonedTime $input): ZonedTime
    {
        if ($input->time->getTimezone()->getName() !== $input->targetZone->getName()) {
            throw new PipelineException('Ergebnis liegt nicht in der Zielzeitzone.');
        }
        // An independent UTC round trip checks that the offset represents the same instant.
        $roundTrip = $input->time->setTimezone(new DateTimeZone('UTC'))->setTimezone($input->targetZone);
        if ($roundTrip->format('Y-m-d H:i:s P') !== $input->time->format('Y-m-d H:i:s P')) {
            throw new PipelineException('Das Ergebnis besteht die Zeitprüfung nicht.');
        }
        return new ZonedTime($roundTrip, $input->targetZone);
    }
}

final class FormatOutput
{
    public function __invoke(ZonedTime $input): string
    {
        if ($input->time->getTimezone()->getName() !== $input->targetZone->getName()) {
            throw new PipelineException('Ausgabe benötigt eine Zeit in der Zielzeitzone.');
        }
        return $input->time->format('Y-m-d H:i:s P') . ' [' . $input->targetZone->getName() . ']';
    }
}

function convertTimezone(TimeRequest $request): string
{
    $validate = new ValidateInput();
    $convert = new ConvertTime();
    $verify = new VerifyResult();
    $format = new FormatOutput();
    return $format($verify($convert($validate($request))));
}
