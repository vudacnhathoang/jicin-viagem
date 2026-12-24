<?php

declare(strict_types=1);

use App\Repositories\CadastralTerritoryRepository;
use App\Repositories\MunicipalityRepository;
use App\Repositories\ParcelRepository;
use App\Services\CoordinateTransformer;
use App\Services\GeoJsonWriter;

require __DIR__ . '/bootstrap.php';

$db = new PDO('sqlite::memory:');
$db->exec('PRAGMA foreign_keys = ON');
$db->exec(file_get_contents(__DIR__ . '/../db/schema.sql'));
$municipalities = new MunicipalityRepository($db);
$territories = new CadastralTerritoryRepository($db);
$parcels = new ParcelRepository($db);
$changes = fn() => (int) $db->query('SELECT changes()')->fetchColumn();

expectFailure(fn() => $territories->upsert(659541, 'Jičín', 572659), PDOException::class);
$municipalities->upsert(572659, 'Jičín');
$territories->upsert(659541, 'Jičín', 572659);
$parcel = [
    'id' => '97638798010', 'ku_code' => 659541, 'base_number' => 1854, 'sub_number' => 42,
    'area' => 1537, 'land_type' => 14, 'numbering_type' => 2, 'land_use' => 23,
    'protections' => [['code' => 19, 'type' => 2]], 'longitude' => 15.36736, 'latitude' => 50.44602,
];

$parcels->upsert($parcel);
$parcels->upsert($parcel);
check($changes() === 0, 'Opakování stejného importu nesmí měnit záznam.');
foreach (['sub_number', 'land_use', 'longitude', 'latitude'] as $name) {
    $parcels->upsert(array_replace($parcel, [$name => null]));
    check($changes() === 1, "Nastavení NULL ($name).");
    $parcels->upsert($parcel);
    check($changes() === 1, "Přechod z NULL ($name).");
}

$db->beginTransaction();
$parcels->upsert(array_replace($parcel, ['area' => 500]));
expectFailure(fn() => $parcels->upsert(array_replace($parcel, ['area' => -5])), PDOException::class);
$db->rollBack();
$row = $db->query('SELECT * FROM parcels')->fetch(PDO::FETCH_ASSOC);
$row['protections'] = json_decode($row['protections'], true, flags: JSON_THROW_ON_ERROR);
check($row === $parcel, 'Zápis a vrácení transakce musí zachovat údaje parcely.');

$stream = fopen('php://temp', 'w+b');
$writer = new GeoJsonWriter($stream, new CoordinateTransformer());
$parcel['polygon'] = [
    [[-670700, -1012210], [-670700, -1012250], [-670740, -1012250], [-670700, -1012210]],
    [[-670710, -1012230], [-670710, -1012240], [-670715, -1012240], [-670710, -1012230]],
];
$writer->write($parcel);
rewind($stream);
$feature = json_decode(fgets($stream), true, flags: JSON_THROW_ON_ERROR);
fclose($stream);
check($feature['id'] === (int) $parcel['id'], 'Stabilní ID v MVT.');
check($feature['properties'] === ['ku_code' => 659541, 'land_type' => 14, 'area' => 1537], 'Atributy MVT.');
$rings = $feature['geometry']['coordinates'];
check(count($rings) === 2, 'Ztráta díry v polygonu.');
foreach ($rings as $i => $ring) {
    check($ring[0] === end($ring), 'Uzavření hranice.');
    [[$x0, $y0], [$x1, $y1], [$x2, $y2]] = $ring;
    $cross = ($x1 - $x0) * ($y2 - $y0) - ($y1 - $y0) * ($x2 - $x0);
    check(($cross > 0) === ($i === 0), 'Orientace hranice.');
}
echo "Repository + GeoJSON OK\n";
