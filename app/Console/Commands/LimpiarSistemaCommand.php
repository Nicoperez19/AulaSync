<?php

namespace App\Console\Commands;

use App\Helpers\SemesterHelper;
use App\Models\Asignatura;
use App\Models\DataLoad;
use App\Models\Horario;
use App\Models\Planificacion_Asignatura;
use App\Models\PlanificacionProfesorColaborador;
use App\Models\ProfesorColaborador;
use App\Models\Reserva;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class LimpiarSistemaCommand extends Command
{
    protected $signature = 'sistema:limpiar
                            {--tenant= : Dominio del tenant específico (si se omite, procesa todos)}
                            {--periodo= : Período específico a limpiar (ej: 2026-1, 2026-2, 2026-3)}
                            {--tipo=todo : Qué limpiar: todo, periodo, colaboradores, reservas, archivos, logs}
                            {--dias=30 : Antigüedad mínima en días para logs/archivos (y reservas si --tipo=reservas)}
                            {--dry-run : Simular sin eliminar datos reales}
                            {--force : Ejecutar sin pedir confirmación}';

    protected $description = 'Limpieza integral y segura del sistema (períodos, colaboradores vencidos, archivos, logs y reservas)';

    public function handle(): int
    {
        $tipo = strtolower((string) $this->option('tipo'));
        $tiposValidos = ['todo', 'periodo', 'colaboradores', 'reservas', 'archivos', 'logs'];
        if (!in_array($tipo, $tiposValidos, true)) {
            $this->error('Tipo inválido. Valores permitidos: ' . implode(', ', $tiposValidos));
            return self::FAILURE;
        }

        $periodo = $this->option('periodo');
        $dias = max(1, (int) $this->option('dias'));
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');
        $tenantDomain = $this->option('tenant');

        if ($tipo === 'periodo' && empty($periodo)) {
            $this->error('Cuando --tipo=periodo debes indicar --periodo=YYYY-S (ej: 2026-2 o 2026-3).');
            return self::FAILURE;
        }

        $this->info('=== LIMPIEZA INTEGRAL DE AULASYNC ===');
        $this->line('Modo: ' . ($dryRun ? 'SIMULACIÓN (--dry-run)' : 'EJECUCIÓN REAL'));
        $this->line("Tipo: {$tipo} | Días retención: {$dias}" . ($periodo ? " | Período: {$periodo}" : ''));

        if (!$dryRun && !$force) {
            if (!$this->confirm('¿Confirmas ejecutar esta limpieza en los datos seleccionados?')) {
                $this->info('Operación cancelada.');
                return self::SUCCESS;
            }
        }

        // 1. Limpieza global (logs, sesiones, caché)
        if (in_array($tipo, ['todo', 'logs'], true)) {
            $this->limpiarLogsYCaches($dias, $dryRun);
        }

        // 2. Limpieza por tenant
        if (in_array($tipo, ['todo', 'periodo', 'colaboradores', 'reservas', 'archivos'], true)) {
            $tenantsQuery = Tenant::query();
            if ($tenantDomain) {
                $tenantsQuery->where('domain', $tenantDomain);
            }
            $tenants = $tenantsQuery->get();

            if ($tenants->isEmpty()) {
                $this->warn('No se encontraron tenants para procesar.');
            } else {
                foreach ($tenants as $tenant) {
                    $this->procesarTenant($tenant, $tipo, $periodo, $dias, $dryRun);
                }
            }
        }

        $this->newLine();
        $this->info($dryRun ? 'Simulación finalizada (no se modificó nada).' : 'Limpieza completada exitosamente.');
        return self::SUCCESS;
    }

    private function procesarTenant(Tenant $tenant, string $tipo, ?string $periodo, int $dias, bool $dryRun): void
    {
        $this->newLine();
        $this->info("-> Tenant: {$tenant->name} ({$tenant->domain} | DB: {$tenant->database})");

        try {
            Config::set('database.connections.tenant.database', $tenant->database);
            DB::purge('tenant');
            $tenant->makeCurrent();
            app()->instance('tenant', $tenant);

            if (!empty($periodo) && in_array($tipo, ['todo', 'periodo'], true)) {
                $this->limpiarPeriodoTenant($periodo, $dryRun);
            }

            if (in_array($tipo, ['todo', 'colaboradores'], true)) {
                $this->limpiarColaboradoresVencidos($dryRun);
            }

            if ($tipo === 'reservas') {
                $this->limpiarReservasAntiguas($dias, $dryRun);
            }

            if (in_array($tipo, ['todo', 'archivos'], true)) {
                $this->limpiarArchivosDataLoad($dias, $dryRun);
            }
        } catch (\Throwable $e) {
            $this->error("   Error en tenant {$tenant->domain}: " . $e->getMessage());
            Log::error("Error en sistema:limpiar para tenant {$tenant->domain}", [
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function limpiarPeriodoTenant(string $periodo, bool $dryRun): void
    {
        $horariosIds = Horario::where('periodo', $periodo)->pluck('id_horario');
        $cantPlanif = $horariosIds->isNotEmpty()
            ? Planificacion_Asignatura::withoutGlobalScope('vigencia_activa')
                ->whereIn('id_horario', $horariosIds)
                ->count()
            : 0;
        $cantHorarios = $horariosIds->count();

        $limites = SemesterHelper::getLimitesPeriodo($periodo);
        $colabsIds = ProfesorColaborador::where('fecha_inicio', '>=', $limites['inicio']->toDateString())
            ->where('fecha_termino', '<=', $limites['fin']->toDateString())
            ->pluck('id');
        $cantPlanifColab = $colabsIds->isNotEmpty()
            ? PlanificacionProfesorColaborador::withoutGlobalScope('vigencia_activa')
                ->whereIn('id_profesor_colaborador', $colabsIds)
                ->count()
            : 0;
        $cantColabs = $colabsIds->count();

        $asigsHuerfanas = Asignatura::where('periodo', $periodo)
            ->whereNotIn('id_asignatura', function ($q) {
                $q->select('id_asignatura')->from('planificacion_asignaturas')->whereNotNull('id_asignatura');
            })
            ->whereNotIn('id_asignatura', function ($q) {
                $q->select('id_asignatura')->from('profesores_colaboradores')->whereNotNull('id_asignatura');
            });
        $cantAsigs = (clone $asigsHuerfanas)->count();

        $this->line("   [Período {$periodo}] Planificaciones: {$cantPlanif} | Horarios: {$cantHorarios} | Colabs: {$cantColabs} (bloques: {$cantPlanifColab}) | Asig. huérfanas: {$cantAsigs}");

        if ($dryRun) {
            return;
        }

        DB::connection('tenant')->transaction(function () use ($horariosIds, $periodo, $colabsIds) {
            if ($horariosIds->isNotEmpty()) {
                Planificacion_Asignatura::withoutGlobalScope('vigencia_activa')
                    ->whereIn('id_horario', $horariosIds)
                    ->delete();
                Horario::where('periodo', $periodo)->delete();
            }

            if ($colabsIds->isNotEmpty()) {
                PlanificacionProfesorColaborador::withoutGlobalScope('vigencia_activa')
                    ->whereIn('id_profesor_colaborador', $colabsIds)
                    ->delete();
                ProfesorColaborador::whereIn('id', $colabsIds)->delete();
            }

            Asignatura::where('periodo', $periodo)
                ->whereNotIn('id_asignatura', function ($q) {
                    $q->select('id_asignatura')->from('planificacion_asignaturas')->whereNotNull('id_asignatura');
                })
                ->whereNotIn('id_asignatura', function ($q) {
                    $q->select('id_asignatura')->from('profesores_colaboradores')->whereNotNull('id_asignatura');
                })
                ->delete();
        });
    }

    private function limpiarColaboradoresVencidos(bool $dryRun): void
    {
        $hoy = Carbon::today()->toDateString();

        $vencidosQuery = ProfesorColaborador::where('estado', 'activo')
            ->whereNotNull('fecha_termino')
            ->where('fecha_termino', '<', $hoy);
        $cantVencidos = (clone $vencidosQuery)->count();

        $bloquesAbiertosVencidos = 0;
        if (PlanificacionProfesorColaborador::tieneColumnaVigencia()) {
            $idsVencidos = ProfesorColaborador::whereNotNull('fecha_termino')
                ->where('fecha_termino', '<', $hoy)
                ->pluck('id');
            if ($idsVencidos->isNotEmpty()) {
                $bloquesAbiertosVencidos = PlanificacionProfesorColaborador::withoutGlobalScope('vigencia_activa')
                    ->whereIn('id_profesor_colaborador', $idsVencidos)
                    ->whereNull('fecha_fin_vigencia')
                    ->count();
            }
        }

        $this->line("   [Colaboradores] Activos vencidos: {$cantVencidos} | Bloques sin fecha_fin_vigencia: {$bloquesAbiertosVencidos}");

        if ($dryRun) {
            return;
        }

        if ($cantVencidos > 0) {
            $vencidosQuery->update(['estado' => 'inactivo']);
        }

        if ($bloquesAbiertosVencidos > 0) {
            $colabs = ProfesorColaborador::whereNotNull('fecha_termino')
                ->where('fecha_termino', '<', $hoy)
                ->get(['id', 'fecha_termino']);
            foreach ($colabs as $c) {
                PlanificacionProfesorColaborador::withoutGlobalScope('vigencia_activa')
                    ->where('id_profesor_colaborador', $c->id)
                    ->whereNull('fecha_fin_vigencia')
                    ->update(['fecha_fin_vigencia' => Carbon::parse($c->fecha_termino)->toDateString()]);
            }
        }
    }

    private function limpiarReservasAntiguas(int $dias, bool $dryRun): void
    {
        $limite = Carbon::now()->subDays($dias)->toDateString();
        $estados = ['expirada', 'cancelada', 'finalizada'];

        $query = Reserva::whereIn('estado', $estados)
            ->where('fecha_reserva', '<', $limite);
        $cantidad = (clone $query)->count();

        $this->line("   [Reservas] Anteriores a {$limite} ({$dias} días): {$cantidad}");

        if (!$dryRun && $cantidad > 0) {
            $query->delete();
        }
    }

    private function limpiarArchivosDataLoad(int $dias, bool $dryRun): void
    {
        $limite = Carbon::now()->subDays($dias);
        $cargasAntiguas = DataLoad::where('created_at', '<', $limite)
            ->whereIn('estado', ['error', 'pendiente'])
            ->get();

        $archivosEliminados = 0;
        foreach ($cargasAntiguas as $carga) {
            if ($carga->ruta_archivo && Storage::disk('public')->exists($carga->ruta_archivo)) {
                $archivosEliminados++;
                if (!$dryRun) {
                    Storage::disk('public')->delete($carga->ruta_archivo);
                }
            }
        }

        $this->line("   [Archivos/Cargas] Cargas fallidas/pendientes > {$dias} días: {$cargasAntiguas->count()} (archivos: {$archivosEliminados})");

        if (!$dryRun && $cargasAntiguas->isNotEmpty()) {
            DataLoad::whereIn('id', $cargasAntiguas->pluck('id'))->delete();
        }
    }

    private function limpiarLogsYCaches(int $dias, bool $dryRun): void
    {
        $logPath = storage_path('logs');
        $limiteTimestamp = Carbon::now()->subDays($dias)->timestamp;
        $logsAEliminar = [];

        if (is_dir($logPath)) {
            foreach (glob($logPath . '/*.log') ?: [] as $file) {
                if (basename($file) === 'laravel.log') {
                    continue;
                }
                if (filemtime($file) < $limiteTimestamp) {
                    $logsAEliminar[] = $file;
                }
            }
        }

        $this->line('   [Global] Logs antiguos a eliminar: ' . count($logsAEliminar));

        if ($dryRun) {
            return;
        }

        foreach ($logsAEliminar as $file) {
            @unlink($file);
        }

        Cache::flush();
        if (Schema::hasTable('sessions')) {
            Artisan::call('sessions:clean');
        }
    }
}
