<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // El disparador solo lanza una excepción. No necesita buscar objetos del usuario.
        DB::statement('ALTER FUNCTION bitacora_inmutable() SET search_path = pg_catalog');
    }

    public function down(): void
    {
        DB::statement('ALTER FUNCTION bitacora_inmutable() RESET search_path');
    }
};
