<?php

namespace App\Servicios;

use App\Models\Negocio;
use App\Models\TipoCambio;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class TipoCambioBcb
{
    public const TABLA = 'https://www.bcb.gob.bo/librerias/indicadores/otras/ultimo.php';

    /** Retorna la cantidad de negocios actualizados, o null si falta una cotización válida. */
    public function actualizar(?int $negocioId = null): ?int
    {
        $hoy = CarbonImmutable::today();
        $pendientes = Negocio::query()
            ->when($negocioId !== null, fn ($q) => $q->whereKey($negocioId))
            ->whereNotIn('id', TipoCambio::select('negocio_id')->where('fecha', $hoy->toDateString()))
            ->pluck('id');

        if ($pendientes->isEmpty()) {
            return 0;
        }

        $valor = $this->consultar($hoy);
        if ($valor === null || ! $hoy->isToday()) {
            return null;
        }

        // El índice único por negocio y fecha protege el valor manual si se guardó durante la consulta.
        $ahora = now();

        return TipoCambio::query()->insertOrIgnore($pendientes->map(fn ($id) => [
            'negocio_id' => $id,
            'fecha' => $hoy->toDateString(),
            'valor' => $valor,
            'fuente' => 'BCB · Tipo de Cambio Oficial',
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ])->all());
    }

    public function consultar(CarbonImmutable $fecha): ?string
    {
        $peticion = Http::connectTimeout(3)->timeout(6)->withoutRedirecting();
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            $peticion->withOptions(['curl' => [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]]);
        }
        try {
            $respuesta = $peticion->get(self::TABLA);
        } catch (ConnectionException) {
            return null;
        }
        if (! $respuesta->ok() || blank($respuesta->body())) {
            return null;
        }

        $documento = new DOMDocument;
        if (! $documento->loadHTML($respuesta->body(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return null;
        }

        $texto = preg_replace('/\s+/u', ' ', mb_strtoupper($documento->textContent));
        $mes = mb_strtoupper($fecha->locale('es')->monthName);
        $dia = $fecha->day;
        if (! preg_match("/TABLA DE COTIZACIONES DEL 0?{$dia} DE {$mes} DE {$fecha->year}\b/u", $texto)) {
            return null;
        }

        // En la misma página hay otras tablas en USD, incluidas las de metales.
        $xpath = new DOMXPath($documento);
        $celdas = $xpath->query("//table[.//th[contains(., 'Tipo de Cambio Oficial')]]//tr[td[3][normalize-space()='USD']]/td[4]");
        if ($celdas->length !== 1) {
            return null;
        }

        $valor = str_replace(',', '.', trim($celdas->item(0)->textContent));
        if (! preg_match('/^\d{1,4}\.\d{1,4}$/D', $valor) || ! preg_match('/[1-9]/', $valor)) {
            return null;
        }

        return $valor;
    }
}
