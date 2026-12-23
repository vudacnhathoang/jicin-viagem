<?php

declare(strict_types=1);

use App\Services\RuianReader;
use App\Services\RuianSource;

require __DIR__ . '/bootstrap.php';

$directory = sys_get_temp_dir() . '/jicin-' . bin2hex(random_bytes(6));
$source = new RuianSource($directory, offline: true);
$reader = new RuianReader();
$name = '20261130_ST_UKSG.xml';
$path = "$directory/$name.zip";
$xml = <<<'XML'
<vf:VymennyFormat xmlns:vf="urn:vf" xmlns:obi="urn:obi" xmlns:kui="urn:kui" xmlns:oki="urn:oki">
  <vf:Hlavicka><vf:TypDavky>Plna</vf:TypDavky><vf:TypSouboru>ST_UKSG</vf:TypSouboru></vf:Hlavicka>
  <vf:Data>
    <vf:Obce>
      <vf:Obec><obi:Kod>1</obi:Kod><obi:Nazev>Jičín</obi:Nazev><obi:Okres><oki:Kod>3604</oki:Kod></obi:Okres></vf:Obec>
      <vf:Obec><obi:Kod>2</obi:Kod><obi:Nazev>Jinde</obi:Nazev><obi:Okres><oki:Kod>3605</oki:Kod></obi:Okres></vf:Obec>
    </vf:Obce>
    <vf:KatastralniUzemi>
      <vf:KatastralniUzemi><kui:Kod>3</kui:Kod><kui:Nazev>Robousy</kui:Nazev><kui:Obec><obi:Kod>1</obi:Kod></kui:Obec></vf:KatastralniUzemi>
      <vf:KatastralniUzemi><kui:Kod>4</kui:Kod><kui:Nazev>Jinde</kui:Nazev><kui:Obec><obi:Kod>2</obi:Kod></kui:Obec></vf:KatastralniUzemi>
    </vf:KatastralniUzemi>
  </vf:Data>
</vf:VymennyFormat>
XML;

try {
    expectFailure(fn() => $source->state('20261130'), RuntimeException::class);
    $archive = new ZipArchive();
    check($archive->open($path, ZipArchive::CREATE) === true, 'Nelze vytvořit ZIP.');
    $archive->addFromString($name, $xml);
    $archive->close();
    $district = $reader->district($source->state('20261130'), 3604);
    check($district === [1 => ['name' => 'Jičín', 'territories' => [3 => 'Robousy']]], 'Výběr okresu.');
    expectFailure(fn() => $reader->district($path, 9999), RuntimeException::class);
    foreach ([str_replace('Plna', 'Prirustek', $xml), substr($xml, 0, -25)] as $invalid) {
        file_put_contents("$directory/$name", $invalid);
        expectFailure(fn() => $reader->district("$directory/$name", 3604), RuntimeException::class);
    }
    echo "VFR OK\n";
} finally {
    foreach (glob("$directory/*") as $file) {
        unlink($file);
    }
    rmdir($directory);
}
