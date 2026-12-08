<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $conn = Schema::connection('tenant');

        if ($conn->hasTable('periodos_academicos')) {
            DB::connection('tenant')->table('periodos_academicos')
                ->where('anio', 2026)
                ->where('semestre', 2)
                ->whereDate('fecha_fin', '>', '2026-12-05')
                ->update([
                    'fecha_fin' => '2026-12-05',
                    'activo' => false,
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        // No revertir automáticamente para no reabrir el período finalizado el 2026-12-05
    }
};
