<?php

declare(strict_types=1);

namespace App\Services;

use Generator;
use RuntimeException;
use SimpleXMLElement;
use XMLReader;

class RuianReader
{
    /** @return array<int, array{name: string, territories: array<int, string>}> */
    public function district(string $filePath, int $districtCode): array
    {
        $municipalities = [];
        foreach ($this->elements($filePath, 'ST_UKSG', ['Obec', 'KatastralniUzemi']) as $element) {
            if ($element->getName() === 'Obec') {
                $fields = $element->children('obi', true);
                if ((int) $fields->Okres->children('oki', true)?->Kod === $districtCode) {
                    $municipalities[(int) $fields->Kod] = [
                        'name' => (string) $fields->Nazev,
                        'territories' => [],
                    ];
                }
            } else {
                // In VFR the entire Obce section precedes KatastralniUzemi.
                $fields = $element->children('kui', true);
                $parent = (int) $fields->Obec->children('obi', true)?->Kod;
                if (isset($municipalities[$parent])) {
                    $municipalities[$parent]['territories'][(int) $fields->Kod] = (string) $fields->Nazev;
                }
            }
        }

        if (!$municipalities) {
            throw new RuntimeException("Ve stavovém souboru chybí okres $districtCode.");
        }
        foreach ($municipalities as $code => $municipality) {
            if (!$code || !$municipality['name'] || !$municipality['territories']) {
                throw new RuntimeException("Neúplná data obce $code.");
            }
        }
        ksort($municipalities);

        return $municipalities;
    }

    /** @return Generator<int, SimpleXMLElement> */
    public function read(string $filePath): Generator
    {
        yield from $this->elements($filePath, 'OB_UKSH', ['Parcela']);
    }

    private function elements(string $path, string $type, array $names): Generator
    {
        $file = basename($path, '.zip');
        $uri = str_ends_with($path, '.zip') ? "zip://$path#$file" : $path;
        $reader = new XMLReader();
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            if (!$reader->open($uri, null, LIBXML_NONET)) {
                throw new RuntimeException("Nelze otevřít $file.");
            }
            $headerSeen = false;
            while ($reader->read()) {
                if ($reader->nodeType !== XMLReader::ELEMENT || $reader->prefix !== 'vf') {
                    continue;
                }
                if ($reader->depth === 1 && $reader->localName === 'Hlavicka') {
                    $header = $this->element($reader)->children('vf', true);
                    $source = (string) $header->Metadata->attributes('xlink', true)?->href;
                    if ((string) $header->TypDavky !== 'Plna' || (string) $header->TypSouboru !== $type
                        || ($source !== '' && basename($source) !== $file)) {
                        throw new RuntimeException("Hlavička VFR neodpovídá očekávanému stavovému souboru $file.");
                    }
                    $headerSeen = true;
                }
                // The container and the individual KÚ have the same XML name at different depths.
                if ($reader->depth === 3 && in_array($reader->localName, $names, true)) {
                    if (!$headerSeen) {
                        throw new RuntimeException("V souboru $file chybí hlavička VFR.");
                    }
                    yield $this->element($reader);
                }
            }
            $error = libxml_get_last_error();
            if ($error || !$headerSeen) {
                throw new RuntimeException("Neplatné XML $file. " . trim($error->message ?? 'Chybí hlavička.'));
            }
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function element(XMLReader $reader): SimpleXMLElement
    {
        $xml = simplexml_load_string($reader->readOuterXml(), options: LIBXML_NONET);
        if ($xml === false) {
            throw new RuntimeException("Neplatný element $reader->name.");
        }

        return $xml;
    }
}
