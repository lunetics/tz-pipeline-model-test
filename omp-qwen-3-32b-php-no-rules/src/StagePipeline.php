<?php

declare(strict_types=1);

namespace TimePipeline;

/**
 * Runner for the step chain: applies stages one after another.
 *
 * For every stage, in fixed order:
 *   1. $stage->validate($input)       — check input; errors are thrown
 *   2. $input = $stage->apply($input) — computation
 *
 * Immutable: pipe() returns a NEW pipeline with the stage appended;
 * the receiver pipeline stays unchanged and thus reusable any number
 * of times. A chain description becomes data this way.
 */
final class StagePipeline
{
    /** @var list<Stage> */
    private readonly array $stages;

    public function __construct(Stage ...$stages)
    {
        $this->stages = array_values($stages);
    }

    /**
     * Chains further stages onto the end of the chain.
     */
    public function pipe(Stage ...$stages): self
    {
        return new self(...$this->stages, ...$stages);
    }

    /**
     * Runs the chain from left to right; every stage validates
     * its input before its computation runs.
     */
    public function run(mixed $input): mixed
    {
        $value = $input;
        foreach ($this->stages as $stage) {
            $stage->validate($value);
            $value = $stage->apply($value);
        }

        return $value;
    }

    public function count(): int
    {
        return count($this->stages);
    }
}
