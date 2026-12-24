<?php

declare(strict_types=1);

use App\Http\Response;
use App\Http\Router;

require __DIR__ . '/../vendor/autoload.php';

ini_set('display_errors', '0');
ini_set('default_mimetype', '');
$method = $_SERVER['REQUEST_METHOD'];
$path = explode('?', $_SERVER['REQUEST_URI'], 2)[0];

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
