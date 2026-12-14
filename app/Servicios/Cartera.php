<?php

namespace App\Servicios;

use App\Models\Cobro;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PBI-08 (CA-08): la cartera suma los saldos pendientes confirmados y los clasifica por
 * tramos de antigüedad; los QR por confirmar se muestran aparte.
 *
 * Los saldos salen de cuotas.monto - cuotas.pagado, y "pagado" solo incluye cobros
 * confirmados y no anulados (ver Cobros::recalcular), así que un QR pendiente no descuenta.
 * Se calcula con SQL agregado para que sea rápido aun con miles de cuotas.
 */
final class Cartera
{
    public const TRAMOS = [
        'por_vencer' => 'Por vencer',
        'd1_30' => '1 a 30 días',
        'd31_60' => '31 a 60 días',
        'd61_mas' => 'Más de 60 días',
    ];

    /**
     * Totales por moneda y tramo, en texto con 2 decimales.
     *
     * @return array<string, array{total:string, vencido:string, tramos: array<string,string>, cuotas:int}>  clave: USD | BOB
     */
    public function resumen(int $negocioId): array
    {
        $filas = DB::select(<<<'SQL'
            SELECT v.moneda,
                   CASE
                       WHEN c.vencimiento >= CAST(:hoy AS date) THEN 'por_vencer'
                       WHEN CAST(:hoy AS date) - c.vencimiento <= 30 THEN 'd1_30'
                       WHEN CAST(:hoy AS date) - c.vencimiento <= 60 THEN 'd31_60'
                       ELSE 'd61_mas'
                   END AS tramo,
                   SUM(c.monto - c.pagado) AS saldo,
                   COUNT(*) AS cuotas
            FROM cuotas c
            JOIN ventas v ON v.id = c.venta_id
            WHERE c.negocio_id = :negocio AND c.monto > c.pagado
            GROUP BY v.moneda, tramo
        SQL, ['hoy' => today()->toDateString(), 'negocio' => $negocioId]);

        $resumen = [];
        foreach ($filas as $fila) {
            $resumen[$fila->moneda] ??= ['tramos' => array_fill_keys(array_keys(self::TRAMOS), 0), 'cuotas' => 0];
            $resumen[$fila->moneda]['tramos'][$fila->tramo] = CalculadoraDePlan::aCentavos((string) $fila->saldo);
            $resumen[$fila->moneda]['cuotas'] += (int) $fila->cuotas;
        }

        foreach ($resumen as $moneda => $datos) {
            $total = array_sum($datos['tramos']);
            $vencido = $total - $datos['tramos']['por_vencer'];
            $resumen[$moneda] = [
                'total' => CalculadoraDePlan::aTexto($total),
                'vencido' => CalculadoraDePlan::aTexto($vencido),
                'tramos' => array_map([CalculadoraDePlan::class, 'aTexto'], $datos['tramos']),
                'cuotas' => $datos['cuotas'],
            ];
        }

        ksort($resumen); // BOB antes que USD; la vista muestra USD primero

        return $resumen;
    }

    /**
     * Compradores con cuotas vencidas, del más atrasado al menos atrasado.
     *
     * @return Collection<int, object>
     */
    public function enMora(int $negocioId): Collection
    {
        return $this->consultaMora($negocioId)->get();
    }

    public function paginaEnMora(int $negocioId): LengthAwarePaginator
    {
        return $this->consultaMora($negocioId)->paginate(25);
    }

    private function consultaMora(int $negocioId): Builder
    {
        $hoy = today()->toDateString();
        // Agrupar por venta antes de sumar los datos del comprador y el vehículo.
        $vencidas = DB::table('cuotas')
            ->where('negocio_id', $negocioId)
            ->whereColumn('monto', '>', 'pagado')
            ->where('vencimiento', '<', $hoy)
            ->groupBy('venta_id')
            ->selectRaw('venta_id, COUNT(*) AS cuotas_vencidas, SUM(monto - pagado) AS saldo_vencido')
            ->selectRaw('CAST(? AS date) - MIN(vencimiento) AS dias_atraso', [$hoy]);

        return DB::query()->fromSub($vencidas, 'm')
            ->join('ventas as v', 'v.id', '=', 'm.venta_id')
            ->join('compradores as co', 'co.id', '=', 'v.comprador_id')
            ->join('vehiculos as ve', 've.id', '=', 'v.vehiculo_id')
            ->where('v.negocio_id', $negocioId)
            ->where('co.negocio_id', $negocioId)
            ->where('ve.negocio_id', $negocioId)
            ->select('m.*', 'v.moneda', 'co.nombre', 'co.ci', 'co.telefono', 've.marca', 've.modelo', 've.anio', 've.placa')
            ->orderByDesc('m.dias_atraso')->orderBy('m.venta_id');
    }

    /**
     * PBI-09 (CA-09): cuotas impagas desde el día siguiente a su vencimiento, la más antigua primero.
     * Una cuota pagada no aparece.
     *
     * @return array{total:int, cuotas: Collection<int, \App\Models\Cuota>}
     */
    public function cuotasVencidas(int $limite = 8): array
    {
        $consulta = \App\Models\Cuota::query()
            ->whereDate('vencimiento', '<', today())
            ->whereColumn('pagado', '<', 'monto');

        return [
            'total' => (clone $consulta)->count(),
            'cuotas' => $consulta->with('venta.comprador', 'venta.vehiculo')->orderBy('vencimiento')->limit($limite)->get(),
        ];
    }

    /** CA-08: los QR por confirmar se muestran aparte (no forman parte de lo cobrado). */
    public function qrPorConfirmar(): Collection
    {
        return Cobro::with('venta.comprador')
            ->where('estado', 'por_confirmar')
            ->whereNull('anulado_at')
            ->oldest('id')
            ->get();
    }
}
