<?php

namespace App\Servicios;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Autoriza S3 como la cuenta técnica limitada por RLS a los dos buckets privados. */
final class SesionStorage
{
    public function token(array $disco): string
    {
        $ref = $disco['key'];
        $cuenta = config('services.supabase_storage');
        if (! preg_match('/^[a-z0-9]{20}$/D', (string) $ref)
            || $disco['endpoint'] !== "https://{$ref}.storage.supabase.co/storage/v1/s3"
            || blank($cuenta['password'])) {
            throw new RuntimeException('Revisa la configuración de Supabase Storage.');
        }

        $clave = 'storage:jwt:'.hash_hmac('sha256', $ref.$cuenta['email'].$cuenta['password'], config('app.key'));
        if ($cifrado = Cache::get($clave)) {
            return Crypt::decryptString($cifrado);
        }

        return Cache::lock($clave.':renovar', 20)->block(15, function () use ($clave, $cuenta, $disco, $ref) {
            if ($cifrado = Cache::get($clave)) {
                return Crypt::decryptString($cifrado);
            }

            $respuesta = Http::withHeaders(['apikey' => $disco['secret']])
                ->withoutRedirecting()->timeout(12)->acceptJson()
                ->post("https://{$ref}.supabase.co/auth/v1/token?grant_type=password", $cuenta);
            $jwt = $respuesta->json('access_token');
            $duracion = (int) $respuesta->json('expires_in');
            if (! $respuesta->successful() || ! is_string($jwt) || $jwt === '' || $duracion <= 120) {
                throw new RuntimeException('No se pudo iniciar la sesión privada de almacenamiento.');
            }
            Cache::put($clave, Crypt::encryptString($jwt), $duracion - 120);

            return $jwt;
        });
    }
}
