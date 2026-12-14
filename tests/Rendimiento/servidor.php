<?php

// Enrutador exclusivo del servidor local de PR-08. Usa los recursos compilados aunque Vite esté abierto.
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;

if (PHP_SAPI !== 'cli-server' || ! preg_match('/^autonexo_pr08_[a-f0-9]{16}$/D', getenv('DB_DATABASE'))) {
    exit(1);
}

$ruta = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($ruta, '/build/') || $ruta === '/favicon.svg') {
    return false;
}

define('LARAVEL_START', microtime(true));
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->booted(function () use ($app) {
    if (! $app->environment('testing') || config('database.connections.pgsql.database') !== getenv('DB_DATABASE')
        || config('database.connections.pgsql.url') || config('database.default') !== 'pgsql') {
        throw new RuntimeException('Conexión de prueba inválida.');
    }
    $app->make(Vite::class)->useHotFile(storage_path('framework/pr08-sin-vite'));
});
$app->handleRequest(Request::capture());
