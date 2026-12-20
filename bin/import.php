<?php

declare(strict_types=1);


$filePath = __DIR__  . '/../data/20261130_OB_572659_UKSH.xml';
$reader = new XMLReader();
$parcelCnt = 0;

if (!$reader->open($filePath)){
    exit(1);
}

while ($reader->read()){
    if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'Parcela'){
        $parcelCnt++;
        $parcelXML = $reader->readOuterXML();
        $parcel = simplexml_load_string($parcelXML);
        $parcelData = parseParcel($parcel);
        var_dump($parcelData);
        break;
    }
}


$reader->close();



function parseParcel(SimpleXMLElement $parcel): array
{
    $fields = $parcel->children('pai', true);
    $kod = $fields->KatastralniUzemi->children('kui', true)->Kod;
    $protections = [];
    if (isset($fields->ZpusobyOchranyPozemku)) {
        $items = $fields->ZpusobyOchranyPozemku->children('com', true);

        foreach ($items->ZpusobOchrany as $item) {
            $protections[] = [
                'code' => (int) $item->Kod,
                'type' => (int) $item->TypOchranyKod,
            ];
        }
    }
   return['id' => (string)$fields->Id,
       'base_number' => (int)$fields->KmenoveCislo,
       'area' =>  (int)$fields->VymeraParcely,
       'sub_number' => isset($fields->PododdeleniCisla)
                        ? (int) $fields->PododdeleniCisla : null,
       'land_type' => (int) $fields->DruhPozemkuKod,
       'numbering_type' => (int) $fields->DruhCislovaniKod,
       'ku_code' => (int) $kod,
       'land_use' => isset($fields->ZpusobyVyuzitiPozemku)
           ? (int) $fields->ZpusobyVyuzitiPozemku
           : null,
       'protections' => $protections,
       'definitionPoint' => parseDefPoint($fields->Geometrie),
       'polygon' => parsePoints($fields->Geometrie)
       ];
}

function parseDefPoint(SimpleXMLElement $geometry): ?array
{
    if (!isset($geometry->DefinicniBod)) {
        return null;
    }

    $position =$geometry->DefinicniBod->children('gml', true) ->Point->pos;
    $cordinates = preg_split('/\s+/', trim((string) $position));

    return [
        'x' => (float) $cordinates[0],
        'y' => (float) $cordinates[1],
    ];
}

function parsePoints(SimpleXMLElement $geometry): ?array{
    if (!isset($geometry->OriginalniHranice)) {
        return null;
    }
    $points_raw =  $geometry->OriginalniHranice->children('gml', true) ->Polygon->exterior->LinearRing->posList;
    $points = preg_split('/\s+/', trim((string) $points_raw));
    $points = array_map('floatval', $points);
    return array_chunk($points, 2);
}