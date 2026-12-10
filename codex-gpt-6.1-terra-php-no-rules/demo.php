<?php
declare(strict_types=1);

require_once __DIR__ . '/timezone_pipeline.php';

try {
    echo convertTimezone(new TimeRequest('2024-03-31 01:30:00', 'Europe/Berlin', 'America/New_York')) . PHP_EOL;
} catch (PipelineException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
