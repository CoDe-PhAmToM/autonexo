<?php

use App\Models\Negocio;
use App\Models\Respaldo;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Support\Facades\Hash;
use Livewire\Volt\Volt;

test('cerrar el registro público oculta el enlace y rechaza incluso un formulario ya abierto', function () {
    $abierto = Volt::test('auth.register');
    config(['app.registro_publico' => false]);
    $this->get('/login')->assertOk()->assertDontSee('Regístralo');
    $this->get('/register')->assertNotFound();
    $abierto->call('register')->assertStatus(404);
    expect(Negocio::count())->toBe(0);
});

test('el administrador crea un dueño sin abrir el registro ni mostrar la contraseña', function () {
    config(['app.registro_publico' => false]);
    $clave = bin2hex(random_bytes(16));
    $this->artisan('autonexo:negocio')
        ->expectsQuestion('Nombre del negocio', 'Lote piloto')
        ->expectsQuestion('Nombre del dueño', 'Patricia')
        ->expectsQuestion('Correo del dueño', 'patricia@example.test')
        ->expectsQuestion('Contraseña de al menos 12 caracteres', $clave)
        ->expectsQuestion('Repite la contraseña', $clave)
        ->expectsConfirmation('¿Crear el negocio y activar los 30 días de prueba?', 'yes')
        ->doesntExpectOutputToContain($clave)->assertSuccessful();
    $dueno = User::sole();
    expect($dueno->hasRole(Roles::DUENO))->toBeTrue()
        ->and(Hash::check($clave, $dueno->password))->toBeTrue()
        ->and($dueno->negocio->nombre)->toBe('Lote piloto');
});

test('la demo se rechaza en producción incluso con force', function () {
    $this->app['env'] = 'production';
    \Illuminate\Support\Facades\DB::prohibitDestructiveCommands();
    try {
        $this->artisan('autonexo:demo --force')->expectsOutputToContain('solo está disponible')->assertFailed();
    } finally {
        \Illuminate\Support\Facades\DB::prohibitDestructiveCommands(false);
    }
});

test('la verificación avisa de un entorno de prueba y no imprime claves', function () {
    $secreto = bin2hex(random_bytes(16));
    config(['backup.backup.password' => $secreto, 'app.url' => 'http://localhost:8000']);
    $this->artisan('autonexo:verificar-produccion')->expectsOutputToContain('[PENDIENTE] APP_URL')
        ->expectsOutputToContain('[OK] Migraciones completas')->doesntExpectOutputToContain($secreto)->assertFailed();
});

test('el historial de respaldos separa negocios y omite los detalles internos de errores', function () {
    $dueno = usuarioCon(Roles::DUENO);
    $otro = usuarioCon(Roles::DUENO);
    Respaldo::create(['user_id' => $otro->id, 'estado' => 'exitoso', 'archivo' => 'ajeno.zip']);
    Respaldo::create(['user_id' => $dueno->id, 'estado' => 'exitoso', 'archivo' => 'propio.zip']);
    Respaldo::create(['estado' => 'fallido', 'mensaje' => 'Detalle privado del servidor']);
    $this->actingAs($dueno)->get('/respaldos')->assertOk()->assertSee('propio.zip')->assertSee('Fallido')
        ->assertDontSee('ajeno.zip')->assertDontSee('Detalle privado del servidor')->assertDontSee($otro->name);
});
