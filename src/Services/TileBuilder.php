<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

final class TileBuilder
{
    private const string IMAGE = 'viagem-jicin-tippecanoe:2.79.0';
    private const int MIN_ZOOM = 8;
    private const int MAX_ZOOM = 16;

    /** @return array{minzoom: int, maxzoom: int, bounds: array, tile_count: int} */
    public function build(string $directory): array
    {
        $command = $this->command($directory);
        $this->run([
            ...$command,
            '--layer=parcels',
            '--minimum-zoom=' . self::MIN_ZOOM,
            '--maximum-zoom=' . self::MAX_ZOOM,
            '--full-detail=13',
            '--low-detail=12',
            '--simplify-only-low-zooms',
            '--no-tiny-polygon-reduction',
            '--maximum-tile-bytes=1500000',
            '--drop-smallest-as-needed',
            '--read-parallel',
            '--quiet',
            '--no-tile-stats',
            '--output=jicin.mbtiles',
            'parcels.geojsonl',
        ], $directory);

        $db = new PDO("sqlite:$directory/jicin.mbtiles", options: [
            PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
        ]);
        $meta = $db->query('SELECT name, value FROM metadata')->fetchAll(PDO::FETCH_KEY_PAIR);
        $count = (int) $db->query('SELECT COUNT(*) FROM tiles')->fetchColumn();
        $bounds = array_map('floatval', explode(',', $meta['bounds'] ?? ''));
        if (!$count || ($meta['format'] ?? '') !== 'pbf' || count($bounds) !== 4
            || (int) $meta['minzoom'] !== self::MIN_ZOOM || (int) $meta['maxzoom'] !== self::MAX_ZOOM
            || $db->query('PRAGMA quick_check')->fetchColumn() !== 'ok') {
            throw new RuntimeException('Výstup Tippecanoe není platný archiv vektorových dlaždic.');
        }

        return [
            'minzoom' => self::MIN_ZOOM, 'maxzoom' => self::MAX_ZOOM,
            'bounds' => $bounds, 'tile_count' => $count,
        ];
    }

    private function command(string $directory): array
    {
        foreach (explode(PATH_SEPARATOR, getenv('PATH') ?: '') as $path) {
            if (is_executable("$path/tippecanoe")) {
                return ["$path/tippecanoe"];
            }
        }

        // The PHP container already includes Tippecanoe. On the host use the same build stage.
        $inspect = proc_open(['docker', 'image', 'inspect', '--format={{.Id}}', self::IMAGE],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        if (!is_resource($inspect) || proc_close($inspect) !== 0) {
            $this->run(['docker', 'build', '--target', 'tiles', '-t', self::IMAGE, '.'], dirname(__DIR__, 2));
        }

        return [
            'docker', 'run', '--rm', '--network', 'none',
            '--user', fileowner($directory) . ':' . filegroup($directory),
            '-v', "$directory:/work", '-w', '/work', self::IMAGE, 'tippecanoe',
        ];
    }

    private function run(array $command, string $directory): void
    {
        $process = proc_open($command, [], $pipes, $directory);
        if (!is_resource($process) || proc_close($process) !== 0) {
            throw new RuntimeException('Generování dlaždic selhalo. Zkontrolujte Tippecanoe nebo spuštěný Docker.');
        }
    }
}
