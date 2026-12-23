<?php

declare(strict_types=1);

use App\Services\GeometryParser;
use App\Services\ParcelParser;
use App\Services\RuianReader;

require __DIR__ . '/../vendor/autoload.php';

$pdo = new PDO('sqlite:' . __DIR__ . '/../data/parcels.db');
$pdo->exec('PRAGMA foreign_keys = ON');

$geometryParser = new GeometryParser();
$parcelParser = new ParcelParser($geometryParser);
$ruianReader = new RuianReader();
$parcelCount = 0;
$filePath = __DIR__ . '/../data/20261130_OB_572659_UKSH.xml';

$start = hrtime(true);

foreach ($ruianReader->read($filePath) as $parcel) {
    $parcelData = $parcelParser->parse($parcel);

    $parcelCount++;
}

$duration = (hrtime(true) - $start) / 1e9;
$memory = memory_get_peak_usage(true) / 1024 / 1024;

printf("Processed parcels: %d\n", $parcelCount);
printf("Duration: %.2f s\n", $duration);
printf("Peak PHP memory: %.2f MiB\n", $memory);

