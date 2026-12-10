<?php

declare(strict_types=1);

namespace TimePipeline;

/**
 * Eine Stufe der Schritt-Kette.
 *
 * Jede Stufe besteht aus zwei Teilen:
 *   (a) validate() — prüft die Eingabe dieser Stufe und wirft eine
 *       typisierte Exception (TimePipeline\Exception\PipelineException),
 *       wenn die Eingabe nicht passt; Fehler werden nie verschluckt.
 *   (b) apply()    — die Berechnung der Stufe.
 *
 * Der Runner (TimePipeline\StagePipeline) wendet die Stufen in dieser
 * festen Reihenfolge an: erst validate(), dann apply().
 *
 * @template TIn   Eingabetyp, den validate()/apply() erwartet.
 * @template TOut  Ausgabetyp der Berechnung.
 */
interface Stage
{
    /**
     * Menschlich lesbarer Stufenname — taucht in Fehlermeldungen auf.
     */
    public function name(): string;

    /**
     * Validiert die Eingabe dieser Stufe.
     *
     * @throws Exception\PipelineException wenn die Eingabe nicht passt.
     */
    public function validate(mixed $input): void;

    /**
     * Berechnung der Stufe auf validierter Eingabe.
     *
     * @throws Exception\PipelineException
     * @return TOut
     */
    public function apply(mixed $input): mixed;
}
