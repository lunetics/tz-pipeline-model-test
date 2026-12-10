<?php

declare(strict_types=1);

namespace TzPipeline;

/**
 * One pipeline stage: validates its input and computes the output.
 * Contracts (input/output types) live in the concrete classes; the pipeline
 * always calls validate() first, then process().
 */
interface Stage
{
    public function name(): string;

    /** @throws PipelineException when the input is invalid */
    public function validate(object $input): void;

    public function process(object $input): object;
}
