<?php

declare(strict_types=1);

namespace App\Tests\Harness;

/**
 * Basis aller Testklassen. Der Runner erzeugt je Testmethode eine frische Instanz.
 * Vergleiche sind strikt (===, core/testing Gebot 6); einen losen Vergleich gibt es bewusst nicht.
 */
abstract class TestCase
{
    private int $assertionCount = 0;

    final public function assertionCount(): int
    {
        return $this->assertionCount;
    }

    final protected function assertSame(mixed $expected, mixed $actual, string $context = ''): void
    {
        ++$this->assertionCount;
        if ($expected !== $actual) {
            throw new AssertionFailed(sprintf(
                '%sErwartet %s, erhalten %s.',
                $context === '' ? '' : $context . ': ',
                self::describe($expected),
                self::describe($actual),
            ));
        }
    }

    final protected function assertContains(string $needle, string $haystack, string $context = ''): void
    {
        ++$this->assertionCount;
        if (!str_contains($haystack, $needle)) {
            throw new AssertionFailed(sprintf(
                '%sText enthält %s nicht: %s',
                $context === '' ? '' : $context . ': ',
                self::describe($needle),
                self::describe($haystack),
            ));
        }
    }

    /**
     * Führt $action aus und verlangt einen Wurf der Klasse $expected. Gibt die Exception zurück, damit
     * der Test den Grund prüft (core/testing Gebot 3: Abweisung zählt nur aus dem zugesagten Grund).
     * Ein Wurf einer anderen Klasse geht unverändert weiter und erscheint im Runner als Error.
     *
     * @template T of \Throwable
     *
     * @param class-string<T> $expected
     *
     * @return T
     */
    final protected function assertThrows(string $expected, \Closure $action, string $context = ''): \Throwable
    {
        ++$this->assertionCount;
        try {
            $action();
        } catch (\Throwable $caught) {
            if ($caught instanceof $expected) {
                return $caught;
            }
            throw $caught;
        }

        throw new AssertionFailed(sprintf(
            '%sErwartet wurde %s, aber nichts wurde geworfen.',
            $context === '' ? '' : $context . ': ',
            $expected,
        ));
    }

    private static function describe(mixed $value): string
    {
        return match (true) {
            $value instanceof \UnitEnum => $value::class . '::' . $value->name,
            is_object($value) => 'Objekt ' . $value::class,
            default => var_export($value, return: true),
        };
    }
}
