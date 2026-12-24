<?php

declare(strict_types=1);

namespace App\Http;

use App\Controllers\ParcelController;
use App\Controllers\TileController;
use App\Repositories\ParcelReadRepository;
use App\Repositories\TileRepository;
use App\Services\Snapshot;
use InvalidArgumentException;

final class Router
{
    public function __construct(private readonly string $data)
    {
    }

    public function handle(string $method, string $path, array $query = [], array $headers = []): Response
    {
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            return Response::error(405, 'Povoleny jsou jen GET a HEAD.', ['Allow' => 'GET, HEAD']);
        }

        try {
            $response = $this->route($path, $query, $headers['accept-encoding'] ?? null);
            return $response->conditional($headers['if-none-match'] ?? '');
        } catch (InvalidArgumentException $exception) {
            return Response::error(400, $exception->getMessage());
        }
    }

    private function route(string $path, array $query, ?string $encoding): Response
    {
        if ($path === '/' || $path === '/api') {
            return Response::json([
                'name' => 'Parcely okresu Jičín',
                'endpoints' => [
                    '/api/meta', '/api/ku', '/api/search?q=1854/42', '/api/parcels/{id}', '/api/tiles/{z}/{x}/{y}.pbf',
                ],
            ]);
        }

        $tile = preg_match('~^/api/tiles/(\d{1,2})/(\d{1,10})/(\d{1,10})\.pbf$~D', $path, $xyz);
        $detail = preg_match('~^/api/parcels/([1-9]\d{0,17})$~D', $path, $parcel);
        if (!$tile && !$detail && !in_array($path, ['/api/meta', '/api/ku', '/api/search'], true)) {
            return Response::error(404, 'Neznámá cesta.');
        }

        $db = (new Snapshot($this->data))->open((bool) $tile);
        if ($db === null) {
            return Response::error(503, 'Data ještě nejsou připravena. Spusťte php bin/import.php.');
        }

        if ($tile) {
            $controller = new TileController(new TileRepository($db));
            return $controller->show((int) $xyz[1], (int) $xyz[2], (int) $xyz[3], $encoding);
        }

        $controller = new ParcelController(new ParcelReadRepository($db));
        return match ($path) {
            '/api/meta' => $controller->metadata(),
            '/api/ku' => $controller->territories(),
            '/api/search' => $controller->search($query),
            default => $controller->detail($parcel[1]),
        };
    }
}
