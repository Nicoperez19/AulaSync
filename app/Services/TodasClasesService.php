<?php

namespace App\Services;

use App\Models\Planificacion_Asignatura;
use App\Models\PlanificacionProfesorColaborador;
use App\Models\ProfesorColaborador;
use App\Models\ClaseNoRealizada;
use App\Models\RecuperacionClase;
use App\Models\Reserva;
use App\Helpers\EspacioAliasHelper;
use App\Models\DiaFeriado;
use App\Models\Modulo;
use App\Models\SesionAsistencia;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use App\Helpers\ModulosHelper;
use App\Helpers\SemesterHelper;

class TodasClasesService
{
    protected $clasesNoRealizadasCache = [];
    protected $reservasCache = [];
    protected $reservasPorFechaCache = [];
    protected $sesionesAsistenciaCache = [];
    protected $recuperacionesPorOriginalCache = [];
    protected $recuperacionesPorReagendadaCache = [];

    /**
     * Generar marca de versión para invalidar cachés cuando cambian clases, asistencias,
     * recuperaciones, feriados, planificaciones o reservas.
     */
    public static function getCacheVersionStamp(string $fechaInicio, string $fechaFin): string
    {
        $tenantId = \App\Models\Tenant::current()?->id ?? 'default';
        $stampKey = "tcs_vstamp_{$tenantId}_{$fechaInicio}_{$fechaFin}";

        $compute = static function () use ($fechaInicio, $fechaFin): string {
            $safeMax = static function (callable $query): string {
                try {
                    return (string) ($query() ?? '');
                } catch (\Throwable $e) {
                    return '';
                }
            };

            $conn = \Illuminate\Support\Facades\DB::connection('tenant');

            $parts = [
                $safeMax(fn () => ClaseNoRealizada::whereBetween('fecha_clase', [$fechaInicio, $fechaFin])->max('updated_at')),
                $safeMax(fn () => Reserva::whereBetween('fecha_reserva', [$fechaInicio, $fechaFin])->max('updated_at')),
                $safeMax(fn () => $conn->table('asistencias')->max('updated_at')),
                $safeMax(fn () => $conn->table('sesiones_asistencia')->max('updated_at')),
                $safeMax(fn () => $conn->table('recuperaciones_clase')->max('updated_at')),
                $safeMax(fn () => $conn->table('dias_feriados')->max('updated_at')),
                $safeMax(fn () => $conn->table('planificacion_asignaturas')->max('updated_at')),
            ];

            return array_filter($parts) ? md5(implode('|', $parts)) : 'sin-cambios';
        };

        try {
            return \Illuminate\Support\Facades\Cache::remember($stampKey, 15, $compute);
        } catch (\Throwable $e) {
            return $compute();
        }
    }

    /**
     * Agrupa los registros de clases por bloque (fecha + espacio + profesor + asignatura).
     */
    public static function agruparPorBloque(iterable $todasLasClases): Collection
    {
        return collect($todasLasClases)->groupBy(static function ($item) {
            $fecha = ($item['fecha'] instanceof Carbon)
                ? $item['fecha']->format('Y-m-d')
                : Carbon::parse($item['fecha'])->format('Y-m-d');

            return $fecha . '_' . ($item['espacio'] ?? '') . '_' . ($item['run_profesor'] ?? '') . '_' . ($item['id_asignatura'] ?? '');
        });
    }

    /**
     * Agrupa y resume el cumplimiento de clases por escuela y totales generales.
     * Garantiza concordancia matemática entre Dashboard y Reportes de Cumplimiento.
     */
    public static function resumirBloquesCumplimiento(iterable $todasLasClases, ?Carbon $ahora = null, bool $incluirDetalle = false): array
    {
        $ahora = $ahora ?: Carbon::now();
        $clasesAgrupadas = self::agruparPorBloque($todasLasClases);

        $escuelasData = [];
        $totales = [
            'realizadas'         => 0,
            'recuperadas'        => 0,
            'justificadas'       => 0,
            'no_registradas'     => 0,
            'impartidas'         => 0,
            'total'              => 0,
            'futuras_pendientes' => 0,
            'pct'                => 0,
        ];
        $clasesDetalleBase = collect();

        foreach ($clasesAgrupadas as $bloqueItems) {
            $primerItem = $bloqueItems->first();
            $escuelaNombre = !empty($primerItem['escuela']) ? $primerItem['escuela'] : 'Sin Escuela Asignada';
            $idEscuela = !empty($primerItem['id_escuela']) ? $primerItem['id_escuela'] : 'SIN_ESCUELA';

            if (!isset($escuelasData[$escuelaNombre])) {
                $escuelasData[$escuelaNombre] = [
                    'id_escuela'     => $idEscuela,
                    'nombre'         => $escuelaNombre,
                    'impartidas'     => 0,
                    'realizadas'     => 0,
                    'recuperadas'    => 0,
                    'justificadas'   => 0,
                    'no_registradas' => 0,
                    'total'          => 0,
                    'pct'            => 0,
                ];
            }

            $estadoBloque = self::clasificarBloqueCumplimiento($bloqueItems, $ahora);

            if ($estadoBloque === 'Planificada') {
                $totales['futuras_pendientes']++;
                continue;
            }

            $campo = match ($estadoBloque) {
                'Realizada'   => 'realizadas',
                'Recuperada'  => 'recuperadas',
                'Justificada' => 'justificadas',
                default       => 'no_registradas',
            };

            $totales[$campo]++;
            $totales['total']++;
            $escuelasData[$escuelaNombre][$campo]++;
            $escuelasData[$escuelaNombre]['total']++;

            if ($campo !== 'no_registradas') {
                $totales['impartidas']++;
                $escuelasData[$escuelaNombre]['impartidas']++;
            }

            if ($incluirDetalle) {
                $primerItem['estado_bloque'] = $estadoBloque;
                $primerItem['escuela_nombre_norm'] = $escuelaNombre;
                $primerItem['id_escuela_norm'] = $idEscuela;
                $primerItem['estado_label'] = $estadoBloque;
                $primerItem['estado_color'] = match ($estadoBloque) {
                    'No Registrada' => 'bg-rose-100 text-rose-800',
                    'Pendiente de Recuperación', 'Recuperada' => 'bg-amber-100 text-amber-800',
                    'Justificada', 'Feriado/Justificado' => 'bg-green-100 text-green-800',
                    default => 'bg-indigo-100 text-indigo-800',
                };
                $primerItem['fecha_fmt'] = ($primerItem['fecha'] instanceof Carbon)
                    ? $primerItem['fecha']->format('d/m/Y')
                    : Carbon::parse($primerItem['fecha'])->format('d/m/Y');

                $clasesDetalleBase->push($primerItem);
            }
        }

        $totales['pct'] = $totales['total'] > 0
            ? round(($totales['impartidas'] / $totales['total']) * 100, 1)
            : 0;

        return [
            'escuelasData'      => $escuelasData,
            'totales'           => $totales,
            'clasesDetalleBase' => $clasesDetalleBase,
        ];
    }

    /**
     * Determinar el estado unificado de cumplimiento para un bloque de clase agrupado.
     * Garantiza concordancia matemática entre Dashboard y Reportes de Cumplimiento.
     */
    public static function clasificarBloqueCumplimiento(Collection $bloqueItems, ?Carbon $ahora = null): string
    {
        $estados = $bloqueItems->pluck('estado')->unique()->values()->toArray();
        $primerItem = $bloqueItems->first();
        $ahora = $ahora ?: Carbon::now();

        $esFutura = false;
        if ($primerItem && !empty($primerItem['fecha'])) {
            $fechaItem = ($primerItem['fecha'] instanceof Carbon)
                ? $primerItem['fecha']
                : Carbon::parse($primerItem['fecha']);
            $horaFinStr = $primerItem['hora_fin'] ?? '23:59:59';
            $fechaHoraFinBloque = Carbon::parse($fechaItem->format('Y-m-d') . ' ' . $horaFinStr);
            $esFutura = $fechaHoraFinBloque >= $ahora;
        }

        if (in_array('Realizada', $estados, true)) {
            return 'Realizada';
        }
        if (in_array('Recuperada', $estados, true)) {
            return 'Recuperada';
        }
        if (in_array('Justificada', $estados, true) || in_array('Feriado/Justificado', $estados, true)) {
            return 'Justificada';
        }
        if (in_array('Planificada', $estados, true) || ($esFutura && in_array('Pendiente de Recuperación', $estados, true))) {
            return 'Planificada';
        }
        if (in_array('Pendiente de Recuperación', $estados, true)) {
            return 'Pendiente de Recuperación';
        }
        if (in_array('No Registrada', $estados, true)) {
            return 'No Registrada';
        }

        return 'Realizada';
    }

    /**
     * Obtener todas las clases (planificadas, realizadas y no realizadas)
     */
    public function obtenerTodasLasClases($fechaInicio = null, $fechaFin = null, $periodo = null, $search = null, $estado = null, $ua = null)
    {
        $fechaInicio = $fechaInicio ? Carbon::parse($fechaInicio)->startOfDay() : null;
        $fechaFin = $fechaFin ? Carbon::parse($fechaFin)->endOfDay() : null;

        // Aumentar límites de memoria y tiempo de ejecución temporalmente para procesos grandes
        @ini_set('memory_limit', '512M');
        @set_time_limit(180);
        @ini_set('max_execution_time', '180');
        
        $clasesData = new Collection();

        \App\Helpers\SemesterHelper::asegurarSeparacionSemestres();

        try {
            $periodosModels = \App\Models\PeriodoAcademico::orderBy('anio')->orderBy('semestre')->get();
        } catch (\Throwable $e) {
            $periodosModels = collect();
        }

        // Si no se especificó período explícito, inferirlo de las fechas o usar el semestre activo actual
        if (!$periodo) {
            if ($fechaInicio && $fechaFin) {
                $pIni = $this->resolverPeriodoParaFecha($fechaInicio->format('Y-m-d'), $periodosModels);
                $pFin = $this->resolverPeriodoParaFecha($fechaFin->format('Y-m-d'), $periodosModels);
                if ($pIni === $pFin) {
                    $periodo = $pIni;
                }
            } else {
                $periodo = \App\Helpers\SemesterHelper::getCurrentPeriod($fechaInicio ?: null);
            }
        }

        if ($periodo) {
            $limitesSemestre = \App\Helpers\SemesterHelper::getLimitesPeriodo($periodo, $periodosModels);
            $inicioSemestre = $limitesSemestre['inicio'];
            $finSemestre = $limitesSemestre['fin'];

            if (!$fechaInicio || $fechaInicio->lt($inicioSemestre) || $fechaInicio->gt($finSemestre)) {
                $fechaInicio = $inicioSemestre->copy();
            }
            if (!$fechaFin || $fechaFin->gt($finSemestre) || $fechaFin->lt($inicioSemestre)) {
                $fechaFin = $finSemestre->copy();
            }
        } else {
            if (!$fechaInicio) {
                $periodoActual = \App\Helpers\SemesterHelper::getCurrentPeriod();
                $limitesActual = \App\Helpers\SemesterHelper::getLimitesPeriodo($periodoActual, $periodosModels);
                $fechaInicio = $limitesActual['inicio']->copy();
            }
            if (!$fechaFin) {
                $fechaFin = Carbon::today()->endOfDay();
            }
        }

        $hoy = Carbon::today()->endOfDay();
        if ($fechaFin->gt($hoy)) {
            $fechaFin = $hoy->copy();
        }

        $dias = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];

        $feriadosEnRango = $fechaInicio->lte($fechaFin)
            ? DiaFeriado::activos()->enRango($fechaInicio->toDateString(), $fechaFin->toDateString())->get()
            : collect();

        $fechasFeriado = [];
        foreach ($feriadosEnRango as $feriado) {
            $cursor = Carbon::parse($feriado->fecha_inicio)->startOfDay();
            $fin    = Carbon::parse($feriado->fecha_fin)->startOfDay();
            while ($cursor <= $fin) {
                $fechasFeriado[$cursor->format('Y-m-d')] = $feriado->nombre;
                $cursor->addDay();
            }
        }

        $fechas = [];
        $periodoPorFecha = [];
        $currentDate = $fechaInicio->copy()->startOfDay();
        $fechaFinDia = $fechaFin->copy()->startOfDay();
        while ($currentDate <= $fechaFinDia) {
            if ($currentDate->dayOfWeek >= 1 && $currentDate->dayOfWeek <= 6) {
                $fStr = $currentDate->format('Y-m-d');
                $pFecha = $this->resolverPeriodoParaFecha($fStr, $periodosModels);
                if (!$periodo || $pFecha === $periodo) {
                    $fechas[] = $fStr;
                    $periodoPorFecha[$fStr] = $pFecha;
                }
            }
            $currentDate->addDay();
        }

        // ── 0. SINCRONIZAR RECUPERACIONES REAGENDADAS CON RESERVAS EXISTENTES ──
        \App\Models\ClaseNoRealizada::sincronizarRecuperacionesConReservas(
            $fechaInicio->toDateString(),
            $fechaFin->toDateString()
        );

        // ── 1. CACHE DE CLASES NO REALIZADAS / JUSTIFICADAS / REGISTRADAS ──
        $clasesNoRealizadasQuery = ClaseNoRealizada::with([
                'asignatura:id_asignatura,nombre_asignatura,codigo_asignatura,seccion,id_carrera,periodo',
                'asignatura.carrera:id_carrera,nombre,id_area_academica',
                'asignatura.carrera.areaAcademica:id_area_academica,nombre_area_academica',
                'profesor:run_profesor,name,id_carrera,id_area_academica',
                'profesor.carrera:id_carrera,nombre',
                'profesor.areaAcademica:id_area_academica,nombre_area_academica',
                'modulo:id_modulo,dia,hora_inicio,hora_termino',
            ])
            ->whereBetween('fecha_clase', [$fechaInicio->toDateString(), $fechaFin->toDateString()]);
        
        if ($search) {
            $this->aplicarFiltroBusquedaClaseNoRealizada($clasesNoRealizadasQuery, $search);
        }
        
        $this->clasesNoRealizadasCache = [];
        $todasClasesNoRealizadas = $clasesNoRealizadasQuery->get();
        $clasesNoRealizadasUsadasIds = [];

        foreach ($todasClasesNoRealizadas as $clase) {
            $fecha = Carbon::parse($clase->fecha_clase)->format('Y-m-d');
            $runNorm = $this->normalizeRun($clase->run_profesor);
            $modulos = explode(',', (string) $clase->id_modulo);
            $espaciosEq = EspacioAliasHelper::obtenerEquivalentes($clase->id_espacio);
            $asigId = (string) ($clase->id_asignatura ?? '');

            foreach ($modulos as $mod) {
                $modTrim = trim($mod);
                if ($modTrim === '') continue;
                $modNum = preg_replace('/^[A-Z]{2}\./', '', $modTrim);

                foreach ($espaciosEq as $espEq) {
                    $this->clasesNoRealizadasCache["{$fecha}_{$espEq}_{$modTrim}_{$runNorm}"] = $clase;
                    $this->clasesNoRealizadasCache["{$fecha}_{$espEq}_{$modNum}_{$runNorm}"] = $clase;
                }
                if ($asigId !== '') {
                    $this->clasesNoRealizadasCache["{$fecha}_{$asigId}_{$modTrim}_{$runNorm}"] = $clase;
                    $this->clasesNoRealizadasCache["{$fecha}_{$asigId}_{$modNum}_{$runNorm}"] = $clase;
                    $this->clasesNoRealizadasCache["{$fecha}_{$asigId}_{$runNorm}"] = $clase;
                }
                if ($runNorm !== '') {
                    $this->clasesNoRealizadasCache["{$fecha}_{$runNorm}_{$modTrim}"] = $clase;
                    $this->clasesNoRealizadasCache["{$fecha}_{$runNorm}_{$modNum}"] = $clase;
                }
            }
        }

        // ── 1.1 CACHE DE RECUPERACIONES / CLASES REAGENDADAS ──
        $todasRecuperaciones = collect();
        $this->recuperacionesPorOriginalCache = [];
        $this->recuperacionesPorReagendadaCache = [];
        $recuperacionesUsadasIds = [];

        try {
            $fIniStr = $fechaInicio->toDateString();
            $fFinStr = $fechaFin->toDateString();

            $todasRecuperaciones = RecuperacionClase::with([
                    'asignatura:id_asignatura,nombre_asignatura,codigo_asignatura,seccion,id_carrera,periodo',
                    'profesor:run_profesor,name,id_carrera,id_area_academica',
                ])
                ->where(function ($q) use ($fIniStr, $fFinStr) {
                    $q->whereBetween('fecha_reagendada', [$fIniStr, $fFinStr])
                      ->orWhereBetween('fecha_clase_original', [$fIniStr, $fFinStr])
                      ->orWhere(function($sub) use ($fIniStr, $fFinStr) {
                          $sub->whereDate('fecha_reagendada', '>=', $fIniStr)
                              ->whereDate('fecha_reagendada', '<=', $fFinStr);
                      })
                      ->orWhere(function($sub) use ($fIniStr, $fFinStr) {
                          $sub->whereDate('fecha_clase_original', '>=', $fIniStr)
                              ->whereDate('fecha_clase_original', '<=', $fFinStr);
                      });
                })
                ->get();

            foreach ($todasRecuperaciones as $rc) {
                $runNorm = $this->normalizeRun($rc->run_profesor);
                $asigId = (string) ($rc->id_asignatura ?? '');

                // Indexar por fecha original (la clase fue movida a otra fecha)
                if ($rc->fecha_clase_original) {
                    $fOrig = Carbon::parse($rc->fecha_clase_original)->format('Y-m-d');
                    $modsOrig = array_map('trim', explode(',', (string) $rc->id_modulo_original));
                    $espaciosOrig = EspacioAliasHelper::obtenerEquivalentes($rc->id_espacio);
                    if ($rc->id_espacio_reagendado) {
                        $espaciosOrig = array_unique(array_merge($espaciosOrig, EspacioAliasHelper::obtenerEquivalentes($rc->id_espacio_reagendado)));
                    }

                    foreach ($modsOrig as $mOrig) {
                        if ($mOrig === '') continue;
                        $mNum = preg_replace('/^[A-Z]{2}\./', '', $mOrig);
                        foreach ($espaciosOrig as $espO) {
                            $this->recuperacionesPorOriginalCache["{$fOrig}_{$espO}_{$mOrig}_{$runNorm}"] = $rc;
                            $this->recuperacionesPorOriginalCache["{$fOrig}_{$espO}_{$mNum}_{$runNorm}"] = $rc;
                        }
                        if ($asigId !== '') {
                            $this->recuperacionesPorOriginalCache["{$fOrig}_{$asigId}_{$mOrig}_{$runNorm}"] = $rc;
                            $this->recuperacionesPorOriginalCache["{$fOrig}_{$asigId}_{$mNum}_{$runNorm}"] = $rc;
                            $this->recuperacionesPorOriginalCache["{$fOrig}_{$asigId}_{$runNorm}"] = $rc;
                        }
                        if ($runNorm !== '') {
                            $this->recuperacionesPorOriginalCache["{$fOrig}_{$runNorm}_{$mOrig}"] = $rc;
                            $this->recuperacionesPorOriginalCache["{$fOrig}_{$runNorm}_{$mNum}"] = $rc;
                        }
                    }
                    if ($runNorm !== '' && empty($this->recuperacionesPorOriginalCache["{$fOrig}_{$runNorm}"])) {
                        $this->recuperacionesPorOriginalCache["{$fOrig}_{$runNorm}"] = $rc;
                    }
                }

                // Indexar por fecha reagendada (la nueva fecha programada)
                if ($rc->fecha_reagendada) {
                    $fReag = Carbon::parse($rc->fecha_reagendada)->format('Y-m-d');
                    $espReag = $rc->id_espacio_reagendado ?: $rc->id_espacio;
                    $modsReag = array_map('trim', explode(',', (string) $rc->id_modulo_reagendado));
                    $espaciosReag = EspacioAliasHelper::obtenerEquivalentes($espReag);
                    if ($rc->id_espacio) {
                        $espaciosReag = array_unique(array_merge($espaciosReag, EspacioAliasHelper::obtenerEquivalentes($rc->id_espacio)));
                    }

                    foreach ($modsReag as $mReag) {
                        if ($mReag === '') continue;
                        $mNum = preg_replace('/^[A-Z]{2}\./', '', $mReag);
                        foreach ($espaciosReag as $espR) {
                            $this->recuperacionesPorReagendadaCache["{$fReag}_{$espR}_{$mReag}_{$runNorm}"] = $rc;
                            $this->recuperacionesPorReagendadaCache["{$fReag}_{$espR}_{$mNum}_{$runNorm}"] = $rc;
                        }
                        if ($asigId !== '') {
                            $this->recuperacionesPorReagendadaCache["{$fReag}_{$asigId}_{$mReag}_{$runNorm}"] = $rc;
                            $this->recuperacionesPorReagendadaCache["{$fReag}_{$asigId}_{$mNum}_{$runNorm}"] = $rc;
                            $this->recuperacionesPorReagendadaCache["{$fReag}_{$asigId}_{$runNorm}"] = $rc;
                        }
                        if ($runNorm !== '') {
                            $this->recuperacionesPorReagendadaCache["{$fReag}_{$runNorm}_{$mReag}"] = $rc;
                            $this->recuperacionesPorReagendadaCache["{$fReag}_{$runNorm}_{$mNum}"] = $rc;
                        }
                    }
                    if ($runNorm !== '' && empty($this->recuperacionesPorReagendadaCache["{$fReag}_{$runNorm}"])) {
                        $this->recuperacionesPorReagendadaCache["{$fReag}_{$runNorm}"] = $rc;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Continuar si hay error o tabla ausente
        }

        // ── 2. CACHE DE RESERVAS (POR FECHA+ESPACIO Y POR FECHA PARA SALAS PARALELAS / CAMBIOS DE SALA / ESPONTÁNEAS) ──
        $todasReservas = Reserva::with([
                'profesor:run_profesor,name,id_carrera,id_area_academica',
                'profesor.carrera:id_carrera,nombre',
                'profesor.areaAcademica:id_area_academica,nombre_area_academica',
                'asignatura:id_asignatura,nombre_asignatura,codigo_asignatura,seccion,id_carrera,periodo',
                'asignatura.carrera:id_carrera,nombre,id_area_academica',
                'asignatura.carrera.areaAcademica:id_area_academica,nombre_area_academica',
            ])
            ->whereBetween('fecha_reserva', [$fechaInicio->toDateString(), $fechaFin->toDateString()])
            ->where(function($q) {
                $q->whereNotNull('run_profesor')
                  ->orWhereNotNull('run_solicitante');
            })
            ->whereNotNull('hora')
            ->get();

        $this->reservasCache = $todasReservas
            ->groupBy(function($reserva) {
                return Carbon::parse($reserva->fecha_reserva)->format('Y-m-d') . '_' . $reserva->id_espacio;
            })
            ->all();

        $this->reservasPorFechaCache = $todasReservas
            ->groupBy(function($reserva) {
                return Carbon::parse($reserva->fecha_reserva)->format('Y-m-d');
            })
            ->all();

        $reservasUsadasIds = [];

        // ── 3. CACHE DE SESIONES DE ASISTENCIA ESTUDIANTIL (RESPALDO PORTAL DOCENTE / ESPACIOS EXTERNOS) ──
        $this->sesionesAsistenciaCache = [];
        try {
            if (Schema::connection('tenant')->hasTable('sesiones_asistencia')) {
                $sesiones = SesionAsistencia::whereBetween('fecha', [$fechaInicio->toDateString(), $fechaFin->toDateString()])->get();
                foreach ($sesiones as $sesion) {
                    $fStr = Carbon::parse($sesion->fecha)->format('Y-m-d');
                    if ($sesion->id_asignatura) {
                        $this->sesionesAsistenciaCache["{$fStr}_asig_{$sesion->id_asignatura}"] = $sesion;
                    }
                    if ($sesion->id_profesor_colaborador) {
                        $this->sesionesAsistenciaCache["{$fStr}_colab_{$sesion->id_profesor_colaborador}"] = $sesion;
                    }
                    if ($sesion->run_profesor) {
                        $rNorm = $this->normalizeRun($sesion->run_profesor);
                        $this->sesionesAsistenciaCache["{$fStr}_run_{$rNorm}"] = $sesion;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Ignorar si la tabla aún no existe en algún entorno
        }

        // ── 4. MAPA DE CO-DOCENTES (TITULARES Y COLABORADORES) POR ASIGNATURA Y MÓDULO ──
        // Permite:
        // a) Reconocer el registro cuando el co-docente (titular o colaborador) abre la sala de la misma asignatura.
        // b) No penalizar con falso "Retiro anticipado" al titular cuando parte de sus módulos los dicta el colaborador.
        $coDocentesPorAsignatura = [];
        $modulosColaboradorPorAsig = [];

        $todosColabs = ProfesorColaborador::with(['profesor:run_profesor,name'])
            ->get();

        $planificacionesColabTodas = PlanificacionProfesorColaborador::withoutGlobalScope('vigencia_activa')
            ->with(['profesorColaborador.profesor:run_profesor,name'])
            ->get();

        foreach ($todosColabs as $c) {
            if ($c->id_asignatura && $c->run_profesor_colaborador) {
                $runColabNorm = $this->normalizeRun($c->run_profesor_colaborador);
                $coDocentesPorAsignatura[$c->id_asignatura][$runColabNorm] = $c->profesor->name ?? $runColabNorm;
            }
        }

        foreach ($planificacionesColabTodas as $pc) {
            $colab = $pc->profesorColaborador;
            if ($colab && $colab->id_asignatura && $colab->run_profesor_colaborador) {
                $runColabNorm = $this->normalizeRun($colab->run_profesor_colaborador);
                $modulosColaboradorPorAsig[$colab->id_asignatura . '_' . $pc->id_modulo][$runColabNorm] = [
                    'run' => $runColabNorm,
                    'nombre' => $colab->profesor->name ?? $runColabNorm,
                    'fecha_inicio' => $pc->fecha_inicio_vigencia ?? $colab->fecha_inicio,
                    'fecha_fin' => $pc->fecha_fin_vigencia ?? $colab->fecha_termino,
                ];
            }
        }

        // Mapa de semestres asociados a cada asignatura según sus horarios titulares
        $periodoActualReal = \App\Helpers\SemesterHelper::getCurrentAcademicYear() . '-' . \App\Helpers\SemesterHelper::getCurrentSemester();
        $asignaturasValidasPeriodo = [];
        $periodosPorAsignatura = [];
        try {
            $asigPeriodosRows = \Illuminate\Support\Facades\DB::connection('tenant')
                ->table('planificacion_asignaturas as pa')
                ->join('horarios as h', 'pa.id_horario', '=', 'h.id_horario')
                ->whereNotNull('pa.id_asignatura')
                ->whereNotNull('h.periodo')
                ->select('pa.id_asignatura', 'h.periodo', 'pa.fecha_fin_vigencia')
                ->get();
            $fIniStrCheck = $fechaInicio ? $fechaInicio->toDateString() : null;
            foreach ($asigPeriodosRows as $apr) {
                if ($apr->periodo === $periodoActualReal && $apr->fecha_fin_vigencia !== null && $fIniStrCheck && $apr->fecha_fin_vigencia < $fIniStrCheck) {
                    continue;
                }
                $periodosPorAsignatura[$apr->id_asignatura][$apr->periodo] = true;
            }
        } catch (\Throwable $e) {
        }

        // ── 5. PROCESAR PLANIFICACIONES DE TITULARES (INCLUYENDO HISTÓRICAS CON VIGENCIA) ──
        $tieneVigenciaPlan = Planificacion_Asignatura::tieneColumnaVigencia();
        $colsPlan = ['id', 'id_asignatura', 'id_espacio', 'id_modulo', 'id_horario'];
        if ($tieneVigenciaPlan) {
            $colsPlan = array_merge($colsPlan, ['fecha_inicio_vigencia', 'fecha_fin_vigencia', 'es_espacio_externo']);
        }
        $relEspacio = $tieneVigenciaPlan ? 'espacio:id_espacio,nombre_espacio,tipo_espacio,es_externo' : 'espacio:id_espacio,nombre_espacio,tipo_espacio';

        $query = Planificacion_Asignatura::withoutGlobalScope('vigencia_activa')
            ->select($colsPlan)
            ->with([
                'asignatura:id_asignatura,nombre_asignatura,codigo_asignatura,seccion,id_carrera,run_profesor,run_profesor_reemplazo,periodo',
                'asignatura.carrera:id_carrera,nombre,id_area_academica',
                'asignatura.carrera.areaAcademica:id_area_academica,nombre_area_academica',
                $relEspacio,
                'modulo:id_modulo,dia,hora_inicio,hora_termino',
                'horario' => function($query) {
                    $query->select('id_horario', 'run_profesor', 'periodo')
                        ->with([
                            'profesor:run_profesor,name,id_carrera,id_area_academica',
                            'profesor.carrera:id_carrera,nombre',
                            'profesor.areaAcademica:id_area_academica,nombre_area_academica',
                        ]);
                }
            ])
            ->whereHas('modulo')
            ->whereHas('horario.profesor');

        if ($periodo) {
            if ($tieneVigenciaPlan && $fechaInicio && $fechaFin) {
                $fIniStr = $fechaInicio->toDateString();
                $fFinStr = $fechaFin->toDateString();
                $query->where(function ($vq) use ($fIniStr) {
                    $vq->whereNull('fecha_fin_vigencia')
                       ->orWhere('fecha_fin_vigencia', '>=', $fIniStr);
                })->where(function ($vq) use ($fFinStr) {
                    $vq->whereNull('fecha_inicio_vigencia')
                       ->orWhere('fecha_inicio_vigencia', '<=', $fFinStr);
                });
            } elseif ($periodo === $periodoActualReal && $tieneVigenciaPlan) {
                $query->whereNull('fecha_fin_vigencia');
            }
            $query->whereHas('horario', function($q) use ($periodo) {
                $q->where('periodo', $periodo);
            });
        }

        if ($search) {
            $palabras = array_values(array_filter(preg_split('/\s+/', trim($search))));
            $searchTerm = '%' . trim($search) . '%';
            $cleanRun = preg_replace('/[^0-9kK]/', '', $search);

            $query->where(function($q) use ($searchTerm, $palabras, $cleanRun) {
                $q->whereHas('asignatura', function($aq) use ($searchTerm) {
                    $aq->where('nombre_asignatura', 'like', $searchTerm)
                       ->orWhere('codigo_asignatura', 'like', $searchTerm)
                       ->orWhere('seccion', 'like', $searchTerm);
                })
                ->orWhere('id_espacio', 'like', $searchTerm);

                if (!empty($cleanRun) && strlen($cleanRun) >= 3) {
                    $q->orWhereHas('horario.profesor', function($pq) use ($cleanRun) {
                        $pq->where('run_profesor', 'like', '%' . $cleanRun . '%')
                           ->orWhereRaw("REPLACE(REPLACE(run_profesor, '.', ''), '-', '') LIKE ?", ['%' . $cleanRun . '%']);
                    });
                }

                if (!empty($palabras)) {
                    $q->orWhereHas('horario.profesor', function($pq) use ($palabras) {
                        $pq->where(function($nameQ) use ($palabras) {
                            foreach ($palabras as $p) {
                                $nameQ->where('name', 'like', '%' . $p . '%');
                            }
                        });
                    });
                }
            });
        }

        $query->chunk(100, function($planificaciones) use (
            &$clasesData,
            &$clasesNoRealizadasUsadasIds,
            &$recuperacionesUsadasIds,
            &$reservasUsadasIds,
            &$coDocentesPorAsignatura,
            &$asignaturasValidasPeriodo,
            $fechas,
            $periodoPorFecha,
            $periodosModels,
            $dias,
            $fechasFeriado,
            $periodo,
            $estado
        ) {
            foreach ($planificaciones as $planificacion) {
                if (!$planificacion->modulo || !$planificacion->horario || !$planificacion->horario->profesor) {
                    continue;
                }

                $periodoPlan = $planificacion->horario->periodo ?? null;
                if (empty($periodoPlan) && !empty($planificacion->id_horario) && preg_match('/(\d{4}-[12])$/', (string) $planificacion->id_horario, $mP)) {
                    $periodoPlan = $mP[1];
                }
                if ($periodo && $periodoPlan && $periodoPlan !== $periodo) {
                    continue;
                }
                if ($periodo && $planificacion->asignatura && !empty($planificacion->asignatura->periodo) && $planificacion->asignatura->periodo !== $periodo) {
                    continue;
                }
                if ($planificacion->id_asignatura) {
                    $asignaturasValidasPeriodo[$planificacion->id_asignatura] = true;
                }

                $runProfesor = $this->normalizeRun($planificacion->horario->profesor->run_profesor);
                if ($planificacion->id_asignatura) {
                    $coDocentesPorAsignatura[$planificacion->id_asignatura][$runProfesor] = $planificacion->horario->profesor->name;
                    if (!empty($planificacion->asignatura?->run_profesor_reemplazo)) {
                        $runReemp = $this->normalizeRun($planificacion->asignatura->run_profesor_reemplazo);
                        $coDocentesPorAsignatura[$planificacion->id_asignatura][$runReemp] = 'Docente Reemplazo';
                    }
                }

                $diaModulo = ModulosHelper::normalizarDia($planificacion->modulo->dia);
                $inicioVigencia = $planificacion->fecha_inicio_vigencia ? Carbon::parse($planificacion->fecha_inicio_vigencia)->format('Y-m-d') : null;
                $finVigencia = $planificacion->fecha_fin_vigencia ? Carbon::parse($planificacion->fecha_fin_vigencia)->format('Y-m-d') : null;

                // Acotar siempre la vigencia máxima del horario a los límites de su propio semestre
                if ($periodoPlan) {
                    $limPlan = \App\Helpers\SemesterHelper::getLimitesPeriodo($periodoPlan, $periodosModels);
                    $iniSemPlan = $limPlan['inicio']->format('Y-m-d');
                    $finSemPlan = $limPlan['fin']->format('Y-m-d');
                    if (!$inicioVigencia || $inicioVigencia < $iniSemPlan) {
                        $inicioVigencia = $iniSemPlan;
                    }
                    if (!$finVigencia || $finVigencia > $finSemPlan) {
                        $finVigencia = $finSemPlan;
                    }
                }

                $esExterno = (bool) ($planificacion->es_espacio_externo || ($planificacion->espacio && $planificacion->espacio->esEspacioExterno()));

                foreach ($fechas as $fechaStr) {
                    $periodoFecha = $periodoPorFecha[$fechaStr] ?? $periodo;

                    // No mezclar semestres: el horario de un semestre solo aplica en fechas de ese mismo semestre
                    if ($periodoPlan && $periodoFecha && $periodoPlan !== $periodoFecha) {
                        continue;
                    }

                    // Respetar vigencia de horario (cuando hubo ajustes durante el semestre)
                    if ($inicioVigencia && $fechaStr < $inicioVigencia) {
                        continue;
                    }
                    if ($finVigencia && $fechaStr > $finVigencia) {
                        continue;
                    }

                    $fecha = Carbon::parse($fechaStr);
                    $diaFecha = ModulosHelper::normalizarDia($dias[$fecha->dayOfWeek]);
                    
                    if ($diaFecha === $diaModulo) {
                        $claveClase = $fechaStr . '_' . 
                                      $planificacion->id_espacio . '_' . 
                                      $planificacion->id_modulo . '_' . 
                                      $runProfesor;
                        
                        $estadoStr = 'Planificada';
                        $horaEntrada = null;
                        $horaSalida = null;
                        $motivo = null;
                        $observaciones = null;
                        $claseId = null;

                        if (isset($fechasFeriado[$fechaStr])) {
                            $estadoStr = 'Feriado/Justificado';
                            $motivo = $fechasFeriado[$fechaStr];
                            $observaciones = 'Clase no realizada por día feriado o período sin actividades';

                            if (isset($this->clasesNoRealizadasCache[$claveClase])) {
                                $claseNoRealizada = $this->clasesNoRealizadasCache[$claveClase];
                                $claseId = $claseNoRealizada->id;
                                $clasesNoRealizadasUsadasIds[$claseNoRealizada->id] = true;
                                $estadoStr = match($claseNoRealizada->estado) {
                                    'no_realizada' => 'Feriado/Justificado',
                                    'realizada', 'registrada' => 'Realizada',
                                    'justificado'  => 'Feriado/Justificado',
                                    'recuperada'   => 'Recuperada',
                                    'pendiente', 'reagendada', 'programada', 'confirmada' => 'Pendiente de Recuperación',
                                    default        => 'Feriado/Justificado',
                                };
                                $motivo = $claseNoRealizada->motivo ?: $motivo;
                                $observaciones = $claseNoRealizada->observaciones ?: $observaciones;
                            }

                            if ($estado && $estadoStr !== $this->transformEstado($estado)) {
                                continue;
                            }

                            $clasesData->push([
                                'id'                => $claseId,
                                'fecha'             => clone $fecha,
                                'dia'               => ucfirst($diaFecha),
                                'periodo'           => $periodoPlan ?: ($periodoFecha ?: 'N/A'),
                                'profesor'          => $planificacion->horario->profesor->name,
                                'run_profesor'      => $runProfesor,
                                'ua'                => $this->resolverUa($planificacion->asignatura, $planificacion->horario->profesor),
                                'carrera'           => $this->resolverNombreUa($planificacion->asignatura, $planificacion->horario->profesor),
                                'escuela'           => $this->resolverEscuela($planificacion->asignatura, $planificacion->horario->profesor),
                                'id_escuela'        => $this->resolverIdEscuela($planificacion->asignatura, $planificacion->horario->profesor),
                                'asignatura'        => $planificacion->asignatura->nombre_asignatura ?? 'N/A',
                                'codigo_asignatura' => $planificacion->asignatura->codigo_asignatura ?? 'N/A',
                                'seccion'           => $planificacion->asignatura->seccion ?? 'N/A',
                                'id_asignatura'     => $planificacion->id_asignatura,
                                'espacio'           => $planificacion->id_espacio,
                                'modulo'            => preg_replace('/^[A-Z]{2}\./', '', $planificacion->id_modulo),
                                'id_modulo_raw'     => $planificacion->id_modulo,
                                'hora_inicio'       => $planificacion->modulo->hora_inicio,
                                'hora_fin'          => $planificacion->modulo->hora_termino,
                                'estado'            => $estadoStr,
                                'hora_entrada'      => null,
                                'hora_salida'       => null,
                                'motivo'            => $motivo,
                                'observaciones'     => $observaciones,
                                'rol_bloque'        => 'titular',
                            ]);
                            continue;
                        }
                        
                        $ahora = Carbon::now();
                        $fechaClase = Carbon::parse($fechaStr);
                        $horaFinModulo = Carbon::parse($planificacion->modulo->hora_termino);
                        $horaInicioModulo = Carbon::parse($planificacion->modulo->hora_inicio);
                        $numModulo = (int) preg_replace('/^[A-Z]{2}\./', '', $planificacion->id_modulo);
                        
                        $minutosMargenIngreso = ModulosHelper::getMargenIngresoMinutos($planificacion->id_modulo);
                        $fechaHoraFinClase = $fechaClase->copy()->setTimeFromTimeString($horaFinModulo->format('H:i:s'));

                        // Buscar match con Reserva primero (en espacio exacto, espacio alternativo/paralelo o por co-docente)
                        $runsAceptados = [$runProfesor => $planificacion->horario->profesor->name];
                        if ($planificacion->id_asignatura && isset($coDocentesPorAsignatura[$planificacion->id_asignatura])) {
                            foreach ($coDocentesPorAsignatura[$planificacion->id_asignatura] as $rCo => $nomCo) {
                                $runsAceptados[$rCo] = $nomCo;
                            }
                        }

                        $matchReserva = $this->resolverReservaParaClase(
                            $fechaStr,
                            $planificacion->id_espacio,
                            $planificacion->id_asignatura,
                            $runProfesor,
                            $runsAceptados,
                            $horaInicioModulo,
                            $horaFinModulo,
                            $minutosMargenIngreso,
                            $numModulo
                        );

                        $estadoOverrideManual = false;
                        if ($matchReserva) {
                            $reserva = $matchReserva['reserva'];
                            $reservasUsadasIds[$reserva->id_reserva] = true;
                            $estadoStr = 'Realizada';
                            $horaEntrada = $reserva->hora;
                            $horaSalida = $reserva->hora_salida;

                            if (!empty($matchReserva['nota'])) {
                                $observaciones = $matchReserva['nota'];
                            }

                            if ($matchReserva['ingreso_directo']) {
                                $horaInicioReserva = Carbon::parse($reserva->hora);
                                $diferencia = $horaInicioReserva->diffInMinutes($horaInicioModulo, false);
                                if ($diferencia > 15) {
                                    $obsAtraso = "Atraso de {$diferencia} minutos";
                                    $observaciones = $observaciones ? "{$observaciones} | {$obsAtraso}" : $obsAtraso;
                                }
                            }

                            $infoCnrMatch = $this->resolverCnrORecuperacion(
                                $fechaStr,
                                $planificacion->id_espacio,
                                $planificacion->id_modulo,
                                $runProfesor,
                                $planificacion->id_asignatura,
                                $numModulo
                            );
                            if ($infoCnrMatch) {
                                if ($infoCnrMatch['tipo'] === 'cnr') {
                                    $cnrReg = $infoCnrMatch['registro'];
                                    $claseId = $cnrReg->id;
                                    $clasesNoRealizadasUsadasIds[$claseId] = true;
                                    if ($this->esOverrideManualCnr($cnrReg)) {
                                        $estadoStr = $this->transformEstado($cnrReg->estado);
                                        $motivo = $cnrReg->motivo ?: $motivo;
                                        $observaciones = $cnrReg->observaciones ?: $observaciones;
                                        $estadoOverrideManual = true;
                                    }
                                } else {
                                    $recuperacionesUsadasIds[$infoCnrMatch['registro']->id_recuperacion] = true;
                                    if (!empty($infoCnrMatch['registro']->id_clase_no_realizada)) {
                                        $clasesNoRealizadasUsadasIds[$infoCnrMatch['registro']->id_clase_no_realizada] = true;
                                        $claseId = $infoCnrMatch['registro']->id_clase_no_realizada;
                                    } else {
                                        $claseId = $infoCnrMatch['registro']->id_recuperacion;
                                    }
                                }
                            }
                        }
                        else {
                            $infoCnrMatch = $this->resolverCnrORecuperacion(
                                $fechaStr,
                                $planificacion->id_espacio,
                                $planificacion->id_modulo,
                                $runProfesor,
                                $planificacion->id_asignatura,
                                $numModulo
                            );
                            if ($infoCnrMatch) {
                                if ($infoCnrMatch['tipo'] === 'cnr') {
                                    $claseNoRealizada = $infoCnrMatch['registro'];
                                    $claseId = $claseNoRealizada->id;
                                    $clasesNoRealizadasUsadasIds[$claseNoRealizada->id] = true;
                                    $estadoStr = match($claseNoRealizada->estado) {
                                        'no_realizada' => 'No Registrada',
                                        'realizada', 'registrada' => 'Realizada',
                                        'justificado'  => 'Justificada',
                                        'recuperada'   => 'Recuperada',
                                        'pendiente', 'reagendada', 'programada', 'confirmada' => 'Pendiente de Recuperación',
                                        default        => 'No Registrada',
                                    };
                                    if ($estadoStr === 'No Registrada' && (str_contains(mb_strtolower($claseNoRealizada->observaciones ?? '', 'UTF-8'), 'reagendad') || str_contains(mb_strtolower($claseNoRealizada->observaciones ?? '', 'UTF-8'), 'recupera'))) {
                                        $estadoStr = 'Pendiente de Recuperación';
                                    }
                                    $motivo = $claseNoRealizada->motivo;
                                    $observaciones = $claseNoRealizada->observaciones;
                                    $estadoOverrideManual = $this->esOverrideManualCnr($claseNoRealizada);
                                } elseif ($infoCnrMatch['tipo'] === 'rec_original') {
                                    $rc = $infoCnrMatch['registro'];
                                    $recuperacionesUsadasIds[$rc->id_recuperacion] = true;
                                    if (!empty($rc->id_clase_no_realizada)) {
                                        $clasesNoRealizadasUsadasIds[$rc->id_clase_no_realizada] = true;
                                        $claseId = $rc->id_clase_no_realizada;
                                    } else {
                                        $claseId = $rc->id_recuperacion;
                                    }
                                    $estadoStr = ($rc->estado === 'realizada') ? 'Recuperada' : 'Pendiente de Recuperación';
                                    $motivo = $rc->notas ?: 'Clase reagendada';
                                    $fReagFormat = Carbon::parse($rc->fecha_reagendada)->format('d/m/Y');
                                    $observaciones = "Clase reagendada para el {$fReagFormat} (" . ($rc->id_espacio_reagendado ?: $planificacion->id_espacio) . ", módulo " . ($rc->id_modulo_reagendado ?: $planificacion->id_modulo) . ")";
                                    if ($rc->notas) {
                                        $observaciones .= " - " . $rc->notas;
                                    }
                                } elseif ($infoCnrMatch['tipo'] === 'rec_destino') {
                                    $rc = $infoCnrMatch['registro'];
                                    $recuperacionesUsadasIds[$rc->id_recuperacion] = true;
                                    if (!empty($rc->id_clase_no_realizada)) {
                                        $clasesNoRealizadasUsadasIds[$rc->id_clase_no_realizada] = true;
                                        $claseId = $rc->id_clase_no_realizada;
                                    } else {
                                        $claseId = $rc->id_recuperacion;
                                    }
                                    $estadoStr = ($rc->estado === 'realizada') ? 'Recuperada' : 'Pendiente de Recuperación';
                                    $motivo = $rc->notas ?: 'Recuperación programada';
                                    $fOrigFormat = Carbon::parse($rc->fecha_clase_original)->format('d/m/Y');
                                    $observaciones = "Recuperación de clase reagendada originalmente del {$fOrigFormat}";
                                    if ($rc->notas) {
                                        $observaciones .= " - " . $rc->notas;
                                    }
                                }
                            }
                        }

                        // Respaldo por lista de asistencia del Portal Docente o Espacio Externo (Gimnasio UdeC / Pista Atlética)
                        if (!$estadoOverrideManual && ($estadoStr === 'Planificada' || $estadoStr === 'No Registrada')) {
                            $sesionAsist = ($planificacion->id_asignatura && isset($this->sesionesAsistenciaCache["{$fechaStr}_asig_{$planificacion->id_asignatura}"]))
                                ? $this->sesionesAsistenciaCache["{$fechaStr}_asig_{$planificacion->id_asignatura}"]
                                : ($this->sesionesAsistenciaCache["{$fechaStr}_run_{$runProfesor}"] ?? null);

                            if ($sesionAsist && (!$sesionAsist->id_asignatura || $sesionAsist->id_asignatura == $planificacion->id_asignatura)) {
                                $estadoStr = 'Realizada';
                                $motivo = null;
                                $observaciones = 'Respaldada por lista de asistencia de estudiantes' . ($sesionAsist->id_espacio ? " ({$sesionAsist->id_espacio})" : '');
                            } elseif ($esExterno && $fechaHoraFinClase < $ahora) {
                                $estadoStr = 'Realizada';
                                $motivo = null;
                                $observaciones = "Actividad realizada en espacio externo ({$planificacion->id_espacio})";
                            } elseif ($estadoStr === 'Planificada' && $fechaHoraFinClase < $ahora) {
                                $estadoStr = 'No Registrada';
                                $motivo = 'Sin registro de acceso';
                                $observaciones = 'No se detectó ingreso durante el horario de clase';
                            }
                        }
                        
                        if ($estadoStr === 'Planificada') {
                            continue;
                        }
                        
                        if ($estado && $estadoStr !== $this->transformEstado($estado)) {
                            continue;
                        }
                        
                        $clasesData->push([
                            'id' => $claseId,
                            'fecha' => clone $fecha,
                            'dia' => ucfirst($diaFecha),
                            'periodo' => $periodoPlan ?: ($periodoFecha ?: 'N/A'),
                            'profesor' => $planificacion->horario->profesor->name,
                            'run_profesor' => $runProfesor,
                            'ua' => $this->resolverUa($planificacion->asignatura, $planificacion->horario->profesor),
                            'carrera' => $this->resolverNombreUa($planificacion->asignatura, $planificacion->horario->profesor),
                            'escuela' => $this->resolverEscuela($planificacion->asignatura, $planificacion->horario->profesor),
                            'id_escuela' => $this->resolverIdEscuela($planificacion->asignatura, $planificacion->horario->profesor),
                            'asignatura' => $planificacion->asignatura->nombre_asignatura ?? 'N/A',
                            'codigo_asignatura' => $planificacion->asignatura->codigo_asignatura ?? 'N/A',
                            'seccion' => $planificacion->asignatura->seccion ?? 'N/A',
                            'id_asignatura' => $planificacion->id_asignatura,
                            'espacio' => $planificacion->id_espacio,
                            'modulo' => preg_replace('/^[A-Z]{2}\./', '', $planificacion->id_modulo),
                            'id_modulo_raw' => $planificacion->id_modulo,
                            'hora_inicio' => $planificacion->modulo->hora_inicio,
                            'hora_fin' => $planificacion->modulo->hora_termino,
                            'estado' => $estadoStr,
                            'hora_entrada' => $horaEntrada,
                            'hora_salida' => $horaSalida,
                            'motivo' => $motivo,
                            'observaciones' => $observaciones,
                            'hora_deteccion' => $fechaHoraFinClase,
                            'rol_bloque' => 'titular',
                        ]);
                    }
                }
            }
            
            unset($planificaciones);
            gc_collect_cycles();
        });

        // ── 6. PROCESAR PLANIFICACIONES DE PROFESORES COLABORADORES (INCLUYENDO HISTÓRICAS CON VIGENCIA) ──
        $tieneVigenciaColab = PlanificacionProfesorColaborador::tieneColumnaVigencia();
        $colsColab = ['id', 'id_profesor_colaborador', 'id_espacio', 'id_modulo', 'created_at', 'updated_at'];
        if ($tieneVigenciaColab) {
            $colsColab = array_merge($colsColab, ['fecha_inicio_vigencia', 'fecha_fin_vigencia']);
        }

        $queryColab = PlanificacionProfesorColaborador::withoutGlobalScope('vigencia_activa')
            ->select($colsColab)
            ->with([
                'modulo:id_modulo,dia,hora_inicio,hora_termino',
                $relEspacio,
                'profesorColaborador' => function($q) {
                    $q->select('id', 'run_profesor_colaborador', 'id_asignatura', 'nombre_asignatura_temporal', 'fecha_inicio', 'fecha_termino', 'estado', 'tipo_clase', 'created_at', 'updated_at')
                      ->with([
                          'profesor:run_profesor,name,id_carrera,id_area_academica',
                          'profesor.carrera:id_carrera,nombre',
                          'profesor.areaAcademica:id_area_academica,nombre_area_academica',
                          'asignatura:id_asignatura,nombre_asignatura,codigo_asignatura,seccion,id_carrera,run_profesor,periodo',
                          'asignatura.carrera:id_carrera,nombre,id_area_academica',
                          'asignatura.carrera.areaAcademica:id_area_academica,nombre_area_academica',
                      ]);
                }
            ])
            ->whereHas('modulo')
            ->whereHas('profesorColaborador.profesor');

        if ($periodo) {
            if ($tieneVigenciaColab && $fechaInicio && $fechaFin) {
                $fIniStr = $fechaInicio->toDateString();
                $fFinStr = $fechaFin->toDateString();
                $queryColab->where(function ($vq) use ($fIniStr) {
                    $vq->whereNull('fecha_fin_vigencia')
                       ->orWhere('fecha_fin_vigencia', '>=', $fIniStr);
                })->where(function ($vq) use ($fFinStr) {
                    $vq->whereNull('fecha_inicio_vigencia')
                       ->orWhere('fecha_inicio_vigencia', '<=', $fFinStr);
                });
            } elseif ($periodo === $periodoActualReal && $tieneVigenciaColab) {
                $queryColab->whereNull('fecha_fin_vigencia');
            }
        }

        if ($search) {
            $palabras = array_values(array_filter(preg_split('/\s+/', trim($search))));
            $searchTerm = '%' . trim($search) . '%';
            $cleanRun = preg_replace('/[^0-9kK]/', '', $search);

            $queryColab->where(function($q) use ($searchTerm, $palabras, $cleanRun) {
                $q->whereHas('profesorColaborador.asignatura', function($aq) use ($searchTerm) {
                    $aq->where('nombre_asignatura', 'like', $searchTerm)
                       ->orWhere('codigo_asignatura', 'like', $searchTerm)
                       ->orWhere('seccion', 'like', $searchTerm);
                })
                ->orWhereHas('profesorColaborador', function($cq) use ($searchTerm) {
                    $cq->where('nombre_asignatura_temporal', 'like', $searchTerm);
                })
                ->orWhere('id_espacio', 'like', $searchTerm);

                if (!empty($cleanRun) && strlen($cleanRun) >= 3) {
                    $q->orWhereHas('profesorColaborador.profesor', function($pq) use ($cleanRun) {
                        $pq->where('run_profesor', 'like', '%' . $cleanRun . '%')
                           ->orWhereRaw("REPLACE(REPLACE(run_profesor, '.', ''), '-', '') LIKE ?", ['%' . $cleanRun . '%']);
                    });
                }

                if (!empty($palabras)) {
                    $q->orWhereHas('profesorColaborador.profesor', function($pq) use ($palabras) {
                        $pq->where(function($nameQ) use ($palabras) {
                            foreach ($palabras as $p) {
                                $nameQ->where('name', 'like', '%' . $p . '%');
                            }
                        });
                    });
                }
            });
        }

        $queryColab->chunk(100, function($planificacionesColab) use (
            &$clasesData,
            &$clasesNoRealizadasUsadasIds,
            &$recuperacionesUsadasIds,
            &$reservasUsadasIds,
            &$coDocentesPorAsignatura,
            &$asignaturasValidasPeriodo,
            $periodosPorAsignatura,
            $periodosModels,
            $fechas,
            $periodoPorFecha,
            $dias,
            $fechasFeriado,
            $periodo,
            $estado
        ) {
            foreach ($planificacionesColab as $planificacion) {
                $colab = $planificacion->profesorColaborador;
                if (!$planificacion->modulo || !$colab || !$colab->profesor) {
                    continue;
                }

                $periodosColab = $this->resolverPeriodosColaborador($planificacion, $colab, $periodosPorAsignatura, $periodosModels);
                if ($periodo && !empty($periodosColab) && !isset($periodosColab[$periodo])) {
                    continue;
                }

                $diaModulo = ModulosHelper::normalizarDia($planificacion->modulo->dia);
                $profesorModel = $colab->profesor;
                $asignaturaNombre = $colab->asignatura->nombre_asignatura ?? $colab->nombre_asignatura_temporal ?? 'N/A';
                $asignaturaCodigo = $colab->asignatura->codigo_asignatura ?? 'N/A';
                $asignaturaSeccion = $colab->asignatura->seccion ?? 'N/A';
                $idAsignatura = $colab->id_asignatura;
                if ($idAsignatura) {
                    $asignaturasValidasPeriodo[$idAsignatura] = true;
                }

                // Fechas de vigencia del colaborador y de la planificación específica
                $inicioColab = $colab->fecha_inicio ? Carbon::parse($colab->fecha_inicio)->format('Y-m-d') : null;
                $finColab = $colab->fecha_termino ? Carbon::parse($colab->fecha_termino)->format('Y-m-d') : null;
                $inicioPlan = $planificacion->fecha_inicio_vigencia ? Carbon::parse($planificacion->fecha_inicio_vigencia)->format('Y-m-d') : null;
                $finPlan = $planificacion->fecha_fin_vigencia ? Carbon::parse($planificacion->fecha_fin_vigencia)->format('Y-m-d') : null;

                // Acotar estrictamente la vigencia del colaborador al semestre al que pertenece
                $periodoUnicoColab = (!empty($periodosColab) && count($periodosColab) === 1)
                    ? (string) array_key_first($periodosColab)
                    : ($periodo ?: null);
                if ($periodoUnicoColab) {
                    $limColab = SemesterHelper::getLimitesPeriodo($periodoUnicoColab, $periodosModels);
                    $limColabIni = $limColab['inicio']->format('Y-m-d');
                    $limColabFin = $limColab['fin']->format('Y-m-d');
                    if (!$inicioColab || $inicioColab < $limColabIni) {
                        $inicioColab = $limColabIni;
                    }
                    if (!$inicioPlan || $inicioPlan < $limColabIni) {
                        $inicioPlan = $limColabIni;
                    }
                    if (!$finColab || $finColab > $limColabFin) {
                        $finColab = $limColabFin;
                    }
                    if (!$finPlan || $finPlan > $limColabFin) {
                        $finPlan = $limColabFin;
                    }
                }

                $esExterno = (bool) (
                    $colab->tipo_clase === 'actividad_externa' ||
                    ($planificacion->espacio && $planificacion->espacio->esEspacioExterno())
                );

                foreach ($fechas as $fechaStr) {
                    $periodoFecha = $periodoPorFecha[$fechaStr] ?? $periodo;

                    // No mezclar semestres: validar que el bloque colaborador pertenezca al semestre de la fecha
                    if ($periodo && $periodoFecha !== $periodo) {
                        continue;
                    }
                    if (!empty($periodosColab) && !isset($periodosColab[$periodoFecha])) {
                        continue;
                    }

                    // Respetar rango de fechas del colaborador y vigencia de su bloque
                    if ($inicioColab && $fechaStr < $inicioColab) {
                        continue;
                    }
                    if ($finColab && $fechaStr > $finColab) {
                        continue;
                    }
                    if ($inicioPlan && $fechaStr < $inicioPlan) {
                        continue;
                    }
                    if ($finPlan && $fechaStr > $finPlan) {
                        continue;
                    }

                    $fecha = Carbon::parse($fechaStr);
                    $diaFecha = ModulosHelper::normalizarDia($dias[$fecha->dayOfWeek]);

                    if ($diaFecha === $diaModulo) {
                        $runProfesor = $this->normalizeRun($profesorModel->run_profesor);

                        $claveClase = $fechaStr . '_' . 
                                      $planificacion->id_espacio . '_' . 
                                      $planificacion->id_modulo . '_' . 
                                      $runProfesor;

                        $estadoStr = 'Planificada';
                        $horaEntrada = null;
                        $horaSalida = null;
                        $motivo = null;
                        $observaciones = null;
                        $claseId = null;

                        // 1. Feriados
                        if (isset($fechasFeriado[$fechaStr])) {
                            $estadoStr = 'Feriado/Justificado';
                            $motivo = $fechasFeriado[$fechaStr];
                            $observaciones = 'Clase no realizada por día feriado o período sin actividades';

                            if (isset($this->clasesNoRealizadasCache[$claveClase])) {
                                $claseNoRealizada = $this->clasesNoRealizadasCache[$claveClase];
                                $claseId = $claseNoRealizada->id;
                                $clasesNoRealizadasUsadasIds[$claseNoRealizada->id] = true;
                                $estadoStr = match($claseNoRealizada->estado) {
                                    'no_realizada' => 'Feriado/Justificado',
                                    'realizada', 'registrada' => 'Realizada',
                                    'justificado'  => 'Feriado/Justificado',
                                    'recuperada'   => 'Recuperada',
                                    'pendiente', 'reagendada', 'programada', 'confirmada' => 'Pendiente de Recuperación',
                                    default        => 'Feriado/Justificado',
                                };
                                $motivo = $claseNoRealizada->motivo ?: $motivo;
                                $observaciones = $claseNoRealizada->observaciones ?: $observaciones;
                            }

                            if ($estado && $estadoStr !== $this->transformEstado($estado)) {
                                continue;
                            }

                            $clasesData->push([
                                'id'                => $claseId,
                                'fecha'             => clone $fecha,
                                'dia'               => ucfirst($diaFecha),
                                'periodo'           => $periodoFecha,
                                'profesor'          => $profesorModel->name,
                                'run_profesor'      => $runProfesor,
                                'ua'                => $this->resolverUa($colab->asignatura, $profesorModel),
                                'carrera'           => $this->resolverNombreUa($colab->asignatura, $profesorModel),
                                'escuela'           => $this->resolverEscuela($colab->asignatura, $profesorModel),
                                'id_escuela'        => $this->resolverIdEscuela($colab->asignatura, $profesorModel),
                                'asignatura'        => $asignaturaNombre,
                                'codigo_asignatura' => $asignaturaCodigo,
                                'seccion'           => $asignaturaSeccion,
                                'id_asignatura'     => $idAsignatura,
                                'espacio'           => $planificacion->id_espacio,
                                'modulo'            => preg_replace('/^[A-Z]{2}\./', '', $planificacion->id_modulo),
                                'id_modulo_raw'     => $planificacion->id_modulo,
                                'hora_inicio'       => $planificacion->modulo->hora_inicio,
                                'hora_fin'          => $planificacion->modulo->hora_termino,
                                'estado'            => $estadoStr,
                                'hora_entrada'      => null,
                                'hora_salida'       => null,
                                'motivo'            => $motivo,
                                'observaciones'     => $observaciones,
                                'rol_bloque'        => 'colaborador',
                            ]);
                            continue;
                        }

                        $ahora = Carbon::now();
                        $fechaClase = Carbon::parse($fechaStr);
                        $horaFinModulo = Carbon::parse($planificacion->modulo->hora_termino);
                        $horaInicioModulo = Carbon::parse($planificacion->modulo->hora_inicio);
                        $numModulo = (int) preg_replace('/^[A-Z]{2}\./', '', $planificacion->id_modulo);
                        $minutosMargenIngreso = ModulosHelper::getMargenIngresoMinutos($planificacion->id_modulo);
                        $fechaHoraFinClase = $fechaClase->copy()->setTimeFromTimeString($horaFinModulo->format('H:i:s'));

                        $runsAceptados = [$runProfesor => $profesorModel->name];
                        if ($idAsignatura && isset($coDocentesPorAsignatura[$idAsignatura])) {
                            foreach ($coDocentesPorAsignatura[$idAsignatura] as $rCo => $nomCo) {
                                $runsAceptados[$rCo] = $nomCo;
                            }
                        }
                        if ($colab->asignatura && !empty($colab->asignatura->run_profesor)) {
                            $runTitular = $this->normalizeRun($colab->asignatura->run_profesor);
                            if (!isset($runsAceptados[$runTitular])) {
                                $runsAceptados[$runTitular] = 'Docente Responsable';
                            }
                        }

                        $matchReserva = $this->resolverReservaParaClase(
                            $fechaStr,
                            $planificacion->id_espacio,
                            $idAsignatura,
                            $runProfesor,
                            $runsAceptados,
                            $horaInicioModulo,
                            $horaFinModulo,
                            $minutosMargenIngreso,
                            $numModulo
                        );

                        $estadoOverrideManual = false;
                        if ($matchReserva) {
                            $reserva = $matchReserva['reserva'];
                            $reservasUsadasIds[$reserva->id_reserva] = true;
                            $estadoStr = 'Realizada';
                            $horaEntrada = $reserva->hora;
                            $horaSalida = $reserva->hora_salida;

                            if (!empty($matchReserva['nota'])) {
                                $observaciones = $matchReserva['nota'];
                            }

                            if ($matchReserva['ingreso_directo']) {
                                $horaInicioReserva = Carbon::parse($reserva->hora);
                                $diferencia = $horaInicioReserva->diffInMinutes($horaInicioModulo, false);
                                if ($diferencia > 15) {
                                    $obsAtraso = "Atraso de {$diferencia} minutos";
                                    $observaciones = $observaciones ? "{$observaciones} | {$obsAtraso}" : $obsAtraso;
                                }
                            }

                            $infoCnrMatch = $this->resolverCnrORecuperacion(
                                $fechaStr,
                                $planificacion->id_espacio,
                                $planificacion->id_modulo,
                                $runProfesor,
                                $idAsignatura,
                                $numModulo
                            );
                            if ($infoCnrMatch) {
                                if ($infoCnrMatch['tipo'] === 'cnr') {
                                    $cnrReg = $infoCnrMatch['registro'];
                                    $claseId = $cnrReg->id;
                                    $clasesNoRealizadasUsadasIds[$claseId] = true;
                                    if ($this->esOverrideManualCnr($cnrReg)) {
                                        $estadoStr = $this->transformEstado($cnrReg->estado);
                                        $motivo = $cnrReg->motivo ?: $motivo;
                                        $observaciones = $cnrReg->observaciones ?: $observaciones;
                                        $estadoOverrideManual = true;
                                    }
                                } else {
                                    $recuperacionesUsadasIds[$infoCnrMatch['registro']->id_recuperacion] = true;
                                    if (!empty($infoCnrMatch['registro']->id_clase_no_realizada)) {
                                        $clasesNoRealizadasUsadasIds[$infoCnrMatch['registro']->id_clase_no_realizada] = true;
                                        $claseId = $infoCnrMatch['registro']->id_clase_no_realizada;
                                    } else {
                                        $claseId = $infoCnrMatch['registro']->id_recuperacion;
                                    }
                                }
                            }
                        }
                        else {
                            $infoCnrMatch = $this->resolverCnrORecuperacion(
                                $fechaStr,
                                $planificacion->id_espacio,
                                $planificacion->id_modulo,
                                $runProfesor,
                                $idAsignatura,
                                $numModulo
                            );
                            if ($infoCnrMatch) {
                                if ($infoCnrMatch['tipo'] === 'cnr') {
                                    $claseNoRealizada = $infoCnrMatch['registro'];
                                    $claseId = $claseNoRealizada->id;
                                    $clasesNoRealizadasUsadasIds[$claseNoRealizada->id] = true;
                                    $estadoStr = match($claseNoRealizada->estado) {
                                        'no_realizada' => 'No Registrada',
                                        'realizada', 'registrada' => 'Realizada',
                                        'justificado'  => 'Justificada',
                                        'recuperada'   => 'Recuperada',
                                        'pendiente', 'reagendada', 'programada', 'confirmada' => 'Pendiente de Recuperación',
                                        default        => 'No Registrada',
                                    };
                                    if ($estadoStr === 'No Registrada' && (str_contains(mb_strtolower($claseNoRealizada->observaciones ?? '', 'UTF-8'), 'reagendad') || str_contains(mb_strtolower($claseNoRealizada->observaciones ?? '', 'UTF-8'), 'recupera'))) {
                                        $estadoStr = 'Pendiente de Recuperación';
                                    }
                                    $motivo = $claseNoRealizada->motivo;
                                    $observaciones = $claseNoRealizada->observaciones;
                                    $estadoOverrideManual = $this->esOverrideManualCnr($claseNoRealizada);
                                } elseif ($infoCnrMatch['tipo'] === 'rec_original') {
                                    $rc = $infoCnrMatch['registro'];
                                    $recuperacionesUsadasIds[$rc->id_recuperacion] = true;
                                    if (!empty($rc->id_clase_no_realizada)) {
                                        $clasesNoRealizadasUsadasIds[$rc->id_clase_no_realizada] = true;
                                        $claseId = $rc->id_clase_no_realizada;
                                    } else {
                                        $claseId = $rc->id_recuperacion;
                                    }
                                    $estadoStr = ($rc->estado === 'realizada') ? 'Recuperada' : 'Pendiente de Recuperación';
                                    $motivo = $rc->notas ?: 'Clase reagendada';
                                    $fReagFormat = Carbon::parse($rc->fecha_reagendada)->format('d/m/Y');
                                    $observaciones = "Clase reagendada para el {$fReagFormat} (" . ($rc->id_espacio_reagendado ?: $planificacion->id_espacio) . ", módulo " . ($rc->id_modulo_reagendado ?: $planificacion->id_modulo) . ")";
                                    if ($rc->notas) {
                                        $observaciones .= " - " . $rc->notas;
                                    }
                                } elseif ($infoCnrMatch['tipo'] === 'rec_destino') {
                                    $rc = $infoCnrMatch['registro'];
                                    $recuperacionesUsadasIds[$rc->id_recuperacion] = true;
                                    if (!empty($rc->id_clase_no_realizada)) {
                                        $clasesNoRealizadasUsadasIds[$rc->id_clase_no_realizada] = true;
                                        $claseId = $rc->id_clase_no_realizada;
                                    } else {
                                        $claseId = $rc->id_recuperacion;
                                    }
                                    $estadoStr = ($rc->estado === 'realizada') ? 'Recuperada' : 'Pendiente de Recuperación';
                                    $motivo = $rc->notas ?: 'Recuperación programada';
                                    $fOrigFormat = Carbon::parse($rc->fecha_clase_original)->format('d/m/Y');
                                    $observaciones = "Recuperación de clase reagendada originalmente del {$fOrigFormat}";
                                    if ($rc->notas) {
                                        $observaciones .= " - " . $rc->notas;
                                    }
                                }
                            }
                        }

                        // Respaldo por lista de asistencia del Portal Docente o Espacio Externo
                        if (!$estadoOverrideManual && ($estadoStr === 'Planificada' || $estadoStr === 'No Registrada')) {
                            $sesionAsist = $this->sesionesAsistenciaCache["{$fechaStr}_colab_{$colab->id}"]
                                ?? ($idAsignatura ? ($this->sesionesAsistenciaCache["{$fechaStr}_asig_{$idAsignatura}"] ?? null) : null)
                                ?? ($this->sesionesAsistenciaCache["{$fechaStr}_run_{$runProfesor}"] ?? null);

                            if ($sesionAsist) {
                                $estadoStr = 'Realizada';
                                $motivo = null;
                                $observaciones = 'Respaldada por lista de asistencia de estudiantes' . ($sesionAsist->id_espacio ? " ({$sesionAsist->id_espacio})" : '');
                            } elseif ($esExterno && $fechaHoraFinClase < $ahora) {
                                $estadoStr = 'Realizada';
                                $motivo = null;
                                $observaciones = "Actividad realizada en espacio externo ({$planificacion->id_espacio})";
                            } elseif ($estadoStr === 'Planificada' && $fechaHoraFinClase < $ahora) {
                                $estadoStr = 'No Registrada';
                                $motivo = 'Sin registro de acceso';
                                $observaciones = 'No se detectó ingreso durante el horario de clase';
                            }
                        }

                        if ($estadoStr === 'Planificada') {
                            continue;
                        }

                        if ($estado && $estadoStr !== $this->transformEstado($estado)) {
                            continue;
                        }

                        $clasesData->push([
                            'id'                => $claseId,
                            'fecha'             => clone $fecha,
                            'dia'               => ucfirst($diaFecha),
                            'periodo'           => $periodoFecha,
                            'profesor'          => $profesorModel->name,
                            'run_profesor'      => $runProfesor,
                            'ua'                => $this->resolverUa($colab->asignatura, $profesorModel),
                            'carrera'           => $this->resolverNombreUa($colab->asignatura, $profesorModel),
                                'escuela'           => $this->resolverEscuela($colab->asignatura, $profesorModel),
                                'id_escuela'        => $this->resolverIdEscuela($colab->asignatura, $profesorModel),
                            'asignatura'        => $asignaturaNombre,
                            'codigo_asignatura' => $asignaturaCodigo,
                            'seccion'           => $asignaturaSeccion,
                            'id_asignatura'     => $idAsignatura,
                            'espacio'           => $planificacion->id_espacio,
                            'modulo'            => preg_replace('/^[A-Z]{2}\./', '', $planificacion->id_modulo),
                            'id_modulo_raw'     => $planificacion->id_modulo,
                            'hora_inicio'       => $planificacion->modulo->hora_inicio,
                            'hora_fin'          => $planificacion->modulo->hora_termino,
                            'estado'            => $estadoStr,
                            'hora_entrada'      => $horaEntrada,
                            'hora_salida'       => $horaSalida,
                            'motivo'            => $motivo,
                            'observaciones'     => $observaciones,
                            'hora_deteccion'    => $fechaHoraFinClase,
                            'rol_bloque'        => 'colaborador',
                        ]);
                    }
                }
            }

            unset($planificacionesColab);
            gc_collect_cycles();
        });

        // ── 7. RESCATAR REGISTROS HISTÓRICOS EN CLASES_NO_REALIZADAS QUE CAMBIARON DE HORARIO O COLABORADOR ──
        foreach ($todasClasesNoRealizadas as $cnr) {
            if (isset($clasesNoRealizadasUsadasIds[$cnr->id])) {
                continue;
            }

            $fechaCnr = Carbon::parse($cnr->fecha_clase);
            $fechaCnrStr = $fechaCnr->format('Y-m-d');
            $periodoFechaCnr = $periodoPorFecha[$fechaCnrStr] ?? $this->resolverPeriodoParaFecha($fechaCnrStr, $periodosModels);

            if ($periodo && $periodoFechaCnr !== $periodo) {
                continue;
            }
            if ($periodo && !empty($cnr->periodo) && $cnr->periodo !== $periodo) {
                continue;
            }
            if ($cnr->estado === 'no_realizada') {
                continue;
            }
            if ($periodo && $cnr->asignatura && !empty($cnr->asignatura->periodo) && $cnr->asignatura->periodo !== $periodo) {
                continue;
            }
            if (!empty($asignaturasValidasPeriodo) && !empty($cnr->id_asignatura) && $cnr->id_asignatura !== 'RESERVA' && !isset($asignaturasValidasPeriodo[$cnr->id_asignatura])) {
                continue;
            }

            $diaFecha = ModulosHelper::normalizarDia($dias[$fechaCnr->dayOfWeek] ?? '');
            $runProfNorm = $this->normalizeRun($cnr->run_profesor);
            $obsHist = $cnr->observaciones;
            if (empty($obsHist)) {
                $obsHist = 'Registro histórico conservado tras ajuste de horario/docente';
            }

            $modulosCnr = array_values(array_filter(array_map('trim', explode(',', (string) $cnr->id_modulo))));
            if (empty($modulosCnr)) {
                $modulosCnr = [(string) $cnr->id_modulo];
            }

            foreach ($modulosCnr as $idModIndividual) {
                $modNumStr = preg_replace('/^[A-Z]{2}\./', '', $idModIndividual);
                $numModInt = (int) $modNumStr;
                $horarioCanon = ModulosHelper::getHorarioModulo($diaFecha, $numModInt);
                $horaInicioMod = $horarioCanon['inicio'] ?? ($cnr->modulo->hora_inicio ?? '08:10:00');
                $horaFinMod = $horarioCanon['fin'] ?? ($cnr->modulo->hora_termino ?? '09:00:00');

                $resMatchInfo = $this->resolverReservaParaClase(
                    $fechaCnrStr,
                    (string) $cnr->id_espacio,
                    $cnr->id_asignatura,
                    $runProfNorm,
                    [$runProfNorm => true],
                    Carbon::parse($horaInicioMod),
                    Carbon::parse($horaFinMod),
                    30,
                    $numModInt
                );
                $reservaMatch = $resMatchInfo['reserva'] ?? null;

                $estadoStr = match($cnr->estado) {
                    'no_realizada'                                         => 'No Registrada',
                    'realizada', 'registrada'                              => 'Realizada',
                    'justificado'                                          => 'Justificada',
                    'recuperada'                                           => 'Recuperada',
                    'pendiente', 'reagendada', 'programada', 'confirmada'  => 'Pendiente de Recuperación',
                    default                                                => 'No Registrada',
                };
                if ($estadoStr === 'No Registrada' && (str_contains(mb_strtolower($obsHist ?? '', 'UTF-8'), 'reagendad') || str_contains(mb_strtolower($obsHist ?? '', 'UTF-8'), 'recupera'))) {
                    $estadoStr = 'Pendiente de Recuperación';
                }

                $horaEntradaCnr = null;
                $horaSalidaCnr = null;

                if ($reservaMatch) {
                    $reservasUsadasIds[$reservaMatch->id_reserva] = true;
                    $horaEntradaCnr = $reservaMatch->hora;
                    $horaSalidaCnr = $reservaMatch->hora_salida;
                    $esRec = in_array($cnr->estado, ['pendiente', 'recuperada'], true)
                        || strtolower($reservaMatch->tipo_reserva ?? '') === 'recuperacion'
                        || str_contains(mb_strtolower($obsHist, 'UTF-8'), 'reagendada')
                        || str_contains(mb_strtolower($obsHist, 'UTF-8'), 'recupera');
                    $estadoStr = $esRec ? 'Recuperada' : 'Realizada';
                }

                if ($estado && $estadoStr !== $this->transformEstado($estado)) {
                    continue;
                }

                $clasesData->push([
                    'id'                => $cnr->id,
                    'fecha'             => clone $fechaCnr,
                    'dia'               => ucfirst($diaFecha),
                    'periodo'           => $periodoFechaCnr,
                    'profesor'          => $cnr->profesor->name ?? $cnr->run_profesor,
                    'run_profesor'      => $runProfNorm,
                    'ua'                => $this->resolverUa($cnr->asignatura, $cnr->profesor),
                    'carrera'           => $this->resolverNombreUa($cnr->asignatura, $cnr->profesor),
                    'escuela'           => $this->resolverEscuela($cnr->asignatura, $cnr->profesor),
                    'id_escuela'        => $this->resolverIdEscuela($cnr->asignatura, $cnr->profesor),
                    'asignatura'        => $cnr->asignatura->nombre_asignatura ?? 'N/A',
                    'codigo_asignatura' => $cnr->asignatura->codigo_asignatura ?? 'N/A',
                    'seccion'           => $cnr->asignatura->seccion ?? 'N/A',
                    'id_asignatura'     => $cnr->id_asignatura,
                    'espacio'           => $cnr->id_espacio,
                    'modulo'            => $modNumStr,
                    'id_modulo_raw'     => $idModIndividual,
                    'hora_inicio'       => $horaInicioMod,
                    'hora_fin'          => $horaFinMod,
                    'estado'            => $estadoStr,
                    'hora_entrada'      => $horaEntradaCnr,
                    'hora_salida'       => $horaSalidaCnr,
                    'motivo'            => $cnr->motivo,
                    'observaciones'     => $obsHist,
                    'hora_deteccion'    => (in_array($cnr->estado, ['pendiente', 'recuperada'], true) || str_contains(mb_strtolower($obsHist, 'UTF-8'), 'reagendad') || str_contains(mb_strtolower($obsHist, 'UTF-8'), 'recupera')) ? (!empty($horaEntradaCnr) ? Carbon::parse($fechaCnrStr . ' ' . $horaEntradaCnr) : $fechaCnr->copy()->setTimeFromTimeString($horaFinMod)) : ($cnr->hora_deteccion ?? $fechaCnr->copy()->setTimeFromTimeString($horaFinMod)),
                    'rol_bloque'        => 'historico',
                ]);
            }
        }

        // ── 7.1 RESCATAR RECUPERACIONES REAGENDADAS QUE NO COINCIDEN CON PLANIFICACIÓN HABITUAL ──
        foreach ($todasRecuperaciones as $rc) {
            if (isset($recuperacionesUsadasIds[$rc->id_recuperacion])) {
                continue;
            }
            if (!$rc->fecha_reagendada) {
                continue;
            }

            $fechaRc = Carbon::parse($rc->fecha_reagendada);
            $fechaRcStr = $fechaRc->format('Y-m-d');

            if ($fechaRcStr < $fechaInicio->toDateString() || $fechaRcStr > $fechaFin->toDateString()) {
                continue;
            }

            $periodoFechaRc = $periodoPorFecha[$fechaRcStr] ?? $this->resolverPeriodoParaFecha($fechaRcStr, $periodosModels);
            if ($periodo && $periodoFechaRc !== $periodo) {
                continue;
            }

            $diaFecha = ModulosHelper::normalizarDia($dias[$fechaRc->dayOfWeek] ?? '');
            $runProfNorm = $this->normalizeRun($rc->run_profesor);
            $espReag = $rc->id_espacio_reagendado ?: $rc->id_espacio;
            $modulosRc = array_values(array_filter(array_map('trim', explode(',', (string) $rc->id_modulo_reagendado))));
            if (empty($modulosRc)) {
                $modulosRc = ['JU.1'];
            }

            foreach ($modulosRc as $idModIndividual) {
                $modNumStr = preg_replace('/^[A-Z]{2}\./', '', $idModIndividual);
                $numModInt = (int) $modNumStr;
                $horarioCanon = ModulosHelper::getHorarioModulo($diaFecha, $numModInt);
                $horaInicioMod = $horarioCanon['inicio'] ?? '08:10:00';
                $horaFinMod = $horarioCanon['fin'] ?? '09:00:00';

                $resMatchInfo = $this->resolverReservaParaClase(
                    $fechaRcStr,
                    (string) $espReag,
                    $rc->id_asignatura,
                    $runProfNorm,
                    [$runProfNorm => true],
                    Carbon::parse($horaInicioMod),
                    Carbon::parse($horaFinMod),
                    30,
                    $numModInt
                );
                $reservaMatch = $resMatchInfo['reserva'] ?? null;

                $estadoStr = ($rc->estado === 'realizada') ? 'Recuperada' : 'Pendiente de Recuperación';
                $horaEntradaCnr = null;
                $horaSalidaCnr = null;

                if ($reservaMatch) {
                    $reservasUsadasIds[$reservaMatch->id_reserva] = true;
                    $horaEntradaCnr = $reservaMatch->hora;
                    $horaSalidaCnr = $reservaMatch->hora_salida;
                    $estadoStr = 'Recuperada';
                }

                if ($estado && $estadoStr !== $this->transformEstado($estado)) {
                    continue;
                }

                $obsRec = "Recuperación reagendada";
                if ($rc->fecha_clase_original) {
                    $obsRec .= " (originalmente del " . Carbon::parse($rc->fecha_clase_original)->format('d/m/Y') . ")";
                }
                if ($rc->notas) {
                    $obsRec .= " - " . $rc->notas;
                }

                $clasesData->push([
                    'id'                => $rc->id_clase_no_realizada ?? $rc->id_recuperacion,
                    'fecha'             => clone $fechaRc,
                    'dia'               => ucfirst($diaFecha),
                    'periodo'           => $periodoFechaRc,
                    'profesor'          => $rc->profesor->name ?? $rc->run_profesor,
                    'run_profesor'      => $runProfNorm,
                    'ua'                => $this->resolverUa($rc->asignatura, $rc->profesor),
                    'carrera'           => $this->resolverNombreUa($rc->asignatura, $rc->profesor),
                    'escuela'           => $this->resolverEscuela($rc->asignatura, $rc->profesor),
                    'id_escuela'        => $this->resolverIdEscuela($rc->asignatura, $rc->profesor),
                    'asignatura'        => $rc->asignatura->nombre_asignatura ?? 'N/A',
                    'codigo_asignatura' => $rc->asignatura->codigo_asignatura ?? 'N/A',
                    'seccion'           => $rc->asignatura->seccion ?? 'N/A',
                    'id_asignatura'     => $rc->id_asignatura,
                    'espacio'           => $espReag,
                    'modulo'            => $modNumStr,
                    'id_modulo_raw'     => $idModIndividual,
                    'hora_inicio'       => $horaInicioMod,
                    'hora_fin'          => $horaFinMod,
                    'estado'            => $estadoStr,
                    'hora_entrada'      => $horaEntradaCnr,
                    'hora_salida'       => $horaSalidaCnr,
                    'motivo'            => $rc->notas ?: 'Clase reagendada',
                    'observaciones'     => $obsRec,
                    'hora_deteccion'    => !empty($horaEntradaCnr) ? Carbon::parse($fechaRcStr . ' ' . $horaEntradaCnr) : $fechaRc->copy()->setTimeFromTimeString($horaFinMod),
                    'rol_bloque'        => 'reagendada',
                ]);
            }
        }

        // ── 8. RESCATAR RESERVAS ESPONTÁNEAS, DE LABORATORIO ADICIONAL, RECUPERACIONES Y HORARIOS ANTERIORES ──
        foreach ($todasReservas as $res) {
            if (isset($reservasUsadasIds[$res->id_reserva])) {
                continue;
            }
            // Solo incluir reservas de docentes (o con asignatura asociada) activas o finalizadas
            if (empty($res->run_profesor) && empty($res->id_asignatura)) {
                continue;
            }
            if (!empty($res->estado) && !in_array(strtolower($res->estado), ['activa', 'finalizada'], true)) {
                continue;
            }

            if ($search && !$this->reservaCoincideConBusqueda($res, $search)) {
                continue;
            }

            $esRecuperacion = strtolower($res->tipo_reserva ?? '') === 'recuperacion'
                || str_contains(mb_strtolower($res->observaciones ?? '', 'UTF-8'), 'recupera')
                || str_contains(mb_strtolower($res->nombre_actividad ?? '', 'UTF-8'), 'recupera');

            $estadoReservaStr = $esRecuperacion ? 'Recuperada' : 'Realizada';

            if ($estado && $estadoReservaStr !== $this->transformEstado($estado)) {
                continue;
            }

            $fechaRes = Carbon::parse($res->fecha_reserva);
            if ($fechaRes->dayOfWeek < 1 || $fechaRes->dayOfWeek > 6) {
                continue;
            }
            $fechaResStr = $fechaRes->format('Y-m-d');
            $periodoFechaRes = $periodoPorFecha[$fechaResStr] ?? $this->resolverPeriodoParaFecha($fechaResStr, $periodosModels);
            if ($periodo && $periodoFechaRes !== $periodo) {
                continue;
            }
            if ($periodo && $res->asignatura && !empty($res->asignatura->periodo) && $res->asignatura->periodo !== $periodo) {
                continue;
            }

            $diaFecha = ModulosHelper::normalizarDia($dias[$fechaRes->dayOfWeek]);
            $prefijosDias = ['DO', 'LU', 'MA', 'MI', 'JU', 'VI', 'SA'];
            $prefijoDia = $prefijosDias[$fechaRes->dayOfWeek];

            $rangoModulos = $this->inferirModulosDeReserva($res, $diaFecha);
            $runProfNorm = $this->normalizeRun($res->run_profesor ?? $res->run_solicitante);
            $nombreProfesor = $res->profesor->name ?? ($res->run_profesor ?? $res->run_solicitante);
            $nombreAsig = $res->asignatura->nombre_asignatura ?? ($res->nombre_actividad ?: 'Reserva Académica / Uso de Sala');
            $codigoAsig = $res->asignatura->codigo_asignatura ?? 'RESERVA';
            $seccionAsig = $res->asignatura->seccion ?? 'N/A';

            $etiquetaTipo = match(strtolower($res->tipo_reserva ?? '')) {
                'espontanea' => 'Reserva espontánea registrada',
                'recuperacion' => 'Recuperación de clase registrada',
                'directa', 'recurrente' => 'Reserva de sala registrada',
                default => 'Registro efectivo de uso de sala',
            };
            if (!empty($res->observaciones) && !str_contains($res->observaciones, 'RESERVA CREADA MANUALMENTE')) {
                $etiquetaTipo .= ' | ' . $res->observaciones;
            }

            foreach ($rangoModulos as $numMod) {
                $horarioCanon = ModulosHelper::getHorarioModulo($diaFecha, (int) $numMod);
                $idModRaw = "{$prefijoDia}.{$numMod}";
                $claveCnrRes = $fechaResStr . "_{$res->id_espacio}_{$idModRaw}_{$runProfNorm}";
                $cnrRes = $this->clasesNoRealizadasCache[$claveCnrRes] ?? null;

                $estadoFinalRes = $estadoReservaStr;
                $motivoFinalRes = $esRecuperacion ? 'Recuperación de clase' : null;
                $obsFinalRes = $etiquetaTipo;
                $idFinalRes = null;

                if ($cnrRes) {
                    $idFinalRes = $cnrRes->id;
                    $clasesNoRealizadasUsadasIds[$cnrRes->id] = true;
                    $estadoFinalRes = match($cnrRes->estado) {
                        'no_realizada' => 'No Registrada',
                        'realizada', 'registrada' => 'Realizada',
                        'justificado'  => 'Justificada',
                        'recuperada', 'pendiente', 'reagendada', 'programada', 'confirmada' => 'Recuperada',
                        default        => $estadoReservaStr,
                    };
                    $motivoFinalRes = $cnrRes->motivo ?: $motivoFinalRes;
                    $obsFinalRes = $cnrRes->observaciones ?: $obsFinalRes;
                }

                $horaDeteccionRes = ($res->hora ? Carbon::parse($fechaResStr . ' ' . $res->hora) : null) ?? $cnrRes?->hora_deteccion ?? $fechaRes;


                $clasesData->push([
                    'id'                => $idFinalRes,
                    'fecha'             => clone $fechaRes,
                    'dia'               => ucfirst($diaFecha),
                    'periodo'           => $periodoFechaRes,
                    'profesor'          => $nombreProfesor,
                    'run_profesor'      => $runProfNorm,
                    'ua'                => $this->resolverUa($res->asignatura, $res->profesor),
                    'carrera'           => $this->resolverNombreUa($res->asignatura, $res->profesor),
                    'escuela'           => $this->resolverEscuela($res->asignatura, $res->profesor),
                    'id_escuela'        => $this->resolverIdEscuela($res->asignatura, $res->profesor),
                    'asignatura'        => $nombreAsig,
                    'codigo_asignatura' => $codigoAsig,
                    'seccion'           => $seccionAsig,
                    'id_asignatura'     => $res->id_asignatura,
                    'espacio'           => $res->id_espacio,
                    'modulo'            => (string) $numMod,
                    'id_modulo_raw'     => $idModRaw,
                    'hora_inicio'       => $horarioCanon['inicio'] ?? $res->hora,
                    'hora_fin'          => $horarioCanon['fin'] ?? ($res->hora_salida ?? $res->hora),
                    'estado'            => $estadoFinalRes,
                    'hora_entrada'      => $res->hora,
                    'hora_salida'       => $res->hora_salida,
                    'motivo'            => $motivoFinalRes,
                    'observaciones'     => $obsFinalRes,
                    'hora_deteccion'    => $horaDeteccionRes,
                    'rol_bloque'        => 'reserva_directa',
                ]);
            }
        }

        $this->clasesNoRealizadasCache = [];
        $this->reservasCache = [];
        $this->reservasPorFechaCache = [];
        $this->sesionesAsistenciaCache = [];

        $clasesData = $clasesData->unique(function($item) {
            return $item['fecha']->format('Y-m-d') . '_' . $item['espacio'] . '_' . $item['modulo'] . '_' . $this->normalizeRun($item['run_profesor']) . '_' . ($item['id_asignatura'] ?? '');
        });

        $clasesAgrupadas = $clasesData->groupBy(function($item) {
            return $item['fecha']->format('Y-m-d') . '_' . $item['espacio'] . '_' . $this->normalizeRun($item['run_profesor']) . '_' . ($item['id_asignatura'] ?? '');
        });

        $clasesProcesadas = new Collection();

        foreach ($clasesAgrupadas as $grupoKey => $items) {
            $itemsOrdenados = $items->sortBy('hora_inicio')->values();

            $bloquesConsecutivos = [];
            $bloqueActual = [];
            $ultimoModuloNum = null;

            foreach ($itemsOrdenados as $item) {
                $moduloNum = (int)$item['modulo'];
                if (empty($bloqueActual)) {
                    $bloqueActual[] = $item;
                } else {
                    if ($moduloNum === $ultimoModuloNum + 1) {
                        $bloqueActual[] = $item;
                    } else {
                        $bloquesConsecutivos[] = $bloqueActual;
                        $bloqueActual = [$item];
                    }
                }
                $ultimoModuloNum = $moduloNum;
            }
            if (!empty($bloqueActual)) {
                $bloquesConsecutivos[] = $bloqueActual;
            }

            foreach ($bloquesConsecutivos as $bloque) {
                $bloqueItems = collect($bloque);

                // Determinar si parte de este bloque de titular es cubierto por un docente colaborador
                // (Ej: bloque de 4 módulos donde el responsable dicta los 2 primeros y el colaborador los 2 siguientes)
                $modulosDelTitularExigibles = $bloqueItems->filter(function ($bItem) use ($modulosColaboradorPorAsig) {
                    if (($bItem['rol_bloque'] ?? '') !== 'titular' || empty($bItem['id_asignatura'])) {
                        return true;
                    }
                    $claveAsigMod = $bItem['id_asignatura'] . '_' . ($bItem['id_modulo_raw'] ?? '');
                    if (!isset($modulosColaboradorPorAsig[$claveAsigMod])) {
                        return true;
                    }
                    $fStr = $bItem['fecha']->format('Y-m-d');
                    foreach ($modulosColaboradorPorAsig[$claveAsigMod] as $runColab => $infoColab) {
                        if ($runColab !== $bItem['run_profesor']) {
                            $ini = $infoColab['fecha_inicio'] ? Carbon::parse($infoColab['fecha_inicio'])->format('Y-m-d') : null;
                            $fin = $infoColab['fecha_fin'] ? Carbon::parse($infoColab['fecha_fin'])->format('Y-m-d') : null;
                            if ((!$ini || $fStr >= $ini) && (!$fin || $fStr <= $fin)) {
                                return false;
                            }
                        }
                    }
                    return true;
                });

                $tieneModulosCompartidosConColaborador = $modulosDelTitularExigibles->count() < $bloqueItems->count();

                $horaSalidaBloque = null;
                foreach ($bloqueItems as $item) {
                    if (in_array($item['estado'], ['Realizada', 'Recuperada'], true) && !empty($item['hora_salida'])) {
                        $horaSalidaBloque = $item['hora_salida'];
                        break;
                    }
                }

                if ($horaSalidaBloque !== null) {
                    $horaSalidaReal = Carbon::parse($horaSalidaBloque);
                    $posicionN = 0;
                    $totalModulosBloque = $tieneModulosCompartidosConColaborador && $modulosDelTitularExigibles->isNotEmpty()
                        ? $modulosDelTitularExigibles->count()
                        : count($bloqueItems);

                    $modulosCompletados = 0;
                    foreach ($bloqueItems as $bItem) {
                        $horarioCanon = ModulosHelper::getHorarioModulo($bItem['dia'], (int) $bItem['modulo']);
                        $finModulo = Carbon::parse($horarioCanon ? $horarioCanon['fin'] : $bItem['hora_fin']);
                        if ($horaSalidaReal->gte($finModulo->subMinutes(10))) {
                            $modulosCompletados++;
                        }
                    }

                    $itemsActualizados = collect();
                    foreach ($bloqueItems as $item) {
                        $posicionN++;

                        // Si este módulo específico está delegado a un colaborador y el titular ya completó sus módulos previos, no exigir permanencia al titular
                        $claveAsigMod = ($item['id_asignatura'] ?? '') . '_' . ($item['id_modulo_raw'] ?? '');
                        $moduloCubiertoPorColaborador = ($item['rol_bloque'] ?? '') === 'titular'
                            && !empty($item['id_asignatura'])
                            && isset($modulosColaboradorPorAsig[$claveAsigMod]);

                        if ($item['estado'] === 'Realizada' && !empty($item['hora_entrada']) && !$moduloCubiertoPorColaborador) {
                            $toleranciaMinutos = 10 * ($posicionN - 1);

                            $horarioCanon    = ModulosHelper::getHorarioModulo($item['dia'], (int) $item['modulo']);
                            $horaFinCanonica = $horarioCanon ? $horarioCanon['fin'] : $item['hora_fin'];
                            $horaMinimaSalida = Carbon::parse($horaFinCanonica)->subMinutes($toleranciaMinutos);

                            if ($horaSalidaReal->lt($horaMinimaSalida)) {
                                $horaPrimerModulo = Carbon::parse($bloqueItems->first()['hora_inicio'] ?? $horaSalidaBloque);
                                $minutosDesdeInicio = $horaPrimerModulo->diffInMinutes($horaSalidaReal);

                                if ($minutosDesdeInicio > 40) {
                                    $minutosAntes = $horaSalidaReal->diffInMinutes($horaMinimaSalida);
                                    if ($minutosAntes >= 5 && $modulosCompletados < $totalModulosBloque) {
                                        $item['estado'] = 'Realizada';
                                        $obsRetiro = "Retiro anticipado: Se retiró {$minutosAntes} min antes del mínimo (completó {$modulosCompletados} de {$totalModulosBloque} módulos)";
                                        $item['observaciones'] = !empty($item['observaciones']) 
                                            ? $item['observaciones'] . " | " . $obsRetiro 
                                            : $obsRetiro;
                                    }
                                }
                            }
                        } elseif ($moduloCubiertoPorColaborador && $horaSalidaReal->lt(Carbon::parse($item['hora_fin'])->subMinutes(10))) {
                            $obsComp = 'Módulo compartido/continuado por docente colaborador';
                            $item['observaciones'] = !empty($item['observaciones'])
                                ? $item['observaciones'] . ' | ' . $obsComp
                                : $obsComp;
                        }
                        $itemsActualizados->push($item);
                    }
                    $bloqueItems = $itemsActualizados;
                }

                $realizadas = $bloqueItems->filter(function ($item) {
                    return in_array($item['estado'], ['Realizada', 'Recuperada'], true) && !empty($item['hora_entrada']) && $item['hora_entrada'] !== 'N/A';
                });
                $totalRealizadas = $realizadas->count();

                if ($totalRealizadas > 1) {
                    $firstIndex = $realizadas->keys()->first();
                    $lastIndex  = $realizadas->keys()->last();

                    foreach ($bloqueItems as $index => $item) {
                        if ($index === $firstIndex) {
                            $item['hora_salida'] = null;
                        } elseif ($index === $lastIndex) {
                            $item['hora_entrada'] = null;
                        } elseif ($realizadas->has($index)) {
                            $item['hora_entrada'] = null;
                            $item['hora_salida']  = null;
                        }
                        $clasesProcesadas->push($item);
                    }
                } else {
                    foreach ($bloqueItems as $item) {
                        $clasesProcesadas->push($item);
                    }
                }
            }
        }

        $clasesData = $clasesProcesadas;

        // Mostrar solo docentes que imparten clases en el período consultado (titulares con horario del período o colaboradores del período)
        if ($periodo) {
            $runsDocentesPeriodo = \App\Helpers\SemesterHelper::getRunsDocentesDelPeriodo($periodo, $periodosModels);
            if ($runsDocentesPeriodo !== null) {
                $totalAntes = $clasesData->count();
                $clasesData = $clasesData->filter(function ($item) use ($runsDocentesPeriodo) {
                    return isset($runsDocentesPeriodo[$this->normalizeRun($item['run_profesor'] ?? '')]);
                })->values();
                if ($clasesData->count() !== $totalAntes) {
                    try {
                        \Illuminate\Support\Facades\Log::debug('[TodasClasesService] Clases de docentes fuera del período descartadas', [
                            'periodo' => $periodo,
                            'descartadas' => $totalAntes - $clasesData->count(),
                        ]);
                    } catch (\Throwable $e) {
                        // Ignorar errores de escritura si no hay permisos sobre storage/logs
                    }
                }
            }
        }

        if ($ua) {
            $uaStr = trim((string)$ua);
            $uaNorm = mb_strtolower($uaStr, 'UTF-8');

            try {
                \Illuminate\Support\Facades\Log::debug('[TodasClasesService] Filtrando por UA', [
                    'ua_buscada' => $uaStr,
                    'total_antes_filtro' => $clasesData->count(),
                    'valores_ua_unicos' => $clasesData->pluck('ua')->unique()->values()->toArray(),
                ]);
            } catch (\Throwable $e) {
                // Ignorar errores de log
            }

            $clasesData = $clasesData->filter(function($item) use ($uaStr, $uaNorm) {
                $itemUa = trim((string)($item['ua'] ?? ''));
                if ($itemUa === $uaStr) {
                    return true;
                }
                $carreraNombre = mb_strtolower(trim((string)($item['carrera'] ?? '')), 'UTF-8');
                return str_contains($carreraNombre, $uaNorm);
            });

            try {
                \Illuminate\Support\Facades\Log::debug('[TodasClasesService] Resultado filtro UA', [
                    'total_despues_filtro' => $clasesData->count(),
                ]);
            } catch (\Throwable $e) {
                // Ignorar errores de log
            }
        }

        return $clasesData->sortBy([
            ['fecha', 'desc'],
            ['espacio', 'asc'],
            ['modulo', 'asc'],
        ])->values();
    }

    /**
     * Busca la reserva que corresponde a una clase y módulo específico.
     * Soporta:
     *  1. Separación estricta de bloques en el mismo día (ej. 2 laboratorios en distintos horarios).
     *  2. Co-docencia (titular y colaborador compartiendo asignatura).
     *  3. Salas dobles/paralelas (ej. salas 215 y 212) o cambio de laboratorio/espacio para la misma clase.
     */
    /**
     * Busca el registro de ClaseNoRealizada o RecuperacionClase asociado a una clase planificada.
     */
    private function resolverCnrORecuperacion(
        string $fechaStr,
        string $idEspacio,
        ?string $idModulo,
        string $runProfesor,
        ?string $idAsignatura = null,
        ?int $numModulo = null
    ): ?array {
        $modRaw = $idModulo ? trim($idModulo) : '';
        $modNum = $numModulo ? (string) $numModulo : preg_replace('/^[A-Z]{2}\./', '', $modRaw);
        $espacios = EspacioAliasHelper::obtenerEquivalentes($idEspacio);
        $runNorm = $this->normalizeRun($runProfesor);

        // 0. Si la CNR encontrada está "no_realizada" pero existe una recuperación/reagendamiento para esta
        //    misma fecha original y módulo, la recuperación tiene prioridad. Esto ocurre cuando el detector
        //    automático vuelve a crear la CNR en la fecha original después de que la CNR original fue movida
        //    a la nueva fecha al reagendar.
        $cnrPrevio = $this->buscarCnrPorModulo($fechaStr, $espacios, $modRaw, $modNum, $runNorm, $idAsignatura);
        if ($cnrPrevio && $cnrPrevio->estado === 'no_realizada') {
            $recOrig = $this->buscarRecuperacionOriginalPorModulo($fechaStr, $espacios, $modRaw, $modNum, $runNorm, $idAsignatura);
            if ($recOrig && $recOrig->estado !== 'obviada') {
                return ['tipo' => 'rec_original', 'registro' => $recOrig];
            }
        }

        // 1. Buscar en clasesNoRealizadasCache por Espacio
        foreach ($espacios as $esp) {
            if ($modRaw !== '' && isset($this->clasesNoRealizadasCache["{$fechaStr}_{$esp}_{$modRaw}_{$runNorm}"])) {
                return ['tipo' => 'cnr', 'registro' => $this->clasesNoRealizadasCache["{$fechaStr}_{$esp}_{$modRaw}_{$runNorm}"]];
            }
            if ($modNum !== '' && isset($this->clasesNoRealizadasCache["{$fechaStr}_{$esp}_{$modNum}_{$runNorm}"])) {
                return ['tipo' => 'cnr', 'registro' => $this->clasesNoRealizadasCache["{$fechaStr}_{$esp}_{$modNum}_{$runNorm}"]];
            }
        }
        // 1.1 Buscar en clasesNoRealizadasCache por Asignatura
        if ($idAsignatura) {
            if ($modRaw !== '' && isset($this->clasesNoRealizadasCache["{$fechaStr}_{$idAsignatura}_{$modRaw}_{$runNorm}"])) {
                return ['tipo' => 'cnr', 'registro' => $this->clasesNoRealizadasCache["{$fechaStr}_{$idAsignatura}_{$modRaw}_{$runNorm}"]];
            }
            if ($modNum !== '' && isset($this->clasesNoRealizadasCache["{$fechaStr}_{$idAsignatura}_{$modNum}_{$runNorm}"])) {
                return ['tipo' => 'cnr', 'registro' => $this->clasesNoRealizadasCache["{$fechaStr}_{$idAsignatura}_{$modNum}_{$runNorm}"]];
            }
            if (isset($this->clasesNoRealizadasCache["{$fechaStr}_{$idAsignatura}_{$runNorm}"])) {
                return ['tipo' => 'cnr', 'registro' => $this->clasesNoRealizadasCache["{$fechaStr}_{$idAsignatura}_{$runNorm}"]];
            }
        }
        // 1.2 Buscar en clasesNoRealizadasCache directo por Docente + Módulo
        if ($runNorm !== '') {
            if ($modRaw !== '' && isset($this->clasesNoRealizadasCache["{$fechaStr}_{$runNorm}_{$modRaw}"])) {
                return ['tipo' => 'cnr', 'registro' => $this->clasesNoRealizadasCache["{$fechaStr}_{$runNorm}_{$modRaw}"]];
            }
            if ($modNum !== '' && isset($this->clasesNoRealizadasCache["{$fechaStr}_{$runNorm}_{$modNum}"])) {
                return ['tipo' => 'cnr', 'registro' => $this->clasesNoRealizadasCache["{$fechaStr}_{$runNorm}_{$modNum}"]];
            }
        }

        // 2. Buscar si la clase fue reagendada originalmente en esta fecha
        foreach ($espacios as $esp) {
            if ($modRaw !== '' && isset($this->recuperacionesPorOriginalCache["{$fechaStr}_{$esp}_{$modRaw}_{$runNorm}"])) {
                return ['tipo' => 'rec_original', 'registro' => $this->recuperacionesPorOriginalCache["{$fechaStr}_{$esp}_{$modRaw}_{$runNorm}"]];
            }
            if ($modNum !== '' && isset($this->recuperacionesPorOriginalCache["{$fechaStr}_{$esp}_{$modNum}_{$runNorm}"])) {
                return ['tipo' => 'rec_original', 'registro' => $this->recuperacionesPorOriginalCache["{$fechaStr}_{$esp}_{$modNum}_{$runNorm}"]];
            }
        }
        if ($idAsignatura) {
            if ($modRaw !== '' && isset($this->recuperacionesPorOriginalCache["{$fechaStr}_{$idAsignatura}_{$modRaw}_{$runNorm}"])) {
                return ['tipo' => 'rec_original', 'registro' => $this->recuperacionesPorOriginalCache["{$fechaStr}_{$idAsignatura}_{$modRaw}_{$runNorm}"]];
            }
            if ($modNum !== '' && isset($this->recuperacionesPorOriginalCache["{$fechaStr}_{$idAsignatura}_{$modNum}_{$runNorm}"])) {
                return ['tipo' => 'rec_original', 'registro' => $this->recuperacionesPorOriginalCache["{$fechaStr}_{$idAsignatura}_{$modNum}_{$runNorm}"]];
            }
            if (isset($this->recuperacionesPorOriginalCache["{$fechaStr}_{$idAsignatura}_{$runNorm}"])) {
                return ['tipo' => 'rec_original', 'registro' => $this->recuperacionesPorOriginalCache["{$fechaStr}_{$idAsignatura}_{$runNorm}"]];
            }
        }
        // 2.1 DIRECTO por Docente + Módulo (fecha original)
        if ($runNorm !== '') {
            if ($modRaw !== '' && isset($this->recuperacionesPorOriginalCache["{$fechaStr}_{$runNorm}_{$modRaw}"])) {
                return ['tipo' => 'rec_original', 'registro' => $this->recuperacionesPorOriginalCache["{$fechaStr}_{$runNorm}_{$modRaw}"]];
            }
            if ($modNum !== '' && isset($this->recuperacionesPorOriginalCache["{$fechaStr}_{$runNorm}_{$modNum}"])) {
                return ['tipo' => 'rec_original', 'registro' => $this->recuperacionesPorOriginalCache["{$fechaStr}_{$runNorm}_{$modNum}"]];
            }
            if (isset($this->recuperacionesPorOriginalCache["{$fechaStr}_{$runNorm}"])) {
                return ['tipo' => 'rec_original', 'registro' => $this->recuperacionesPorOriginalCache["{$fechaStr}_{$runNorm}"]];
            }
        }

        // 3. Buscar si esta fecha corresponde a la fecha de realización reagendada
        foreach ($espacios as $esp) {
            if ($modRaw !== '' && isset($this->recuperacionesPorReagendadaCache["{$fechaStr}_{$esp}_{$modRaw}_{$runNorm}"])) {
                return ['tipo' => 'rec_destino', 'registro' => $this->recuperacionesPorReagendadaCache["{$fechaStr}_{$esp}_{$modRaw}_{$runNorm}"]];
            }
            if ($modNum !== '' && isset($this->recuperacionesPorReagendadaCache["{$fechaStr}_{$esp}_{$modNum}_{$runNorm}"])) {
                return ['tipo' => 'rec_destino', 'registro' => $this->recuperacionesPorReagendadaCache["{$fechaStr}_{$esp}_{$modNum}_{$runNorm}"]];
            }
        }
        if ($idAsignatura) {
            if ($modRaw !== '' && isset($this->recuperacionesPorReagendadaCache["{$fechaStr}_{$idAsignatura}_{$modRaw}_{$runNorm}"])) {
                return ['tipo' => 'rec_destino', 'registro' => $this->recuperacionesPorReagendadaCache["{$fechaStr}_{$idAsignatura}_{$modRaw}_{$runNorm}"]];
            }
            if ($modNum !== '' && isset($this->recuperacionesPorReagendadaCache["{$fechaStr}_{$idAsignatura}_{$modNum}_{$runNorm}"])) {
                return ['tipo' => 'rec_destino', 'registro' => $this->recuperacionesPorReagendadaCache["{$fechaStr}_{$idAsignatura}_{$modNum}_{$runNorm}"]];
            }
            if (isset($this->recuperacionesPorReagendadaCache["{$fechaStr}_{$idAsignatura}_{$runNorm}"])) {
                return ['tipo' => 'rec_destino', 'registro' => $this->recuperacionesPorReagendadaCache["{$fechaStr}_{$idAsignatura}_{$runNorm}"]];
            }
        }
        // 3.1 DIRECTO por Docente + Módulo (fecha reagendada)
        if ($runNorm !== '') {
            if ($modRaw !== '' && isset($this->recuperacionesPorReagendadaCache["{$fechaStr}_{$runNorm}_{$modRaw}"])) {
                return ['tipo' => 'rec_destino', 'registro' => $this->recuperacionesPorReagendadaCache["{$fechaStr}_{$runNorm}_{$modRaw}"]];
            }
            if ($modNum !== '' && isset($this->recuperacionesPorReagendadaCache["{$fechaStr}_{$runNorm}_{$modNum}"])) {
                return ['tipo' => 'rec_destino', 'registro' => $this->recuperacionesPorReagendadaCache["{$fechaStr}_{$runNorm}_{$modNum}"]];
            }
            if (isset($this->recuperacionesPorReagendadaCache["{$fechaStr}_{$runNorm}"])) {
                return ['tipo' => 'rec_destino', 'registro' => $this->recuperacionesPorReagendadaCache["{$fechaStr}_{$runNorm}"]];
            }
        }

        return null;
    }

    /**
     * Busca una ClaseNoRealizada en caché para la fecha/módulo dados (misma prioridad que resolverCnrORecuperacion).
     */
    private function buscarCnrPorModulo(string $fechaStr, array $espacios, string $modRaw, string $modNum, string $runNorm, ?string $idAsignatura)
    {
        $claves = [];
        foreach ($espacios as $esp) {
            if ($modRaw !== '') $claves[] = "{$fechaStr}_{$esp}_{$modRaw}_{$runNorm}";
            if ($modNum !== '') $claves[] = "{$fechaStr}_{$esp}_{$modNum}_{$runNorm}";
        }
        if ($idAsignatura) {
            if ($modRaw !== '') $claves[] = "{$fechaStr}_{$idAsignatura}_{$modRaw}_{$runNorm}";
            if ($modNum !== '') $claves[] = "{$fechaStr}_{$idAsignatura}_{$modNum}_{$runNorm}";
            $claves[] = "{$fechaStr}_{$idAsignatura}_{$runNorm}";
        }
        if ($runNorm !== '') {
            if ($modRaw !== '') $claves[] = "{$fechaStr}_{$runNorm}_{$modRaw}";
            if ($modNum !== '') $claves[] = "{$fechaStr}_{$runNorm}_{$modNum}";
        }
        foreach ($claves as $clave) {
            if (isset($this->clasesNoRealizadasCache[$clave])) {
                return $this->clasesNoRealizadasCache[$clave];
            }
        }
        return null;
    }

    /**
     * Busca una recuperación cuya fecha ORIGINAL coincida con la fecha y el MÓDULO específico dados
     * (sin usar claves genéricas por docente, para no afectar otros bloques del mismo día).
     */
    private function buscarRecuperacionOriginalPorModulo(string $fechaStr, array $espacios, string $modRaw, string $modNum, string $runNorm, ?string $idAsignatura)
    {
        $claves = [];
        foreach ($espacios as $esp) {
            if ($modRaw !== '') $claves[] = "{$fechaStr}_{$esp}_{$modRaw}_{$runNorm}";
            if ($modNum !== '') $claves[] = "{$fechaStr}_{$esp}_{$modNum}_{$runNorm}";
        }
        if ($idAsignatura) {
            if ($modRaw !== '') $claves[] = "{$fechaStr}_{$idAsignatura}_{$modRaw}_{$runNorm}";
            if ($modNum !== '') $claves[] = "{$fechaStr}_{$idAsignatura}_{$modNum}_{$runNorm}";
        }
        if ($runNorm !== '') {
            if ($modRaw !== '') $claves[] = "{$fechaStr}_{$runNorm}_{$modRaw}";
            if ($modNum !== '') $claves[] = "{$fechaStr}_{$runNorm}_{$modNum}";
        }
        foreach ($claves as $clave) {
            if (isset($this->recuperacionesPorOriginalCache[$clave])) {
                return $this->recuperacionesPorOriginalCache[$clave];
            }
        }
        return null;
    }

    private function resolverReservaParaClase(
        string $fechaStr,
        string $idEspacioPlanificado,
        $idAsignatura,
        string $runProfesorPrincipal,
        array $runsAceptados,
        Carbon $horaInicioModulo,
        Carbon $horaFinModulo,
        int $minutosMargenIngreso,
        int $numModulo
    ): ?array {
        $claveReservaExacta = "{$fechaStr}_{$idEspacioPlanificado}";

        // 1. Buscar en el espacio planificado exacto para el docente principal
        if (isset($this->reservasCache[$claveReservaExacta])) {
            $candidatasDocente = collect($this->reservasCache[$claveReservaExacta])->filter(function ($r) use ($runProfesorPrincipal) {
                return $this->normalizeRun($r->run_profesor) === $runProfesorPrincipal
                    || $this->normalizeRun($r->run_solicitante) === $runProfesorPrincipal;
            });

            $match = $this->seleccionarReservaEnVentana($candidatasDocente, $idAsignatura, $horaInicioModulo, $horaFinModulo, $minutosMargenIngreso, $numModulo);
            if ($match) {
                return [
                    'reserva' => $match['reserva'],
                    'ingreso_directo' => $match['ingreso_directo'],
                    'nota' => null,
                ];
            }

            // 2. Buscar en el espacio planificado exacto para un co-docente (responsable/colaborador) de la misma asignatura
            if (count($runsAceptados) > 1) {
                $candidatasCoDocente = collect($this->reservasCache[$claveReservaExacta])->filter(function ($r) use ($runProfesorPrincipal, $runsAceptados, $idAsignatura) {
                    $rProf = $this->normalizeRun($r->run_profesor);
                    $rSol = $this->normalizeRun($r->run_solicitante);
                    $runMatch = isset($runsAceptados[$rProf]) ? $rProf : (isset($runsAceptados[$rSol]) ? $rSol : null);
                    if (!$runMatch || $runMatch === $runProfesorPrincipal) {
                        return false;
                    }
                    return !$idAsignatura || empty($r->id_asignatura) || $r->id_asignatura == $idAsignatura;
                });

                $matchCo = $this->seleccionarReservaEnVentana($candidatasCoDocente, $idAsignatura, $horaInicioModulo, $horaFinModulo, $minutosMargenIngreso, $numModulo);
                if ($matchCo) {
                    $rCo = $this->normalizeRun($matchCo['reserva']->run_profesor ?: $matchCo['reserva']->run_solicitante);
                    $nombreCo = $runsAceptados[$rCo] ?? $rCo;
                    return [
                        'reserva' => $matchCo['reserva'],
                        'ingreso_directo' => $matchCo['ingreso_directo'],
                        'nota' => "Acceso registrado por co-docente ({$nombreCo})",
                    ];
                }
            }
        }

        // 3. Buscar en espacios alternativos o salas paralelas (ej. salas 215/212 o cambio de laboratorio) en la misma fecha y módulo
        if (isset($this->reservasPorFechaCache[$fechaStr])) {
            $candidatasOtroEspacio = collect($this->reservasPorFechaCache[$fechaStr])->filter(function ($r) use ($idEspacioPlanificado, $runProfesorPrincipal, $runsAceptados, $idAsignatura) {
                if ($r->id_espacio === $idEspacioPlanificado) {
                    return false;
                }
                $rProf = $this->normalizeRun($r->run_profesor);
                $rSol = $this->normalizeRun($r->run_solicitante);

                // Mismo docente en otra sala (sala paralela o cambio de sala)
                if ($rProf === $runProfesorPrincipal || $rSol === $runProfesorPrincipal) {
                    return !$idAsignatura || empty($r->id_asignatura) || $r->id_asignatura == $idAsignatura;
                }

                // Co-docente con la misma asignatura explícita en otra sala paralela
                if ($idAsignatura && $r->id_asignatura == $idAsignatura) {
                    return isset($runsAceptados[$rProf]) || isset($runsAceptados[$rSol]);
                }

                return false;
            });

            $matchAlt = $this->seleccionarReservaEnVentana($candidatasOtroEspacio, $idAsignatura, $horaInicioModulo, $horaFinModulo, $minutosMargenIngreso, $numModulo);
            if ($matchAlt) {
                $espacioUsado = $matchAlt['reserva']->id_espacio;
                return [
                    'reserva' => $matchAlt['reserva'],
                    'ingreso_directo' => $matchAlt['ingreso_directo'],
                    'nota' => "Realizada en espacio {$espacioUsado}",
                ];
            }
        }

        return null;
    }

    /**
     * Evalúa una colección de reservas candidatas verificando que pertenezcan realmente
     * a la ventana horaria del módulo evaluado (evita que un laboratorio de la mañana
     * contamine otro laboratorio de la misma asignatura en la tarde).
     */
    private function seleccionarReservaEnVentana(
        Collection $candidatas,
        $idAsignatura,
        Carbon $horaInicioModulo,
        Carbon $horaFinModulo,
        int $minutosMargenIngreso,
        int $numModulo
    ): ?array {
        if ($candidatas->isEmpty()) {
            return null;
        }

        $margenInicio = $horaInicioModulo->copy()->subMinutes($minutosMargenIngreso);
        $mejores = [];

        foreach ($candidatas as $r) {
            if ($idAsignatura && !empty($r->id_asignatura) && (string) $r->id_asignatura !== (string) $idAsignatura) {
                continue;
            }

            $horaAcceso = Carbon::parse($r->hora);
            $horaSalidaTemp = $r->hora_salida ? Carbon::parse($r->hora_salida) : null;

            $ingresoDirecto = ($horaAcceso >= $margenInicio && $horaAcceso <= $horaFinModulo);

            if ($r->estado === 'finalizada' && $horaSalidaTemp && $horaSalidaTemp->lte($horaInicioModulo) && !$ingresoDirecto) {
                continue;
            }

            // Si tiene modulo_inicio y modulo_fin definidos y no solapan en absoluto con este módulo ni con la hora, descartar
            $cubrePorModulo = !empty($r->modulo_inicio) && !empty($r->modulo_fin)
                && (int) $r->modulo_inicio <= $numModulo
                && (int) $r->modulo_fin >= $numModulo;

            // Ingreso previo: entró antes del margen, pero su salida real o estimada cubre el módulo actual
            $finEfectivo = $horaSalidaTemp;
            if (!$finEfectivo || $finEfectivo->lte($horaAcceso)) {
                $cantModulos = max(1, (int) ($r->modulos ?? 1));
                // Si la reserva no tiene modulos especificados pero cubre un bloque habitual de clases (ej. 2 módulos),
                // estimar al menos 110 minutos para no cortar el segundo módulo del bloque
                $minutosEstimados = max(110, $cantModulos * 55);
                $finEfectivo = $horaAcceso->copy()->addMinutes($minutosEstimados);
            }

            $ingresoPrevio = ($horaAcceso < $margenInicio) && ($finEfectivo >= $horaInicioModulo);

            if ($ingresoDirecto || $ingresoPrevio || $cubrePorModulo) {
                $mismaAsignatura = ($idAsignatura && $r->id_asignatura == $idAsignatura);
                $distanciaMinutos = abs($horaAcceso->diffInMinutes($horaInicioModulo, false));

                $mejores[] = [
                    'reserva' => $r,
                    'ingreso_directo' => $ingresoDirecto,
                    'prioridad' => ($mismaAsignatura ? 0 : 1000) + ($ingresoDirecto ? 0 : 200) + $distanciaMinutos,
                ];
            }
        }

        if (empty($mejores)) {
            return null;
        }

        usort($mejores, fn($a, $b) => $a['prioridad'] <=> $b['prioridad']);
        return $mejores[0];
    }

    /**
     * Infiere la lista de números de módulo cubiertos por una reserva no planificada.
     */
    private function inferirModulosDeReserva(Reserva $res, string $diaNormalizado): array
    {
        if (!empty($res->modulo_inicio) && !empty($res->modulo_fin) && (int) $res->modulo_fin >= (int) $res->modulo_inicio) {
            return range((int) $res->modulo_inicio, (int) $res->modulo_fin);
        }

        $horariosDia = ModulosHelper::getHorariosModulos()[$diaNormalizado] ?? [];
        if (empty($horariosDia) || empty($res->hora)) {
            return [1];
        }

        $horaEntrada = Carbon::parse($res->hora);
        $horaSalida = $res->hora_salida ? Carbon::parse($res->hora_salida) : null;
        $modulosDetectados = [];

        foreach ($horariosDia as $numMod => $h) {
            $ini = Carbon::parse($h['inicio']);
            $fin = Carbon::parse($h['fin']);
            $margen = $ini->copy()->subMinutes(15);

            if ($horaEntrada >= $margen && $horaEntrada <= $fin) {
                $modulosDetectados[] = (int) $numMod;
            } elseif ($horaSalida && $horaEntrada < $ini && $horaSalida > $ini->copy()->addMinutes(10)) {
                $modulosDetectados[] = (int) $numMod;
            }
        }

        if (empty($modulosDetectados)) {
            // Buscar el módulo más cercano a la hora de entrada
            $mejorMod = 1;
            $menorDiff = 9999;
            foreach ($horariosDia as $numMod => $h) {
                $diff = abs($horaEntrada->diffInMinutes(Carbon::parse($h['inicio']), false));
                if ($diff < $menorDiff) {
                    $menorDiff = $diff;
                    $mejorMod = (int) $numMod;
                }
            }
            $cant = max(1, (int) ($res->modulos ?? 1));
            return range($mejorMod, min(15, $mejorMod + $cant - 1));
        }

        $cant = max(1, (int) ($res->modulos ?? 1));
        if (count($modulosDetectados) < $cant) {
            $primero = min($modulosDetectados);
            return range($primero, min(15, $primero + $cant - 1));
        }

        return array_values(array_unique($modulosDetectados));
    }

    private function aplicarFiltroBusquedaClaseNoRealizada($query, string $search): void
    {
        $palabras = array_values(array_filter(preg_split('/\s+/', trim($search))));
        $searchTerm = '%' . trim($search) . '%';
        $cleanRun = preg_replace('/[^0-9kK]/', '', $search);

        $query->where(function($q) use ($searchTerm, $palabras, $cleanRun) {
            $q->whereHas('asignatura', function($aq) use ($searchTerm) {
                $aq->where('nombre_asignatura', 'like', $searchTerm)
                   ->orWhere('codigo_asignatura', 'like', $searchTerm)
                   ->orWhere('seccion', 'like', $searchTerm);
            })
            ->orWhere('id_espacio', 'like', $searchTerm);

            if (!empty($cleanRun) && strlen($cleanRun) >= 3) {
                $q->orWhere('run_profesor', 'like', '%' . $cleanRun . '%')
                  ->orWhereRaw("REPLACE(REPLACE(run_profesor, '.', ''), '-', '') LIKE ?", ['%' . $cleanRun . '%']);
            }

            if (!empty($palabras)) {
                $q->orWhereHas('profesor', function($pq) use ($palabras) {
                    $pq->where(function($nameQ) use ($palabras) {
                        foreach ($palabras as $p) {
                            $nameQ->where('name', 'like', '%' . $p . '%');
                        }
                    });
                });
            }
        });
    }

    private function reservaCoincideConBusqueda(Reserva $res, string $search): bool
    {
        $term = mb_strtolower(trim($search), 'UTF-8');
        $cleanRun = preg_replace('/[^0-9kK]/', '', $search);
        $palabras = array_values(array_filter(preg_split('/\s+/', $term)));

        if (str_contains(mb_strtolower((string) $res->id_espacio, 'UTF-8'), $term)) {
            return true;
        }
        if ($res->asignatura) {
            if (str_contains(mb_strtolower((string) $res->asignatura->nombre_asignatura, 'UTF-8'), $term)
                || str_contains(mb_strtolower((string) $res->asignatura->codigo_asignatura, 'UTF-8'), $term)) {
                return true;
            }
        }
        if (!empty($res->nombre_actividad) && str_contains(mb_strtolower((string) $res->nombre_actividad, 'UTF-8'), $term)) {
            return true;
        }
        if (!empty($cleanRun) && strlen($cleanRun) >= 3) {
            $runRes = $this->normalizeRun($res->run_profesor ?: $res->run_solicitante);
            if (str_contains($runRes, $cleanRun)) {
                return true;
            }
        }
        if ($res->profesor && !empty($palabras)) {
            $nombreProf = mb_strtolower((string) $res->profesor->name, 'UTF-8');
            $todasCoinciden = true;
            foreach ($palabras as $p) {
                if (!str_contains($nombreProf, $p)) {
                    $todasCoinciden = false;
                    break;
                }
            }
            if ($todasCoinciden) {
                return true;
            }
        }

        return false;
    }

    private function esOverrideManualCnr($cnrReg): bool
    {
        if (!$cnrReg) {
            return false;
        }
        if (in_array($cnrReg->estado, ['justificado', 'pendiente', 'recuperada'], true)) {
            return true;
        }
        if ($cnrReg->estado === 'no_realizada') {
            $motivo = (string) ($cnrReg->motivo ?? '');
            $obs = (string) ($cnrReg->observaciones ?? '');
            return str_contains($obs, 'Cambio Masivo')
                || str_contains($motivo, 'manual')
                || str_contains($motivo, 'Reversión')
                || str_contains($motivo, 'erróneo');
        }
        return false;
    }

    private function transformEstado($estado)
    {
        return match($estado) {
            'no_realizada'            => 'No Registrada',
            'realizada', 'registrada' => 'Realizada',
            'justificado'             => 'Justificada',
            'recuperada'              => 'Recuperada',
            'pendiente', 'reagendada', 'programada', 'confirmada' => 'Pendiente de Recuperación',
            'feriado'                 => 'Feriado/Justificado',
            default                   => $estado,
        };
    }

    private function normalizeRun($run)
    {
        if (!$run) {
            return '';
        }
        if (str_contains($run, '-')) {
            $parts = explode('-', $run);
            $run = $parts[0];
        }
        return preg_replace('/[^0-9]/', '', $run);
    }

    /**
     * Resolver la Unidad Académica (UA -> id_carrera)
     */
    private function resolverUa($asignatura, $profesor = null): string
    {
        if ($asignatura && !empty($asignatura->id_carrera)) {
            return (string) $asignatura->id_carrera;
        }
        if ($profesor && !empty($profesor->id_carrera)) {
            return (string) $profesor->id_carrera;
        }
        if ($asignatura && $asignatura->carrera && !empty($asignatura->carrera->id_carrera)) {
            return (string) $asignatura->carrera->id_carrera;
        }
        if ($profesor && $profesor->carrera && !empty($profesor->carrera->id_carrera)) {
            return (string) $profesor->carrera->id_carrera;
        }
        return 'N/A';
    }

    /**
     * Resolver el nombre de la Unidad Académica / Carrera
     */
    /**
     * Resolver la Escuela (entidad académica real, no la etiqueta genérica de Área Académica)
     */
    public function resolverEscuela($asignatura, $profesor = null): string
    {
        $info = $this->resolverDatosEscuela($asignatura, $profesor);
        return $info['nombre'];
    }

    /**
     * Resolver el ID de la Escuela
     */
    public function resolverIdEscuela($asignatura, $profesor = null): string
    {
        $info = $this->resolverDatosEscuela($asignatura, $profesor);
        return $info['id'];
    }

    /**
     * Resuelve los datos de la Escuela (nombre e identificador)
     */
    public function resolverDatosEscuela($asignatura, $profesor = null): array
    {
        $info = $this->resolverDatosEscuelaBase($asignatura, $profesor);

        // El mapeo de abajo solo decide A QUÉ escuela pertenece (por ID). El NOMBRE visible se toma siempre
        // de la tabla de Escuelas (area_academicas), para que un cambio de nombre hecho en el mantenedor
        // se refleje en KPI, reportes y documentos sin tocar código.
        $nombres = $this->nombresEscuelasBd();
        if (!empty($info['id']) && isset($nombres[$info['id']])) {
            $info['nombre'] = $nombres[$info['id']];
        }

        return $info;
    }

    /**
     * Nombres actuales de las escuelas registradas en BD (id_area_academica => nombre), cacheado 60s por tenant.
     */
    private function nombresEscuelasBd(): array
    {
        // Cache en memoria por 60s (sirve también para procesos largos como colas, sin quedar desactualizado)
        // Se separa por tenant para no mezclar sedes en un mismo proceso.
        static $cache = [];
        $tenantKey = 'global';
        try {
            $tenant = class_exists(\App\Models\Tenant::class) ? \App\Models\Tenant::current() : null;
            $tenantKey = $tenant ? (string) $tenant->getKey() : 'global';
        } catch (\Throwable $e) {
        }

        if (isset($cache[$tenantKey]) && (time() - $cache[$tenantKey]['t']) < 60) {
            return $cache[$tenantKey]['nombres'];
        }

        try {
            $nombres = \App\Models\AreaAcademica::query()
                ->whereNotNull('nombre_area_academica')
                ->pluck('nombre_area_academica', 'id_area_academica')
                ->map(fn ($nombre) => trim((string) $nombre))
                ->filter()
                ->all();
        } catch (\Throwable $e) {
            $nombres = [];
        }

        $cache[$tenantKey] = ['t' => time(), 'nombres' => $nombres];

        return $nombres;
    }

    /**
     * Determina la escuela (ID + nombre por defecto) a partir de la carrera / asignatura / profesor.
     */
    private function resolverDatosEscuelaBase($asignatura, $profesor = null): array
    {
        // 1. Mapeo oficial de Carreras a Escuelas del Instituto Tecnológico
        static $carrerasMap = [
            1200 => ['id' => 'ESC_INGPRO', 'nombre' => 'Escuela de Ingeniería, Procesos Industriales y Medio Ambiente'],
            1201 => ['id' => 'ESC_EDUSAL', 'nombre' => 'Escuela de Educación y Salud'],
            1205 => ['id' => 'ESC_ADMSERV', 'nombre' => 'Escuela de Administración y Servicios'],
            1207 => ['id' => 'ESC_ADMSERV', 'nombre' => 'Escuela de Administración y Servicios'],
            1227 => ['id' => 'ESC_INGPRO', 'nombre' => 'Escuela de Ingeniería, Procesos Industriales y Medio Ambiente'],
            1237 => ['id' => 'ESC_INGPRO', 'nombre' => 'Escuela de Ingeniería, Procesos Industriales y Medio Ambiente'],
            1243 => ['id' => 'ESC_EDUSAL', 'nombre' => 'Escuela de Educación y Salud'],
            1266 => ['id' => 'ESC_INGPRO', 'nombre' => 'Escuela de Ingeniería, Procesos Industriales y Medio Ambiente'],
            1274 => ['id' => 'ESC_INGPRO', 'nombre' => 'Escuela de Ingeniería, Procesos Industriales y Medio Ambiente'],
            1284 => ['id' => 'ESC_INGPRO', 'nombre' => 'Escuela de Ingeniería, Procesos Industriales y Medio Ambiente'],
            1287 => ['id' => 'ESC_EDUSAL', 'nombre' => 'Escuela de Educación y Salud'],
            1297 => ['id' => 'ESC_ADMSERV', 'nombre' => 'Escuela de Administración y Servicios'],
            1318 => ['id' => 'ESC_INGPRO', 'nombre' => 'Escuela de Ingeniería, Procesos Industriales y Medio Ambiente'],
            1321 => ['id' => 'ESC_ADMSERV', 'nombre' => 'Escuela de Administración y Servicios'],
            1352 => ['id' => 'ESC_INGPRO', 'nombre' => 'Escuela de Ingeniería, Procesos Industriales y Medio Ambiente'],
            2200 => ['id' => 'ESC_INGPRO', 'nombre' => 'Escuela de Ingeniería, Procesos Industriales y Medio Ambiente'],
            2207 => ['id' => 'ESC_ADMSERV', 'nombre' => 'Escuela de Administración y Servicios'],
            2219 => ['id' => 'ESC_ADMSERV', 'nombre' => 'Escuela de Administración y Servicios'],
            2228 => ['id' => 'ESC_INGPRO', 'nombre' => 'Escuela de Ingeniería, Procesos Industriales y Medio Ambiente'],
            2266 => ['id' => 'ESC_INGPRO', 'nombre' => 'Escuela de Ingeniería, Procesos Industriales y Medio Ambiente'],
            2297 => ['id' => 'ESC_ADMSERV', 'nombre' => 'Escuela de Administración y Servicios'],
        ];

        // Obtener la carrera de la asignatura o del profesor
        $carrera = ($asignatura && $asignatura->carrera) ? $asignatura->carrera : (($profesor && $profesor->carrera) ? $profesor->carrera : null);
        $idCarrera = $carrera ? (int) $carrera->id_carrera : ($asignatura && !empty($asignatura->id_carrera) ? (int) $asignatura->id_carrera : null);

        if ($idCarrera && isset($carrerasMap[$idCarrera])) {
            return $carrerasMap[$idCarrera];
        }

        // 2. Si la carrera o el profesor están asociados directamente a un Área Académica que sea una Escuela real
        $area = ($carrera && $carrera->areaAcademica) 
            ? $carrera->areaAcademica 
            : (($profesor && $profesor->areaAcademica) ? $profesor->areaAcademica : null);

        if ($area && !empty($area->nombre_area_academica)) {
            $nombreArea = trim($area->nombre_area_academica);
            $esGenerica = preg_match('/^Área Académica/iu', $nombreArea) 
                || preg_match('/^Area Academica/iu', $nombreArea) 
                || stripos($nombreArea, 'Instituto Tecnológico') !== false;

            if (!$esGenerica) {
                return [
                    'id'     => (string) ($area->id_area_academica ?: 'ESC_GEN'),
                    'nombre' => $nombreArea,
                ];
            }
        }

        // 3. Resolución semántica por palabras clave en el nombre de la Carrera
        $nombreCarrera = $carrera->nombre ?? '';
        if (!empty($nombreCarrera)) {
            $ncLower = mb_strtolower($nombreCarrera, 'UTF-8');
            // Escuela de Educación y Salud
            if (preg_match('/(salud|educaci[oó]n|p[aá]rvulo|alimento|enfermer[ií]a|nutrici[oó]n|kinesiolog[ií]a|qu[ií]mica|biolog[ií]a|pedagog[ií]a|deporte|social)/iu', $ncLower)) {
                return [
                    'id'     => 'ESC_EDUSAL',
                    'nombre' => 'Escuela de Educación y Salud',
                ];
            }
            // Escuela de Administración y Servicios
            if (preg_match('/(administra|log[ií]stic|servicio|comercial|finanza|contador|auditor|gesti[oó]n|p[uú]blica|recursos humanos|negocio|empresa)/iu', $ncLower)) {
                return [
                    'id'     => 'ESC_ADMSERV',
                    'nombre' => 'Escuela de Administración y Servicios',
                ];
            }
            // Escuela de Ingeniería, Procesos Industriales y Medio Ambiente
            if (preg_match('/(ingenier|industrial|construcci|prevenci|riesgo|electromec|refrigera|climatiza|electrici|inform[aá]tic|automatiza|mec[aá]nic|obra|computac|redes)/iu', $ncLower)) {
                return [
                    'id'     => 'ESC_INGPRO',
                    'nombre' => 'Escuela de Ingeniería, Procesos Industriales y Medio Ambiente',
                ];
            }
        }

        // 4. Si la asignatura tiene nombre, intentar por su nombre
        $nombreAsig = $asignatura->nombre_asignatura ?? '';
        if (!empty($nombreAsig)) {
            $naLower = mb_strtolower($nombreAsig, 'UTF-8');
            if (preg_match('/(salud|p[aá]rvulo|alimento|enfermer|nutrici|pedagog)/iu', $naLower)) {
                return ['id' => 'ESC_EDUSAL', 'nombre' => 'Escuela de Educación y Salud'];
            }
            if (preg_match('/(administra|log[ií]stic|finanza|contab|gesti[oó]n|empresa)/iu', $naLower)) {
                return ['id' => 'ESC_ADMSERV', 'nombre' => 'Escuela de Administración y Servicios'];
            }
            if (preg_match('/(ingenier|industrial|construcci|prevenci|electric|inform[aá]tic|mec[aá]nic)/iu', $naLower)) {
                return ['id' => 'ESC_INGPRO', 'nombre' => 'Escuela de Ingeniería, Procesos Industriales y Medio Ambiente'];
            }
        }

        // 5. Si tiene área asignada pero ninguna regla anterior coincidió, usar el área
        if ($area && !empty($area->nombre_area_academica)) {
            return [
                'id'     => (string) $area->id_area_academica,
                'nombre' => (string) $area->nombre_area_academica,
            ];
        }

        return [
            'id'     => 'SIN_ESCUELA',
            'nombre' => 'Sin Escuela Asignada',
        ];
    }

    private function resolverNombreUa($asignatura, $profesor = null): string
    {        if ($asignatura && $asignatura->carrera && !empty($asignatura->carrera->nombre)) {
            return (string) $asignatura->carrera->nombre;
        }
        if ($profesor && $profesor->carrera && !empty($profesor->carrera->nombre)) {
            return (string) $profesor->carrera->nombre;
        }
        if ($asignatura && $asignatura->carrera && $asignatura->carrera->areaAcademica && !empty($asignatura->carrera->areaAcademica->nombre_area_academica)) {
            return (string) $asignatura->carrera->areaAcademica->nombre_area_academica;
        }
        if ($profesor && $profesor->areaAcademica && !empty($profesor->areaAcademica->nombre_area_academica)) {
            return (string) $profesor->areaAcademica->nombre_area_academica;
        }
        return '';
    }

    /**
     * Determina a qué período académico ('YYYY-1', 'YYYY-2' o 'YYYY-3' verano) pertenece una fecha ('Y-m-d').
     */
    private function resolverPeriodoParaFecha(string $fechaYmd, $periodosModels = null): string
    {
        return \App\Helpers\SemesterHelper::resolverPeriodoParaFecha($fechaYmd, $periodosModels);
    }

    /**
     * Determina el semestre único en el que aplica una planificación de profesor colaborador,
     * evitando que colaboradores del 1° semestre se proyecten en el 2° semestre o viceversa.
     */
    private function resolverPeriodosColaborador($planificacion, $colab, array $periodosPorAsignatura, $periodosModels = null): array
    {
        if ($colab->asignatura && !empty($colab->asignatura->periodo)) {
            return [(string) $colab->asignatura->periodo => true];
        }

        if (!empty($colab->id_asignatura) && !empty($periodosPorAsignatura[$colab->id_asignatura])) {
            if (count($periodosPorAsignatura[$colab->id_asignatura]) === 1) {
                return $periodosPorAsignatura[$colab->id_asignatura];
            }
        }

        if (!empty($planificacion->fecha_fin_vigencia)) {
            $finPlanYmd = Carbon::parse($planificacion->fecha_fin_vigencia)->format('Y-m-d');
            $pFinPlan = $this->resolverPeriodoParaFecha($finPlanYmd, $periodosModels);
            if (str_ends_with($pFinPlan, '-3')) {
                return [$pFinPlan => true];
            }
            $anioFin = (int) substr($finPlanYmd, 0, 4);
            $lim2 = \App\Helpers\SemesterHelper::getLimitesPeriodo($anioFin . '-2', $periodosModels);
            if ($finPlanYmd < $lim2['fin']->format('Y-m-d')) {
                return [$anioFin . '-1' => true];
            }
            return [$pFinPlan => true];
        }

        if (!empty($planificacion->fecha_inicio_vigencia)) {
            $pIniPlan = $this->resolverPeriodoParaFecha(Carbon::parse($planificacion->fecha_inicio_vigencia)->format('Y-m-d'), $periodosModels);
            return [$pIniPlan => true];
        }

        $iniColab = $colab->fecha_inicio ? Carbon::parse($colab->fecha_inicio)->format('Y-m-d') : null;
        $finColab = $colab->fecha_termino ? Carbon::parse($colab->fecha_termino)->format('Y-m-d') : null;
        $esRangoAnualGenerico = $iniColab && $finColab
            && str_ends_with($iniColab, '-01-01')
            && str_ends_with($finColab, '-12-31');

        if (!$esRangoAnualGenerico && ($iniColab || $finColab)) {
            $pIni = $iniColab ? $this->resolverPeriodoParaFecha($iniColab, $periodosModels) : null;
            $pFin = $finColab ? $this->resolverPeriodoParaFecha($finColab, $periodosModels) : null;
            if ($pIni && $pFin && $pIni === $pFin) {
                return [$pIni => true];
            }
            if ($pFin) {
                return [$pFin => true];
            }
            if ($pIni) {
                return [$pIni => true];
            }
        }

        if ($colab->asignatura && !empty($colab->asignatura->periodo)) {
            return [(string) $colab->asignatura->periodo => true];
        }

        if (!empty($colab->id_asignatura) && !empty($periodosPorAsignatura[$colab->id_asignatura])) {
            if (count($periodosPorAsignatura[$colab->id_asignatura]) === 1) {
                return $periodosPorAsignatura[$colab->id_asignatura];
            }
        }

        $fechaRef = $planificacion->updated_at ?? $planificacion->created_at ?? $colab->updated_at ?? $colab->created_at;
        if ($fechaRef) {
            $pRef = $this->resolverPeriodoParaFecha(Carbon::parse($fechaRef)->format('Y-m-d'), $periodosModels);
            return [$pRef => true];
        }

        if (!empty($colab->id_asignatura) && !empty($periodosPorAsignatura[$colab->id_asignatura])) {
            $ultimoPeriodo = (string) array_key_last($periodosPorAsignatura[$colab->id_asignatura]);
            return [$ultimoPeriodo => true];
        }

        return [];
    }
}
