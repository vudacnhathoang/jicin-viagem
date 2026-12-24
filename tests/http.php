<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8000', '/');

function request(string $path, int $status = 200, array $headers = [], bool $head = false): array
{
    global $base;
    $curl = curl_init($base . $path);
    curl_setopt_array($curl, [
        CURLOPT_HEADER => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_NOBODY => $head, CURLOPT_TIMEOUT => 15,
    ]);
    $raw = curl_exec($curl);
    check($raw !== false, curl_error($curl));
    $actual = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    check($actual === $status, "$path – HTTP $actual, očekáváno $status.");
    $length = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    $response = [];
    foreach (explode("\r\n", substr($raw, 0, $length)) as $line) {
        if (str_contains($line, ':')) {
            [$key, $value] = explode(':', $line, 2);
            $response[strtolower($key)] = trim($value);
        }
    }

    return [$response, substr($raw, $length)];
}

function getJson(string $path): array
{
    [$headers, $body] = request($path);
    check(str_starts_with($headers['content-type'], 'application/json'), "$path – očekáván JSON.");
    return json_decode($body, true, flags: JSON_THROW_ON_ERROR);
}

$info = getJson('/api/meta');
$territories = getJson('/api/ku');
check($info['district_code'] === 3604 && count($territories) === $info['ku_count'], 'Nesouhlasí okres nebo počet KÚ.');
check(array_sum(array_column($territories, 'parcel_count')) === $info['parcel_count'], 'Chybný počet parcel.');
check(array_sum(array_column($territories, 'area')) === $info['area'], 'Chybný součet výměr.');
check(array_sum($info['land_type_counts']) === $info['parcel_count'], 'Chybná statistika druhů pozemku.');
check(in_array(659541, array_column($territories, 'code'), true), 'Chybí KÚ Jičín.');

if ($info['source_date'] === '2026-11-30') {
    check([$info['municipality_count'], $info['ku_count'], $info['parcel_count']] === [111, 240, 271714], 'Neúplný okres.');
    $hits = getJson('/api/search?q=1854%2F42%20Jicin');
    check($hits[0]['id'] === '97638798010' && $hits[0]['area'] === 1537, 'Parcela 1854/42 Jičín.');
} else {
    $hits = getJson('/api/search?ku=659541&limit=1');
}
$parcel = getJson('/api/parcels/' . $hits[0]['id']);
check($hits[0]['number'] === $parcel['number'] && $parcel['ku_code'] === 659541, 'Nesoulad detailu s hledáním.');
$farmland = getJson('/api/search?land_type=2&min_area=10000&limit=5');
check(count($farmland) === 5, 'Filtr orné půdy.');
foreach ($farmland as $row) {
    check($row['land_type'] === 2 && $row['area'] >= 10000, 'Výsledek nevyhovuje filtru.');
}

$z = $info['tiles']['maxzoom'];
$x = (int) floor(($parcel['longitude'] + 180) / 360 * (1 << $z));
$y = (int) floor((1 - asinh(tan(deg2rad($parcel['latitude']))) / M_PI) / 2 * (1 << $z));
$path = "/api/tiles/$z/$x/$y.pbf";
[$headers, $bytes] = request($path, headers: ['Accept-Encoding: gzip']);
check($headers['content-encoding'] === 'gzip' && isset($headers['cache-control'], $headers['etag']), 'Hlavičky dlaždice.');
[, $plain] = request($path, headers: ['Accept-Encoding: identity']);
check($plain !== '' && gzdecode($bytes) === $plain, 'Obsah dlaždice.');
[, $body] = request($path, 304, ['Accept-Encoding: gzip', 'If-None-Match: ' . $headers['etag']]);
check($body === '', 'Odpověď 304 musí být prázdná.');
[$head, $body] = request($path, headers: ['Accept-Encoding: gzip'], head: true);
check($body === '' && (int) $head['content-length'] === strlen($bytes), 'HEAD.');
request('/api/tiles/8/0/0.pbf', 204);
request('/api/tiles/8/256/0.pbf', 400);
request('/api/search?limit=999', 400);
request('/api/parcels/1', 404);
request('/data/parcels.db', 404);
printf("HTTP OK – %s, %d parcel, %d dlaždic, testová dlaždice %s\n",
    $info['source_date'], $info['parcel_count'], $info['tiles']['tile_count'], $path);
