<?php

use App\Models\Cobro;
use App\Models\Negocio;
use App\Models\TipoCambio;
use App\Servicios\TipoCambioBcb;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00'));
    Http::preventStrayRequests();
});

function tablaBcb(string $valor = '11.91', string $dia = '14', string $codigo = 'USD'): string
{
    return <<<HTML
        <div>TABLA DE COTIZACIONES DEL {$dia} DE DICIEMBRE DE 2026&nbsp;</div>
        <table>
            <tr><th>País</th><th>Moneda</th><th>Código</th><th>Tipo de Cambio Oficial (TCO)<br />(Bs/USD)</th></tr>
            <tr><td>ESTADOS UNIDOS</td><td>D&Oacute;LAR</td><td>{$codigo}</td><td>{$valor}</td></tr>
        </table>
        <table><tr><td>Otro</td><td>Oro</td><td>USD</td><td>999.99</td></tr></table>
        HTML;
}

test('el programador consulta una vez y conserva el valor manual de cada negocio', function () {
    Http::fake([TipoCambioBcb::TABLA => Http::response(tablaBcb())]);
    $manual = Negocio::factory()->create();
    TipoCambio::create(['negocio_id' => $manual->id, 'fecha' => today(), 'valor' => '12.26', 'fuente' => 'Manual']);
    Negocio::factory()->count(2)->create();

    $this->artisan('autonexo:tipo-cambio')->assertSuccessful();
    $this->artisan('autonexo:tipo-cambio')->assertSuccessful();
    Http::assertSentCount(1);
    expect(TipoCambio::where('valor', '11.91')->count())->toBe(2)
        ->and(TipoCambio::where('negocio_id', $manual->id)->sole()->valor)->toBe('12.2600');
});

test('el cajero consulta al BCB solo para su negocio y el cobro guarda el valor y la fuente', function () {
    Http::fake([TipoCambioBcb::TABLA => Http::response(tablaBcb('11,9125'))]);
    Negocio::factory()->create();
    $this->actingAs(usuarioCon(Roles::CAJERO));
    Volt::test('cobros.index')->call('consultarBcb')->assertSee('11,9125')->assertSee('BCB');
    expect(TipoCambio::withoutGlobalScopes()->count())->toBe(1);
    $venta = ventaDelEntregable();
    Volt::test('ventas.cobrar', ['venta' => $venta])->assertSet('tc', '11.9125')
        ->set('monto', '5956.25')->call('cobrar')->assertHasNoErrors();
    $cobro = Cobro::sole();
    expect($cobro->monto_aplicado)->toBe('500.00')
        ->and($cobro->fuente_tc)->toContain('BCB', '14/12/2026');
    Http::assertSentCount(1);
});

test('si falla el BCB, se conserva la fecha anterior y se puede registrar el valor manual', function () {
    Http::fake([TipoCambioBcb::TABLA => Http::response('No disponible', 503)]);
    $this->actingAs(usuarioCon(Roles::CAJERO));
    TipoCambio::create(['fecha' => today()->subDay(), 'valor' => '11.90']);
    Volt::test('cobros.index')->call('consultarBcb')->assertSee('Reintentar')->assertSee('13/12/2026')
        ->set('tc_valor', '0')->call('registrarTc')->assertHasErrors('tc_valor')
        ->set('tc_valor', '11.91')->call('registrarTc')->assertHasNoErrors();
    expect(TipoCambio::vigente()->user_id)->toBe(auth()->id())->and(TipoCambio::count())->toBe(2);
});

test('la cotización solo se acepta con fecha, moneda e importe válidos', function (string $valor, string $dia, string $codigo) {
    Http::fake([TipoCambioBcb::TABLA => Http::response(tablaBcb($valor, $dia, $codigo))]);
    Negocio::factory()->create();
    expect(app(TipoCambioBcb::class)->actualizar())->toBeNull()
        ->and(TipoCambio::count())->toBe(0);
})->with([
    ['11.91', '13', 'USD'],
    ['11.91', '15', 'USD'],
    ['11.91', '14', 'EUR'],
    ['0.00', '14', 'USD'],
    ['11.91256', '14', 'USD'],
]);
