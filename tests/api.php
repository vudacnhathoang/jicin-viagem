<?php

declare(strict_types=1);

use App\Http\Router;
use App\Repositories\CadastralTerritoryRepository;
use App\Repositories\MunicipalityRepository;
use App\Repositories\ParcelRepository;

require __DIR__ . '/bootstrap.php';

$data = sys_get_temp_dir() . '/jicin-' . bin2hex(random_bytes(6));
mkdir($data);
$router = new Router($data);
$get = static fn(string $path, array $query = []) => $router->handle('GET', $path, $query);
$json = static fn(string $path, array $query = []) => json_decode($get($path, $query)->body, true, flags: JSON_THROW_ON_ERROR);
try {
    check($get('/api/meta')->status === 503 && !file_exists("$data/parcels.db"), 'Bez importu neotvírat novou DB.');
    $db = new PDO("sqlite:$data/parcels.db");
    $db->exec(file_get_contents(__DIR__ . '/../db/schema.sql'));
    (new MunicipalityRepository($db))->upsert(572659, 'Jičín');
    (new CadastralTerritoryRepository($db))->upsert(659541, 'Jičín', 572659);
    $parcels = new ParcelRepository($db);
    $p = [
        'id' => '97638798010', 'ku_code' => 659541, 'base_number' => 1854, 'sub_number' => 42,
        'area' => 1537, 'land_type' => 14, 'numbering_type' => 2, 'land_use' => 23,
        'protections' => [['type' => 2, 'code' => 19]], 'longitude' => 15.36736, 'latitude' => 50.44602,
    ];
    $parcels->upsert($p);
    $parcels->upsert(array_replace($p, [
        'id' => '1234567890', 'sub_number' => null, 'numbering_type' => 1,
        'land_type' => 13, 'area' => 15, 'land_use' => null, 'protections' => [],
    ]));
    $save = $db->prepare('INSERT INTO metadata VALUES (?, ?)');
    foreach ([
        'ku' => [['code' => 659541, 'name' => 'Jičín', 'municipality_name' => 'Jičín', 'municipality_code' => 572659]],
        'info' => ['parcel_count' => 2],
        'tiles' => ['maxzoom' => 16],
        'codes' => [
            'land_types' => [14 => 'ostatní plocha'], 'land_uses' => [23 => 'manipulační plocha'],
            'protections' => [19 => 'ochranné pásmo'], 'protection_types' => [2 => 'památková ochrana'],
        ],
    ] as $key => $value) {
        $save->execute([$key, json_encode($value, JSON_THROW_ON_ERROR)]);
    }

    check($json('/api/meta')['parcel_count'] === 2, 'Metadata.');
    check($json('/api/ku')[0]['name'] === 'Jičín', 'Statistiky KÚ.');
    $detail = $json('/api/parcels/97638798010');
    check($detail['number'] === '1854/42' && $detail['protections'][0]['type_name'] === 'památková ochrana', 'Detail.');
    check($detail['land_use_name'] === 'manipulační plocha' && str_contains($detail['kn_url'], $p['id']), 'Číselníky a KN.');
    check($json('/api/parcels/1234567890')['number'] === 'st. 1854', 'Stavební parcela.');
    foreach (['1854/42', '1854 / 42 Jičín', 'JICIN 1854/42', '97638798010'] as $term) {
        $result = $json('/api/search', ['q' => $term]);
        check(count($result) === 1 && $result[0]['id'] === $p['id'], "Hledání $term.");
    }
    foreach (['659541', '572659', 'Jičín', '1854'] as $term) {
        check(count($json('/api/search', ['q' => $term])) === 2, "Hledání $term.");
    }
    check($json('/api/search', ['q' => 'st. 1854 Jičín'])[0]['id'] === '1234567890', 'Filtr stavebních parcel.');
    $results = $json('/api/search', ['ku' => '659541', 'land_type' => '14', 'min_area' => '1537']);
    check(count($results) === 1 && $results[0]['id'] === $p['id'], 'Kombinované filtry.');
    check($json('/api/search', ['min_area' => '1538']) === [], 'Filtr výměry.');
    check($json('/api/search', ['q' => 'Neexistuje']) === [], 'Neznámý název.');
    foreach ([[], ['q' => ['1']], ['limit' => '101', 'q' => '1'], ['min_area' => '-1'], ['ku' => '1.2']] as $query) {
        check($get('/api/search', $query)->status === 400, 'Neplatný vstup.');
    }
    check($get('/api/parcels/555')->status === 404 && $get('/outside')->status === 404, 'Chybějící záznam.');
    check($router->handle('POST', '/api/ku')->status === 405, 'Nepovolená metoda.');

    $tiles = new PDO("sqlite:$data/jicin.mbtiles");
    $tiles->exec('CREATE TABLE tiles (zoom_level INTEGER, tile_column INTEGER, tile_row INTEGER, tile_data BLOB)');
    $payload = gzencode('tile');
    $tiles->prepare('INSERT INTO tiles VALUES (8, 138, 169, ?)')->execute([$payload]);
    $url = '/api/tiles/8/138/86.pbf';
    $tile = $get($url);
    check($tile->status === 200 && $tile->body === $payload && $tile->headers['Content-Encoding'] === 'gzip', 'XYZ → TMS.');
    $raw = $router->handle('GET', $url, [], ['accept-encoding' => 'gzip;q=0, identity']);
    check($raw->body === 'tile' && !isset($raw->headers['Content-Encoding']), 'Nekomprimovaná odpověď.');
    $cached = $router->handle('GET', $url, [], ['if-none-match' => 'W/' . $tile->headers['ETag']]);
    check($cached->status === 304 && $cached->body === '', 'ETag.');
    check($get('/api/tiles/8/138/169.pbf')->status === 204, 'Prázdná dlaždice.');
    check($get('/api/tiles/8/256/0.pbf')->status === 400, 'Neplatná dlaždice.');
    echo "API OK\n";
} finally {
    foreach (glob("$data/*") as $file) {
        unlink($file);
    }
    rmdir($data);
}
