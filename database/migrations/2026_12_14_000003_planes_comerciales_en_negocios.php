<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('negocios', function (Blueprint $table) {
            $table->enum('plan', ['piloto', 'basico', 'estandar'])->default('piloto');
            $table->date('plan_inicio')->default(DB::raw('CURRENT_DATE'));
            $table->date('plan_fin')->default(DB::raw('(CURRENT_DATE + 29)'));
        });

        // El piloto de los negocios existentes empieza hoy en la zona horaria de la aplicación.
        DB::table('negocios')->update(['plan_inicio' => today(), 'plan_fin' => today()->addDays(29)]);
        DB::statement('ALTER TABLE negocios ADD CONSTRAINT vigencia_plan CHECK (plan_fin >= plan_inicio)');
    }

    public function down(): void
    {
        Schema::table('negocios', fn (Blueprint $table) => $table->dropColumn(['plan', 'plan_inicio', 'plan_fin']));
    }
};
