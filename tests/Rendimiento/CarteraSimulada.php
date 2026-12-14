<?php

namespace Tests\Rendimiento;

use App\Models\Negocio;
use Illuminate\Support\Facades\DB;

/** PR-08. Un negocio con 1.000 ventas de 20 cuotas, mitad en cada moneda. */
final class CarteraSimulada
{
    public static function cargar(Negocio $negocio): void
    {
        $db = DB::selectOne('SELECT current_database() AS nombre')->nombre;
        if (! app()->environment('testing') || ! preg_match('/^autonexo_(test|pr08_[a-f0-9]{16})$/D', $db)) {
            throw new \RuntimeException('La cartera simulada requiere una base de pruebas.');
        }

        DB::transaction(function () use ($negocio) {
            DB::insert(<<<'SQL'
                INSERT INTO compradores (negocio_id, nombre, ci)
                SELECT ?, 'Cliente PR08 ' || lpad(i::text, 4, '0'), i::text
                FROM generate_series(1, 1000) AS i
            SQL, [$negocio->id]);
            DB::insert(<<<'SQL'
                INSERT INTO vehiculos (negocio_id, chasis, marca, modelo, anio, costo_usd, precio_usd, estado)
                SELECT ?, 'PR08VIN' || i, 'Auto', 'Simulado', 2022, 8000, 10000, 'vendido'
                FROM generate_series(1, 1000) AS i
            SQL, [$negocio->id]);
            DB::insert(<<<'SQL'
                INSERT INTO ventas (negocio_id, vehiculo_id, comprador_id, tipo, moneda, precio, inicial, numero_cuotas, fecha_venta)
                SELECT co.negocio_id, ve.id, co.id, 'credito',
                       CASE WHEN co.ci::int % 2 = 0 THEN 'BOB' ELSE 'USD' END,
                       CASE WHEN co.ci::int % 2 = 0 THEN 70000 ELSE 10000 END, 0, 20, ?
                FROM compradores co
                JOIN vehiculos ve ON ve.negocio_id = co.negocio_id AND ve.chasis = 'PR08VIN' || co.ci
                WHERE co.negocio_id = ? ORDER BY co.ci::int
            SQL, [today()->subDays(195)->toDateString(), $negocio->id]);
            // Dos pagadas, una con abono del 50 %, tres vencidas sin pagar y catorce futuras.
            DB::insert(<<<'SQL'
                INSERT INTO cuotas (negocio_id, venta_id, numero, vencimiento, monto, pagado)
                SELECT v.negocio_id, v.id, n, CAST(? AS date) - 195 + n * 30, v.precio / 20,
                       CASE WHEN n <= 2 THEN v.precio / 20 WHEN n = 3 THEN v.precio / 40 ELSE 0 END
                FROM ventas v CROSS JOIN generate_series(1, 20) AS n
                WHERE v.negocio_id = ?
            SQL, [today()->toDateString(), $negocio->id]);
            if (DB::table('cuotas')->where('negocio_id', $negocio->id)->count() !== 20000) {
                throw new \RuntimeException('La prueba requiere exactamente 20.000 cuotas.');
            }
        });
    }
}
