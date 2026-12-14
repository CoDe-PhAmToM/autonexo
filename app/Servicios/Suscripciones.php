<?php

namespace App\Servicios;

use App\Models\Bitacora;
use App\Models\Negocio;
use App\Support\PlanComercial;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Suscripciones
{
    /** Serializa las altas y los cambios de plan del mismo negocio hasta guardar el registro. */
    public function altaUsuario(callable $guardar): mixed
    {
        return $this->alta(true, $guardar);
    }

    public function altaVehiculo(callable $guardar): mixed
    {
        return $this->alta(false, $guardar);
    }

    private function alta(bool $usuario, callable $guardar): mixed
    {
        return DB::transaction(function () use ($usuario, $guardar) {
            $negocio = Negocio::lockForUpdate()->findOrFail(auth()->user()->negocio_id);
            if (! $negocio->planVigente()) {
                throw ValidationException::withMessages(['plan' => $negocio->avisoPlan()]);
            }

            $limite = $usuario ? $negocio->plan->usuarios() : $negocio->plan->stock();
            if ($limite !== null && ($usuario ? $negocio->usuarios() : $negocio->stock())->count() >= $limite) {
                $tipo = $usuario ? 'usuarios' : 'vehículos en stock';
                throw ValidationException::withMessages([
                    'plan' => "El plan {$negocio->plan->nombre()} admite hasta {$limite} {$tipo}. No quedan cupos disponibles.",
                ]);
            }

            return $guardar();
        });
    }

    public function asignar(Negocio $actual, PlanComercial $plan): Negocio
    {
        if ($plan === PlanComercial::Piloto) {
            throw new \InvalidArgumentException('La prueba piloto solo se activa al crear el negocio.');
        }

        return DB::transaction(function () use ($actual, $plan) {
            $negocio = Negocio::lockForUpdate()->findOrFail($actual->id);
            $campos = ['plan', 'plan_inicio', 'plan_fin'];
            $antes = $negocio->getRawOriginal();
            $renovar = $negocio->plan === $plan && $negocio->planVigente();
            if (! $renovar) {
                $negocio->plan_inicio = today();
            }
            $negocio->plan = $plan;
            // El último día está incluido. Una renovación anticipada respeta los días ya pagados.
            $inicioMes = $renovar ? $negocio->plan_fin->addDay() : $negocio->plan_inicio;
            $negocio->plan_fin = $inicioMes->addMonthNoOverflow()->subDay();
            $negocio->save();

            Bitacora::create([
                'negocio_id' => $negocio->id,
                'auditable_type' => $negocio->getMorphClass(),
                'auditable_id' => $negocio->id,
                'accion' => 'actualizado',
                'motivo' => $renovar ? 'Renovación de plan por consola' : 'Asignación de plan por consola',
                'cambios' => collect($campos)->mapWithKeys(fn ($campo) => [$campo => [
                    'antes' => $antes[$campo], 'despues' => $negocio->getRawOriginal($campo),
                ]])->all(),
            ]);

            return $negocio;
        });
    }
}
