<?php

use App\Models\Respaldo;
use App\Models\User;
use App\Support\Imagenes;
use App\Support\Roles;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Backup\Config\Config;

test('la activación exige el código privado y se cierra después del primer dueño', function () {
    config(['app.registro_publico' => false, 'app.activacion' => null]);
    $this->get('/activar')->assertNotFound();
    config(['app.activacion' => $codigo = bin2hex(random_bytes(32))]);
    $this->get('/activar')->assertOk()->assertDontSee($codigo);
    $datos = [
        'negocio' => 'Lote de prueba', 'name' => 'Dueño', 'email' => 'nuevo@example.test',
        'password' => $clave = bin2hex(random_bytes(10)), 'password_confirmation' => $clave,
    ];
    $this->post('/activar', $datos)->assertForbidden();
    $this->post('/activar', $datos + ['current_password' => 'incorrecto'])->assertForbidden();
    expect(User::count())->toBe(0);
    $this->post('/activar', $datos + ['current_password' => $codigo])->assertRedirect(route('login'));
    $this->get('/activar')->assertNotFound();
    $this->post('/activar', $datos + ['current_password' => $codigo])->assertNotFound();
    $this->get('/register')->assertNotFound();
    expect(User::sole()->hasRole(Roles::DUENO))->toBeTrue();
});

test('las imágenes definitivas se leen del disco privado configurado', function () {
    $local = Storage::fake('local');
    $remoto = Storage::fake('s3');
    config(['filesystems.privados' => 's3']);
    $ruta = Imagenes::guardar(UploadedFile::fake()->image('foto.png', 15, 20), 'vehiculos/1');
    $local->assertMissing($ruta);
    $remoto->assertExists($ruta);
    expect(Imagenes::responder($ruta)->getStatusCode())->toBe(200);
});

test('el cliente S3 firma la subida a Supabase sin enviar ACL de Amazon', function () {
    config(['services.supabase_storage' => ['email' => 'tecnico@example.test', 'password' => 'secreto-ficticio']]);
    Http::fake(['https://abcdefghijklmnopqrst.supabase.co/auth/v1/token*' => Http::response([
        'access_token' => 'jwt-ficticio', 'expires_in' => 3600,
    ])]);
    $peticiones = [];
    $opciones = array_replace(config('filesystems.disks.s3'), [
        'driver' => 'supabase',
        'key' => 'abcdefghijklmnopqrst',
        'secret' => 'prueba',
        'region' => 'us-east-1',
        'endpoint' => 'https://abcdefghijklmnopqrst.storage.supabase.co/storage/v1/s3',
        'bucket' => 'autonexo-archivos',
        'use_path_style_endpoint' => true,
        'http_handler' => function ($request) use (&$peticiones) {
            $peticiones[] = $request;

            return Create::promiseFor(new Response(200, ['ETag' => '"prueba"']));
        },
    ]);
    $disco = Storage::build($opciones);
    Storage::build(array_replace($opciones, ['bucket' => 'autonexo-respaldos']));
    Http::assertSentCount(1);
    $disco->put('vehiculos/1/ejemplo.jpg', 'ejemplo');
    expect($peticiones)->toHaveCount(1)
        ->and($peticiones[0]->getMethod())->toBe('PUT')
        ->and($peticiones[0]->getUri()->getPath())->toBe('/storage/v1/s3/autonexo-archivos/vehiculos/1/ejemplo.jpg')
        ->and($peticiones[0]->hasHeader('authorization'))->toBeTrue()
        ->and($peticiones[0]->getHeaderLine('x-amz-security-token'))->toBe('jwt-ficticio')
        ->and($peticiones[0]->hasHeader('x-amz-acl'))->toBeFalse();
    expect(fn () => Storage::build(array_replace($opciones, ['key' => 'otro'])))
        ->toThrow(RuntimeException::class, 'Revisa la configuración');
    Http::assertSentCount(1);
});

test('el programador sin clave no genera copias y la restauración remota se bloquea', function () {
    config(['backup.backup.destination.disks' => ['respaldos'], 'app.tarea_respaldo' => null]);
    $this->post('/tareas/respaldo')->assertNotFound();
    config(['app.tarea_respaldo' => bin2hex(random_bytes(32))]);
    $this->withToken('incorrecto')->post('/tareas/respaldo')->assertNotFound();
    $this->artisan('autonexo:probar-restauracion --generar')->assertFailed();
    expect(Respaldo::count())->toBe(0);
});

test('el programador guarda una sola copia cifrada diaria en el disco separado', function () {
    $disco = Storage::fake('respaldos');
    config([
        'app.tarea_respaldo' => $clave = bin2hex(random_bytes(32)),
        'backup.backup.destination.disks' => ['respaldos'],
        'backup.backup.source.files.include' => [],
        'backup.backup.password' => bin2hex(random_bytes(32)),
    ]);
    app()->forgetInstance(Config::class);
    $this->travelTo(today()->setTime(10, 0));
    $this->withToken($clave)->post('/tareas/respaldo')->assertNoContent();
    $this->travelTo(today()->setTime(23, 30));
    $this->withToken($clave)->post('/tareas/respaldo')->assertNoContent();
    $this->travel(40)->minutes();
    $this->withToken($clave)->post('/tareas/respaldo')->assertNoContent();
    expect(Respaldo::where('estado', 'exitoso')->count())->toBe(2)
        ->and($disco->allFiles())->toHaveCount(2);
    $this->travelBack();
    $zip = new ZipArchive;
    $zip->open($disco->path($disco->allFiles()[0]));
    expect($zip->statIndex(0)['encryption_method'])->toBe(ZipArchive::EM_AES_256);
    $zip->close();
});
