<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\ParcelSearch;
use PDO;
use RuntimeException;

final class ParcelReadRepository
{
    private const string SELECT = 'SELECT p.*, k.name AS ku_name, k.municipality_code, m.name AS municipality_name
        FROM parcels p
        JOIN cadastral_territories k ON k.code = p.ku_code
        JOIN municipalities m ON m.code = k.municipality_code';

    public function __construct(private readonly PDO $db)
    {
    }

    public function metadata(string $name): array
    {
        $statement = $this->db->prepare('SELECT value FROM metadata WHERE name = ?');
        $statement->execute([$name]);
        $json = $statement->fetchColumn();
        if ($json === false) {
            throw new RuntimeException("Chybí metadata $name.");
        }

        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    public function find(string $id): ?array
    {
        $statement = $this->db->prepare(self::SELECT . ' WHERE p.id = ?');
        $statement->execute([$id]);

        return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function search(ParcelSearch $filter): array
    {
        if ($filter->territories === []) {
            return [];
        }

        $where = $parameters = [];
        foreach ([
            'p.id = ?' => $filter->id,
            'p.base_number = ?' => $filter->base,
            'p.sub_number = ?' => $filter->sub,
            'p.numbering_type = ?' => $filter->building ? 1 : null,
            'p.land_type = ?' => $filter->landType,
            'p.area >= ?' => $filter->minArea,
        ] as $condition => $value) {
            if ($value !== null) {
                $where[] = $condition;
                $parameters[] = $value;
            }
        }
        if ($filter->territories !== null) {
            $placeholders = implode(',', array_fill(0, count($filter->territories), '?'));
            $where[] = "p.ku_code IN ($placeholders)";
            array_push($parameters, ...$filter->territories);
        }

        $order = [];
        if ($filter->preferredTerritory !== null) {
            $order[] = '(p.ku_code = ?) DESC';
            $parameters[] = $filter->preferredTerritory;
        }
        if ($filter->base !== null) {
            $order[] = 'p.sub_number, k.name, p.numbering_type';
        } else {
            $order[] = 'p.area DESC';
        }
        $order[] = 'p.id';
        $sql = self::SELECT . ' WHERE ' . implode(' AND ', $where)
            . ' ORDER BY ' . implode(', ', $order) . ' LIMIT ?';
        $statement = $this->db->prepare($sql);
        $parameters[] = $filter->limit;
        foreach ($parameters as $index => $parameter) {
            $statement->bindValue($index + 1, $parameter, is_int($parameter) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
