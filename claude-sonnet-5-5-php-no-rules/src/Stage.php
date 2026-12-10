<?php

declare(strict_types=1);

namespace TzPipeline;

/**
 * Eine Pipeline-Stufe: validiert ihre Eingabe und berechnet die Ausgabe.
 * Verträge (Ein-/Ausgabetyp) stehen in den konkreten Klassen; die Pipeline
 * ruft immer erst validate(), dann process().
 */
interface Stage
{
    public function name(): string;

    /** @throws PipelineException wenn die Eingabe ungültig ist */
    public function validate(object $input): void;

    public function process(object $input): object;
}
