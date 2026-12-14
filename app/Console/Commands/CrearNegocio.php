<?php

namespace App\Console\Commands;

use App\Servicios\AltaNegocio;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

final class CrearNegocio extends Command
{
    protected $signature = 'autonexo:negocio';

    protected $description = 'Crear un negocio con su dueño sin abrir el registro público';

    public function handle(AltaNegocio $alta): int
    {
        $validador = Validator::make([
            'negocio' => trim((string) $this->ask('Nombre del negocio')),
            'name' => trim((string) $this->ask('Nombre del dueño')),
            'email' => mb_strtolower(trim((string) $this->ask('Correo del dueño'))),
            'password' => $this->secret('Contraseña de al menos 12 caracteres', false),
            'password_confirmation' => $this->secret('Repite la contraseña', false),
        ], [
            'negocio' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(12)],
        ], [], ['name' => 'nombre', 'email' => 'correo', 'password' => 'contraseña']);

        if ($validador->fails()) {
            $this->error(implode(PHP_EOL, $validador->errors()->all()));

            return self::FAILURE;
        }

        if ($this->confirm('¿Crear el negocio y activar los 30 días de prueba?')) {
            $dueno = $alta->crear($validador->validated());
            $this->info("Negocio #{$dueno->negocio_id} creado. El dueño ya puede iniciar sesión.");
        }

        return self::SUCCESS;
    }
}
