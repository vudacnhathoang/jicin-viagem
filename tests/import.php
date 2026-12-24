<?php

declare(strict_types=1);

use App\Services\CoordinateTransformer;
use App\Services\DistrictImporter;
use App\Services\GeoJsonWriter;
use App\Services\GeometryParser;
use App\Services\ParcelParser;
use App\Services\RuianReader;
use App\Services\RuianSource;

require __DIR__ . '/bootstrap.php';

$directory = sys_get_temp_dir() . '/jicin-' . bin2hex(random_bytes(6));
$source = new RuianSource($directory, offline: true);
$archive = static function (string $file, string $entry, string $body) use ($directory): void {
    $zip = new ZipArchive();
    check($zip->open("$directory/$file", ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 'Vytvoření testovacího ZIPu.');
    $zip->addFromString($entry, $body);
    $zip->close();
};
$xml = static fn(string $type, string $data): string => <<<XML
<vf:VymennyFormat xmlns:vf="urn:vf" xmlns:obi="urn:obi" xmlns:kui="urn:kui" xmlns:oki="urn:oki"
                  xmlns:pai="urn:pai" xmlns:gml="http://www.opengis.net/gml/3.2">
  <vf:Hlavicka><vf:TypDavky>Plna</vf:TypDavky><vf:TypSouboru>$type</vf:TypSouboru></vf:Hlavicka>
  <vf:Data>$data</vf:Data>
</vf:VymennyFormat>
XML;
$state = $xml('ST_UKSG', <<<'XML'
<vf:Obce>
  <vf:Obec><obi:Kod>572659</obi:Kod><obi:Nazev>Jičín</obi:Nazev><obi:Okres><oki:Kod>3604</oki:Kod></obi:Okres></vf:Obec>
</vf:Obce>
<vf:KatastralniUzemi>
  <vf:KatastralniUzemi>
    <kui:Kod>659541</kui:Kod><kui:Nazev>Jičín</kui:Nazev><kui:Obec><obi:Kod>572659</obi:Kod></kui:Obec>
  </vf:KatastralniUzemi>
</vf:KatastralniUzemi>
XML);
$parcel = <<<'XML'
<vf:Parcela>
  <pai:Id>97638797010</pai:Id><pai:KmenoveCislo>2371</pai:KmenoveCislo><pai:VymeraParcely>206</pai:VymeraParcely>
  <pai:DruhCislovaniKod>2</pai:DruhCislovaniKod><pai:DruhPozemkuKod>14</pai:DruhPozemkuKod>
  <pai:KatastralniUzemi><kui:Kod>659541</kui:Kod></pai:KatastralniUzemi>
  <pai:Geometrie>
    <pai:DefinicniBod><gml:Point><gml:pos>-670735.49 -1012253.02</gml:pos></gml:Point></pai:DefinicniBod>
    <pai:OriginalniHranice><gml:Polygon><gml:exterior><gml:LinearRing>
      <gml:posList>-670750 -1012270 -670710 -1012270 -670750 -1012220 -670750 -1012270</gml:posList>
    </gml:LinearRing></gml:exterior></gml:Polygon></pai:OriginalniHranice>
  </pai:Geometrie>
</vf:Parcela>
XML;

try {
    $archive('20261130_ST_UKSG.xml.zip', '20261130_ST_UKSG.xml', $state);
    foreach (['SC_D_POZEMKU', 'SC_ZP_VYUZITI_POZ', 'SC_ZP_OCHRANY_NEM', 'SC_T_OCHRANY_NEM'] as $name) {
        $csv = iconv('UTF-8', 'Windows-1250', "KOD;NAZEV\n14;ostatní plocha\n");
        $archive("20261130_$name.zip", "$name.csv", $csv);
    }
    $db = new PDO('sqlite::memory:');
    $db->exec('PRAGMA foreign_keys=ON');
    $db->exec(file_get_contents(__DIR__ . '/../db/schema.sql'));
    $projection = new CoordinateTransformer();
    $file = '20261130_OB_572659_UKSH.xml';
    $stream = fopen('php://temp', 'w+b');
    $importer = new DistrictImporter($db, $source, new RuianReader(), new ParcelParser(new GeometryParser()),
        $projection, new GeoJsonWriter($stream, $projection));

    // A malformed second parcel must roll back the entire municipality.
    $bad = str_replace(['97638797010', '>206<'], ['97638797011', '>abc<'], $parcel);
    $archive("$file.zip", $file, $xml('OB_UKSH', "<vf:Parcely>$parcel$bad</vf:Parcely>"));
    expectFailure(fn() => $importer->import('20261130'), RuntimeException::class);
    check(!$db->inTransaction() && $db->query('SELECT COUNT(*) FROM parcels')->fetchColumn() === 0, 'Rollback obce.');
    ftruncate($stream, 0);
    rewind($stream);

    $archive("$file.zip", $file, $xml('OB_UKSH', "<vf:Parcely>$parcel</vf:Parcely>"));
    $info = $importer->import('20261130');
    $row = $db->query('SELECT * FROM parcels')->fetch(PDO::FETCH_ASSOC);
    check($info['parcel_count'] === 1 && $info['land_types'][14] === 'ostatní plocha', 'Počet a číselník.');
    check($row['sub_number'] === null && $row['land_use'] === null && $row['protections'] === '[]', 'Volitelná pole.');
    check(abs($row['longitude'] - 15.3675035133) < 1e-8, 'Převod definičního bodu.');
    rewind($stream);
    $feature = json_decode(fgets($stream), true, flags: JSON_THROW_ON_ERROR);
    check($feature['id'] === (int) $row['id'] && fgets($stream) === false, 'Jeden řádek GeoJSON na parcelu.');
    fclose($stream);
    echo "Import OK\n";
} finally {
    foreach (glob("$directory/*") as $file) {
        unlink($file);
    }
    rmdir($directory);
}
