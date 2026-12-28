<?php

namespace Tests\Unit;

use App\Services\TodasClasesService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Tests\TestCase;

class TodasClasesServiceTest extends TestCase
{
    public function test_clasificar_bloque_prioriza_realizada_sobre_no_registrada(): void
    {
        $bloque = new Collection([
            ['estado' => 'No Registrada', 'fecha' => '2026-10-10', 'hora_fin' => '10:00:00'],
            ['estado' => 'Realizada', 'fecha' => '2026-10-10', 'hora_fin' => '11:00:00'],
        ]);

        $estado = TodasClasesService::clasificarBloqueCumplimiento($bloque, Carbon::parse('2026-10-12 12:00:00'));

        $this->assertSame('Realizada', $estado);
    }

    public function test_clasificar_bloque_prioriza_recuperada_y_justificada(): void
    {
        $bloqueRecuperada = new Collection([
            ['estado' => 'No Registrada', 'fecha' => '2026-10-10', 'hora_fin' => '10:00:00'],
            ['estado' => 'Recuperada', 'fecha' => '2026-10-10', 'hora_fin' => '11:00:00'],
        ]);
        $bloqueJustificada = new Collection([
            ['estado' => 'No Registrada', 'fecha' => '2026-10-10', 'hora_fin' => '10:00:00'],
            ['estado' => 'Feriado/Justificado', 'fecha' => '2026-10-10', 'hora_fin' => '11:00:00'],
        ]);

        $ahora = Carbon::parse('2026-10-12 12:00:00');

        $this->assertSame('Recuperada', TodasClasesService::clasificarBloqueCumplimiento($bloqueRecuperada, $ahora));
        $this->assertSame('Justificada', TodasClasesService::clasificarBloqueCumplimiento($bloqueJustificada, $ahora));
    }

    public function test_clasificar_bloque_pendiente_de_recuperacion_futura_vs_vencida(): void
    {
        $ahora = Carbon::parse('2026-10-12 12:00:00');

        $bloqueFuturo = new Collection([
            ['estado' => 'Pendiente de Recuperación', 'fecha' => '2026-10-12', 'hora_fin' => '14:00:00'],
        ]);
        $bloqueVencido = new Collection([
            ['estado' => 'Pendiente de Recuperación', 'fecha' => '2026-10-12', 'hora_fin' => '10:00:00'],
        ]);

        $this->assertSame('Planificada', TodasClasesService::clasificarBloqueCumplimiento($bloqueFuturo, $ahora));
        $this->assertSame('Pendiente de Recuperación', TodasClasesService::clasificarBloqueCumplimiento($bloqueVencido, $ahora));
    }

    public function test_clasificar_bloque_planificada_y_no_registrada(): void
    {
        $ahora = Carbon::parse('2026-10-12 12:00:00');

        $bloquePlanificada = new Collection([
            ['estado' => 'Planificada', 'fecha' => '2026-10-12', 'hora_fin' => '14:00:00'],
        ]);
        $bloqueNoRegistrada = new Collection([
            ['estado' => 'No Registrada', 'fecha' => '2026-10-10', 'hora_fin' => '10:00:00'],
        ]);

        $this->assertSame('Planificada', TodasClasesService::clasificarBloqueCumplimiento($bloquePlanificada, $ahora));
        $this->assertSame('No Registrada', TodasClasesService::clasificarBloqueCumplimiento($bloqueNoRegistrada, $ahora));
    }

    public function test_cache_version_stamp_es_resiliente_sin_conexion_tenant(): void
    {
        $stamp = TodasClasesService::getCacheVersionStamp('2026-10-01', '2026-10-31');

        $this->assertIsString($stamp);
        $this->assertNotEmpty($stamp);
    }

    public function test_resumir_bloques_cumplimiento_agrupa_y_calcula_totales_consistentes(): void
    {
        $ahora = Carbon::parse('2026-10-12 12:00:00');
        $clases = [
            // Bloque 1: mixto Realizada + No Registrada -> 1 Realizada (Escuela A)
            ['fecha' => '2026-10-10', 'espacio' => 'A101', 'run_profesor' => '111', 'id_asignatura' => 'ASG1', 'escuela' => 'Escuela A', 'id_escuela' => 'EA', 'estado' => 'No Registrada', 'hora_fin' => '10:00:00'],
            ['fecha' => '2026-10-10', 'espacio' => 'A101', 'run_profesor' => '111', 'id_asignatura' => 'ASG1', 'escuela' => 'Escuela A', 'id_escuela' => 'EA', 'estado' => 'Realizada', 'hora_fin' => '11:00:00'],
            // Bloque 2: No Registrada vencida -> 1 No Registrada (Escuela A)
            ['fecha' => '2026-10-11', 'espacio' => 'A102', 'run_profesor' => '222', 'id_asignatura' => 'ASG2', 'escuela' => 'Escuela A', 'id_escuela' => 'EA', 'estado' => 'No Registrada', 'hora_fin' => '10:00:00'],
            // Bloque 3: Planificada futura -> excluida de total evaluado
            ['fecha' => '2026-10-12', 'espacio' => 'B201', 'run_profesor' => '333', 'id_asignatura' => 'ASG3', 'escuela' => 'Escuela B', 'id_escuela' => 'EB', 'estado' => 'Planificada', 'hora_fin' => '15:00:00'],
        ];

        $resumen = TodasClasesService::resumirBloquesCumplimiento($clases, $ahora, true);

        $this->assertSame(2, $resumen['totales']['total']);
        $this->assertSame(1, $resumen['totales']['realizadas']);
        $this->assertSame(1, $resumen['totales']['no_registradas']);
        $this->assertSame(1, $resumen['totales']['impartidas']);
        $this->assertSame(1, $resumen['totales']['futuras_pendientes']);
        $this->assertSame(50.0, $resumen['totales']['pct']);
        $this->assertCount(2, $resumen['clasesDetalleBase']);
        $this->assertSame(1, $resumen['escuelasData']['Escuela A']['realizadas']);
        $this->assertSame(1, $resumen['escuelasData']['Escuela A']['no_registradas']);
    }
}
