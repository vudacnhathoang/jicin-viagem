<?php

declare(strict_types=1);

namespace App\Services;

use SimpleXMLElement;
use Traversable;
use UnexpectedValueException;

class GeometryParser
{
    public function parseDefPoint(SimpleXMLElement $geometry): ?array
    {
        if (!isset($geometry->DefinicniBod)) {
            return null;
        }

        $point = $geometry->DefinicniBod->children('gml', true)->Point;
        $this->checkCrs($point);
        $coordinates = preg_split('/\s+/', trim((string) $point->pos));
        if (count($coordinates) !== 2 || !is_numeric($coordinates[0]) || !is_numeric($coordinates[1])) {
            throw new UnexpectedValueException('Neplatný definiční bod.');
        }

        return [
            'x' => (float) $coordinates[0],
            'y' => (float) $coordinates[1],
        ];
    }

    /** First ring is the exterior, followed by any holes. Coordinates are still in S-JTSK. */
    public function parsePolygon(SimpleXMLElement $geometry): ?array
    {
        if (!isset($geometry->OriginalniHranice)) {
            return null;
        }

        $polygon = $geometry->OriginalniHranice->children('gml', true)->Polygon;
        if (count($polygon) !== 1 || count($polygon->exterior) !== 1) {
            throw new UnexpectedValueException('Očekáván jeden polygon s jednou vnější hranicí.');
        }
        $this->checkCrs($polygon);

        $rings = [$this->parseRing($polygon->exterior)];
        foreach ($polygon->interior as $interior) {
            $rings[] = $this->parseRing($interior);
        }

        return $rings;
    }

    private function checkCrs(SimpleXMLElement $geometry): void
    {
        $crs = (string) $geometry->attributes()->srsName;
        if ($crs !== '' && !str_ends_with($crs, ':5514')) {
            throw new UnexpectedValueException("Očekáván S-JTSK (EPSG:5514), nalezen $crs.");
        }
    }

    private function parseRing(SimpleXMLElement $boundary): array
    {
        $ring = [];
        foreach ($this->ringSegments($boundary) as $segment) {
            $points = $this->parsePositions($segment);
            if ($ring === []) {
                $ring[] = $points[0];
            } elseif ($ring[array_key_last($ring)] !== $points[0]) {
                throw new UnexpectedValueException('Úseky hranice na sebe nenavazují.');
            }

            $type = $segment->getName();
            if ($type === 'LinearRing' || $type === 'LineString') {
                array_push($ring, ...array_slice($points, 1));
                continue;
            }

            $count = count($points);
            $circle = $type === 'Circle' && $count === 3;
            $arcString = $type === 'ArcString' && $count % 2 === 1;
            if (!$circle && !$arcString) {
                throw new UnexpectedValueException("Nepodporovaný nebo neplatný oblouk $type.");
            }

            // Consecutive arcs share the last control point of the previous triple.
            for ($i = 0; $i + 2 < $count; $i += 2) {
                $this->appendArc($ring, $points[$i], $points[$i + 1], $points[$i + 2], $circle);
            }
        }

        if (count($ring) < 4 || $ring[0] !== $ring[array_key_last($ring)]) {
            throw new UnexpectedValueException('Hranice musí mít alespoň čtyři body a být uzavřená.');
        }

        return $ring;
    }

    private function ringSegments(SimpleXMLElement $boundary): Traversable
    {
        if (isset($boundary->LinearRing)) {
            yield $boundary->LinearRing;
            return;
        }

        foreach ($boundary->Ring->curveMember as $member) {
            if (isset($member->LineString)) {
                yield $member->LineString;
            } elseif (isset($member->Curve->segments) && count($member->Curve->segments->children('gml', true))) {
                yield from $member->Curve->segments->children('gml', true);
            } else {
                throw new UnexpectedValueException('Neznámý typ úseku hranice.');
            }
        }
    }

    private function parsePositions(SimpleXMLElement $segment): array
    {
        $coordinates = preg_split('/\s+/', trim((string) $segment->posList));
        if (count($coordinates) < 4 || count($coordinates) % 2 !== 0) {
            throw new UnexpectedValueException('Očekávány dvojice souřadnic v posList.');
        }
        foreach ($coordinates as $coordinate) {
            if (!is_numeric($coordinate) || !is_finite((float) $coordinate)) {
                throw new UnexpectedValueException('Neplatná souřadnice v posList.');
            }
        }

        return array_chunk(array_map('floatval', $coordinates), 2);
    }

    private function appendArc(array &$points, array $a, array $b, array $c, bool $circle): void
    {
        // Compute the circumcenter relative to A to keep the arithmetic local.
        $bx = $b[0] - $a[0];
        $by = $b[1] - $a[1];
        $cx = $c[0] - $a[0];
        $cy = $c[1] - $a[1];
        $cross = $bx * $cy - $by * $cx;
        if (abs($cross) < 1e-10) {
            throw new UnexpectedValueException('Body neurčují kruhový oblouk.');
        }

        $bSquared = $bx ** 2 + $by ** 2;
        $cSquared = $cx ** 2 + $cy ** 2;
        $x = $a[0] + ($cy * $bSquared - $by * $cSquared) / (2 * $cross);
        $y = $a[1] + ($bx * $cSquared - $cx * $bSquared) / (2 * $cross);
        $radius = hypot($a[0] - $x, $a[1] - $y);
        $direction = $cross > 0 ? 1 : -1;

        // Limit chord deviation to 5 cm in S-JTSK and keep every control point.
        $maxAngle = min(M_PI / 6, 2 * acos(max(0, 1 - 0.05 / $radius)));
        $start = atan2($a[1] - $y, $a[0] - $x);
        foreach ($circle ? [$b, $c, $a] : [$b, $c] as $endPoint) {
            $end = atan2($endPoint[1] - $y, $endPoint[0] - $x);
            $sweep = fmod($direction * ($end - $start) + 2 * M_PI, 2 * M_PI);
            $steps = (int) ceil($sweep / $maxAngle);
            for ($j = 1; $j < $steps; $j++) {
                $angle = $start + $direction * $sweep * $j / $steps;
                $points[] = [$x + $radius * cos($angle), $y + $radius * sin($angle)];
            }
            $points[] = $endPoint;
            $start = $end;
        }
    }
}
