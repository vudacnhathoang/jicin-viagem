<?php

declare(strict_types=1);

use App\Services\GeometryParser;
use App\Services\ParcelParser;

require __DIR__ . '/../vendor/autoload.php';

$geometryParser = new GeometryParser();
$parcelParser = new ParcelParser($geometryParser);

$filePath = __DIR__ . '/../data/20261130_OB_572659_UKSH.xml';
$reader = new XMLReader();

if (!$reader->open($filePath)) {
    exit(1);
}

while ($reader->read()) {
    if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'Parcela') {
        $parcel = simplexml_load_string($reader->readOuterXML());
        if ($parcel === false) {
            throw new RuntimeException('Nepodařilo se načíst XML parcely.');
        }

        $parcelData = $parcelParser->parse($parcel);
        var_dump($parcelData);
        break;
    }
}

$reader->close();
