<?php

declare(strict_types=1);

namespace App\Timezone\Pipeline;

/**
 * Immutable chain of typed stages. Each stage is a callable object with its own
 * input and output class; PHP checks the types (strict_types) and PHPStan via
 * the templates. Errors pass through unchanged — the chain catches nothing.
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
