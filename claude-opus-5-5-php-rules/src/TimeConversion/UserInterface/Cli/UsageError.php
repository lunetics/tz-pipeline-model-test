<?php

declare(strict_types=1);

namespace App\TimeConversion\UserInterface\Cli;

/** Die Kommandozeile selbst ist falsch aufgebaut; zur Pipeline kommt es gar nicht erst. */
final class UsageError extends \InvalidArgumentException
{
    public static function wrongArgumentCount(int $given): self
    {
        return new self(sprintf(
            'Erwartet sind genau 3 Argumente (Zeitstempel, Quellzone, Zielzone), gegeben: %d.',
            $given,
        ));
    }

    public static function unknownOption(string $option): self
    {
        return new self(sprintf('Unbekannte Option "%s".', $option));
    }

    public static function duplicateOption(string $name): self
    {
        return new self(sprintf('Option "%s" ist mehrfach angegeben.', $name));
    }

    /** @param list<string> $allowed */
    public static function invalidOptionValue(string $name, ?string $value, array $allowed): self
    {
        return new self(sprintf(
            'Option "%s" verlangt einen der Werte %s, gegeben: %s.',
            $name,
            implode(', ', $allowed),
            $value === null ? '(kein Wert; Form: ' . $name . '=WERT)' : '"' . $value . '"',
        ));
    }
}
