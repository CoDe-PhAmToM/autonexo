<?php

/**
 * PBI-13 — CA-13: cargar desde la plantilla vehículos y ventas a crédito vigentes;
 * detectar chasis duplicados y rechazar filas inválidas sin perder las válidas.
 */

use App\Importacion\PlantillaCarga;
use App\Models\Cobro;
use App\Models\Venta;
use App\Models\Vehiculo;
use App\Support\Roles;
use Illuminate\Http\UploadedFile;
use Livewire\Volt\Volt;
use Maatwebsite\Excel\Excel as ExcelTipos;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function () {
    $this->dueno = usuarioCon(Roles::DUENO);
    $this->actingAs($this->dueno);
});

function archivoDeCarga(array $vehiculos, array $ventas = []): UploadedFile
{
    $contenido = Excel::raw(new PlantillaCarga($vehiculos, $ventas), ExcelTipos::XLSX);

    return UploadedFile::fake()->createWithContent('carga.xlsx', $contenido);
}

test('la plantilla se descarga con sus dos hojas', function () {
    $this->get(route('carga.plantilla'))
        ->assertOk()
        ->assertDownload('plantilla_autonexo.xlsx');
});

test('las dos plantillas CSV se descargan y sus ejemplos se importan en orden', function () {
    foreach (['vehiculos', 'ventas'] as $tipo) {
        $nombre = "plantilla_{$tipo}.csv";
        $respuesta = $this->get(route('carga.csv', $tipo))->assertOk()->assertDownload($nombre);
        $archivo = UploadedFile::fake()->createWithContent($nombre, $respuesta->getFile()->getContent());
        Volt::test('carga.index')->set('archivo', $archivo)->call('importar')
            ->assertHasNoErrors()->assertSet("resultado.{$tipo}", 1)->assertSet('resultado.errores', []);
    }

    expect(Venta::sole()->saldo())->toBe('5000.00');
});

test('CSV identifica los encabezados, conserva identificadores y reporta filas inválidas y repetidas', function () {
    $csv = "\xEF\xBB\xBFchasis;modelo;marca;anio;costo_usd;precio_usd\r\n"
        ."VIN0000123;\"Río; LX\";Kia;2020;7000;8500,50\r\n"
        ."\r\n"
        ."VIN0000123;Rio;Kia;2020;7000;8500\r\n"
        ."VIN0000124;Rio;Kia;2020;7000\r\n"
        ."VIN0000125;Rio;Kia;2020;7000;8500\r\n";
    Volt::test('carga.index')->set('archivo', UploadedFile::fake()->createWithContent('lote.csv', $csv))
        ->call('importar')->assertHasNoErrors()->assertSet('resultado.vehiculos', 2)
        ->assertSet('resultado.errores.0.fila', 4)->assertSet('resultado.errores.1.fila', 5);

    $auto = Vehiculo::where('chasis', 'VIN0000123')->sole();
    expect($auto->modelo)->toBe('Río; LX')->and($auto->precio_usd)->toBe('8500.50');

    $ventas = "chasis,ci_comprador,nombre_comprador,fecha_venta,precio,inicial,numero_cuotas,primer_vencimiento,numero_factura\n"
        ."VIN0000123,0001234,\"Quispe, María\",2026-06-05,8500.50,2500,12,2026-07-05,0000056\n";
    Volt::test('carga.index')->set('archivo', UploadedFile::fake()->createWithContent('ventas.csv', $ventas))
        ->call('importar')->assertHasNoErrors()->assertSet('resultado.ventas', 1);
    $venta = Venta::sole();
    expect($venta->numero_factura)->toBe('0000056')
        ->and($venta->comprador->ci)->toBe('0001234')
        ->and($venta->comprador->nombre)->toBe('Quispe, María');
});

test('un CSV con encabezados incorrectos o repetidos se rechaza sin importar filas', function (string $encabezado) {
    $archivo = UploadedFile::fake()->createWithContent('carga.csv', $encabezado."\nVIN1234,Kia,Rio,2020,7000,8500,8500\n");
    Volt::test('carga.index')->set('archivo', $archivo)->call('importar')->assertHasErrors('archivo');
    expect(Vehiculo::count())->toBe(0);
})->with(['chasis,precio', 'chasis,marca,modelo,anio,costo_usd,precio_usd,precio_usd']);

test('CA-13: carga vehículos y ventas vigentes; las filas inválidas se reportan y las válidas se guardan', function () {
    Vehiculo::factory()->for($this->dueno->negocio)->create(['chasis' => 'YAEXISTE0000001']);

    $archivo = archivoDeCarga([
        ['JTDBR32E720123456', '2345ABC', 'Toyota', 'Corolla', 2018, 'Blanco', '8500.00', '9500.00'],     // fila 2: válida
        ['MR0FZ22G900222222', '4567XYZ', 'Toyota', 'Hilux', 2020, 'Plata', 15000, 17500.5],            // fila 3: válida (números)
        ['YAEXISTE0000001', '1111AAA', 'Suzuki', 'Swift', 2019, 'Rojo', '6000', '7000'],               // fila 4: chasis duplicado (base)
        ['JTDBR32E-720123456', '9999ZZZ', 'Toyota', 'Corolla', 2018, 'Negro', '8500', '9500'],         // fila 5: duplicado en el archivo
        ['JS2ZC21S000333333', '', '', 'Vitara', 2030, '', 'abc', '9000'],                              // fila 6: varios errores
    ], [
        ['JTDBR32E720123456', '6045123', 'Juan Carlos Mamani', '71234567', '2026-06-05', 'USD', '9500.00', '2500.00', 14, '2026-07-05', 4], // válida
        ['NOEXISTE00000000', '7012456', 'María Quispe', '', '05/06/2026', 'USD', '9000', '3000', 12, '05/07/2026', 0],                      // chasis inexistente
        ['MR0FZ22G900222222', '4987321', 'Pedro Limachi', '', '2026-06-05', 'USD', '17500.50', '5000', 10, '2026-07-05', 10],               // todas pagadas
    ]);

    Volt::test('carga.index')->set('archivo', $archivo)->call('importar')->assertHasNoErrors()
        ->assertSee('Filas que no se cargaron');

    // Vehículos: 2 nuevos + el que ya existía.
    expect(Vehiculo::count())->toBe(3)
        ->and(Vehiculo::where('chasis', 'MR0FZ22G900222222')->value('precio_usd'))->toBe('17500.50');

    // Venta válida con 4 cuotas ya pagadas por un cobro de carga inicial.
    $venta = Venta::with('cuotas')->sole();
    expect($venta->cuotas)->toHaveCount(14)
        ->and($venta->cuotas->take(4)->every(fn ($c) => $c->estado() === 'pagada'))->toBeTrue()
        ->and($venta->cuotas[4]->pagado)->toBe('0.00')
        ->and($venta->saldo())->toBe('5000.00')
        ->and(Cobro::sole()->medio)->toBe('carga_inicial')
        ->and($venta->vehiculo->estado)->toBe('vendido');
});

test('la venta en Excel admite la factura y la exporta junto al saldo', function () {
    $archivo = archivoDeCarga([
        ['AUTO00045', '', 'Toyota', 'Corolla', 2018, 'Blanco', '8500', '9500'],
    ], [
        ['AUTO00045', '6045123', 'María Quispe', '', '2026-06-05', 'USD', '9500', '2500', 14, '2026-07-05', 0, '0012-B'],
    ]);
    Volt::test('carga.index')->set('archivo', $archivo)->call('importar')
        ->assertHasNoErrors()->assertSet('resultado.ventas', 1);
    $ventas = (new \App\Importacion\RegistrosDelNegocio)->sheets()[1];
    $registro = array_combine($ventas->headings(), $ventas->array()[0]);
    expect($registro['numero_factura'])->toBe('0012-B')->and($registro['saldo'])->toBe('7000.00');
});

test('el resultado indica qué filas fallaron y por qué', function () {
    Vehiculo::factory()->for($this->dueno->negocio)->create(['chasis' => 'YAEXISTE0000001']);

    $resultado = app(\App\Servicios\CargaInicial::class)->procesar(archivoDeCarga([
        ['YAEXISTE0000001', '', 'Suzuki', 'Swift', 2019, '', '6000', '7000'],
        ['OTROCHASIS12345', '', 'Suzuki', 'Swift', 2019, '', '6000', '7000'],
    ]));

    expect($resultado['vehiculos'])->toBe(1)
        ->and($resultado['errores'])->toHaveCount(1)
        ->and($resultado['errores'][0])->toMatchArray(['hoja' => 'Vehiculos', 'fila' => 2])
        ->and($resultado['errores'][0]['mensaje'])->toContain('YAEXISTE0000001 ya está registrado');
});

test('solo el dueño puede cargar datos', function (string $rol) {
    $this->actingAs(usuarioCon($rol))->get(route('carga.index'))->assertForbidden();
    $this->get(route('carga.csv', 'ventas'))->assertForbidden();
})->with([Roles::VENDEDOR, Roles::CAJERO, Roles::ALMACENERO]);
