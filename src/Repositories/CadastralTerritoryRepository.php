<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

class CadastralTerritoryRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function upsert(int $code, string $name, int $municipalityCode): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO cadastral_territories (code, name, municipality_code)
             VALUES (:code, :name, :municipality_code)
             ON CONFLICT(code) DO UPDATE SET
                 name = excluded.name,
                 municipality_code = excluded.municipality_code
             WHERE cadastral_territories.name <> excluded.name
                OR cadastral_territories.municipality_code <> excluded.municipality_code'
        );

        $statement->execute([
            'code' => $code,
            'name' => $name,
            'municipality_code' => $municipalityCode,
        ]);
    }
}
