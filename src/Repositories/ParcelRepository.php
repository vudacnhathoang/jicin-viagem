<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;
use PDOStatement;

class ParcelRepository
{
    private readonly PDOStatement $upsertStatement;

    public function __construct(PDO $pdo)
    {
        $this->upsertStatement = $pdo->prepare(
            'INSERT INTO parcels (
                 id, ku_code, base_number, sub_number, area,
                 land_type, numbering_type, land_use, protections
             ) VALUES (
                 :id, :ku_code, :base_number, :sub_number, :area,
                 :land_type, :numbering_type, :land_use, :protections
             )
             ON CONFLICT(id) DO UPDATE SET
                 ku_code = excluded.ku_code,
                 base_number = excluded.base_number,
                 sub_number = excluded.sub_number,
                 area = excluded.area,
                 land_type = excluded.land_type,
                 numbering_type = excluded.numbering_type,
                 land_use = excluded.land_use,
                 protections = excluded.protections
             WHERE parcels.ku_code <> excluded.ku_code
                OR parcels.base_number <> excluded.base_number
                OR parcels.sub_number IS NOT excluded.sub_number
                OR parcels.area <> excluded.area
                OR parcels.land_type <> excluded.land_type
                OR parcels.numbering_type <> excluded.numbering_type
                OR parcels.land_use IS NOT excluded.land_use
                OR parcels.protections <> excluded.protections'
        );
    }

    public function upsert(array $parcel): void
    {
        $this->upsertStatement->execute([
            'id' => $parcel['id'],
            'ku_code' => $parcel['ku_code'],
            'base_number' => $parcel['base_number'],
            'sub_number' => $parcel['sub_number'],
            'area' => $parcel['area'],
            'land_type' => $parcel['land_type'],
            'numbering_type' => $parcel['numbering_type'],
            'land_use' => $parcel['land_use'],
            'protections' => json_encode($parcel['protections'], JSON_THROW_ON_ERROR),
        ]);
    }
}
