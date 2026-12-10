<?php

declare(strict_types=1);

namespace App\Tests\Harness;

/** Finds every <Name>Test.php under tests/, so no test class silently falls out of the run. */
final class TestDiscovery
{
    /** @return list<class-string<TestCase>> */
    public static function in(string $testsDirectory, string $namespacePrefix): array
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
            $testsDirectory,
            \FilesystemIterator::SKIP_DOTS,
        ));

        $classes = [];
        foreach ($files as $file) {
            // The name before "Test.php" must not be empty: Harness/Test.php is the attribute, not a test class.
            if (!$file instanceof \SplFileInfo || preg_match('/^\w+Test\.php$/', $file->getFilename()) !== 1) {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($testsDirectory) + 1, -strlen('.php'));
            $class = $namespacePrefix . str_replace(search: '/', replace: '\\', subject: $relative);
            if (!is_subclass_of($class, TestCase::class)) {
                throw new \LogicException(sprintf(
                    '%s endet auf Test.php, ist aber keine TestCase-Unterklasse.',
                    $class,
                ));
            }
            $classes[] = $class;
        }
        sort($classes);

        return $classes;
    }
}
