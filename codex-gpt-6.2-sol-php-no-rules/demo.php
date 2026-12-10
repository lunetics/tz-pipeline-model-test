<?php

declare(strict_types=1);

use TimezonePipeline\Pipeline;
use TimezonePipeline\PipelineException;

require_once __DIR__ . '/Pipeline.php';

if ($argc === 1) {
    $args = ['2025-03-30 01:30:00', 'UTC', 'Europe/Berlin'];
} elseif ($argc === 4) {
    $args = array_slice($argv, 1);
} else {
    fwrite(STDERR, "Aufruf: php demo.php 'YYYY-MM-DD HH:MM:SS' QUELLZONE ZIELZONE\n");
    exit(2);
}

try {
    echo (new Pipeline())->run(...$args), PHP_EOL;
} catch (PipelineException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
