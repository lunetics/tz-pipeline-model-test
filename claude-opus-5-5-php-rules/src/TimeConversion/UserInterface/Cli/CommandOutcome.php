<?php

declare(strict_types=1);

namespace App\TimeConversion\UserInterface\Cli;

/** Outcome of a command run; written only in the entry script, so tests do without a process. */
final readonly class CommandOutcome
{
    public function __construct(
        public int $exitCode,
        public string $stdout,
        public string $stderr,
    ) {}
}
