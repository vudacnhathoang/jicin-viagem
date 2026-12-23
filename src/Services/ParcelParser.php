<?php

declare(strict_types=1);

namespace App\Services;

use SimpleXMLElement;

class ParcelParser
{
    public function __construct(private readonly GeometryParser $geometryParser)
    {
    }

    public function parse(SimpleXMLElement $parcel): array
    {
        $fields = $parcel->children('pai', true);
        $kuCode = $fields->KatastralniUzemi->children('kui', true)->Kod;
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
            'id' => (string) $fields->Id,
            'base_number' => (int) $fields->KmenoveCislo,
            'area' => (int) $fields->VymeraParcely,
            'sub_number' => isset($fields->PododdeleniCisla)
                ? (int) $fields->PododdeleniCisla
                : null,
            'land_type' => (int) $fields->DruhPozemkuKod,
            'numbering_type' => (int) $fields->DruhCislovaniKod,
            'ku_code' => (int) $kuCode,
            'land_use' => isset($fields->ZpusobyVyuzitiPozemku)
                ? (int) $fields->ZpusobyVyuzitiPozemku
                : null,
            'protections' => $protections,
            'definitionPoint' => $this->geometryParser->parseDefPoint($fields->Geometrie),
            'polygon' => $this->geometryParser->parsePolygon($fields->Geometrie),
        ];
    }
}
