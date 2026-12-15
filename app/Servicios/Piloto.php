<?php

namespace App\Servicios;

use App\Models\Bitacora;
use App\Models\Cobro;
use App\Models\MetricaUso;
use App\Models\Negocio;
use App\Models\Venta;
use App\Support\PlanComercial;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class Piloto
{
    /** El alta original permanece fija aunque cambie el plan comercial. */
    public function progreso(Negocio $negocio): array
    {
        $inicio = $negocio->created_at->toImmutable()->startOfDay();
        $limite = $inicio->addDays(PlanComercial::DIAS_PILOTO);
        $ventas = Venta::where('negocio_id', $negocio->id)->where('tipo', 'credito')
            ->where('created_at', '>=', $inicio)->where('created_at', '<', $limite);
        $pasos = [
            'Registrar una venta a crédito' => $ventas->exists(),
            'Confirmar un cobro de esa venta' => $this->cobros($negocio, $inicio, $limite)
                ->whereIn('venta_id', $ventas->select('id'))
                ->where(fn ($q) => $q->where('medio', 'efectivo')->orWhere('confirmado_at', '<', $limite))
                ->exists(),
            'Consultar la cartera' => MetricaUso::where('negocio_id', $negocio->id)
                ->where('evento', 'cartera_consultada')
                ->where('fecha', '>=', $inicio->toDateString())
                ->where('fecha', '<', $limite->toDateString())->exists(),
        ];

        return [
            'inicio' => $inicio, 'fin' => $limite->subDay(), 'pasos' => $pasos,
            'activo' => ! in_array(false, $pasos, true), 'cerrado' => today()->gte($limite),
        ];
    }

    private function cobros(Negocio $negocio, CarbonImmutable $inicio, CarbonImmutable $limite): Builder
    {
        return Cobro::where('negocio_id', $negocio->id)
            ->where('created_at', '>=', $inicio)->where('created_at', '<', $limite)
            ->where('estado', 'confirmado')->whereNull('anulado_at')->where('medio', '!=', 'carga_inicial');
    }

    /** Solo para consola. La cohorte es una lista explícita de negocios del mismo piloto. */
    public function cohorte(iterable $negocios): array
    {
        $mes = CarbonImmutable::today()->startOfMonth()->subMonth();
        $altas = $activados = $cobros = $enDia = $suscritos = $bajas = $abiertos = 0;
        foreach ($negocios as $negocio) {
            $p = $this->progreso($negocio);
            if ($p['cerrado']) {
                $altas++;
                $activados += (int) $p['activo'];
            } else {
                $abiertos++;
            }
            $fin = $p['inicio']->addWeeks(4);
            if (today()->gte($fin)) {
                $registro = $this->cobros($negocio, $p['inicio'], $fin)
                    ->selectRaw('count(*) as total, count(*) filter (where fecha_pago = created_at::date) as en_dia')->first();
                $cobros += $registro->total;
                $enDia += $registro->en_dia;
            }

            // La bitácora conserva las vigencias anteriores aunque haya renovaciones posteriores.
            $planes = Bitacora::where('negocio_id', $negocio->id)
                ->where('auditable_type', $negocio->getMorphClass())->where('auditable_id', $negocio->id)
                ->whereNotNull('cambios->plan->despues')->orderByDesc('id')->pluck('cambios');
            $vigente = static function (CarbonImmutable $fecha) use ($planes): bool {
                $dia = $fecha->toDateString();
                foreach ($planes as $cambio) {
                    if ($cambio['plan_inicio']['despues'] <= $dia) {
                        return $cambio['plan_fin']['despues'] >= $dia
                            && $cambio['plan']['despues'] !== PlanComercial::Piloto->value;
                    }
                }

                return false;
            };
            if ($vigente($mes->subDay())) {
                $suscritos++;
                $bajas += (int) ! $vigente($mes->endOfMonth());
            }
        }

        return [
            'abiertos' => $abiertos,
            'indicadores' => [
                ['Activación en 30 días', $activados, $altas, '≥', 70],
                ['Registro en el día (4 semanas)', $enDia, $cobros, '≥', 80],
                ['Abandono de planes de pago '.$mes->format('m/Y'), $bajas, $suscritos, '≤', 4],
            ],
        ];
    }
}
