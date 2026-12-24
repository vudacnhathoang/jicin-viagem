<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CadastralTerritoryRepository;
use App\Repositories\MunicipalityRepository;
use App\Repositories\ParcelRepository;
use PDO;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

final class DistrictImporter
{
    public const int DISTRICT = 3604;

    private readonly MunicipalityRepository $municipalities;
    private readonly CadastralTerritoryRepository $territories;
    private readonly ParcelRepository $parcels;

    public function __construct(
        private readonly PDO $db,
        private readonly RuianSource $source,
        private readonly RuianReader $reader,
        private readonly ParcelParser $parser,
        private readonly CoordinateTransformer $transformer,
        private readonly GeoJsonWriter $geoJson,
    ) {
        $this->municipalities = new MunicipalityRepository($db);
        $this->territories = new CadastralTerritoryRepository($db);
        $this->parcels = new ParcelRepository($db);
    }

    public function import(string $date, ?callable $progress = null): array
    {
        $district = $this->reader->district($this->source->state($date), self::DISTRICT);
        $lists = $this->source->codeLists($date);
        $total = 0;
        $index = 0;
        foreach ($district as $code => $municipality) {
            $file = $this->source->municipality($date, $code);
            $count = $this->importMunicipality($file, $code, $municipality);
            $total += $count;
            if ($progress !== null) {
                $progress(++$index, count($district), $municipality['name'], $code, $count);
            }
        }

        if ($total !== (int) $this->db->query('SELECT COUNT(*) FROM parcels')->fetchColumn()) {
            throw new RuntimeException('Počet parcel v databázi a GeoJSON se liší. Zkontrolujte duplicity ID.');
        }

        $territories = $this->db->query(
            'SELECT k.code, k.name, k.municipality_code, m.name AS municipality_name,
                    COUNT(*) AS parcel_count, SUM(p.area) AS area,
                    AVG(p.longitude) AS longitude, AVG(p.latitude) AS latitude
             FROM cadastral_territories k
             JOIN municipalities m ON m.code = k.municipality_code
             JOIN parcels p ON p.ku_code = k.code
             GROUP BY k.code ORDER BY k.name'
        )->fetchAll(PDO::FETCH_ASSOC);
        $landTypeCounts = $this->db->query(
            'SELECT land_type, COUNT(*) FROM parcels GROUP BY land_type'
        )->fetchAll(PDO::FETCH_KEY_PAIR);
        $info = [
            'district_code' => self::DISTRICT,
            'source_date' => substr($date, 0, 4) . '-' . substr($date, 4, 2) . '-' . substr($date, 6, 2),
            'municipality_count' => count($district),
            'ku_count' => count($territories),
            'parcel_count' => $total,
            'area' => array_sum(array_column($territories, 'area')),
            'land_types' => array_intersect_key($lists['land_types'], $landTypeCounts),
            'land_type_counts' => $landTypeCounts,
        ];
        $save = $this->db->prepare('INSERT INTO metadata (name, value) VALUES (?, ?)');
        foreach (['info' => $info, 'ku' => $territories, 'codes' => $lists] as $name => $value) {
            $save->execute([$name, json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
        }
        $this->db->exec('ANALYZE');

        return $info;
    }

    private function importMunicipality(string $file, int $code, array $municipality): int
    {
        $count = 0;
        $missing = $municipality['territories'];
        $this->db->beginTransaction();
        try {
            $this->municipalities->upsert($code, $municipality['name']);
            foreach ($municipality['territories'] as $kuCode => $name) {
                $this->territories->upsert($kuCode, $name, $code);
            }
            foreach ($this->reader->read($file) as $element) {
                $parcel = $this->parser->parse($element);
                $kuCode = $parcel['ku_code'];
                if (!isset($municipality['territories'][$kuCode])) {
                    throw new UnexpectedValueException("KÚ $kuCode nepatří k obci $code.");
                }
                unset($missing[$kuCode]);
                $point = $parcel['definitionPoint'];
                if (!$point || !$parcel['polygon']) {
                    throw new UnexpectedValueException("Parcele {$parcel['id']} chybí geometrie.");
                }
                [$parcel['longitude'], $parcel['latitude']] = $this->transformer->toWgs84($point['x'], $point['y']);
                $this->parcels->upsert($parcel);
                $this->geoJson->write($parcel);
                $count++;
            }
            if ($missing) {
                throw new UnexpectedValueException('Chybí parcely pro KÚ ' . implode(', ', array_keys($missing)));
            }
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw new RuntimeException(basename($file) . ' – ' . $e->getMessage(), previous: $e);
        }

        return $count;
    }
}
