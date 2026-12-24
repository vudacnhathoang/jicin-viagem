<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;
use UnexpectedValueException;

/** Write one GeoJSON feature per line so Tippecanoe can read the file in parallel. */
final class GeoJsonWriter
{
    /** @param resource $stream */
    public function __construct(private $stream, private readonly CoordinateTransformer $transformer)
    {
    }

    public function write(array $parcel): void
    {
        $rings = [];
        foreach ($parcel['polygon'] as $index => $ring) {
            $rings[] = $this->projectRing($ring, $index === 0);
        }

        // Stable MVT IDs allow MapLibre to highlight all clipped parts of the same parcel.
        $id = (int) $parcel['id'];
        if ((string) $id !== $parcel['id'] || $id <= 0 || $id > 9007199254740991) {
            throw new UnexpectedValueException("ID parcely nelze přesně vyjádřit v JavaScriptu: {$parcel['id']}.");
        }
        $line = json_encode([
            'type' => 'Feature',
            'id' => $id,
            // A stable threshold avoids dropping previously visible parcels on the next zoom.
            'tippecanoe' => ['minzoom' => match (true) {
                $parcel['area'] >= 5000 => 8,
                $parcel['area'] >= 2500 => 9,
                $parcel['area'] >= 1250 => 10,
                $parcel['area'] >= 300 => 11,
                $parcel['area'] >= 75 => 12,
                default => 13,
            }],
            'properties' => [
                'ku_code' => $parcel['ku_code'],
                'land_type' => $parcel['land_type'],
                'area' => $parcel['area'],
            ],
            'geometry' => ['type' => 'Polygon', 'coordinates' => $rings],
        ], JSON_THROW_ON_ERROR) . "\n";

        if (fwrite($this->stream, $line) !== strlen($line)) {
            throw new RuntimeException("Zápis GeoJSON selhal u parcely $id.");
        }
    }

    private function projectRing(array $ring, bool $exterior): array
    {
        $result = [];
        $signedArea = 0.0;
        [$lastX, $lastY] = $ring[0];
        foreach ($ring as [$x, $y]) {
            $signedArea += $lastX * $y - $lastY * $x;
            [$lastX, $lastY] = [$x, $y];
            [$lon, $lat] = $this->transformer->toWgs84($x, $y);
            $result[] = [round($lon, 7), round($lat, 7)];
        }

        // RFC 7946: exterior counterclockwise, holes clockwise.
        return ($signedArea > 0) === $exterior ? $result : array_reverse($result);
    }
}
