<?php

declare(strict_types=1);

use App\Services\CoordinateTransformer;
use App\Services\DistrictImporter;
use App\Services\GeoJsonWriter;
use App\Services\GeometryParser;
use App\Services\ParcelParser;
use App\Services\RuianReader;
use App\Services\RuianSource;
use App\Services\Snapshot;
use App\Services\TileBuilder;

require __DIR__ . '/../vendor/autoload.php';

$root = dirname(__DIR__);
$data = $root . '/data';
$usage = "php bin/import.php [--date=YYYYMMDD] [--offline]\n";
$date = null;
$offline = false;
foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--help') {
        echo $usage;
        exit(0);
    }
    if ($argument === '--offline') {
        $offline = true;
    } elseif (preg_match('/^--date=(\d{8})$/D', $argument, $match)
        && DateTimeImmutable::createFromFormat('!Ymd', $match[1])?->format('Ymd') === $match[1]) {
        $date = $match[1];
    } else {
        fwrite(STDERR, $usage);
        exit(2);
    }
}

try {
    $start = hrtime(true);
    (new Snapshot($data))->rebuild(function (string $directory) use ($root, $data, $date, $offline): void {
        $source = new RuianSource("$data/cache", $offline);
        $date ??= $source->latestDate();
        echo "RÚIAN $date – okres Jičín\n";

        $db = new PDO("sqlite:$directory/parcels.db");
        $db->exec('PRAGMA foreign_keys = ON');
        $db->exec(file_get_contents("$root/db/schema.sql"));

        $geoJson = "$directory/parcels.geojsonl";
        $stream = fopen($geoJson, 'xb');
        if (!$stream) {
            throw new RuntimeException('Nelze vytvořit GeoJSON.');
        }
        try {
            $transformer = new CoordinateTransformer();
            $importer = new DistrictImporter(
                $db,
                $source,
                new RuianReader(),
                new ParcelParser(new GeometryParser()),
                $transformer,
                new GeoJsonWriter($stream, $transformer),
            );
            $info = $importer->import($date, static function (int $i, int $total, string $name, int $code, int $count): void {
                printf("[%d/%d] %s (%d) – %d parcel\n", $i, $total, $name, $code, $count);
            });
        } finally {
            fclose($stream);
        }

        printf("%d obcí, %d KÚ, %d parcel. Generuji vektorové dlaždice…\n",
            $info['municipality_count'], $info['ku_count'], $info['parcel_count']);
        $tiles = (new TileBuilder())->build($directory);
        $db->prepare('INSERT INTO metadata (name, value) VALUES (?, ?)')
            ->execute(['tiles', json_encode($tiles, JSON_THROW_ON_ERROR)]);
        if ($db->query('PRAGMA quick_check')->fetchColumn() !== 'ok'
            || $db->query('PRAGMA foreign_key_check')->fetch() !== false) {
            throw new RuntimeException('Kontrola databáze parcel selhala.');
        }
        unlink($geoJson);
        printf("%d dlaždic, zoom %d–%d.\n", $tiles['tile_count'], $tiles['minzoom'], $tiles['maxzoom']);
    });

    printf("Import dokončen za %.2f s. Špička paměti PHP %.2f MiB.\n",
        (hrtime(true) - $start) / 1e9, memory_get_peak_usage(true) / 1024 / 1024);
} catch (Throwable $e) {
    fwrite(STDERR, "\nImport selhal. " . $e->getMessage() . "\n");
    exit(1);
}
