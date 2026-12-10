<?php

declare(strict_types=1);

namespace TzPipeline\Tests\Harness;

use Closure;
use LogicException;
use Throwable;

/**
 * Sammelt benannte Tests und führt sie isoliert aus.
 * Ein Fehler in einem Test bricht die übrigen nicht ab.
 */
final class TestSuite
{
    /** @var array<string, Closure(): void> */
    private array $tests = [];

    /** @param Closure(): void $test */
    public function add(string $name, Closure $test): void
    {
        if (isset($this->tests[$name])) {
            throw new LogicException(sprintf('Test "%s" ist doppelt registriert.', $name));
        }
        $this->tests[$name] = $test;
    }

    /**
     * @param string $filter nur Tests ausführen, deren Name diesen Text enthält ('' = alle)
     * @return bool true, wenn mindestens ein Test lief und keiner fehlschlug
     */
    public function run(string $filter = ''): bool
    {
        $passed = 0;
        $failures = [];

        foreach ($this->tests as $name => $test) {
            if ($filter !== '' && !str_contains($name, $filter)) {
                continue;
            }
            try {
                $test();
                $passed++;
                echo "  ✓ {$name}\n";
            } catch (AssertionFailed $e) {
                $failures[] = $name;
                echo "  ✗ {$name}\n      {$e->getMessage()}\n";
            } catch (Throwable $e) {
                $failures[] = $name;
                printf("  ✗ %s\n      Unerwartete %s: %s (%s:%d)\n", $name, $e::class, $e->getMessage(), $e->getFile(), $e->getLine());
            }
        }

        $total = $passed + count($failures);
        printf("\n%d Tests, %d bestanden, %d fehlgeschlagen\n", $total, $passed, count($failures));
        if ($total === 0) {
            echo "Keine Tests ausgeführt – das gilt als Fehlschlag.\n";
        }

        return $total > 0 && $failures === [];
    }
}
