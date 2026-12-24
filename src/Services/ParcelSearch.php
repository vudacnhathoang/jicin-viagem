<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

final readonly class ParcelSearch
{
    /** @param ?list<int> $territories Null means no location filter, an empty list means no match. */
    private function __construct(
        public ?string $id,
        public ?int $base,
        public ?int $sub,
        public bool $building,
        public ?array $territories,
        public ?int $preferredTerritory,
        public ?int $landType,
        public ?int $minArea,
        public int $limit,
    ) {
    }

    public static function fromQuery(array $query, array $territories): self
    {
        $text = $query['q'] ?? '';
        if (!is_string($text) || !mb_check_encoding($text, 'UTF-8') || mb_strlen($text) > 100) {
            throw new InvalidArgumentException('Parametr q musí být text o délce nejvýše 100 znaků.');
        }
        $text = self::normalize($text);
        $ku = self::integer($query, 'ku', 1, 999999);
        $landType = self::integer($query, 'land_type', 1, 99);
        $minArea = self::integer($query, 'min_area', 0, 1000000000);
        $limit = self::integer($query, 'limit', 1, 100) ?? 20;
        if ($text === '' && $ku === null && $landType === null && $minArea === null) {
            throw new InvalidArgumentException('Zadejte číslo parcely, název lokality nebo filtr.');
        }

        $id = $base = $sub = $preferred = null;
        $building = false;
        if (preg_match('/^\d{7,18}$/D', $text)) {
            $id = $text;
            $text = '';
        } elseif (preg_match('~(?:^|\s)(?:(st)\.?\s*)?(\d{1,5})(?:\s*/\s*(\d{1,5}))?(?=\s|$)~u', $text, $match)) {
            $building = $match[1] !== '';
            $base = (int) $match[2];
            $sub = isset($match[3]) ? (int) $match[3] : null;
            $text = trim(str_replace($match[0], ' ', $text));
        }

        $codes = $ku === null ? null : [$ku];
        if ($text !== '') {
            // Search the small KÚ directory in PHP. SQLite's default NOCASE handles ASCII only.
            $codes = [];
            foreach ($territories as $territory) {
                if ($ku !== null && $ku !== $territory['code']) {
                    continue;
                }
                $name = self::normalize($territory['name']);
                if ($text === $name || $text === (string) $territory['code']) {
                    $preferred = $territory['code'];
                }
                if (str_contains($name, $text) || str_contains(self::normalize($territory['municipality_name']), $text)
                    || $text === (string) $territory['code'] || $text === (string) $territory['municipality_code']) {
                    $codes[] = $territory['code'];
                }
            }
        }

        return new self($id, $base, $sub, $building, $codes, $preferred, $landType, $minArea, $limit);
    }

    private static function normalize(string $text): string
    {
        return strtr(mb_strtolower(trim($text), 'UTF-8'), [
            'á' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'ě' => 'e', 'í' => 'i', 'ň' => 'n',
            'ó' => 'o', 'ř' => 'r', 'š' => 's', 'ť' => 't', 'ú' => 'u', 'ů' => 'u', 'ý' => 'y', 'ž' => 'z',
        ]);
    }

    private static function integer(array $query, string $key, int $min, int $max): ?int
    {
        if (!isset($query[$key])) {
            return null;
        }
        $value = $query[$key];
        if (!is_string($value) || !ctype_digit($value) || (int) $value < $min || (int) $value > $max) {
            throw new InvalidArgumentException("Parametr $key musí být celé číslo v rozsahu $min až $max.");
        }

        return (int) $value;
    }
}
