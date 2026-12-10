<?php

declare(strict_types=1);

namespace App\TimeConversion\UserInterface\Cli;

/** Ergebnis eines Kommandolaufs; geschrieben wird erst im Einstiegsskript, damit Tests ohne Prozess auskommen. */
final readonly class CommandOutcome
{
    public function __construct(
        public int $exitCode,
        public string $stdout,
        public string $stderr,
    ) {}
}
