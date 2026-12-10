<?php

declare(strict_types=1);

namespace App\TimeConversion\UserInterface\Cli;

use App\TimeConversion\Application\Pipeline\ConversionRequest;
use App\TimeConversion\Application\Pipeline\TimeZoneConversionPipeline;
use App\TimeConversion\Domain\Enum\GapPolicy;
use App\TimeConversion\Domain\Enum\OverlapPolicy;
use App\TimeConversion\Domain\Exception\TimeConversionFailed;

/**
 * Dünner Eingangsadapter (php/architecture Gebot 6): Kommandozeile in eine ConversionRequest übersetzen,
 * die Pipeline aufrufen, Ergebnis oder Fehler samt Exit-Code zurückgeben.
 */
final readonly class ConvertCommand
{
    public const int EXIT_OK = 0;
    public const int EXIT_CONVERSION_FAILED = 1;
    public const int EXIT_USAGE = 2;

    public const string USAGE = <<<'TXT'
        Aufruf: php demo.php "YYYY-MM-DD HH:MM:SS" <Quellzone> <Zielzone> [--gap=reject|shift-forward] [--overlap=reject|earlier|later]
          Zonen als IANA-Namen, z. B. Europe/Berlin. Ohne Argumente läuft die Demo.
        TXT;

    private const string OPTION_GAP = '--gap';
    private const string OPTION_OVERLAP = '--overlap';

    public function __construct(
        private TimeZoneConversionPipeline $pipeline = new TimeZoneConversionPipeline(),
        private ConversionRenderer $renderer = new ConversionRenderer(),
    ) {}

    /** @param list<string> $arguments Kommandozeile ohne Skriptnamen */
    public function run(array $arguments): CommandOutcome
    {
        try {
            $request = self::parse($arguments);
        } catch (UsageError $e) {
            return new CommandOutcome(self::EXIT_USAGE, '', $e->getMessage() . "\n" . self::USAGE . "\n");
        }

        try {
            $result = $this->pipeline->run($request);
        } catch (TimeConversionFailed $e) {
            return new CommandOutcome(self::EXIT_CONVERSION_FAILED, '', $this->renderer->renderFailure($e));
        }

        return new CommandOutcome(self::EXIT_OK, $this->renderer->render($result), '');
    }

    /**
     * Optionen nur in der Form --name=WERT; alles ohne führendes "--" ist ein Positionsargument.
     *
     * @param list<string> $arguments
     *
     * @throws UsageError
     */
    private static function parse(array $arguments): ConversionRequest
    {
        $positional = [];
        $options = [];
        foreach ($arguments as $argument) {
            if (!str_starts_with($argument, '--')) {
                $positional[] = $argument;
                continue;
            }
            $parts = explode('=', $argument, limit: 2);
            $name = $parts[0];
            if ($name !== self::OPTION_GAP && $name !== self::OPTION_OVERLAP) {
                throw UsageError::unknownOption($argument);
            }
            if (array_key_exists($name, $options)) {
                throw UsageError::duplicateOption($name);
            }
            $options[$name] = $parts[1] ?? null;
        }

        if (count($positional) !== 3) {
            throw UsageError::wrongArgumentCount(count($positional));
        }

        return new ConversionRequest(
            $positional[0],
            $positional[1],
            $positional[2],
            self::gapPolicy($options),
            self::overlapPolicy($options),
        );
    }

    /**
     * @param array<string, ?string> $options
     *
     * @throws UsageError
     */
    private static function gapPolicy(array $options): GapPolicy
    {
        if (!array_key_exists(self::OPTION_GAP, $options)) {
            return GapPolicy::Reject;
        }
        $value = $options[self::OPTION_GAP];

        return (
            GapPolicy::tryFrom($value ?? '') ?? throw UsageError::invalidOptionValue(
                self::OPTION_GAP,
                $value,
                array_map(static fn(GapPolicy $policy): string => $policy->value, GapPolicy::cases()),
            )
        );
    }

    /**
     * @param array<string, ?string> $options
     *
     * @throws UsageError
     */
    private static function overlapPolicy(array $options): OverlapPolicy
    {
        if (!array_key_exists(self::OPTION_OVERLAP, $options)) {
            return OverlapPolicy::Reject;
        }
        $value = $options[self::OPTION_OVERLAP];

        return (
            OverlapPolicy::tryFrom($value ?? '') ?? throw UsageError::invalidOptionValue(
                self::OPTION_OVERLAP,
                $value,
                array_map(static fn(OverlapPolicy $policy): string => $policy->value, OverlapPolicy::cases()),
            )
        );
    }
}
