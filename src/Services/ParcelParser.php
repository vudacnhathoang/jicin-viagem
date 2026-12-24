<?php

declare(strict_types=1);

namespace App\Services;

use SimpleXMLElement;
use UnexpectedValueException;

class ParcelParser
{
    public function __construct(private readonly GeometryParser $geometryParser)
    {
    }

    public function parse(SimpleXMLElement $parcel): array
    {
        $fields = $parcel->children('pai', true);
        $id = (string) $fields->Id;
        $kuCode = (string) $fields->KatastralniUzemi->children('kui', true)?->Kod;
        if (!ctype_digit($id) || !ctype_digit($kuCode)) {
            throw new UnexpectedValueException('Chybí platné ID parcely nebo kód KÚ.');
        }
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

        return [
            'id' => $id,
            'base_number' => $this->number($fields, 'KmenoveCislo'),
            'area' => $this->number($fields, 'VymeraParcely'),
            'sub_number' => isset($fields->PododdeleniCisla)
                ? $this->number($fields, 'PododdeleniCisla')
                : null,
            'land_type' => $this->number($fields, 'DruhPozemkuKod'),
            'numbering_type' => $this->number($fields, 'DruhCislovaniKod'),
            'ku_code' => (int) $kuCode,
            'land_use' => isset($fields->ZpusobyVyuzitiPozemku)
                ? $this->number($fields, 'ZpusobyVyuzitiPozemku')
                : null,
            'protections' => $protections,
            'definitionPoint' => $this->geometryParser->parseDefPoint($fields->Geometrie),
            'polygon' => $this->geometryParser->parsePolygon($fields->Geometrie),
        ];
    }

    private function number(SimpleXMLElement $fields, string $name): int
    {
        $value = (string) $fields->{$name};
        if (!ctype_digit($value)) {
            throw new UnexpectedValueException("Parcela $fields->Id má neplatnou hodnotu $name.");
        }

        return (int) $value;
    }
}
