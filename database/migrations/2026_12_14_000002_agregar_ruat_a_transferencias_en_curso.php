<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Cada trámite conserva el orden, las fechas y los responsables ya registrados.
        DB::statement(<<<'SQL'
            INSERT INTO transferencia_pasos (transferencia_id, orden, clave, nombre, created_at, updated_at)
            SELECT t.id, COALESCE(MAX(p.orden), 0) + 1, 'ruat', 'Registro en el RUAT', NOW(), NOW()
            FROM transferencias t
            LEFT JOIN transferencia_pasos p ON p.transferencia_id = t.id
            WHERE t.estado = 'en_curso'
            GROUP BY t.id
            HAVING COUNT(*) FILTER (WHERE p.clave = 'ruat') = 0
        SQL);
    }

    public function down(): void
    {
        // Los registros ya completados forman parte del historial del trámite.
        DB::table('transferencia_pasos')->where('clave', 'ruat')->whereNull('fecha')->delete();
    }
};
