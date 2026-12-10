<?php

declare(strict_types=1);

namespace App\Tests\Harness;

/**
 * Base of all test classes. The runner creates a fresh instance per test method.
 * Comparisons are strict (===, core/testing rule 6); there is deliberately no loose comparison.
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
     * Runs $action and demands a throw of class $expected. Returns the exception, so the
     * test checks the reason (core/testing rule 3: a rejection counts only from the promised reason).
     * A throw of another class passes through unchanged and appears in the runner as Error.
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
