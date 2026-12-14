<?php

use App\Models\Respaldo;
use App\Models\User;
use App\Support\Imagenes;
use App\Support\Roles;
use Illuminate\Http\UploadedFile;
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
    $this->withToken($clave)->post('/tareas/respaldo')->assertNoContent();
    $this->withToken($clave)->post('/tareas/respaldo')->assertNoContent();
    expect(Respaldo::sole()->exitoso())->toBeTrue()
        ->and($disco->allFiles())->toHaveCount(1);
    $zip = new ZipArchive;
    $zip->open($disco->path($disco->allFiles()[0]));
    expect($zip->statIndex(0)['encryption_method'])->toBe(ZipArchive::EM_AES_256);
    $zip->close();
});
