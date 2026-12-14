<?php

namespace App\Servicios;

use App\Models\Negocio;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Support\Facades\DB;

final class AltaNegocio
{
    /** @param array{negocio:string,name:string,email:string,password:string} $datos */
    public function crear(array $datos): User
    {
        return DB::transaction(function () use ($datos) {
            $negocio = Negocio::create(['nombre' => $datos['negocio']]);
            $dueno = $negocio->usuarios()->create([
                'name' => $datos['name'],
                'email' => $datos['email'],
                'password' => $datos['password'], // El modelo aplica el cast hashed.
            ]);
            $dueno->assignRole(Roles::DUENO);

            return $dueno;
        });
    }
}
