<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;
use ZipArchive;

/** Downloads only from fixed ČÚZK endpoints. Reuse complete archives on subsequent runs. */
final class RuianSource
{
    private const string ATOM = 'https://atom.cuzk.gov.cz/RUIAN-S-K-U/datasetFeeds/CZ-00025712-CUZK_RUIAN-S-K-U_572659.xml';
    private const string VFR = 'https://vdp.cuzk.gov.cz/vymenny_format/soucasna/';

    public function __construct(private readonly string $cache, private readonly bool $offline = false)
    {
        if (!is_dir($cache) && !mkdir($cache, 0755, true)) {
            throw new RuntimeException("Nelze založit $cache.");
        }
    }

    public function latestDate(): string
    {
        if ($this->offline) {
            throw new RuntimeException('Pro offline import zadejte --date=YYYYMMDD.');
        }

        $feed = $this->download(self::ATOM);
        if (!preg_match('~/(\d{8})_OB_572659_UKSH\.xml\.zip~', $feed, $match)) {
            throw new RuntimeException('V Atom feedu ČÚZK chybí datum stavového souboru. Zadejte --date=YYYYMMDD.');
        }

        return $match[1];
    }

    public function state(string $date): string
    {
        return $this->archive(self::VFR, $date . '_ST_UKSG.xml');
    }

    public function municipality(string $date, int $code): string
    {
        return $this->archive(self::VFR, "{$date}_OB_{$code}_UKSH.xml");
    }

    public function codeLists(string $date): array
    {
        $lists = [];
        foreach ([
            'land_types' => 'SC_D_POZEMKU',
            'land_uses' => 'SC_ZP_VYUZITI_POZ',
            'protections' => 'SC_ZP_OCHRANY_NEM',
            'protection_types' => 'SC_T_OCHRANY_NEM',
        ] as $key => $name) {
            $file = "$name.csv";
            $path = $this->archive('https://services.cuzk.gov.cz/sestavy/cis/', $file, $date . '_');
            $stream = fopen("zip://$path#$file", 'rb');
            if (!$stream) {
                throw new RuntimeException("Nelze číst $file.");
            }
            try {
                while (($row = fgetcsv($stream, separator: ';', escape: '')) !== false) {
                    if (isset($row[1]) && ctype_digit($row[0])) {
                        $label = iconv('Windows-1250', 'UTF-8', trim($row[1]));
                        if ($label === false) {
                            throw new RuntimeException("Neplatný text v číselníku $name.");
                        }
                        $lists[$key][(int) $row[0]] = $label;
                    }
                }
            } finally {
                fclose($stream);
            }
            if (empty($lists[$key])) {
                throw new RuntimeException("Prázdný číselník $name.");
            }
        }

        return $lists;
    }

    private function archive(string $base, string $entry, string $prefix = ''): string
    {
        $name = str_ends_with($entry, '.csv') ? basename($entry, '.csv') . '.zip' : "$entry.zip";
        $path = "$this->cache/$prefix$name";
        if ($this->isValid($path, $entry)) {
            return $path;
        }
        if ($this->offline) {
            throw new RuntimeException("V cache chybí platný soubor $name.");
        }

        $temporary = "$path.part";
        try {
            $this->download($base . $name, $temporary);
            if (!$this->isValid($temporary, $entry) || !rename($temporary, $path)) {
                throw new RuntimeException("Neplatný ZIP nebo chybějící položka $entry.");
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }

        return $path;
    }

    private function isValid(string $path, string $entry): bool
    {
        $zip = new ZipArchive();
        if (!is_file($path) || $zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            return false;
        }
        $info = $zip->statName($entry);
        $zip->close();

        return $info !== false && $info['size'] > 0;
    }

    private function download(string $url, ?string $path = null): string
    {
        for ($attempt = 1; ; $attempt++) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_TIMEOUT => 600,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_MAXREDIRS => 3,
                CURLOPT_FAILONERROR => true,
                CURLOPT_USERAGENT => 'JicinParcels/1.0',
                CURLOPT_RETURNTRANSFER => true,
            ]);

            $stream = null;
            if ($path !== null) {
                $stream = fopen($path, 'wb');
                if (!$stream) {
                    throw new RuntimeException("Nelze zapisovat $path.");
                }
                curl_setopt($ch, CURLOPT_FILE, $stream);
            }
            try {
                $result = curl_exec($ch);
                $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                if ($result !== false && $status === 200) {
                    return is_string($result) ? $result : '';
                }
                $error = curl_error($ch);
            } finally {
                if ($stream !== null) {
                    fclose($stream);
                }
            }
            if ($attempt === 3 || ($status >= 400 && $status < 500 && !in_array($status, [408, 429], true))) {
                throw new RuntimeException("Stažení $url selhalo (HTTP $status). $error");
            }
            sleep($attempt);
        }
    }
}
