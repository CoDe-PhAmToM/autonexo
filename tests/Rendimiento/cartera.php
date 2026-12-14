<?php

use App\Models\Negocio;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Rendimiento\CarteraSimulada;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

chdir(dirname(__DIR__, 2));
require 'vendor/autoload.php';
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
$_ENV['CACHE_STORE'] = $_SERVER['CACHE_STORE'] = 'array';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if ($app->configurationIsCached() || ! $app->environment('testing') || config('database.default') !== 'pgsql'
    || config('database.connections.pgsql.url') || ! is_file(public_path('build/manifest.json'))) {
    throw new RuntimeException('PR-08 requiere PostgreSQL por DB_*, configuración sin caché y npm run build.');
}

$nombre = 'autonexo_pr08_'.bin2hex(random_bytes(8));
$admin = DB::connection('pgsql');
$servidor = null;
$admin->statement("CREATE DATABASE {$nombre}");
try {
    config(['database.connections.pr08' => array_replace(config('database.connections.pgsql'), ['database' => $nombre])]);
    DB::setDefaultConnection('pr08');
    if (DB::selectOne('SELECT current_database() AS nombre')->nombre !== $nombre
        || Artisan::call('migrate', ['--database' => 'pr08', '--force' => true]) !== 0) {
        throw new RuntimeException('No se pudo preparar la base temporal.');
    }

    $negocio = Negocio::create(['nombre' => 'Lote PR-08']);
    $clave = bin2hex(random_bytes(18));
    $usuario = User::create([
        'negocio_id' => $negocio->id, 'name' => 'Prueba PR-08', 'email' => 'pr08@example.test', 'password' => $clave,
    ]);
    $usuario->assignRole(Roles::CAJERO);
    CarteraSimulada::cargar($negocio);
    DB::statement('ANALYZE cuotas, ventas, vehiculos, compradores');
    $pg = DB::selectOne('SHOW server_version')->server_version;
    echo 'PR-08 · PHP '.PHP_VERSION." · PostgreSQL {$pg} · 20.000 cuotas simuladas".PHP_EOL;

    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $direccion = stream_socket_get_name($socket, false);
    fclose($socket);
    $url = 'http://'.$direccion;
    // Conservar el recurso del proceso permite detener solo este servidor, también en Windows.
    $servidor = proc_open([PHP_BINARY, '-d', 'opcache.enable_cli=1', '-S', $direccion, '-t', 'public', __DIR__.'/servidor.php'], [
        0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'],
        1 => ['file', storage_path('logs/pr08.log'), 'a'],
        2 => ['redirect', 1],
    ], $pipes, base_path(), array_merge(getenv(), [
        'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_URL' => $url,
        'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'CACHE_STORE' => 'array',
        'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => $nombre, 'SESSION_DRIVER' => 'database',
        'SESSION_CONNECTION' => 'pgsql', 'SESSION_COOKIE' => 'pr08', 'QUEUE_CONNECTION' => 'sync',
        'MAIL_MAILER' => 'array',
    ]));
    if (! is_resource($servidor)) {
        throw new RuntimeException('No se pudo iniciar el servidor local.');
    }
    for ($i = 0; $i < 50; $i++) {
        if (! proc_get_status($servidor)['running']) {
            throw new RuntimeException('El servidor se detuvo. Revisa storage/logs/pr08.log.');
        }
        if ($prueba = @stream_socket_client('tcp://'.$direccion, $errno, $error, 0.1)) {
            fclose($prueba);
            break;
        }
        usleep(100000);
    }
    $modo = in_array('--diagnostico', $argv, true) ? 'diagnostico' : 'pr08';
    $navegador = new Process(['node', __DIR__.'/cartera.mjs', $url, $modo], base_path(), ['PR08_CLAVE' => $clave]);
    $navegador->setTimeout(300);
    $codigo = $navegador->run(fn ($tipo, $texto) => fwrite($tipo === Process::ERR ? STDERR : STDOUT, $texto));
} finally {
    if (is_resource($servidor)) {
        proc_terminate($servidor);
        proc_close($servidor);
    }
    DB::disconnect('pr08');
    $admin->statement("DROP DATABASE {$nombre}");
    echo "Base temporal eliminada.".PHP_EOL;
}
exit($codigo);
