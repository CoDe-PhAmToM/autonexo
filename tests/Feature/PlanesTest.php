<?php

use App\Importacion\PlantillaCarga;
use App\Models\Bitacora;
use App\Models\Negocio;
use App\Models\User;
use App\Models\Vehiculo;
use App\Servicios\CargaInicial;
use App\Servicios\Suscripciones;
use App\Support\PlanComercial;
use App\Support\Roles;
use Illuminate\Http\UploadedFile;
use Livewire\Volt\Volt;
use Maatwebsite\Excel\Excel as FormatoExcel;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function () {
    $this->travelTo(today()->setDate(2026, 12, 14)->setTime(12, 0));
    $this->dueno = usuarioCon(Roles::DUENO);
    $this->negocio = $this->dueno->negocio;
    $this->planes = app(Suscripciones::class);
});

test('el dueño consulta solo su negocio y ve el aviso siete días antes del fin inclusivo del piloto', function () {
    $otro = Negocio::factory()->create(['nombre' => 'Otro lote externo']);
    $this->actingAs($this->dueno)->get(route('plan'))->assertOk()
        ->assertSee('Prueba piloto')->assertSee('14/12/2026')->assertSee('12/01/2027')
        ->assertSeeInOrder(['Básico', 'Bs 150', 'Estándar', 'Bs 250'])
        ->assertDontSee('Bs 450')->assertDontSee($otro->nombre);
    $this->travel(21)->days();
    $this->get(route('dashboard'))->assertDontSee('Tu plan vence');
    $this->travel(1)->day();
    $this->get(route('dashboard'))->assertSee('Tu plan vence el 12/01/2027');
    $this->travel(7)->days();
    expect($this->negocio->planVigente())->toBeTrue();
    $this->travel(1)->day();
    $this->get(route('dashboard'))->assertSee('Plan sin vigencia');
});

test('los empleados no administran el plan', function (string $rol) {
    $this->actingAs(usuarioCon($rol, $this->negocio))->get(route('plan'))->assertForbidden();
})->with([Roles::CAJERO, Roles::VENDEDOR, Roles::ALMACENERO]);

test('la consola requiere confirmación y registra las asignaciones y renovaciones sin reiniciar el piloto', function () {
    $id = $this->negocio->id;
    $this->artisan('autonexo:plan')->expectsOutputToContain($this->negocio->nombre)->assertSuccessful();
    foreach (['piloto', 'pro'] as $invalido) {
        $this->artisan("autonexo:plan $id $invalido")->assertFailed();
    }
    $pregunta = "¿Activar desde hoy por un mes el plan Básico de Bs 150 para {$this->negocio->nombre}?";
    $this->artisan("autonexo:plan $id basico")->expectsConfirmation($pregunta, 'no')->assertSuccessful();
    expect($this->negocio->refresh()->plan)->toBe(PlanComercial::Piloto);
    $this->artisan("autonexo:plan $id basico")->expectsConfirmation($pregunta, 'yes')->assertSuccessful();
    expect($this->negocio->refresh()->plan_fin->toDateString())->toBe('2027-01-13');
    $this->travel(5)->days();
    $renovado = $this->planes->asignar($this->negocio, PlanComercial::Basico);
    expect($renovado->plan_fin->toDateString())->toBe('2027-02-13')
        ->and($renovado->plan_inicio->toDateString())->toBe('2026-12-14')
        ->and(Bitacora::where('auditable_type', Negocio::class)->count())->toBe(2);
    $this->travel(70)->days();
    expect($this->planes->asignar($renovado, PlanComercial::Basico)->plan_inicio->isToday())->toBeTrue();
});

test('el límite de usuarios incluye al dueño y se verifica al enviar el formulario', function (PlanComercial $plan, int $max) {
    $this->planes->asignar($this->negocio, $plan);
    User::factory()->for($this->negocio)->count($max - 2)->create();
    usuarioCon(Roles::CAJERO);
    $this->actingAs($this->dueno);
    foreach (['uno', 'dos'] as $nombre) {
        $alta = Volt::test('usuarios.index')->set('name', $nombre)->set('email', "$nombre@lote.test")
            ->set('password', 'clave-segura-123')->call('crear');
        $nombre === 'uno' ? $alta->assertHasNoErrors() : $alta->assertHasErrors('plan')->assertSee("hasta $max usuarios");
    }
    expect($this->negocio->usuarios()->count())->toBe($max);
})->with([[PlanComercial::Basico, 3], [PlanComercial::Estandar, 8]]);

test('Excel y CSV respetan el último cupo incluyendo reservas y excluyendo ventas y entregas', function (string $tipo, PlanComercial $plan, int $max) {
    $this->planes->asignar($this->negocio, $plan);
    Vehiculo::factory()->for($this->negocio)->count($max - 2)->create();
    foreach (['reservado', 'vendido', 'entregado'] as $estado) {
        Vehiculo::factory()->for($this->negocio)->create(compact('estado'));
    }
    Vehiculo::factory()->create();
    $this->actingAs($this->dueno);
    $filas = [
        ['VIN001', '', 'Kia', 'Rio', 2020, '', '7000', '8500'],
        ['VIN002', '', 'Kia', 'Rio', 2020, '', '7000', '8500'],
    ];
    $contenido = $tipo === 'xlsx' ? Excel::raw(new PlantillaCarga($filas, []), FormatoExcel::XLSX)
        : implode(',', PlantillaCarga::COLUMNAS_VEHICULOS)."\n".implode(',', $filas[0])."\n".implode(',', $filas[1]);
    $res = app(CargaInicial::class)->procesar(UploadedFile::fake()->createWithContent("lote.$tipo", $contenido));
    expect($res['vehiculos'])->toBe(1)->and($res['errores'][0]['fila'])->toBe(3)
        ->and($res['errores'][0]['mensaje'])->toContain("hasta $max vehículos")
        ->and($this->negocio->stock()->count())->toBe($max);
})->with([['csv', PlanComercial::Basico, 30], ['xlsx', PlanComercial::Estandar, 80]]);

test('bajar de plan conserva el stock, bloquea el alta manual y permite volver a ampliar', function () {
    Vehiculo::factory()->for($this->negocio)->count(31)->create();
    $this->planes->asignar($this->negocio, PlanComercial::Basico);
    $this->actingAs($this->dueno);
    $form = Volt::test('vehiculos.formulario')->set([
        'chasis' => 'VIN003', 'marca' => 'Kia', 'modelo' => 'Rio', 'anio' => '2020',
        'costo_usd' => '7000', 'precio_usd' => '8500',
    ]);
    $form->call('guardar')->assertHasErrors('plan')->assertSee('hasta 30 vehículos');
    expect($this->negocio->stock()->count())->toBe(31);
    $this->planes->asignar($this->negocio, PlanComercial::Estandar);
    $form->call('guardar')->assertHasNoErrors();
    expect($this->negocio->stock()->count())->toBe(32);
});

test('vencer suspende altas y desglose de mora, conserva la cartera y admite correcciones', function () {
    $this->actingAs($this->dueno);
    ventaDelEntregable();
    $auto = Vehiculo::factory()->for($this->negocio)->create();
    $this->get(route('cartera.index'))->assertSee('31 a 60 días');
    $this->travel(30)->days();
    $this->get(route('cartera.index'))->assertSee('Total por cobrar')->assertDontSee('31 a 60 días');
    Volt::test('usuarios.index')->set('name', 'Juan')->set('email', 'juan@lote.test')
        ->set('password', 'clave-segura-123')->call('crear')->assertHasErrors('plan');
    Volt::test('vehiculos.formulario', ['vehiculo' => $auto])->set('color', 'Rojo')->call('guardar')->assertHasNoErrors();
    expect($auto->refresh()->color)->toBe('Rojo');
    $this->planes->asignar($this->negocio, PlanComercial::Basico);
    $this->dueno->refresh();
    $this->get(route('cartera.index'))->assertSee('Total por cobrar')->assertDontSee('31 a 60 días');
    $this->get(route('dashboard'))->assertDontSee('Por vencer · 1–30');
    $this->planes->asignar($this->negocio, PlanComercial::Estandar);
    $this->dueno->refresh();
    $this->get(route('cartera.index'))->assertSee('31 a 60 días');
    $this->get(route('dashboard'))->assertSee('Por vencer · 1–30');
});
