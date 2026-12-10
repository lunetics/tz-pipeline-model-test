<?php

declare(strict_types=1);

date_default_timezone_set('UTC');

final class PipelineException extends RuntimeException {}

final readonly class Request
{
    public function __construct(public string $timestamp, public string $sourceZone, public string $targetZone) {}
}

final readonly class ValidatedTime
{
    public function __construct(public DateTimeImmutable $instant, public DateTimeZone $targetZone) {}
}

final readonly class ConvertedTime
{
    public function __construct(public DateTimeImmutable $original, public DateTimeImmutable $converted, public DateTimeZone $targetZone) {}
}

final class ValidateInput
{
    public function apply(Request $request): ValidatedTime
    {
        if (trim($request->timestamp) === '' || trim($request->sourceZone) === '' || trim($request->targetZone) === '') {
            throw new PipelineException('Zeitstempel und beide Zeitzonen sind erforderlich.');
        }
        $source = $this->zone($request->sourceZone);
        $target = $this->zone($request->targetZone);
        $time = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $request->timestamp, new DateTimeZone('UTC'));
        $errors = DateTimeImmutable::getLastErrors();
        if ($time === false || $errors !== false || $time->format('Y-m-d\TH:i:sP') !== $request->timestamp) {
            throw new PipelineException('Zeitstempel muss dem Format JJJJ-MM-TTThh:mm:ss±hh:mm entsprechen.');
        }
        if ($time->setTimezone($source)->format('Y-m-d\TH:i:sP') !== $request->timestamp) {
            throw new PipelineException('Uhrzeit und Offset passen nicht zur Quellzone.');
        }
        return new ValidatedTime($time->setTimezone(new DateTimeZone('UTC')), $target);
    }

    private function zone(string $name): DateTimeZone
    {
        if (!in_array($name, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            throw new PipelineException('Ungültige IANA-Zeitzone: ' . $name);
        }
        return new DateTimeZone($name);
    }
}

final class ConvertTime
{
    public function apply(ValidatedTime $input): ConvertedTime
    {
        if ($input->instant->getTimezone()->getName() !== 'UTC') {
            throw new PipelineException('Umrechnung erwartet einen UTC-Zeitpunkt.');
        }
        return new ConvertedTime($input->instant, $input->instant->setTimezone($input->targetZone), $input->targetZone);
    }
}

final class CheckResult
{
    public function apply(ConvertedTime $input): ConvertedTime
    {
        if ($input->original->getTimezone()->getName() !== 'UTC'
            || $input->converted->getTimezone()->getName() !== $input->targetZone->getName()
            || $input->original->format('U.u') !== $input->converted->format('U.u')) {
            throw new PipelineException('Das Umrechnungsergebnis ist inkonsistent.');
        }
        return $input;
    }
}

final class FormatOutput
{
    public function apply(ConvertedTime $input): string
    {
        if ($input->converted->getTimezone()->getName() !== $input->targetZone->getName()
            || $input->original->getTimezone()->getName() !== 'UTC'
            || $input->original->format('U.u') !== $input->converted->format('U.u')) {
            throw new PipelineException('Ausgabe erwartet ein konsistentes Ergebnis.');
        }
        return $input->converted->format('Y-m-d H:i:s P') . ' [' . $input->targetZone->getName() . ']';
    }
}

function convertTimezone(Request $request): string
{
    $validated = (new ValidateInput())->apply($request);
    $converted = (new ConvertTime())->apply($validated);
    $checked = (new CheckResult())->apply($converted);
    return (new FormatOutput())->apply($checked);
}
