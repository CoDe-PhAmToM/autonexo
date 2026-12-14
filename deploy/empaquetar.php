<?php

// Ejecutar desde el repositorio después de npm run build. No lee .env ni inicia Laravel.
if (PHP_SAPI !== 'cli') {
    exit(1);
}

$raiz = dirname(__DIR__);
chdir($raiz);
$git = proc_open(['git', '-c', 'safe.directory='.str_replace('\\', '/', $raiz), 'ls-files', '-z'], [
    1 => ['pipe', 'w'],
], $pipes);
$lista = stream_get_contents($pipes[1]);
fclose($pipes[1]);
if (proc_close($git) !== 0 || $lista === '') {
    throw new RuntimeException('No se pudo listar el código versionado.');
}

$archivos = [];
foreach (explode("\0", $lista) as $ruta) {
    if (preg_match('~^(artisan|composer\.json|composer\.lock|lang/es\.json|bootstrap/(app|providers)\.php|'
        .'(app|config|lang|routes|database/migrations|resources/views)/.+\.php|'
        .'public/(index\.php|robots\.txt|favicon\.(ico|svg)|img/.+\.(jpg|png|webp|svg))|'
        .'deploy/(produccion\.env\.example|nginx\.conf\.example|autonexo-cola\.service|autonexo\.cron))$~D', $ruta)) {
        $archivos[] = $ruta;
    }
}
foreach (['artisan', 'composer.lock', 'public/index.php', 'deploy/produccion.env.example',
    'deploy/nginx.conf.example', 'deploy/autonexo.cron', 'deploy/autonexo-cola.service'] as $requerido) {
    if (! in_array($requerido, $archivos, true)) {
        throw new RuntimeException("Falta el archivo versionado {$requerido}.");
    }
}

$archivos[] = 'public/build/manifest.json';
$manifest = json_decode(file_get_contents('public/build/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
if (! isset($manifest['resources/css/app.css'], $manifest['resources/js/app.js'])) {
    throw new RuntimeException('Ejecuta npm run build antes de empaquetar.');
}
foreach ($manifest as $entrada) {
    if (! preg_match('~^assets/[a-zA-Z0-9_.-]+\.(js|css|woff2?|svg|png|jpg|webp)$~D', $entrada['file'])) {
        throw new RuntimeException('Revisa el manifiesto de Vite. Hay una ruta inesperada.');
    }
    $archivos[] = 'public/build/'.$entrada['file'];
}
foreach ($archivos as $ruta) {
    if (! is_file($ruta) || is_link($ruta) || realpath($ruta) !== $raiz.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $ruta)) {
        throw new RuntimeException("Ruta ausente o inesperada: {$ruta}");
    }
}

$destino = dirname($raiz).'/Despliegue';
if (! is_dir($destino) && ! mkdir($destino, 0750)) {
    throw new RuntimeException('No se pudo preparar la carpeta de salida.');
}
$archivo = $destino.'/AutoNexo-'.(new DateTimeImmutable('now', new DateTimeZone('America/La_Paz')))->format('Ymd-His').'.zip';
$zip = new ZipArchive;
if ($zip->open($archivo, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
    throw new RuntimeException('No se pudo crear un ZIP nuevo.');
}
foreach (['bootstrap/cache', 'database/factories', 'database/seeders', 'storage/app/private', 'storage/app/public',
    'storage/fonts', 'storage/logs', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views'] as $dir) {
    $zip->addEmptyDir($dir);
}
foreach (array_unique($archivos) as $ruta) {
    if (! $zip->addFile($ruta, $ruta)) {
        throw new RuntimeException("No se pudo empacar {$ruta}");
    }
}
if (! $zip->close()) {
    throw new RuntimeException('No se pudo terminar el archivo.');
}
echo $archivo.PHP_EOL.'SHA-256 '.hash_file('sha256', $archivo).PHP_EOL;
