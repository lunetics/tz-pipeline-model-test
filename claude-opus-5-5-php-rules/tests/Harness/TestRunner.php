<?php

declare(strict_types=1);

namespace App\Tests\Harness;

/**
 * Führt alle #[Test]-Methoden der übergebenen Klassen aus und liefert den Exit-Code.
 * Rot sind: verfehlte Erwartung, jeder andere Wurf, ein Test ohne Assertion und ein Test, der die
 * Prozesszone verändert zurücklässt. Keine einzige gefundene Testmethode ist ebenfalls rot.
 */
final class TestRunner
{
    private const string PROCESS_ZONE = 'UTC';

    /** @param list<class-string<TestCase>> $classes */
    public function run(array $classes): int
    {
        $total = 0;
        $assertions = 0;
        $problems = [];

        foreach ($classes as $class) {
            $reflection = new \ReflectionClass($class);
            foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->getAttributes(Test::class) === []) {
                    continue;
                }
                ++$total;
                $name = $reflection->getShortName() . '::' . $method->getName();
                $instance = $reflection->newInstance();
                $problem = $this->runOne($instance, $method);
                $assertions += $instance->assertionCount();

                if ($problem === null) {
                    echo "  ✓ {$name}\n";
                    continue;
                }
                echo "  ✗ {$name}\n      {$problem}\n";
                $problems[] = $name;
            }
        }

        printf(
            "\n%d Tests, %d Assertions: %d bestanden, %d fehlgeschlagen.\n",
            $total,
            $assertions,
            $total - count($problems),
            count($problems),
        );

        if ($total === 0) {
            echo "Keine Testmethode gefunden – das ist kein Erfolg.\n";

            return 1;
        }

        return $problems === [] ? 0 : 1;
    }

    /** @return ?string Beschreibung des Problems, null bei Erfolg */
    private function runOne(TestCase $instance, \ReflectionMethod $method): ?string
    {
        date_default_timezone_set(self::PROCESS_ZONE);

        try {
            $method->invoke($instance);
        } catch (AssertionFailed $failure) {
            return 'FEHLSCHLAG: ' . $failure->getMessage();
        } catch (\Throwable $error) {
            // Rand der work unit „ein Test“ (core/process Gebot 19): jeder Wurf meldet genau diesen Test als rot.
            return sprintf(
                'ERROR: %s: %s (%s:%d)',
                $error::class,
                $error->getMessage(),
                basename($error->getFile()),
                $error->getLine(),
            );
        }

        $leftZone = date_default_timezone_get();
        if ($leftZone !== self::PROCESS_ZONE) {
            date_default_timezone_set(self::PROCESS_ZONE);

            return sprintf('RISKY: Test hinterlässt die Prozesszone %s statt %s.', $leftZone, self::PROCESS_ZONE);
        }

        return $instance->assertionCount() === 0 ? 'RISKY: Test ohne eine einzige Assertion.' : null;
    }
}
