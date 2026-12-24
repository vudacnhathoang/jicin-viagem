<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class TileRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function find(int $z, int $x, int $y): ?string
    {
        // XYZ starts at the north edge. MBTiles stores rows from the south (TMS).
        $row = (1 << $z) - 1 - $y;
        $statement = $this->db->prepare(
            'SELECT tile_data FROM tiles WHERE zoom_level = ? AND tile_column = ? AND tile_row = ?'
        );
        $statement->execute([$z, $x, $row]);
        $bytes = $statement->fetchColumn();

        return $bytes === false ? null : $bytes;
    }
}
