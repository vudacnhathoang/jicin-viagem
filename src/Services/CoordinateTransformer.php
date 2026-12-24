<?php

declare(strict_types=1);

namespace App\Services;

use UnexpectedValueException;

/** S-JTSK / Krovak East North (EPSG:5514) to GeoJSON longitude, latitude. */
final class CoordinateTransformer
{
    private const float BESSEL_A = 6377397.155;
    private const float BESSEL_E2 = 0.006674372230614;
    private const float WGS84_A = 6378137.0;
    private const float WGS84_E2 = 0.0066943799901413165;

    // Křovák projection constants for latitude 49°30', parallel 78°30' and scale 0.9999.
    private const float ALPHA = 1.0005974983715413;
    private const float K = 1.0034191639665704;
    private const float RHO_0 = 1298039.0046227034;
    private const float AZIMUTH = 0.5286277629901566;
    private const float PARALLEL = 78.5 * M_PI / 180;
    private const float MERIDIAN = (24 + 50 / 60) * M_PI / 180;

    /** @return array{float, float} */
    public function toWgs84(float $easting, float $northing): array
    {
        if (!is_finite($easting) || !is_finite($northing) || $easting >= 0 || $northing >= 0) {
            throw new UnexpectedValueException('Očekávány záporné souřadnice EPSG:5514.');
        }

        // Undo the conic projection and the oblique rotation (EPSG method 1041).
        $angle = atan2(-$easting, -$northing) / sin(self::PARALLEL);
        $radius = hypot($easting, $northing);
        $s = atan(sinh(atanh(sin(self::PARALLEL)) + log(self::RHO_0 / $radius) / sin(self::PARALLEL)));
        $u = asin(cos(self::AZIMUTH) * sin($s) - sin(self::AZIMUTH) * cos($s) * cos($angle));
        $longitude = self::MERIDIAN - asin(cos($s) * sin($angle) / cos($u)) / self::ALPHA;

        // Recover geodetic latitude on the Bessel ellipsoid from its isometric latitude.
        $e = sqrt(self::BESSEL_E2);
        $isometric = (atanh(sin($u)) - log(self::K)) / self::ALPHA;
        $latitude = $u;
        for ($i = 0; $i < 10; $i++) {
            $next = atan(sinh($isometric + $e * atanh($e * sin($latitude))));
            if (abs($next - $latitude) < 1e-13) {
                return $this->transformDatum($longitude, $next);
            }
            $latitude = $next;
        }

        throw new UnexpectedValueException('Převod souřadnic S-JTSK nekonvergoval.');
    }

    private function transformDatum(float $longitude, float $latitude): array
    {
        // VFR supplies 2D coordinates. Use zero ellipsoidal height for the datum shift.
        $n = self::BESSEL_A / sqrt(1 - self::BESSEL_E2 * sin($latitude) ** 2);
        $x = $n * cos($latitude) * cos($longitude);
        $y = $n * cos($latitude) * sin($longitude);
        $z = $n * (1 - self::BESSEL_E2) * sin($latitude);

        // Seven-parameter Helmert, EPSG:5239, coordinate frame convention.
        $second = M_PI / (180 * 3600);
        $rx = -4.9732 * $second;
        $ry = -1.5290 * $second;
        $rz = -5.2484 * $second;
        $scale = 1 + 3.5378e-6;
        $wx = 572.213 + $scale * ($x + $rz * $y - $ry * $z);
        $wy = 85.334 + $scale * ($y - $rz * $x + $rx * $z);
        $wz = 461.940 + $scale * ($z + $ry * $x - $rx * $y);

        // Bowring's formula for geodetic latitude on WGS84.
        $p = hypot($wx, $wy);
        $b = self::WGS84_A * sqrt(1 - self::WGS84_E2);
        $theta = atan2($wz * self::WGS84_A, $p * $b);
        $lat = atan2(
            $wz + self::WGS84_E2 / (1 - self::WGS84_E2) * $b * sin($theta) ** 3,
            $p - self::WGS84_E2 * self::WGS84_A * cos($theta) ** 3
        );

        return [rad2deg(atan2($wy, $wx)), rad2deg($lat)];
    }
}
