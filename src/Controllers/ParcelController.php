<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
use App\Repositories\ParcelReadRepository;
use App\Services\ParcelSearch;

final class ParcelController
{
    public function __construct(private readonly ParcelReadRepository $parcels)
    {
    }

    public function metadata(): Response
    {
        return Response::json($this->parcels->metadata('info') + [
            'tiles' => $this->parcels->metadata('tiles') + [
                'url' => '/api/tiles/{z}/{x}/{y}.pbf',
                'layer' => 'parcels',
                'scheme' => 'xyz',
            ],
        ]);
    }

    public function territories(): Response
    {
        return Response::json($this->parcels->metadata('ku'));
    }

    public function detail(string $id): Response
    {
        $parcel = $this->parcels->find($id);
        if (!$parcel) {
            return Response::error(404, 'Parcela nenalezena.');
        }

        $codes = $this->parcels->metadata('codes');
        $parcel = $this->describe($parcel, $codes);
        $protections = json_decode($parcel['protections'], true, flags: JSON_THROW_ON_ERROR);
        $parcel['protections'] = array_map(static fn(array $item) => $item + [
            'name' => $codes['protections'][$item['code']] ?? null,
            'type_name' => $codes['protection_types'][$item['type']] ?? null,
        ], $protections);
        $parcel['land_use_name'] = $codes['land_uses'][$parcel['land_use']] ?? null;
        $parcel['kn_url'] = "https://nahlizenidokn.cuzk.gov.cz/ZobrazObjekt.aspx?typ=parcela&id=$id";
        $parcel['ruian_url'] = "https://vdp.cuzk.gov.cz/vdp/ruian/parcely/$id";

        return Response::json($parcel);
    }

    public function search(array $query): Response
    {
        $filter = ParcelSearch::fromQuery($query, $this->parcels->metadata('ku'));
        $codes = $this->parcels->metadata('codes');
        $results = [];
        foreach ($this->parcels->search($filter) as $parcel) {
            unset($parcel['protections'], $parcel['land_use']);
            $results[] = $this->describe($parcel, $codes);
        }

        return Response::json($results);
    }

    private function describe(array $row, array $codes): array
    {
        $building = $row['numbering_type'] === 1;
        $row['number'] = ($building ? 'st. ' : '') . $row['base_number']
            . ($row['sub_number'] === null ? '' : '/' . $row['sub_number']);
        $row['numbering_type_name'] = $building ? 'stavební' : 'pozemková';
        $row['land_type_name'] = $codes['land_types'][$row['land_type']] ?? null;

        return $row;
    }
}
