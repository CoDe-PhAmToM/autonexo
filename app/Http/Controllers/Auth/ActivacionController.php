<?php

namespace App\Http\Controllers\Auth;

use App\Models\Negocio;
use App\Models\User;
use App\Servicios\AltaNegocio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class ActivacionController
{
    private function comprobar(): void
    {
        abort_unless(strlen((string) config('app.activacion')) >= 32
            && ! config('app.registro_publico') && ! User::exists() && ! Negocio::exists(), 404);
    }

    public function mostrar(): View
    {
        $this->comprobar();

        return view('activar');
    }

    public function crear(Request $request, AltaNegocio $alta): RedirectResponse
    {
        $this->comprobar();
        // Laravel excluye current_password de la sesión si falla la validación.
        abort_unless(is_string($request->input('current_password'))
            && hash_equals(config('app.activacion'), $request->input('current_password')), 403);

        $datos = $request->validate([
            'negocio' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'lowercase', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'max:72', 'confirmed', 'different:current_password'],
        ]);

        DB::transaction(function () use ($datos, $alta) {
            // Serializa dos envíos simultáneos incluso si Render tiene dos instancias.
            DB::statement('LOCK TABLE negocios IN SHARE ROW EXCLUSIVE MODE');
            $this->comprobar();
            $alta->crear($datos);
        });

        return redirect()->route('login')->with('status', 'Cuenta creada. Inicia sesión con tu correo y contraseña.');
    }
}
