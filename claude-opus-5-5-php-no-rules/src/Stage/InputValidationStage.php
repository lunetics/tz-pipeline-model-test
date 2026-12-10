<?php

declare(strict_types=1);

namespace TzPipeline\Stage;

use DateTimeImmutable;
use TzPipeline\Error\ErrorCode;
use TzPipeline\Error\InputValidationException;
use TzPipeline\Model\AmbiguityPolicy;
use TzPipeline\Model\ConversionRequest;
use TzPipeline\Model\LocalTimeKind;
use TzPipeline\Model\ValidatedRequest;
use TzPipeline\Time\LocalDateTime;
use TzPipeline\Time\LocalDateTimeParser;
use TzPipeline\Time\LocalTimeResolver;
use TzPipeline\Time\TimeZoneCatalog;

/**
 * Stufe 1 – Eingabe validieren.
 *
 * Rohstrings → eindeutiger Zeitpunkt in Zone A + Zielzone.
 *  (b) validate(): nicht leer, Format und Kalender gültig, Zonen bekannt
 *  (a) compute():  Ortszeit in Zone A auflösen; Lücke/Mehrdeutigkeit bei
 *                  Zeitumstellung werden als typisierter Fehler gemeldet
 */
final class InputValidationStage
{
    public function __construct(
        private readonly TimeZoneCatalog $zones = new TimeZoneCatalog(),
        private readonly LocalDateTimeParser $parser = new LocalDateTimeParser(),
        private readonly LocalTimeResolver $resolver = new LocalTimeResolver(),
    ) {
    }

    /** @throws InputValidationException */
    public function apply(ConversionRequest $request): ValidatedRequest
    {
        $this->validate($request);

        return $this->compute($request);
    }

    /** @throws InputValidationException */
    public function validate(ConversionRequest $request): void
    {
        $this->requireNonEmpty($request->localTime, 'Zeitstempel');
        $this->requireNonEmpty($request->sourceZone, 'Quellzone');
        $this->requireNonEmpty($request->targetZone, 'Zielzone');
        $this->parser->parse($request->localTime);
        $this->requireKnownZone($request->sourceZone, 'Quellzone');
        $this->requireKnownZone($request->targetZone, 'Zielzone');
    }

    /** Setzt eine erfolgreiche {@see validate()} voraus. */
    private function compute(ConversionRequest $request): ValidatedRequest
    {
        $sourceZone = $this->zones->get($request->sourceZone);
        $local = $this->parser->parse($request->localTime);
        $candidates = $this->resolver->resolve($local, $sourceZone);

        [$sourceTime, $kind] = $this->choose($candidates, $local, $request);

        return new ValidatedRequest($sourceTime, $this->zones->get($request->targetZone), $kind);
    }

    /**
     * @param list<DateTimeImmutable> $candidates
     * @return array{DateTimeImmutable, LocalTimeKind}
     */
    private function choose(array $candidates, LocalDateTime $local, ConversionRequest $request): array
    {
        $count = count($candidates);
        if ($count === 0) {
            throw new InputValidationException(
                ErrorCode::NonexistentLocalTime,
                sprintf(
                    'Die Ortszeit %s existiert in %s nicht (Lücke durch Zeitumstellung, z. B. Beginn der Sommerzeit).',
                    $local->toIsoString(),
                    $request->sourceZone,
                ),
            );
        }
        if ($count === 1) {
            return [$candidates[0], LocalTimeKind::Unique];
        }

        return match ($request->ambiguityPolicy) {
            AmbiguityPolicy::Earlier => [$candidates[0], LocalTimeKind::AmbiguousEarlier],
            AmbiguityPolicy::Later => [$candidates[$count - 1], LocalTimeKind::AmbiguousLater],
            AmbiguityPolicy::Reject => throw new InputValidationException(
                ErrorCode::AmbiguousLocalTime,
                sprintf(
                    'Die Ortszeit %s ist in %s mehrdeutig (Offsets %s). Bitte AmbiguityPolicy::Earlier oder ::Later wählen.',
                    $local->toIsoString(),
                    $request->sourceZone,
                    implode(' oder ', array_map(static fn (DateTimeImmutable $c): string => $c->format('P'), $candidates)),
                ),
            ),
        };
    }

    private function requireNonEmpty(string $value, string $field): void
    {
        if (trim($value) === '') {
            throw new InputValidationException(ErrorCode::EmptyInput, sprintf('%s ist leer.', $field));
        }
    }

    private function requireKnownZone(string $identifier, string $field): void
    {
        if ($this->zones->isKnown($identifier)) {
            return;
        }
        $suggestion = $this->zones->suggest($identifier);
        throw new InputValidationException(
            ErrorCode::UnknownTimeZone,
            sprintf(
                '%s "%s" ist keine bekannte IANA-Zeitzone (erwartet z. B. "Europe/Berlin"; feste Offsets wie "+02:00" und Abkürzungen wie "CEST" sind nicht zulässig).%s',
                $field,
                $identifier,
                $suggestion !== null ? sprintf(' Meinten Sie "%s"?', $suggestion) : '',
            ),
        );
    }
}
