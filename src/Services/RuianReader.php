<?php

declare(strict_types=1);

namespace App\Services;

use Generator;
use RuntimeException;
use XMLReader;

class RuianReader
{
    public function read(string $filePath): Generator
    {
        $reader = new XMLReader();
        $reader->open($filePath);
        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT
                || $reader->localName !== 'Parcela') {
                continue;
            }
            $parcel = simplexml_load_string($reader->readOuterXML());
            if ($parcel === false) {
                throw new RuntimeException('Nepodařilo se načíst XML parcely.');
            }
            yield $parcel;
        }

        $reader->close();
    }
}