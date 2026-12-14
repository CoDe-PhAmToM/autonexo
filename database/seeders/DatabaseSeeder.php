<?php

namespace Database\Seeders;

use App\Models\Negocio;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Database\Seeder;

/**
 * Datos de demostración: un negocio con un usuario por rol.
 * Contraseña de prueba de todos: "password" (solo para la demo local).
 *
 *   php artisan db:seed
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('La carga de demostración está deshabilitada en este entorno.');
        }

        $negocio = Negocio::firstOrCreate(
            ['nombre' => 'Automotores Illimani (demo)'],
            ['nit' => '4589217', 'ciudad' => 'El Alto', 'telefono' => '71234567'],
        );

        $usuarios = [
            Roles::DUENO => ['Fernando Quispe', 'dueno@autonexo.test'],
            Roles::CAJERO => ['Rosa Mamani', 'cajero@autonexo.test'],
            Roles::VENDEDOR => ['Luis Condori', 'vendedor@autonexo.test'],
            Roles::ALMACENERO => ['Marco Choque', 'almacen@autonexo.test'],
        ];

        foreach ($usuarios as $rol => [$nombre, $correo]) {
            $user = User::firstOrCreate(
                ['email' => $correo],
                ['negocio_id' => $negocio->id, 'name' => $nombre, 'password' => 'password', 'email_verified_at' => now()],
            );
            $user->syncRoles([$rol]);
        }

        $this->call(VehiculosDemoSeeder::class);

        // Las ventas de demostración se registran a nombre del vendedor demo.
        auth()->setUser(User::where('email', 'vendedor@autonexo.test')->first());
        $this->call(VentasDemoSeeder::class);
        $this->call(MetricasDemoSeeder::class);
    }
}
