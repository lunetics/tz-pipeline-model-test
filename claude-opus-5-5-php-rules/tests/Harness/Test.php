<?php

declare(strict_types=1);

namespace App\Tests\Harness;

/** Markiert eine öffentliche Methode einer TestCase-Unterklasse als Test. */
#[\Attribute(\Attribute::TARGET_METHOD)]
final class Test {}
