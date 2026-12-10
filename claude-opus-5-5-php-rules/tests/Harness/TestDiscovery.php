<?php

declare(strict_types=1);

namespace App\Tests\Harness;

/** Findet jede <Name>Test.php unter tests/, damit keine Testklasse still aus dem Lauf fällt. */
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
            // Der Name vor "Test.php" darf nicht leer sein: Harness/Test.php ist das Attribut, keine Testklasse.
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
