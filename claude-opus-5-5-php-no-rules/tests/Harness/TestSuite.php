<?php

declare(strict_types=1);

namespace TzPipeline\Tests\Harness;

use Closure;
use LogicException;
use Throwable;

/**
 * Collects named tests and runs them in isolation.
 * A failure in one test does not break the others.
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
     * @param string $filter run only tests whose name contains this text ('' = all)
     * @return bool true if at least one test ran and none failed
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
