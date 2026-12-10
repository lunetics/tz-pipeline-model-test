<?php

declare(strict_types=1);

namespace App\Timezone\Pipeline;

/**
 * Unveränderliche Kette typisierter Stufen. Jede Stufe ist ein aufrufbares Objekt mit eigener
 * Ein- und Ausgabe-Klasse; die Typen prüft PHP (strict_types) und PHPStan über die Templates.
 * Fehler laufen unverändert durch — die Kette fängt nichts.
 *
 * @template TIn
 * @template TOut
 */
final readonly class Pipeline
{
    /** @param list<callable(mixed): mixed> $stages */
    private function __construct(private array $stages)
    {
    }

    /**
     * @template A
     * @template B
     * @param callable(A): B $first
     * @return self<A, B>
     */
    public static function from(callable $first): self
    {
        return new self([$first]);
    }

    /**
     * @template TNext
     * @param callable(TOut): TNext $next
     * @return self<TIn, TNext>
     */
    public function then(callable $next): self
    {
        return new self([...$this->stages, $next]);
    }

    /**
     * @param TIn $input
     * @return TOut
     */
    public function process(mixed $input): mixed
    {
        $value = $input;
        foreach ($this->stages as $stage) {
            $value = $stage($value);
        }

        return $value;
    }
}
