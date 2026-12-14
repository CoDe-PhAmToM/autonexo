<?php

use App\Models\MetricaUso;
use App\Servicios\Cartera;
use App\Support\Roles;
use Livewire\Volt\Volt;
use Tests\Rendimiento\CarteraSimulada;

test('PR-08: con 20.000 cuotas los saldos abarcan toda la cartera y los empates conservan su orden al paginar', function () {
    $cajero = usuarioCon(Roles::CAJERO);
    CarteraSimulada::cargar($cajero->negocio);
    $this->actingAs($cajero);

    $resumen = app(Cartera::class)->resumen($cajero->negocio_id);
    expect($resumen['USD'])->toMatchArray(['cuotas' => 9000, 'total' => '4375000.00', 'vencido' => '875000.00'])
        ->and($resumen['BOB'])->toMatchArray(['cuotas' => 9000, 'total' => '30625000.00', 'vencido' => '6125000.00']);

    Volt::test('cartera.index')
        ->assertSee('Compradores en mora (1000)')
        ->assertSee('Cliente PR08 0001')->assertSee('Cliente PR08 0025')->assertDontSee('Cliente PR08 0026')
        ->assertSee('105 días')->assertSee('4.375.000,00')
        ->call('nextPage')
        ->assertSee('Cliente PR08 0026')->assertDontSee('Cliente PR08 0025')
        ->call('gotoPage', 40)
        ->assertSee('Cliente PR08 1000')->assertSee('30.625.000,00')->assertSee('4.375.000,00');

    expect(MetricaUso::where('evento', 'cartera_consultada')->count())->toBe(1);
    $otro = usuarioCon(Roles::CAJERO);
    $this->actingAs($otro)->get(route('cartera.index'))->assertOk()
        ->assertSee('Compradores en mora (0)')->assertDontSee('Cliente PR08');
});
