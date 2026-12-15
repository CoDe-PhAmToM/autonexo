<?php

use App\Models\Negocio;
use App\Servicios\Piloto;
use App\Servicios\Respaldos;
use App\Servicios\Suscripciones;
use App\Servicios\TipoCambioBcb;
use App\Support\PlanComercial;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('autonexo:cohorte {ids* : IDs de negocios del piloto, separados por espacios}', function (Piloto $piloto) {
    $ids = collect($this->argument('ids'));
    if ($ids->contains(fn ($id) => ! preg_match('/^[1-9]\d{0,17}$/', $id)) || $ids->duplicates()->isNotEmpty()) {
        $this->error('Usa IDs positivos sin repetir.');

        return 1;
    }
    $negocios = Negocio::whereKey($ids->all())->get();
    if ($negocios->count() !== $ids->count()) {
        $this->error('Hay IDs desconocidos. Revisa la cohorte.');

        return 1;
    }
    $datos = $piloto->cohorte($negocios);
    $filas = [];
    foreach ($datos['indicadores'] as [$nombre, $n, $total, $signo, $meta]) {
        $tasa = $total ? 100 * $n / $total : null;
        $cumple = $signo === '≥' ? $tasa >= $meta : $tasa <= $meta;
        $filas[] = [$nombre, "$n/$total", $total ? number_format($tasa, 2, ',', '.').' %' : 'Sin dato',
            "$signo $meta %", $total ? ($cumple ? 'Cumple' : 'Pendiente') : 'Sin evaluar'];
    }
    $this->table(['Indicador', 'Casos', 'Resultado', 'Meta', 'Estado'], $filas);
    $this->info('Negocios que aún no completaron 30 días: '.$datos['abiertos']);
    $this->line('Solo periodos completos. Excluye las demos al seleccionar la cohorte. Los planes indican vigencia, no pagos bancarios.');
})->purpose('Evaluar el piloto sin mostrar identidades ni modificar datos');

Artisan::command('autonexo:plan {negocio? : ID del negocio} {plan? : basico o estandar}', function (Suscripciones $servicio) {
    $id = $this->argument('negocio');
    if ($id !== null && ! ctype_digit($id)) {
        $this->error('Escribe el ID numérico del negocio.');

        return 1;
    }

    $negocios = Negocio::when($id !== null, fn ($q) => $q->whereKey($id))
        ->withCount(['usuarios', 'stock'])->orderBy('id')->get();
    if ($negocios->isEmpty()) {
        $this->error('No se encontró el negocio.');

        return 1;
    }

    $this->table(['ID', 'Negocio', 'Plan', 'Hasta', 'Usuarios', 'Stock'], $negocios->map(fn ($n) => [
        $n->id, $n->nombre, $n->plan->nombre(), $n->plan_fin->format('d/m/Y'), $n->usuarios_count, $n->stock_count,
    ]));
    if ($this->argument('plan') === null) {
        return 0;
    }

    $plan = PlanComercial::tryFrom($this->argument('plan'));
    if (! $plan || $plan === PlanComercial::Piloto) {
        $this->error('Elige basico o estandar. El piloto es único y el Pro todavía no está disponible.');

        return 1;
    }

    $negocio = $negocios->first();
    if ($negocio->usuarios_count > $plan->usuarios() || $negocio->stock_count > $plan->stock()) {
        $this->warn('El negocio supera algún cupo. Conservará sus datos y solo podrá hacer altas donde tenga espacio.');
    }
    $accion = $negocio->plan === $plan && $negocio->planVigente() ? 'Extender un mes' : 'Activar desde hoy por un mes';
    if (! $this->confirm("¿{$accion} el plan {$plan->nombre()} de Bs {$plan->tarifa()} para {$negocio->nombre}?")) {
        $this->info('Sin cambios.');

        return 0;
    }

    $actualizado = $servicio->asignar($negocio, $plan);
    $this->info('Plan '.$plan->nombre().' vigente hasta el '.$actualizado->plan_fin->format('d/m/Y').' inclusive.');

    return 0;
})->purpose('Consultar planes o asignar y renovar un mes por negocio, sin efectuar cobros');

/*
 * PBI-21: respaldo diario (requiere el programador de Laravel: php artisan schedule:work).
 * También se puede generar a mano desde la pantalla Respaldos.
 */
Schedule::command('backup:run --disable-notifications')->dailyAt('23:30');
Schedule::command('backup:clean --disable-notifications')->dailyAt('23:45');

Artisan::command('autonexo:tipo-cambio {--consultar : Solo mostrar la cotización del BCB}', function (TipoCambioBcb $bcb) {
    if ($this->option('consultar')) {
        $valor = $bcb->consultar(\Carbon\CarbonImmutable::today());
        if ($valor !== null) {
            $this->info('BCB '.today()->format('d/m/Y')." · {$valor} Bs/USD");

            return 0;
        }
    } else {
        $cantidad = $bcb->actualizar();
        if ($cantidad !== null) {
            $this->info("Negocios con tipo de cambio nuevo: {$cantidad}");

            return 0;
        }
    }

    $this->warn('El BCB no devolvió una cotización oficial válida para hoy. Puedes ingresarla en Cobros.');

    return 1;
})->purpose('Registrar el tipo de cambio oficial del BCB en los negocios que aún no tienen el de hoy');

Schedule::command('autonexo:tipo-cambio')->hourly()->withoutOverlapping(10);

/*
 * Deja la base con los datos de demostración, lista para presentar.
 * BORRA todos los datos actuales, por eso pide confirmación.
 *
 *   php artisan autonexo:demo
 */
Artisan::command('autonexo:demo {--force : No pide confirmación}', function () {
    if (! app()->environment(['local', 'testing'])) {
        $this->error('La demostración solo está disponible en entornos locales y de prueba.');

        return 1;
    }

    $this->warn('Esto BORRA todos los datos de la base «'.config('database.connections.pgsql.database').'» y carga los de demostración.');

    if (! $this->option('force') && ! $this->confirm('¿Continuar?')) {
        $this->info('Cancelado; no se borró nada.');

        return 0;
    }

    $this->call('migrate:fresh', ['--seed' => true, '--force' => true]);

    $this->newLine();
    $this->info('Demo lista. Entra en http://localhost:8000 con cualquiera de estos usuarios (contraseña: password):');
    $this->table(['Rol', 'Correo'], [
        ['Dueño', 'dueno@autonexo.test'],
        ['Cajero', 'cajero@autonexo.test'],
        ['Vendedor', 'vendedor@autonexo.test'],
        ['Almacenero', 'almacen@autonexo.test'],
    ]);

    return 0;
})->purpose('Reinicia la base con los datos de demostración (borra todo)');

/*
 * PBI-21 (CA-21): prueba la restauración del último respaldo en una base limpia
 * y compara conteos y saldos con la base actual.
 *
 *   php artisan autonexo:probar-restauracion
 */
Artisan::command('autonexo:probar-restauracion {--generar : Genera un respaldo nuevo antes de probar} {--conservar : No borra la base restaurada}', function (Respaldos $respaldos) {
    if (config('backup.backup.destination.disks.0') !== 'local') {
        $this->error('Descarga el ZIP y comprueba la restauración en una base local aislada.');

        return 1;
    }
    if ($this->option('generar')) {
        $this->info('Generando respaldo…');
        $r = $respaldos->generar();
        if (! $r->exitoso()) {
            $this->error('El respaldo falló: '.$r->mensaje);

            return 1;
        }
        $this->line("Respaldo listo: {$r->archivo} ({$r->tamano()})");
    }

    $this->info('Restaurando el último respaldo en la base '.Respaldos::BASE_DE_PRUEBA.'…');
    $resultado = $respaldos->probarRestauracion((bool) $this->option('conservar'));

    $this->table(
        ['Dato', 'Base actual', 'Base restaurada', ''],
        collect($resultado['original'])->map(fn ($valor, $dato) => [
            $dato, $valor, $resultado['restaurada'][$dato] ?? '—', $valor === ($resultado['restaurada'][$dato] ?? null) ? 'OK' : 'DIFERENTE',
        ])->values()->all(),
    );

    if ($resultado['coincide']) {
        $this->info("Restauración verificada: {$resultado['archivo']} reproduce los mismos conteos y saldos.");

        return 0;
    }

    $this->error('La base restaurada no coincide con la actual.');

    return 1;
})->purpose('Prueba que el último respaldo se restaura con los mismos conteos y saldos');
