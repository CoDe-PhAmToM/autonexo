<?php

namespace App\Http\Controllers;

use App\Servicios\Respaldos;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

final class RespaldoProgramado
{
    public function __invoke(Request $request, Respaldos $respaldos): Response
    {
        $clave = (string) config('app.tarea_respaldo');
        abort_unless(strlen($clave) >= 32 && hash_equals($clave, (string) $request->bearerToken())
            && config('backup.backup.destination.disks.0') === 'respaldos', 404);

        // La copia de las 23:30 y un reintento pasada la medianoche pertenecen al mismo ciclo.
        $inicio = now()->setTime(23, 30);
        if ($inicio->isFuture()) {
            $inicio->subDay();
        }
        $marca = 'respaldo-programado:'.$inicio->toDateString();
        if (! Cache::add($marca, true, now()->addMinutes(10))) {
            return response()->noContent();
        }

        try {
            abort_unless($respaldos->generar()->exitoso(), 503);
            abort_unless(Artisan::call('backup:clean', ['--disable-notifications' => true]) === 0, 503);
            Cache::put($marca, true, now()->addDay());
        } catch (\Throwable $error) {
            Cache::forget($marca);
            throw $error;
        }

        return response()->noContent();
    }
}
