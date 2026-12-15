<?php

use App\Servicios\Cobros;
use App\Servicios\Metricas;
use App\Servicios\Piloto;
use App\Servicios\Suscripciones;
use App\Support\PlanComercial;
use App\Support\Roles;
use Illuminate\Support\Facades\Artisan;

beforeEach(function () {
    $this->travelTo(today()->setDate(2026, 1, 15)->setTime(10, 0));
    $this->persona = usuarioCon(Roles::DUENO);
    $this->lote = $this->persona->negocio;
    $this->actingAs($this->persona);
    $this->piloto = app(Piloto::class);
});

test('la activación exige crédito, cobro confirmado y cartera del mismo negocio', function () {
    $venta = ventaDelEntregable();
    app(Metricas::class)->carteraConsultada($this->lote->id, 0.3);
    $qr = app(Cobros::class)->registrar($venta, ['medio' => 'qr', 'moneda_pago' => 'USD', 'monto' => '10', 'comprobante_path' => 'demo.png']);
    $this->get('/medicion')->assertOk()->assertSee('En progreso')->assertSee('2 de 3');
    $qr->confirmar();
    $this->get('/medicion')->assertSee('Activado')->assertSee('3 de 3');
    $this->actingAs(usuarioCon(Roles::DUENO))->get('/medicion')->assertSee('0 de 3');
    $this->actingAs($this->persona);
    $qr->anular('Registro duplicado');
    expect($this->piloto->progreso($this->lote)['activo'])->toBeFalse();
});

test('el día 30 cuenta y un QR confirmado después del plazo no activa el negocio', function () {
    $this->travel(29)->days();
    $venta = ventaDelEntregable();
    $qr = app(Cobros::class)->registrar($venta, ['medio' => 'qr', 'moneda_pago' => 'USD', 'monto' => '10', 'comprobante_path' => 'demo.png']);
    app(Metricas::class)->carteraConsultada($this->lote->id, 0.1);
    expect($this->piloto->progreso($this->lote)['cerrado'])->toBeFalse();
    $this->travel(1)->day();
    $qr->confirmar();
    $this->get('/medicion')->assertSee('Plazo finalizado')->assertSee('2 de 3');
});

test('el saldo importado no activa el negocio y un cambio de plan no reinicia el plazo', function () {
    $venta = ventaDelEntregable();
    app(Metricas::class)->carteraConsultada($this->lote->id, 0.2);
    app(Cobros::class)->registrar($venta, ['medio' => 'carga_inicial', 'moneda_pago' => 'USD', 'monto' => '10']);
    expect($this->piloto->progreso($this->lote)['activo'])->toBeFalse();
    $this->travel(30)->days();
    $lote = app(Suscripciones::class)->asignar($this->lote, PlanComercial::Basico);
    app(Cobros::class)->registrar($venta, ['medio' => 'efectivo', 'moneda_pago' => 'USD', 'monto' => '20']);
    expect($this->piloto->progreso($lote))->toMatchArray(['cerrado' => true, 'activo' => false]);
});

test('las cohortes excluyen ventanas abiertas, demos no seleccionadas y separan la conversión del abandono', function () {
    $otro = usuarioCon(Roles::DUENO)->negocio;
    $venta = ventaDelEntregable();
    foreach ([0, 1] as $dias) {
        app(Cobros::class)->registrar($venta, ['medio' => 'efectivo', 'moneda_pago' => 'USD', 'monto' => '50',
            'fecha_pago' => today()->subDays($dias)->toDateString()]);
    }
    app(Metricas::class)->carteraConsultada($this->lote->id, 0.2);
    auth()->logout();
    $cmd = 'autonexo:cohorte '.$this->lote->id;
    $this->artisan($cmd)->expectsOutputToContain('Sin dato')->assertSuccessful();
    app(Suscripciones::class)->asignar($this->lote, PlanComercial::Basico);
    app(Suscripciones::class)->asignar($otro, PlanComercial::Estandar);
    $this->travel(20)->days();
    app(Suscripciones::class)->asignar($otro, PlanComercial::Estandar);
    $this->travelTo(today()->setDate(2026, 3, 1));
    expect(Artisan::call($cmd))->toBe(0);
    expect(Artisan::output())->toContain('1/1', '1/2', '100,00 %')->not->toContain($this->lote->nombre);
    $datos = $this->piloto->cohorte([$this->lote, $otro]);
    expect($datos['indicadores'][0])->toMatchArray([1 => 1, 2 => 2])
        ->and($datos['indicadores'][1])->toMatchArray([1 => 1, 2 => 2])
        ->and($datos['indicadores'][2])->toMatchArray([1 => 1, 2 => 2]);
    $this->artisan($cmd.' '.$this->lote->id)->assertFailed();
    $this->artisan($cmd.' 9999999')->assertFailed();
});
