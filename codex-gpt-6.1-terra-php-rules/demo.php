<?php

declare(strict_types=1);

require __DIR__ . '/pipeline.php';

try {
    echo convertTimezone(new Request('2026-03-29T01:30:00+01:00', 'Europe/Berlin', 'America/New_York')) . PHP_EOL;
} catch (PipelineException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
