<?php

declare(strict_types=1);

namespace App\Services;

use SimpleXMLElement;

class GeometryParser
{
    public function parseDefPoint(SimpleXMLElement $geometry): ?array
    {
        if (!isset($geometry->DefinicniBod)) {
            return null;
        }

        $position = $geometry->DefinicniBod->children('gml', true)->Point->pos;
        $coordinates = preg_split('/\s+/', trim((string) $position));

        return [
            'x' => (float) $coordinates[0],
            'y' => (float) $coordinates[1],
        ];
    }

    public function parsePoints(SimpleXMLElement $geometry): ?array
    {
        if (!isset($geometry->OriginalniHranice)) {
            return null;
        }

        $posList = $geometry->OriginalniHranice->children('gml', true)
            ->Polygon->exterior->LinearRing->posList;
        $coordinates = preg_split('/\s+/', trim((string) $posList));

        return array_chunk(array_map('floatval', $coordinates), 2);
    }
}
