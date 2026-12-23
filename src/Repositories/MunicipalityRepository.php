<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

class MunicipalityRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function upsert(int $code, string $name): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO municipalities (code, name)
             VALUES (:code, :name)
             ON CONFLICT(code) DO UPDATE SET
                 name = excluded.name
             WHERE municipalities.name <> excluded.name'
        );

        $statement->execute([
            'code' => $code,
            'name' => $name,
        ]);
    }
}
