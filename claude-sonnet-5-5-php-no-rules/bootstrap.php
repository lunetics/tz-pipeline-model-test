<?php

declare(strict_types=1);

foreach (['Exceptions', 'Data', 'Stage', 'TimeZoneFactory', 'LocalTimeResolver', 'Stages', 'Pipeline'] as $f) {
    require_once __DIR__ . "/src/$f.php";
}
