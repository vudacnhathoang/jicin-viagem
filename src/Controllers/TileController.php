<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
use App\Repositories\TileRepository;
use RuntimeException;

final class TileController
{
    public function __construct(private readonly TileRepository $tiles)
    {
    }

    public function show(int $z, int $x, int $y, ?string $acceptEncoding): Response
    {
        if ($z > 22 || $x >= (1 << $z) || $y >= (1 << $z)) {
            return Response::error(400, 'Neplatné souřadnice dlaždice.');
        }

        $data = $this->tiles->find($z, $x, $y);
        if ($data === null) {
            return new Response(204, '', ['Cache-Control' => 'public, max-age=300']);
        }
        $headers = [
            'Content-Type' => 'application/vnd.mapbox-vector-tile',
            'Cache-Control' => 'public, max-age=3600',
            'Vary' => 'Accept-Encoding',
        ];
        if (str_starts_with($data, "\x1f\x8b")) {
            if ($this->acceptsGzip($acceptEncoding)) {
                $headers['Content-Encoding'] = 'gzip';
            } else {
                $data = gzdecode($data);
                if ($data === false) {
                    throw new RuntimeException('Poškozená dlaždice.');
                }
            }
        }

        return new Response(200, $data, $headers);
    }

    private function acceptsGzip(?string $header): bool
    {
        if ($header === null) {
            return true;
        }

        $wildcard = false;
        foreach (explode(',', strtolower($header)) as $encoding) {
            [$name, $quality] = array_pad(explode(';', trim($encoding), 2), 2, 'q=1');
            $enabled = (float) trim(substr(trim($quality), 2)) > 0;
            if (trim($name) === 'gzip') {
                return $enabled;
            }
            if (trim($name) === '*') {
                $wildcard = $enabled;
            }
        }

        return $wildcard;
    }
}
