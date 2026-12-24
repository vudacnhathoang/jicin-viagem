<?php

declare(strict_types=1);

use App\Services\CoordinateTransformer;

require __DIR__ . '/bootstrap.php';

$transformer = new CoordinateTransformer();
// PROJ, inverse EPSG:5514 projection followed by EPSG:5239. First point is a Jičín parcel.
foreach ([
    [-670735.49, -1012253.02, 15.367503513312167, 50.44594823956919],
    [-660000, -999000, 15.494731631972648, 50.57604781105236],
    [-701500, -1020200, 14.952473301984348, 50.34008114449696],
    [-742000, -1043000, 14.432438165449302, 50.08857182845803],
    [-650000, -1031000, 15.688886252285545, 50.30134548605857],
] as [$x, $y, $expectedLon, $expectedLat]) {
    [$lon, $lat] = $transformer->toWgs84($x, $y);
    check(abs($lon - $expectedLon) < 1e-8 && abs($lat - $expectedLat) < 1e-8, "Chybný převod $x, $y na $lon, $lat.");
}
expectFailure(fn() => $transformer->toWgs84(0, 0), UnexpectedValueException::class);
echo "EPSG:5514 → WGS84 OK\n";
