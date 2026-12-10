<?php

declare(strict_types=1);

namespace TimePipeline;

/**
 * One stage of the step chain.
 *
 * Every stage consists of two parts:
 *   (a) validate() — checks the input of this stage and throws a
 *       typed exception (TimePipeline\Exception\PipelineException)
 *       when the input does not fit; errors are never swallowed.
 *   (b) apply()    — the computation of the stage.
 *
 * The runner (TimePipeline\StagePipeline) applies the stages in this
 * fixed order: validate() first, then apply().
 *
 * @template TIn   input type validate()/apply() expect.
 * @template TOut  output type of the computation.
 */
interface Stage
{
    /**
     * Human-readable stage name — appears in error messages.
     */
    public function name(): string;

    /**
     * Validates the input of this stage.
     *
     * @throws Exception\PipelineException when the input does not fit.
     */
    public function validate(mixed $input): void;

    /**
     * Computation of the stage on validated input.
     *
     * @throws Exception\PipelineException
     * @return TOut
     */
    public function apply(mixed $input): mixed;
}
