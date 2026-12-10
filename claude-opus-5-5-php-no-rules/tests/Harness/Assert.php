<?php

declare(strict_types=1);

namespace TzPipeline\Tests\Harness;

use Closure;
use Throwable;
use TzPipeline\Error\ErrorCode;
use TzPipeline\Error\PipelineException;

/** Minimale Zusicherungen für das eigene Test-Harness. */
final class Assert
{
    public static function same(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            throw new AssertionFailed(sprintf(
                '%sErwartet %s, erhalten %s',
                $message !== '' ? $message . ': ' : '',
                self::export($expected),
                self::export($actual),
            ));
        }
    }

    public static function true(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new AssertionFailed($message);
        }
    }

    public static function contains(string $needle, string $haystack): void
    {
        if (!str_contains($haystack, $needle)) {
            throw new AssertionFailed(sprintf('"%s" enthält nicht "%s"', $haystack, $needle));
        }
    }

    /**
     * @template T of Throwable
     * @param class-string<T> $expectedClass
     * @return T
     */
    public static function throws(string $expectedClass, Closure $action): Throwable
    {
        try {
            $action();
        } catch (Throwable $actual) {
            if ($actual instanceof $expectedClass) {
                return $actual;
            }
            throw new AssertionFailed(sprintf(
                'Erwartet %s, geworfen wurde %s: %s',
                $expectedClass,
                $actual::class,
                $actual->getMessage(),
            ), 0, $actual);
        }

        throw new AssertionFailed(sprintf('Erwartet %s, es wurde aber nichts geworfen', $expectedClass));
    }

    /**
     * Prüft Exception-Klasse (= Stufe) UND Fehlergrund in einem Schritt.
     *
     * @template T of PipelineException
     * @param class-string<T> $expectedClass
     * @return T
     */
    public static function pipelineError(string $expectedClass, ErrorCode $expectedCode, Closure $action): PipelineException
    {
        $exception = self::throws($expectedClass, $action);
        self::same($expectedCode, $exception->error, 'Fehlergrund');

        return $exception;
    }

    private static function export(mixed $value): string
    {
        return match (true) {
            $value instanceof \UnitEnum => $value::class . '::' . $value->name,
            is_object($value) => $value::class,
            default => var_export($value, true),
        };
    }
}
