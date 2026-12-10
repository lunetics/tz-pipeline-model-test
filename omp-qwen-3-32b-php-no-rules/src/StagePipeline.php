<?php

declare(strict_types=1);

namespace TimePipeline;

/**
 * Runner für die Schritt-Kette: wendet Stufen nacheinander an.
 *
 * Für jede Stufe passiert in fester Reihenfolge:
 *   1. $stage->validate($input)       — Eingabe prüfen; Fehler werden geworfen
 *   2. $input = $stage->apply($input) — Berechnung
 *
 * Unveränderlich: pipe() gibt eine NEUE Pipeline mit angehängter Stufe
 * zurück; die Empfänger-Pipeline bleibt unverändert und damit beliebig
 * oft wiederverwendbar. Eine Ketten-Beschreibung ist so Daten.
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
     * Verkettet weitere Stufen hinten an die Kette.
     */
    public function pipe(Stage ...$stages): self
    {
        return new self(...$this->stages, ...$stages);
    }

    /**
     * Führt die Kette von links nach rechts aus; jede Stufe validiert
     * ihre Eingabe, bevor ihre Berechnung läuft.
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
