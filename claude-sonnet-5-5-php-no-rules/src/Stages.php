<?php

declare(strict_types=1);

namespace TzPipeline;

use DateTimeImmutable;
use DateTimeZone;

/** Stufe 1: RawRequest → ValidatedRequest. */
final class ValidateInputStage implements Stage
{
    public function __construct(private readonly LocalTimeResolver $resolver) {}

    public function name(): string
    {
        return 'validate-input';
    }

    public function validate(object $input): void
    {
        if (!$input instanceof RawRequest) {
            throw new InvalidTimestampException($this->name(), 'RawRequest erwartet.');
        }
        if (trim($input->timestamp) === '') {
            throw new EmptyInputException($this->name(), 'Zeitstempel darf nicht leer sein.');
        }
        // Zonen werden bereits hier geprüft, damit Fehler früh und eindeutig sind.
        TimeZoneFactory::create($input->sourceZone, $this->name(), 'Quellzone');
        TimeZoneFactory::create($input->targetZone, $this->name(), 'Zielzone');
    }

    public function process(object $input): ValidatedRequest
    {
        assert($input instanceof RawRequest);
        $source = TimeZoneFactory::create($input->sourceZone, $this->name(), 'Quellzone');
        $target = TimeZoneFactory::create($input->targetZone, $this->name(), 'Zielzone');
        $wall = $this->normalize(trim($input->timestamp));
        return new ValidatedRequest($this->resolver->resolve($wall, $source), $target);
    }

    /** Akzeptiert "YYYY-MM-DD HH:MM[:SS]" bzw. mit "T"; streng, ohne Überlauf (kein 30. Februar). */
    private function normalize(string $ts): string
    {
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i'] as $format) {
            $dt = DateTimeImmutable::createFromFormat('!' . $format, $ts, new DateTimeZone('UTC'));
            $errors = DateTimeImmutable::getLastErrors();
            if ($dt !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $dt->format('Y-m-d H:i:s');
            }
        }
        throw new InvalidTimestampException(
            $this->name(),
            "Zeitstempel '$ts' ist ungültig (erwartet: YYYY-MM-DD HH:MM[:SS], lokale Zeit ohne Offset)."
        );
    }
}

/** Stufe 2: ValidatedRequest → Conversion. */
final class ConvertZoneStage implements Stage
{
    public function name(): string
    {
        return 'convert-zone';
    }

    public function validate(object $input): void
    {
        if (!$input instanceof ValidatedRequest) {
            throw new InvalidTimestampException($this->name(), 'ValidatedRequest erwartet.');
        }
    }

    public function process(object $input): Conversion
    {
        assert($input instanceof ValidatedRequest);
        return new Conversion($input->source, $input->source->setTimezone($input->targetZone));
    }
}

/** Stufe 3: Conversion → Conversion (Konsistenzprüfung). */
final class VerifyResultStage implements Stage
{
    public function name(): string
    {
        return 'verify-result';
    }

    public function validate(object $input): void
    {
        if (!$input instanceof Conversion) {
            throw new InconsistentResultException($this->name(), 'Conversion erwartet.');
        }
    }

    public function process(object $input): Conversion
    {
        assert($input instanceof Conversion);
        if ($input->source->getTimestamp() !== $input->target->getTimestamp()) {
            throw new InconsistentResultException($this->name(), 'Ziel und Quelle bezeichnen nicht denselben Zeitpunkt.');
        }
        if (abs($input->dayShift()) > 1) {
            throw new InconsistentResultException($this->name(), 'Tagesverschiebung > 1 Tag ist unplausibel.');
        }
        return $input;
    }
}

/** Stufe 4: Conversion → ConversionResult. */
final class FormatOutputStage implements Stage
{
    public function name(): string
    {
        return 'format-output';
    }

    public function validate(object $input): void
    {
        if (!$input instanceof Conversion) {
            throw new InconsistentResultException($this->name(), 'Conversion erwartet.');
        }
    }

    public function process(object $input): ConversionResult
    {
        assert($input instanceof Conversion);
        $shift = $input->dayShift();
        $note = match (true) {
            $shift > 0 => sprintf(' (+%d Tag)', $shift),
            $shift < 0 => sprintf(' (%d Tag)', $shift),
            default => '',
        };
        $text = sprintf(
            '%s %s → %s %s%s',
            $input->source->format('Y-m-d H:i:s T (P)'),
            $input->source->getTimezone()->getName(),
            $input->target->format('Y-m-d H:i:s T (P)'),
            $input->target->getTimezone()->getName(),
            $note,
        );
        return new ConversionResult($text, $input->target->format(DATE_ATOM), $shift);
    }
}
