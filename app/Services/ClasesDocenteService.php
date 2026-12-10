<?php

namespace App\Services;

use App\Helpers\ModulosHelper;
use App\Helpers\SemesterHelper;
use App\Models\Asignatura;
use App\Models\Modulo;
use App\Models\Planificacion_Asignatura;
use App\Models\ProfesorColaborador;
use App\Models\Reserva;
use App\Models\RecuperacionClase;
use App\Models\SesionAsistencia;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ClasesDocenteService
{
    /**
     * Obtiene todas las clases (asignaturas regulares y colaboraciones/temporales)
     * asignadas a un docente, enriquecidas con la planificación de hoy y estado de ingreso a sala.
     *
     * @param string $runDocente
     * @return Collection
     */
    protected function tieneTablasAsistencia(): bool
    {
        try {
            return \Illuminate\Support\Facades\Schema::connection('tenant')->hasTable('inscripciones')
                && \Illuminate\Support\Facades\Schema::connection('tenant')->hasTable('sesiones_asistencia');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function getClasesDocente(string $runDocente): Collection
    {
        $hoy = Carbon::today();
        $diaSemana = $this->obtenerDiaSemanaEspanol($hoy);
        $tieneTablas = $this->tieneTablasAsistencia();

        // 1. Reservas activas del docente hoy (ingreso registrado a sala)
        $reservasActivas = Reserva::where('fecha_reserva', $hoy->format('Y-m-d'))
            ->where('estado', 'activa')
            ->whereNull('hora_salida')
            ->where('run_profesor', $runDocente)
            ->with(['espacio'])
            ->get();

        $periodoActual = \App\Helpers\SemesterHelper::getCurrentPeriod();
        $programacionVigente = \App\Helpers\SemesterHelper::estaProgramacionAcademicaVigente($hoy, $periodoActual);

        $filtroPlanificacionesPeriodo = function ($q) use ($periodoActual) {
            $q->whereHas('horario', function ($hq) use ($periodoActual) {
                $hq->where('periodo', $periodoActual);
            })->with(['modulo', 'espacio']);
        };

        $relacionesAsig = [
            'carrera',
            'planificaciones' => $filtroPlanificacionesPeriodo,
        ];
        if ($tieneTablas) {
            $relacionesAsig[] = 'estudiantes';
        }

        $filtroAsignaturaPeriodo = function ($q) use ($periodoActual) {
            $q->where(function ($sub) use ($periodoActual) {
                $sub->where('periodo', $periodoActual)
                    ->orWhereHas('planificaciones.horario', function ($hq) use ($periodoActual) {
                        $hq->where('periodo', $periodoActual);
                    });
            });
        };

        // 2. Asignaturas como titular (solo si la programación académica del semestre está vigente)
        $asignaturasTitular = $programacionVigente
            ? Asignatura::where('run_profesor', $runDocente)
                ->where($filtroAsignaturaPeriodo)
                ->with($relacionesAsig)
                ->get()
            : collect();

        // 3. Asignaturas como reemplazo (solo si la programación académica del semestre está vigente)
        $asignaturasReemplazo = $programacionVigente
            ? Asignatura::where('run_profesor_reemplazo', $runDocente)
                ->where('run_profesor', '!=', $runDocente)
                ->where($filtroAsignaturaPeriodo)
                ->with($relacionesAsig)
                ->get()
            : collect();

        $relacionesColab = ['asignatura.carrera', 'planificaciones.modulo', 'planificaciones.espacio'];
        if ($tieneTablas) {
            $relacionesColab[] = 'asignatura.estudiantes';
        }

        // 4. Colaboraciones activas y vigentes
        $colaboraciones = ProfesorColaborador::where('run_profesor_colaborador', $runDocente)
            ->activosYVigentes($hoy)
            ->with($relacionesColab)
            ->get();

        $clases = collect();

        // Procesar Titular
        foreach ($asignaturasTitular as $asig) {
            $clases->push($this->formatearClaseAsignatura($asig, 'titular', $diaSemana, $reservasActivas, $hoy, $tieneTablas));
        }

        // Procesar Reemplazo
        foreach ($asignaturasReemplazo as $asig) {
            $clases->push($this->formatearClaseAsignatura($asig, 'reemplazo', $diaSemana, $reservasActivas, $hoy, $tieneTablas));
        }

        // Procesar Colaboraciones (con o sin asignatura)
        foreach ($colaboraciones as $colab) {
            $clases->push($this->formatearClaseColaborador($colab, $diaSemana, $reservasActivas, $hoy, $tieneTablas));
        }

        return $clases;
    }

    /**
     * Formatea los datos de una asignatura regular para la vista del dashboard.
     */
    protected function formatearClaseAsignatura(Asignatura $asig, string $rol, string $diaSemana, Collection $reservasActivas, Carbon $hoy, bool $tieneTablas = true): array
    {
        // Buscar todas las planificaciones para el día de hoy ordenadas por hora de inicio
        $planificacionesHoy = $asig->planificaciones
            ->filter(function ($p) use ($diaSemana) {
                return $p->modulo && strcasecmp(ModulosHelper::normalizarDia($p->modulo->dia), $diaSemana) === 0;
            })
            ->sortBy(fn($p) => $p->modulo->hora_inicio ?? '')
            ->values();
        $planHoy = $planificacionesHoy->first();

        // Si hoy no tiene planificación habitual, verificar si tiene una clase reagendada para hoy
        $recuperacionHoy = null;
        if (!$planHoy) {
            $recuperacionHoy = RecuperacionClase::whereDate('fecha_reagendada', $hoy->format('Y-m-d'))
                ->where('id_asignatura', $asig->id_asignatura)
                ->whereIn('estado', ['reagendada', 'pendiente', 'confirmada', 'programada', 'realizada'])
                ->with(['espacioReagendado', 'espacio', 'moduloReagendado'])
                ->first();
        }

        // Si hoy no tiene planificación, obtener el espacio habitual asignado al curso
        $planHabitual = $asig->planificaciones->first(function ($p) {
            return $p->espacio !== null;
        });

        $espacioPlanificado = $planHoy?->espacio ?? ($recuperacionHoy?->espacioReagendado ?: ($recuperacionHoy?->espacio ?? $planHabitual?->espacio));

        // Verificar si el docente está en la sala (reserva activa para este espacio o asignatura)
        $reservaActiva = $reservasActivas->first(function ($r) use ($asig, $espacioPlanificado) {
            if ($r->id_asignatura === $asig->id_asignatura) {
                return true;
            }
            if ($espacioPlanificado && $r->id_espacio === $espacioPlanificado->id_espacio) {
                return true;
            }
            return false;
        });

        // Verificar si ya se pasó asistencia hoy para esta asignatura
        $sesionHoy = $tieneTablas
            ? SesionAsistencia::where('id_asignatura', $asig->id_asignatura)
                ->where('fecha', $hoy->format('Y-m-d'))
                ->latest()
                ->first()
            : null;

        return [
            'id' => $asig->id_asignatura,
            'id_asignatura' => $asig->id_asignatura,
            'id_colaborador' => null,
            'tipo' => 'asignatura',
            'rol' => $rol, // 'titular' o 'reemplazo'
            'codigo' => $asig->codigo_asignatura,
            'nombre' => $asig->nombre_asignatura,
            'seccion' => $asig->seccion,
            'periodo' => $asig->periodo,
            'carrera' => $asig->carrera?->nombre ?? ($asig->id_carrera ? 'Carrera ' . $asig->id_carrera : 'Sin carrera'),
            'id_carrera' => $asig->id_carrera,
            'area_academica' => $asig->carrera?->id_area_academica,
            'total_inscritos' => $tieneTablas && $asig->relationLoaded('estudiantes') ? $asig->estudiantes->count() : 0,
            'tiene_clase_hoy' => ($planHoy !== null) || ($recuperacionHoy !== null),
            'espacio_planificado' => $this->obtenerEspacioFormateado($espacioPlanificado),
            'espacio_id' => $espacioPlanificado?->id_espacio,
            'modulo_planificado' => $this->formatearHorarioHoy($planificacionesHoy, $recuperacionHoy),
            'en_sala' => $reservaActiva !== null,
            'reserva_activa' => $reservaActiva,
            'espacio_actual' => $this->obtenerEspacioFormateado($reservaActiva?->espacio),
            'asistencia_registrada' => $sesionHoy !== null,
            'sesion_hoy_id' => $sesionHoy?->id,
            'asistencia_presentes' => $sesionHoy?->totalPresentes() ?? 0,
        ];
    }

    /**
     * Formatea los datos de una colaboración o clase temporal.
     */
    protected function formatearClaseColaborador(ProfesorColaborador $colab, string $diaSemana, Collection $reservasActivas, Carbon $hoy, bool $tieneTablas = true): array
    {
        $planificacionesHoy = $colab->planificaciones
            ->filter(function ($p) use ($diaSemana) {
                return $p->modulo && strcasecmp(ModulosHelper::normalizarDia($p->modulo->dia), $diaSemana) === 0;
            })
            ->sortBy(fn($p) => $p->modulo->hora_inicio ?? '')
            ->values();
        $planHoy = $planificacionesHoy->first();

        $recuperacionHoyColab = null;
        if (!$planHoy && $colab->id_asignatura) {
            $recuperacionHoyColab = RecuperacionClase::whereDate('fecha_reagendada', $hoy->format('Y-m-d'))
                ->where('id_asignatura', $colab->id_asignatura)
                ->whereIn('estado', ['reagendada', 'pendiente', 'confirmada', 'programada', 'realizada'])
                ->with(['espacioReagendado', 'espacio', 'moduloReagendado'])
                ->first();
        }

        $planHabitual = $colab->planificaciones->first(function ($p) {
            return $p->espacio !== null;
        });

        $espacioPlanificado = $planHoy?->espacio ?? ($recuperacionHoyColab?->espacioReagendado ?: ($recuperacionHoyColab?->espacio ?? $planHabitual?->espacio));

        $reservaActiva = $reservasActivas->first(function ($r) use ($colab, $espacioPlanificado) {
            if ($colab->id_asignatura && $r->id_asignatura === $colab->id_asignatura) {
                return true;
            }
            if ($espacioPlanificado && $r->id_espacio === $espacioPlanificado->id_espacio) {
                return true;
            }
            return false;
        });

        $sesionHoy = $tieneTablas
            ? SesionAsistencia::where('id_profesor_colaborador', $colab->id)
                ->where('fecha', $hoy->format('Y-m-d'))
                ->latest()
                ->first()
            : null;

        $nombre = $colab->nombre_asignatura;
        $totalInscritos = ($colab->asignatura && $tieneTablas && $colab->asignatura->relationLoaded('estudiantes'))
            ? $colab->asignatura->estudiantes->count()
            : $colab->cantidad_inscritos;

        return [
            'id' => 'colab_' . $colab->id,
            'id_asignatura' => $colab->id_asignatura,
            'id_colaborador' => $colab->id,
            'tipo' => $colab->id_asignatura ? 'colaboracion' : 'temporal',
            'rol' => 'colaborador',
            'codigo' => $colab->asignatura?->codigo_asignatura ?? 'TEMP-' . $colab->id,
            'nombre' => $nombre,
            'seccion' => $colab->asignatura?->seccion ?? 'N/A',
            'periodo' => $colab->asignatura?->periodo ?? null,
            'carrera' => $colab->asignatura?->carrera?->nombre ?? ($colab->descripcion ?? 'Clase Temporal'),
            'id_carrera' => $colab->asignatura?->id_carrera,
            'area_academica' => $colab->asignatura?->carrera?->id_area_academica,
            'total_inscritos' => $totalInscritos,
            'tiene_clase_hoy' => ($planHoy !== null) || ($recuperacionHoyColab !== null),
            'espacio_planificado' => $this->obtenerEspacioFormateado($espacioPlanificado),
            'espacio_id' => $espacioPlanificado?->id_espacio,
            'modulo_planificado' => $this->formatearHorarioHoy($planificacionesHoy, $recuperacionHoyColab),
            'en_sala' => $reservaActiva !== null,
            'reserva_activa' => $reservaActiva,
            'espacio_actual' => $this->obtenerEspacioFormateado($reservaActiva?->espacio),
            'asistencia_registrada' => $sesionHoy !== null,
            'sesion_hoy_id' => $sesionHoy?->id,
            'asistencia_presentes' => $sesionHoy?->totalPresentes() ?? 0,
        ];
    }

    /**
     * Formatea los módulos y el rango horario (HH:MM - HH:MM) de la clase de hoy.
     */
    protected function formatearHorarioHoy(Collection $planificacionesHoy, ?RecuperacionClase $recuperacionHoy = null): ?string
    {
        $esReagendada = $planificacionesHoy->isEmpty() && $recuperacionHoy !== null;

        if ($planificacionesHoy->isNotEmpty()) {
            $modulos = $planificacionesHoy
                ->pluck('modulo')
                ->filter()
                ->unique('id_modulo')
                ->sortBy('hora_inicio')
                ->values();
        } elseif ($recuperacionHoy) {
            $idsModulo = array_filter(array_map('trim', explode(',', (string) $recuperacionHoy->id_modulo_reagendado)));
            $modulos = count($idsModulo) > 1
                ? Modulo::whereIn('id_modulo', $idsModulo)->orderBy('hora_inicio')->get()
                : collect([$recuperacionHoy->moduloReagendado])->filter();
        } else {
            return null;
        }

        if ($modulos->isEmpty()) {
            return $esReagendada ? 'Clase Reagendada' : null;
        }

        $primerModulo = $modulos->first();
        $ultimoModulo = $modulos->last();
        $horaInicio = substr((string) $primerModulo->hora_inicio, 0, 5);
        $horaTermino = substr((string) $ultimoModulo->hora_termino, 0, 5);

        $numeros = $modulos
            ->map(fn($m) => ModulosHelper::getNumeroModulo($m->id_modulo))
            ->filter(fn($n) => $n !== null)
            ->values();

        if ($numeros->count() <= 1) {
            $etiquetaModulos = $numeros->count() === 1 ? "Módulo {$numeros->first()}" : 'Módulo';
        } else {
            $esConsecutivo = $numeros->last() - $numeros->first() === $numeros->count() - 1;
            $etiquetaModulos = $esConsecutivo
                ? "Módulos {$numeros->first()} - {$numeros->last()}"
                : 'Módulos ' . $numeros->implode(', ');
        }

        $prefijo = $esReagendada ? 'Reagendada - ' : '';

        return "{$prefijo}{$etiquetaModulos} ({$horaInicio} - {$horaTermino})";
    }

    /**
     * Formatea el nombre visual del espacio con su código (ej: "TH-10 (Sala de Clases)").
     */
    protected function obtenerEspacioFormateado($espacio): ?string
    {
        if (!$espacio) {
            return null;
        }

        $id = trim((string) ($espacio->id_espacio ?? ''));
        $nombre = trim((string) ($espacio->nombre_espacio ?? ''));

        if ($id && $nombre && strcasecmp($id, $nombre) !== 0) {
            return "{$id} ({$nombre})";
        }

        return $nombre ?: ($id ?: null);
    }

    /**
     * Convierte la fecha de Carbon al nombre del día en español normalizado.
     */
    protected function obtenerDiaSemanaEspanol(Carbon $fecha): string
    {
        $dias = [
            1 => 'Lunes',
            2 => 'Martes',
            3 => 'Miercoles',
            4 => 'Jueves',
            5 => 'Viernes',
            6 => 'Sabado',
            7 => 'Domingo',
        ];

        return $dias[$fecha->dayOfWeekIso] ?? 'Lunes';
    }
}
