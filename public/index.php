<?php

declare(strict_types=1);

use App\Http\Response;
use App\Http\Router;

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0];

if (in_array($method, ['GET', 'HEAD'], true)) {
    if ($path === '/') {
        $html = __DIR__ . '/index.html';
        if (is_file($html)) {
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: no-cache');
            header('Content-Length: ' . filesize($html));
            if ($method === 'GET') {
                readfile($html);
            }
            return;
        }
    } elseif ($path !== '/api' && !str_starts_with($path, '/api/')) {
        $decoded = rawurldecode($path);
        $publicRoot = realpath(__DIR__);
        if ($publicRoot !== false && !str_contains($decoded, "\0") && !str_contains($decoded, '/.')) {
            $candidate = realpath($publicRoot . $decoded);
            if (
                $candidate !== false
                && str_starts_with($candidate, $publicRoot . DIRECTORY_SEPARATOR)
                && is_file($candidate)
                && !str_ends_with(strtolower($candidate), '.php')
                && PHP_SAPI === 'cli-server'
            ) {
                return false;
            }
        }
    }
}

require __DIR__ . '/../vendor/autoload.php';

ini_set('display_errors', '0');
ini_set('default_mimetype', '');

try {
    $response = (new Router(dirname(__DIR__) . '/data'))->handle($method, $path, $_GET, [
        'accept-encoding' => $_SERVER['HTTP_ACCEPT_ENCODING'] ?? null,
        'if-none-match' => $_SERVER['HTTP_IF_NONE_MATCH'] ?? '',
    ]);
} catch (Throwable $exception) {
    error_log($exception->getMessage());
    $response = Response::error(500, 'Při zpracování požadavku nastala chyba.');
}

$response->send($method === 'HEAD');
