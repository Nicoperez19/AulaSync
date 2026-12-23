<?php
namespace App\Http\Controllers;

use App\Exports\AccesosExport;
use App\Exports\CumplimientoEscuelasExport;
use App\Services\TodasClasesService;
use App\Helpers\SemesterHelper;
use App\Models\AreaAcademica;
use App\Models\Asignatura;
use App\Models\Espacio;
use App\Models\Piso;
use App\Models\Planificacion_Asignatura;
use App\Models\PlanificacionProfesorColaborador;
use App\Models\Reserva;
use App\Services\OccupancyService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Maatwebsite\Excel\Facades\Excel;

class ReportController extends Controller
{
    protected $occupancyService;

    public function __construct(OccupancyService $occupancyService)
    {
        $this->occupancyService = $occupancyService;
    }

    public function tipoEspacio(Request $request)
    {
        $mes = now()->month;
        $anio = now()->year;

        // KPIs
        $total_tipos = Espacio::distinct('tipo_espacio')->count('tipo_espacio');
        $total_espacios = Espacio::count();
        $espacios_ocupados = Espacio::where('estado', 'Ocupado')->count();

        $total_reservas = Reserva::whereMonth('fecha_reserva', $mes)
            ->whereYear('fecha_reserva', $anio)
            ->count();

        $dias_laborales = collect(range(1, now()->daysInMonth))
            ->map(function ($day) use ($anio, $mes) {
                return Carbon::create($anio, $mes, $day);
            })
            ->filter(function ($date) {
                return $date->isWeekday();
            })
            ->count();

        $modulos_posibles = $total_espacios * $dias_laborales * 15;  // 15 módulos por día
        $modulos_reservados = Reserva::whereMonth('fecha_reserva', $mes)
            ->whereYear('fecha_reserva', $anio)
            ->count();

        // Calcular horas desde planificaciones
        $inicioMes = Carbon::create($anio, $mes, 1)->startOfDay();
        $finMes = Carbon::create($anio, $mes, 1)->endOfMonth()->endOfDay();
        $periodo = SemesterHelper::getCurrentPeriod();

        $horas_planificaciones = 0;
        $planificaciones = Planificacion_Asignatura::with(['modulo'])
            ->whereHas('horario', function ($q) use ($periodo) {
                $q->where('periodo', $periodo);
            })
            ->get();

        $planificacionesColab = PlanificacionProfesorColaborador::with(['modulo'])
            ->whereHas('profesorColaborador', function ($q) use ($inicioMes, $finMes) {
                $q->where('estado', 'activo')
                  ->where('fecha_inicio', '<=', $finMes)
                  ->where('fecha_termino', '>=', $inicioMes);
            })
            ->get();

        // Calcular horas de planificaciones para el mes
        for ($fecha = $inicioMes->copy(); $fecha->lte($finMes); $fecha->addDay()) {
            if (!$fecha->isWeekday() && !$fecha->isSaturday())
                continue;

            $diaSemana = strtolower($fecha->locale('es')->isoFormat('dddd'));
            $planificacionesDia = $planificaciones->filter(function ($plan) use ($diaSemana) {
                return $plan->modulo && strtolower($plan->modulo->dia) === $diaSemana;
            });
            $planificacionesColabDia = $planificacionesColab->filter(function ($plan) use ($diaSemana) {
                return $plan->modulo && strtolower($plan->modulo->dia) === $diaSemana;
            });

            foreach ($planificacionesDia as $plan) {
                if ($plan->modulo && $plan->modulo->hora_inicio && $plan->modulo->hora_termino) {
                    $inicio = Carbon::parse($plan->modulo->hora_inicio);
                    $fin = Carbon::parse($plan->modulo->hora_termino);
                    $horas_planificaciones += $inicio->diffInHours($fin, true);
                }
            }

            foreach ($planificacionesColabDia as $plan) {
                if ($plan->modulo && $plan->modulo->hora_inicio && $plan->modulo->hora_termino) {
                    $inicio = Carbon::parse($plan->modulo->hora_inicio);
                    $fin = Carbon::parse($plan->modulo->hora_termino);
                    $horas_planificaciones += $inicio->diffInHours($fin, true);
                }
            }
        }

        // Calcular horas reales desde reservas espontáneas
        $reservas_mes = Reserva::whereMonth('fecha_reserva', $mes)
            ->whereYear('fecha_reserva', $anio)
            ->get();

        $horas_reservas = $reservas_mes->sum(function ($reserva) {
            if ($reserva->hora && $reserva->hora_salida) {
                $inicio = Carbon::parse($reserva->hora);
                $fin = Carbon::parse($reserva->hora_salida);
                return $inicio->diffInHours($fin, true);  // true para incluir decimales
            }
            return 0.83;  // Si no hay hora de salida, asumir 1 módulo de 50 minutos
        });

        // Total de horas utilizadas
        $horas_utilizadas = $horas_planificaciones + $horas_reservas;

        // Calcular horas totales disponibles considerando sábados (5 horas) vs días normales (15 horas)
        $horas_totales_disponibles = 0;
        for ($fecha = $inicioMes->copy(); $fecha->lte($finMes); $fecha->addDay()) {
            if ($fecha->isWeekday() || $fecha->isSaturday()) {
                $horas_totales_disponibles += $total_espacios * $this->occupancyService->horasPorTurno(null, $fecha);
            }
        }
        $promedio_utilizacion = $horas_totales_disponibles > 0
            ? round(($horas_utilizadas / $horas_totales_disponibles) * 100)
            : 0;

        $tipos = Espacio::distinct()->pluck('tipo_espacio');
        $resumen = [];
        $labels_grafico = [];
        $data_grafico = [];
        $data_reservas_grafico = [];

        foreach ($tipos as $tipo) {
            $espacios = Espacio::where('tipo_espacio', $tipo)->pluck('id_espacio');
            $total_espacios_tipo = $espacios->count();

            // 1. Calcular horas desde PLANIFICACIONES para este tipo
            $horas_plan_tipo = 0;
            $planificaciones_tipo = $planificaciones->filter(function ($plan) use ($tipo) {
                return $plan->espacio && $plan->espacio->tipo_espacio === $tipo;
            });

            for ($fecha = $inicioMes->copy(); $fecha->lte($finMes); $fecha->addDay()) {
                if (!$fecha->isWeekday() && !$fecha->isSaturday())
                    continue;

                $diaSemana = strtolower($fecha->locale('es')->isoFormat('dddd'));
                $planificacionesDia = $planificaciones_tipo->filter(function ($plan) use ($diaSemana) {
                    return $plan->modulo && strtolower($plan->modulo->dia) === $diaSemana;
                });

                foreach ($planificacionesDia as $plan) {
                    if ($plan->modulo && $plan->modulo->hora_inicio && $plan->modulo->hora_termino) {
                        $inicio = Carbon::parse($plan->modulo->hora_inicio);
                        $fin = Carbon::parse($plan->modulo->hora_termino);
                        $horas_plan_tipo += $inicio->diffInHours($fin, true);
                    }
                }
            }

            // 2. Calcular horas desde RESERVAS espontáneas para este tipo
            $reservas_tipo = Reserva::whereIn('id_espacio', $espacios)
                ->whereMonth('fecha_reserva', $mes)
                ->whereYear('fecha_reserva', $anio)
                ->get();
            $total_reservas_tipo = $reservas_tipo->count();

            $horas_reservas_tipo = $reservas_tipo->sum(function ($r) {
                if ($r->hora) {
                    if ($r->hora_salida) {
                        return Carbon::parse($r->hora)->diffInHours(Carbon::parse($r->hora_salida), true);
                    } else {
                        // Si no hay hora de salida, calcular desde la hora actual
                        $horaInicio = Carbon::parse($r->hora);
                        $horaActual = Carbon::now();
                        return $horaInicio->diffInHours($horaActual, true);
                    }
                }
                return 0;  // 0 min default si no hay hora inicio (originalmente era 0.83 equivalente a 50 min)
            });

            // Total de horas utilizadas = planificaciones + reservas
            $horas_utilizadas = $horas_plan_tipo + $horas_reservas_tipo;

            // Calcular horas disponibles considerando sábados (5 horas) vs días normales (15 horas)
            $horas_disponibles_tipo = 0;
            for ($fecha = $inicioMes->copy(); $fecha->lte($finMes); $fecha->addDay()) {
                if ($fecha->isWeekday() || $fecha->isSaturday()) {
                    $horas_disponibles_tipo += $total_espacios_tipo * $this->occupancyService->horasPorTurno(null, $fecha);
                }
            }

            // Calcular porcentaje real basado en horas utilizadas vs disponibles
            $promedio = $horas_disponibles_tipo > 0
                ? round(($horas_utilizadas / $horas_disponibles_tipo) * 100)
                : 0;

            $estado = $promedio >= 80 ? 'Óptimo' : ($promedio >= 40 ? 'Medio uso' : 'Bajo uso');
            $resumen[] = [
                'nombre' => $tipo,
                'total_espacios' => $total_espacios_tipo,
                'total_reservas' => $total_reservas_tipo,
                'horas_utilizadas' => round($horas_utilizadas),
                'promedio' => $promedio,
                'estado' => $estado,
            ];
            $labels_grafico[] = $tipo;
            $data_grafico[] = $promedio;
            $data_reservas_grafico[] = $total_reservas_tipo;
        }

        // CALCULAR ESTADÍSTICAS POR TURNO (DIURNO Y VESPERTINO)
        $estadisticasTurnos = [];
        foreach ($tipos as $tipo) {
            $espacios = Espacio::where('tipo_espacio', $tipo)->pluck('id_espacio');
            $total_espacios_tipo = $espacios->count();

            // Para cada turno (diurno y vespertino)
            foreach (['diurno', 'vespertino'] as $turno) {
                // Calcular horas disponibles por turno considerando sábados
                $horas_disponibles_turno = 0;
                for ($fecha = $inicioMes->copy(); $fecha->lte($finMes); $fecha->addDay()) {
                    if ($fecha->isWeekday() || $fecha->isSaturday()) {
                        $horas_disponibles_turno += $total_espacios_tipo * $this->occupancyService->horasPorTurno($turno, $fecha);
                    }
                }

                // Calcular horas desde planificaciones para este turno
                $horas_plan_turno = 0;
                $planificaciones_tipo = $planificaciones->filter(function ($plan) use ($tipo) {
                    return $plan->espacio && $plan->espacio->tipo_espacio === $tipo;
                });

                for ($fecha = $inicioMes->copy(); $fecha->lte($finMes); $fecha->addDay()) {
                    if (!$fecha->isWeekday() && !$fecha->isSaturday())
                        continue;

                    $diaSemana = strtolower($fecha->locale('es')->isoFormat('dddd'));
                    $planificacionesDia = $planificaciones_tipo->filter(function ($plan) use ($diaSemana) {
                        return $plan->modulo && strtolower($plan->modulo->dia) === $diaSemana;
                    });

                    foreach ($planificacionesDia as $plan) {
                        if ($plan->modulo && $plan->modulo->hora_inicio && $plan->modulo->hora_termino) {
                            if ($this->occupancyService->esTurno($plan->modulo->hora_inicio, $turno)) {
                                $inicio = Carbon::parse($plan->modulo->hora_inicio);
                                $fin = Carbon::parse($plan->modulo->hora_termino);
                                $horas_plan_turno += $inicio->diffInHours($fin, true);
                            }
                        }
                    }
                }

                // Calcular horas desde reservas para este turno
                $reservas_tipo_turno = Reserva::whereIn('id_espacio', $espacios)
                    ->whereMonth('fecha_reserva', $mes)
                    ->whereYear('fecha_reserva', $anio)
                    ->get()
                    ->filter(function ($r) use ($turno) {
                        return $r->hora && $this->occupancyService->esTurno($r->hora, $turno);
                    });

                $horas_reservas_turno = $reservas_tipo_turno->sum(function ($r) {
                    if ($r->hora) {
                        if ($r->hora_salida) {
                            return Carbon::parse($r->hora)->diffInHours(Carbon::parse($r->hora_salida), true);
                        } else {
                            // Si no hay hora de salida, calcular desde la hora actual
                            $horaInicio = Carbon::parse($r->hora);
                            $horaActual = Carbon::now();
                            return $horaInicio->diffInHours($horaActual, true);
                        }
                    }
                    return 0;
                });

                // $horas_plan_turno contiene solo las horas de planificaciones para este turno antiguamente era $horas_reservas_turno + $horas_plan_turno
                $horas_utilizadas_turno = $horas_reservas_turno;
                $promedio_turno = $horas_disponibles_turno > 0
                    ? round(($horas_utilizadas_turno / $horas_disponibles_turno) * 100)
                    : 0;

                $estadisticasTurnos[$tipo][$turno] = [
                    'horas_utilizadas' => round($horas_utilizadas_turno),
                    'promedio' => $promedio_turno,
                    'total_reservas' => $reservas_tipo_turno->count()
                ];
            }
        }

        $diasDisponibles = ['lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado'];
        $tiposEspacioDisponibles = $tipos;
        $diaActual = strtolower(now()->locale('es')->isoFormat('dddd'));
        $diaActualNormalizado = \App\Helpers\ModulosHelper::normalizarDia($diaActual);
        if (!in_array($diaActualNormalizado, $diasDisponibles)) {
            $diaActual = 'lunes';
        } else {
            $diaActual = $diaActualNormalizado;
        }

        $ocupacionHorarios = [];
        foreach ($tiposEspacioDisponibles as $tipo) {
            foreach ($diasDisponibles as $dia) {
                for ($moduloNum = 1; $moduloNum <= 15; $moduloNum++) {
                    $totalEspacios = Espacio::where('tipo_espacio', $tipo)->count();
                    if ($totalEspacios === 0) {
                        $ocupacionHorarios[$tipo][$dia][$moduloNum] = 0;
                        continue;
                    }
                    $prefijoDia = [
                        'lunes' => 'LU',
                        'martes' => 'MA',
                        'miercoles' => 'MI',
                        'miércoles' => 'MI',
                        'jueves' => 'JU',
                        'viernes' => 'VI',
                        'sabado' => 'SA',
                        'sábado' => 'SA',
                    ][strtolower($dia)] ?? 'LU';

                    $ocupados = Planificacion_Asignatura::where('id_modulo', $prefijoDia . '.' . $moduloNum)
                        ->whereHas('espacio', function ($q) use ($tipo) {
                            $q->where('tipo_espacio', $tipo);
                        })
                        ->count();
                    $ocupacionHorarios[$tipo][$dia][$moduloNum] = round(($ocupados / $totalEspacios) * 100);
                }
            }
        }

        return view('reportes.tipo-espacio', compact(
            'total_tipos',
            'total_espacios',
            'espacios_ocupados',
            'total_reservas',
            'promedio_utilizacion',
            'resumen',
            'labels_grafico',
            'data_grafico',
            'data_reservas_grafico',
            'diasDisponibles',
            'tiposEspacioDisponibles',
            'diaActual',
            'ocupacionHorarios',
            'estadisticasTurnos'
        ));
    }

    public function espacios(Request $request)
    {
        $mes = now()->month;
        $anio = now()->year;

        // Obtener filtros de la request
        $tipoEspacioFiltro = $request->get('tipo_espacio', '');
        $pisoFiltro = $request->get('piso', '');
        $estadoFiltro = $request->get('estado', '');
        $busqueda = $request->get('busqueda', '');

        // Query base optimizada con eager loading
        $espaciosQuery = Espacio::with(['piso.facultad', 'reservas' => function ($query) use ($mes, $anio) {
            $query
                ->whereMonth('fecha_reserva', $mes)
                ->whereYear('fecha_reserva', $anio);
        }]);

        // Aplicar filtros solo si están presentes
        if (!empty($tipoEspacioFiltro)) {
            $espaciosQuery->where('tipo_espacio', $tipoEspacioFiltro);
        }
        if (!empty($pisoFiltro)) {
            $espaciosQuery->whereHas('piso', function ($q) use ($pisoFiltro) {
                $q->where('numero_piso', $pisoFiltro);
            });
        }
        if (!empty($estadoFiltro)) {
            $espaciosQuery->where('estado', $estadoFiltro);
        }
        if (!empty($busqueda)) {
            $espaciosQuery->where('nombre_espacio', 'like', '%' . $busqueda . '%');
        }

        $espacios = $espaciosQuery->get();

        // KPIs optimizados
        $total_espacios = $espacios->count();
        $espacios_ocupados = $espacios->where('estado', 'Ocupado')->count();

        // Calcular estadísticas de reservas de forma más eficiente
        $total_reservas = $espacios->sum(function ($espacio) {
            return $espacio->reservas->count();
        });

        // Calcular promedio de utilización basado en días laborales del mes
        $dias_laborales = $this->calcularDiasLaborales($anio, $mes);
        $horas_totales_disponibles = $total_espacios * $dias_laborales * 15;  // 15 horas por día laboral

        // Calcular horas reales utilizadas
        $reservas_mes = Reserva::whereMonth('fecha_reserva', $mes)
            ->whereYear('fecha_reserva', $anio)
            ->get();

        $horas_utilizadas = $reservas_mes->sum(function ($reserva) {
            if ($reserva->hora && $reserva->hora_salida) {
                $inicio = Carbon::parse($reserva->hora);
                $fin = Carbon::parse($reserva->hora_salida);
                return $inicio->diffInHours($fin, true);  // true para incluir decimales
            } elseif ($reserva->hora) {
                // Si no hay hora de salida, calcular desde la hora actual
                $horaInicio = Carbon::parse($reserva->hora);
                $horaActual = Carbon::now();
                return $horaInicio->diffInHours($horaActual, true);
            }
            return 0;  // 0 horas si no hay hora inicio
        });

        // Calcular promedio de utilización basado en horas reales
        $promedio_utilizacion = $horas_totales_disponibles > 0
            ? round(($horas_utilizadas / $horas_totales_disponibles) * 100)
            : 0;

        // Calcular estadísticas detalladas por espacio
        $resumen = [];
        $labels_grafico = [];
        $data_grafico = [];
        $data_reservas_grafico = [];

        foreach ($espacios as $espacio) {
            $total_reservas_espacio = $espacio->reservas->count();
            $horas_utilizadas = $espacio->reservas->sum(function ($reserva) {
                if ($reserva->hora && $reserva->hora_salida) {
                    $inicio = Carbon::parse($reserva->hora);
                    $fin = Carbon::parse($reserva->hora_salida);
                    return $inicio->diffInHours($fin, true);  // true para incluir decimales
                }
                return 0.83;  // Si no hay hora de salida, asumir 1 módulo de 50 minutos
            });

            // Calcular porcentaje de utilización basado en días con reservas
            $dias_con_reservas = $espacio->reservas->unique('fecha_reserva')->count();
            $porcentaje_utilizacion = $dias_laborales > 0
                ? round(($dias_con_reservas / $dias_laborales) * 100, 1)
                : 0;

            // Determinar estado de utilización
            $estado_utilizacion = $this->determinarEstadoUtilizacion($porcentaje_utilizacion);

            $resumen[] = [
                'id_espacio' => $espacio->id_espacio,
                'nombre' => $espacio->nombre_espacio,
                'tipo_espacio' => $espacio->tipo_espacio,
                'piso' => $espacio->piso ? $espacio->piso->numero_piso : 'N/A',
                'facultad' => $espacio->piso && $espacio->piso->facultad
                    ? $espacio->piso->facultad->nombre_facultad
                    : 'N/A',
                'estado' => $espacio->estado,
                'puestos_disponibles' => $espacio->puestos_disponibles,
                'total_reservas' => $total_reservas_espacio,
                'horas_utilizadas' => $horas_utilizadas,
                'promedio' => $porcentaje_utilizacion,
                'estado_utilizacion' => $estado_utilizacion,
            ];

            $labels_grafico[] = $espacio->nombre_espacio;
            $data_grafico[] = $porcentaje_utilizacion;
            $data_reservas_grafico[] = $total_reservas_espacio;
        }

        // Datos para filtros
        $tiposEspacioDisponibles = Espacio::distinct()->pluck('tipo_espacio')->sort();
        $pisosDisponibles = Piso::whereHas('facultad', function ($q) {
            $q->where('id_facultad', 'IT_TH');
        })->orderBy('numero_piso')->pluck('numero_piso', 'numero_piso');
        $estadosDisponibles = ['Disponible', 'Ocupado', 'Mantenimiento'];

        // Configuración de horarios
        $diasDisponibles = ['lunes', 'martes', 'miercoles', 'jueves', 'viernes'];
        $diaActual = strtolower(now()->locale('es')->isoFormat('dddd'));
        $diaActualNormalizado = \App\Helpers\ModulosHelper::normalizarDia($diaActual);
        if (!in_array($diaActualNormalizado, $diasDisponibles)) {
            $diaActual = 'lunes';
        } else {
            $diaActual = $diaActualNormalizado;
        }

        // Calcular ocupación por horarios de forma más precisa
        $ocupacionHorarios = $this->calcularOcupacionHorarios($espacios, $mes, $anio, $diasDisponibles);

        // Obtener datos del histórico de reservas
        $fechaInicio = $request->get('fecha_inicio', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $fechaFin = $request->get('fecha_fin', Carbon::now()->endOfMonth()->format('Y-m-d'));

        // Obtener reservas del rango de fechas con información completa
        $reservasQuery = Reserva::with(['espacio.piso.facultad', 'profesor', 'solicitante', 'asignatura'])
            ->whereBetween('fecha_reserva', [$fechaInicio, $fechaFin])
            ->whereHas('espacio', function ($q) use ($espacios) {
                $q->whereIn('id_espacio', $espacios->pluck('id_espacio'));
            });

        // Aplicar filtros al histórico
        if (!empty($tipoEspacioFiltro)) {
            $reservasQuery->whereHas('espacio', function ($q) use ($tipoEspacioFiltro) {
                $q->where('tipo_espacio', $tipoEspacioFiltro);
            });
        }
        if (!empty($pisoFiltro)) {
            $reservasQuery->whereHas('espacio.piso', function ($q) use ($pisoFiltro) {
                $q->where('numero_piso', $pisoFiltro);
            });
        }
        if (!empty($estadoFiltro)) {
            $reservasQuery->where('estado', $estadoFiltro);
        }
        if (!empty($busqueda)) {
            $reservasQuery->whereHas('espacio', function ($q) use ($busqueda) {
                $q->where('nombre_espacio', 'like', '%' . $busqueda . '%');
            });
        }

        $reservas = $reservasQuery
            ->orderBy('fecha_reserva', 'desc')
            ->orderBy('hora', 'desc')
            ->get();

        // Preparar datos del histórico
        $historico = [];
        foreach ($reservas as $reserva) {
            $duracionMinutos = 0;
            $horasUtilizadas = 0;

            if ($reserva->hora && $reserva->hora_salida) {
                $inicio = Carbon::parse($reserva->hora);
                $fin = Carbon::parse($reserva->hora_salida);
                $duracionMinutos = $inicio->diffInMinutes($fin);
                $horasUtilizadas = $duracionMinutos / 60;
            }

            $duracionFormateada = $duracionMinutos > 0
                ? (floor($duracionMinutos / 60) > 0 ? floor($duracionMinutos / 60) . 'h ' : '')
                    . ($duracionMinutos % 60) . ' min'
                : '0 min';

            $historico[] = [
                'id_reserva' => $reserva->id_reserva,
                'fecha' => Carbon::parse($reserva->fecha_reserva)->format('d/m/Y'),
                'hora_inicio' => $reserva->hora ? Carbon::parse($reserva->hora)->format('H:i') : 'N/A',
                'hora_fin' => $reserva->hora_salida ? Carbon::parse($reserva->hora_salida)->format('H:i') : 'N/A',
                'espacio' => $reserva->espacio->nombre_espacio . ' (' . $reserva->espacio->id_espacio . ')',
                'tipo_espacio' => $reserva->espacio->tipo_espacio,
                'piso' => $reserva->espacio->piso ? $reserva->espacio->piso->numero_piso : 'N/A',
                'facultad' => $reserva->espacio->piso && $reserva->espacio->piso->facultad
                    ? $reserva->espacio->piso->facultad->nombre_facultad
                    : 'N/A',
                'usuario' => $this->obtenerNombreUsuario($reserva),
                'tipo_usuario' => $this->obtenerTipoUsuario($reserva),
                'asignatura' => $reserva->asignatura ? ($reserva->asignatura->codigo_asignatura . ' - ' . $reserva->asignatura->nombre_asignatura) : 'Sin asignatura',
                'horas_utilizadas' => round($horasUtilizadas, 1),
                'duracion' => $duracionFormateada,
                'estado' => ucfirst($reserva->estado)
            ];
        }

        return view('reportes.espacios', compact(
            'total_espacios',
            'espacios_ocupados',
            'total_reservas',
            'promedio_utilizacion',
            'resumen',
            'labels_grafico',
            'data_grafico',
            'data_reservas_grafico',
            'diasDisponibles',
            'diaActual',
            'ocupacionHorarios',
            'tiposEspacioDisponibles',
            'pisosDisponibles',
            'estadosDisponibles',
            'tipoEspacioFiltro',
            'pisoFiltro',
            'estadoFiltro',
            'busqueda',
            'historico',
            'fechaInicio',
            'fechaFin'
        ));
    }

    /**
     * Calcular días laborales en un mes específico
     */
    private function calcularDiasLaborales($anio, $mes)
    {
        $fecha = Carbon::create($anio, $mes, 1);
        $diasEnMes = $fecha->daysInMonth;

        $diasLaborales = 0;
        for ($dia = 1; $dia <= $diasEnMes; $dia++) {
            $fechaDia = Carbon::create($anio, $mes, $dia);
            if ($fechaDia->isWeekday()) {
                $diasLaborales++;
            }
        }

        return $diasLaborales;
    }

    /**
     * Determinar estado de utilización basado en porcentaje
     */
    private function determinarEstadoUtilizacion($porcentaje)
    {
        if ($porcentaje >= 80)
            return 'Óptimo';
        if ($porcentaje >= 40)
            return 'Medio uso';
        return 'Bajo uso';
    }

    /**
     * Calcular ocupación por horarios por espacio individual
     */
    private function calcularOcupacionHorarios($espacios, $mes, $anio, $diasDisponibles)
    {
        $ocupacionHorarios = [];

        // Calcular ocupación por espacio individual
        foreach ($espacios as $espacio) {
            $espacioId = $espacio->id_espacio;
            $ocupacionHorarios[$espacioId] = [];

            foreach ($diasDisponibles as $dia) {
                $ocupacionHorarios[$espacioId][$dia] = [];

                // Inicializar todos los módulos en 0
                for ($moduloNum = 1; $moduloNum <= 15; $moduloNum++) {
                    $ocupacionHorarios[$espacioId][$dia][$moduloNum] = 0;
                }

                // Obtener reservas para este espacio específico en este día
                $reservasDelDia = Reserva::where('id_espacio', $espacioId)
                    ->whereMonth('fecha_reserva', $mes)
                    ->whereYear('fecha_reserva', $anio)
                    ->get()
                    ->filter(function ($reserva) use ($dia) {
                        $diaSemana = strtolower(Carbon::parse($reserva->fecha_reserva)->locale('es')->isoFormat('dddd'));
                        $mapaAcentos = [
                            'miércoles' => 'miercoles',
                            'sábado'    => 'sabado',
                        ];
                        $diaSemanaNormalizado = $mapaAcentos[$diaSemana] ?? $diaSemana;
                        return $diaSemanaNormalizado === $dia;
                    });

                // Contar reservas por módulo
                $ocupadosPorModulo = [];
                for ($moduloNum = 1; $moduloNum <= 15; $moduloNum++) {
                    $ocupadosPorModulo[$moduloNum] = 0;
                }

                foreach ($reservasDelDia as $reserva) {
                    if ($reserva->hora) {
                        $hora = Carbon::parse($reserva->hora);
                        $modulo = $this->obtenerModuloPorHora($hora->hour);
                        if (isset($ocupadosPorModulo[$modulo])) {
                            $ocupadosPorModulo[$modulo]++;
                        }
                    }
                }

                // Calcular porcentaje de ocupación por módulo (1 espacio = 100% si está ocupado)
                for ($moduloNum = 1; $moduloNum <= 15; $moduloNum++) {
                    $ocupacionHorarios[$espacioId][$dia][$moduloNum] = $ocupadosPorModulo[$moduloNum] > 0 ? 100 : 0;
                }
            }
        }

        return $ocupacionHorarios;
    }

    public function exportEspacios(Request $request, $format)
    {
        // Verificar si es exportación del histórico
        $fechaInicio = $request->get('fecha_inicio');
        $fechaFin = $request->get('fecha_fin');
        $tipoExport = $request->get('tipo_export');

        if ($fechaInicio && $fechaFin && $tipoExport === 'horarios') {
            // Es exportación de horarios
            return $this->exportHorariosEspacios($request, $format);
        } elseif ($fechaInicio && $fechaFin) {
            // Es exportación del histórico
            return $this->exportHistoricoEspacios($request, $format);
        }

        // Exportación del resumen general
        $mes = now()->month;
        $anio = now()->year;

        // Obtener filtros de la request
        $tipoEspacioFiltro = $request->get('tipo_espacio', '');
        $pisoFiltro = $request->get('piso', '');
        $estadoFiltro = $request->get('estado', '');
        $busqueda = $request->get('busqueda', '');

        // Query base optimizada con eager loading de reservas del mes
        $espaciosQuery = Espacio::with(['piso.facultad', 'reservas' => function ($query) use ($mes, $anio) {
            $query
                ->whereMonth('fecha_reserva', $mes)
                ->whereYear('fecha_reserva', $anio);
        }]);

        // Aplicar filtros
        if (!empty($tipoEspacioFiltro)) {
            $espaciosQuery->where('tipo_espacio', $tipoEspacioFiltro);
        }
        if (!empty($pisoFiltro)) {
            $espaciosQuery->whereHas('piso', function ($q) use ($pisoFiltro) {
                $q->where('numero_piso', $pisoFiltro);
            });
        }
        if (!empty($estadoFiltro)) {
            $espaciosQuery->where('estado', $estadoFiltro);
        }
        if (!empty($busqueda)) {
            $espaciosQuery->where('nombre_espacio', 'like', '%' . $busqueda . '%');
        }

        $espacios = $espaciosQuery->get();

        // Días laborales simplificado
        $dias_laborales = collect(range(1, now()->daysInMonth))
            ->map(function ($day) use ($anio, $mes) {
                return Carbon::create($anio, $mes, $day);
            })
            ->filter(function ($date) {
                return $date->isWeekday();
            })
            ->count();

        // Calcular datos para exportación usando la misma lógica que la vista
        $datos = [];
        foreach ($espacios as $espacio) {
            $total_reservas_espacio = $espacio->reservas->count();

            // Calcular horas utilizadas usando Carbon (igual que en la vista)
            $horas_utilizadas = $espacio->reservas->sum(function ($reserva) {
                if ($reserva->hora && $reserva->hora_salida) {
                    $inicio = Carbon::parse($reserva->hora);
                    $fin = Carbon::parse($reserva->hora_salida);
                    return $inicio->diffInHours($fin, true);  // true para valor absoluto
                }
                return 0.83;  // Si no hay hora de salida, asumir 1 módulo de 50 minutos
            });

            // Calcular días con reservas
            $dias_con_reservas = $espacio->reservas->unique('fecha_reserva')->count();

            // Calcular porcentaje de utilización basado en días con reservas
            $promedio = $dias_laborales > 0 ? round(($dias_con_reservas / $dias_laborales) * 100, 1) : 0;
            $estado = $promedio >= 80 ? 'Óptimo' : ($promedio >= 40 ? 'Medio uso' : 'Bajo uso');

            $datos[] = [
                'id_espacio' => $espacio->id_espacio,
                'nombre' => $espacio->nombre_espacio,
                'tipo_espacio' => $espacio->tipo_espacio,
                'piso' => $espacio->piso ? $espacio->piso->numero_piso : 'N/A',
                'facultad' => $espacio->piso && $espacio->piso->facultad ? $espacio->piso->facultad->nombre_facultad : 'N/A',
                'estado' => $espacio->estado,
                'puestos_disponibles' => $espacio->puestos_disponibles ?? 'N/A',
                'total_reservas' => $total_reservas_espacio,
                'horas_utilizadas' => round($horas_utilizadas, 1),
                'promedio_utilizacion' => $promedio,
                'estado_utilizacion' => $estado
            ];
        }

        if ($format === 'excel') {
            return $this->exportarResumenExcel($datos);
        } elseif ($format === 'pdf') {
            return $this->exportarResumenPDF($datos, $tipoEspacioFiltro, $pisoFiltro, $estadoFiltro, $busqueda);
        }

        return redirect()->back()->with('error', 'Formato de exportación no válido');
    }

    public function exportHistoricoEspacios(Request $request, $format)
    {
        try {
            // Obtener filtros de la request
            $fechaInicio = $request->get('fecha_inicio', Carbon::now()->startOfMonth()->format('Y-m-d'));
            $fechaFin = $request->get('fecha_fin', Carbon::now()->endOfMonth()->format('Y-m-d'));
            $piso = $request->get('piso', '');
            $tipoUsuario = $request->get('tipo_usuario', '');
            $tipoEspacioFiltro = $request->get('tipo_espacio_filtro', '');
            $diaFiltro = $request->get('dia_filtro', '');

            // Obtener espacios filtrados
            $espaciosQuery = Espacio::whereHas('piso.facultad', function ($q) {
                $q->where('id_facultad', 'IT_TH');
            });
            if (!empty($piso)) {
                $espaciosQuery->whereHas('piso', function ($q) use ($piso) {
                    $q->where('numero_piso', $piso);
                });
            }
            if (!empty($tipoEspacioFiltro)) {
                $espaciosQuery->where('tipo_espacio', $tipoEspacioFiltro);
            }
            $espacios = $espaciosQuery->get();

            // Obtener reservas filtradas
            $reservasQuery = Reserva::with(['espacio', 'profesor', 'solicitante'])
                ->whereBetween('fecha_reserva', [$fechaInicio, $fechaFin])
                ->where('estado', 'activa')
                ->whereHas('espacio', function ($q) use ($espacios) {
                    $q->whereIn('id_espacio', $espacios->pluck('id_espacio'));
                });

            if (!empty($diaFiltro)) {
                $numeroDia = $this->obtenerNumeroDia($diaFiltro);
                $reservasQuery->whereRaw('DAYOFWEEK(fecha_reserva) = ?', [$numeroDia]);
            }

            if (!empty($tipoUsuario)) {
                if ($tipoUsuario === 'profesor') {
                    $reservasQuery->whereNotNull('run_profesor');
                } elseif ($tipoUsuario === 'solicitante') {
                    $reservasQuery->whereNotNull('run_solicitante');
                }
            }

            $reservas = $reservasQuery
                ->orderBy('fecha_reserva', 'desc')
                ->orderBy('hora', 'desc')
                ->get();

            // Preparar datos para exportación
            $datosExport = [];
            foreach ($reservas as $reserva) {
                $duracionMinutos = 0;
                $horasUtilizadas = 0;

                if ($reserva->hora && $reserva->hora_salida) {
                    $inicio = Carbon::parse($reserva->hora);
                    $fin = Carbon::parse($reserva->hora_salida);
                    $duracionMinutos = $inicio->diffInMinutes($fin);
                    $horasUtilizadas = $duracionMinutos / 60;
                }

                $duracionFormateada = $duracionMinutos > 0
                    ? (floor($duracionMinutos / 60) > 0 ? floor($duracionMinutos / 60) . 'h ' : '')
                        . ($duracionMinutos % 60) . ' min'
                    : '0 min';

                // Determinar si es profesor o solicitante
                $usuario = 'N/A';
                $tipoUsuario = 'N/A';

                if ($reserva->profesor) {
                    $usuario = $reserva->profesor->name ?? 'Profesor no encontrado';
                    $tipoUsuario = 'Profesor';
                } elseif ($reserva->solicitante) {
                    $usuario = $reserva->solicitante->nombre ?? 'Solicitante no encontrado';
                    $tipoUsuario = ucfirst($reserva->solicitante->tipo_solicitante ?? 'Solicitante');
                }

                $datosExport[] = [
                    'fecha' => Carbon::parse($reserva->fecha_reserva)->format('d/m/Y'),
                    'hora_inicio' => $reserva->hora ? Carbon::parse($reserva->hora)->format('H:i') : 'N/A',
                    'hora_fin' => $reserva->hora_salida ? Carbon::parse($reserva->hora_salida)->format('H:i') : 'N/A',
                    'espacio' => $reserva->espacio->nombre_espacio . ' (' . $reserva->espacio->id_espacio . ')',
                    'tipo_espacio' => $reserva->espacio->tipo_espacio,
                    'piso' => $reserva->espacio->piso->numero_piso,
                    'facultad' => $reserva->espacio->piso->facultad->nombre_facultad,
                    'usuario' => $usuario,
                    'tipo_usuario' => $tipoUsuario,
                    'horas_utilizadas' => round($horasUtilizadas, 1),
                    'duracion' => $duracionFormateada,
                    'estado' => ucfirst($reserva->estado)
                ];
            }

            if ($format === 'excel') {
                return $this->exportarHistoricoExcel($datosExport, $fechaInicio, $fechaFin);
            } elseif ($format === 'pdf') {
                return $this->exportarHistoricoPDF($datosExport, $fechaInicio, $fechaFin, $piso, $tipoUsuario, $tipoEspacioFiltro);
            }

            return redirect()->back()->with('error', 'Formato de exportación no válido');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Error al exportar: ' . $e->getMessage());
        }
    }

    private function exportarHistoricoExcel($datos, $fechaInicio, $fechaFin)
    {
        try {
            $filename = 'historico_espacios_' . $fechaInicio . '_' . $fechaFin . '.xlsx';

            return Excel::download(new class($datos) implements \Maatwebsite\Excel\Concerns\FromArray, \Maatwebsite\Excel\Concerns\WithHeadings, \Maatwebsite\Excel\Concerns\WithStyles {
                private $datos;

                public function __construct($datos)
                {
                    $this->datos = $datos;
                }

                public function array(): array
                {
                    return $this->datos;
                }

                public function headings(): array
                {
                    return [
                        'Fecha',
                        'Hora Inicio',
                        'Hora Fin',
                        'Espacio',
                        'Usuario',
                        'Tipo Usuario',
                        'Horas Utilizadas',
                        'Duración',
                        'Estado'
                    ];
                }

                public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet)
                {
                    return [
                        1 => ['font' => ['bold' => true]],
                    ];
                }
            }, $filename);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Error al exportar a Excel: ' . $e->getMessage());
        }
    }

    private function exportarHistoricoPDF($datos, $fechaInicio, $fechaFin, $piso = '', $tipoUsuario = '', $tipoEspacioFiltro = '')
    {
        try {
            // Calcular resumen
            $total = count($datos);
            $completadas = collect($datos)->where('estado', 'Finalizada')->count();
            $canceladas = collect($datos)->where('estado', 'Cancelada')->count();
            $enProgreso = collect($datos)->where('estado', 'En progreso')->count();
            $activas = collect($datos)->where('estado', 'Activa')->count();

            $data = [
                'datos' => $datos,
                'fecha_inicio' => Carbon::parse($fechaInicio)->format('d/m/Y'),
                'fecha_fin' => Carbon::parse($fechaFin)->format('d/m/Y'),
                'fecha_generacion' => Carbon::now()->format('d/m/Y H:i:s'),
                'total_registros' => $total,
                'filtros_aplicados' => [
                    'tipo_espacio' => $tipoEspacioFiltro,
                    'piso' => $piso,
                    'estado' => '',
                    'busqueda' => ''
                ],
                'resumen' => [
                    'total' => $total,
                    'completadas' => $completadas,
                    'canceladas' => $canceladas,
                    'en_progreso' => $enProgreso + $activas
                ]
            ];

            $filename = 'historico_espacios_' . $fechaInicio . '_' . $fechaFin . '.pdf';
            $pdf = Pdf::loadView('reportes.pdf.historico-espacios', $data);
            return $pdf->download($filename);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Error al exportar a PDF: ' . $e->getMessage());
        }
    }

    // 3. Accesos registrados
    public function accesos(Request $request)
    {
        try {
            $pisos = $this->obtenerPisosDisponibles();
        } catch (\Throwable $e) {
            $pisos = [];
        }
        try {
            $espacios = $this->obtenerEspaciosDisponibles();
        } catch (\Throwable $e) {
            $espacios = [];
        }
        try {
            $tiposUsuario = $this->obtenerTiposUsuario();
        } catch (\Throwable $e) {
            $tiposUsuario = [];
        }

        // Semestres / Periodos disponibles
        try {
            $periodosDisponibles = SemesterHelper::getPeriodosDisponibles();
        } catch (\Throwable $e) {
            $periodosDisponibles = collect();
        }

        $periodosLimites = [];
        if ($periodosDisponibles && count($periodosDisponibles) > 0) {
            foreach ($periodosDisponibles as $p) {
                try {
                    $inicioStr = isset($p->fecha_inicio) ? Carbon::parse($p->fecha_inicio)->format('Y-m-d') : null;
                    $finStr = isset($p->fecha_fin) ? Carbon::parse($p->fecha_fin)->format('Y-m-d') : null;
                    $hoyStr = Carbon::today()->format('Y-m-d');
                    $periodosLimites[$p->codigo] = [
                        'inicio' => $inicioStr ?: $hoyStr,
                        'fin' => ($finStr && $finStr < $hoyStr) ? $finStr : $hoyStr,
                    ];
                } catch (\Throwable $e) {
                    // Ignorar error de parsing puntual
                }
            }
        }

        // Unidades Académicas
        try {
            $unidadesAcademicas = \Illuminate\Support\Facades\DB::connection('tenant')->table('carreras')
                ->select('id_carrera', 'nombre')
                ->orderBy('nombre', 'ASC')
                ->get();
        } catch (\Throwable $e) {
            try {
                $unidadesAcademicas = \App\Models\Carrera::orderBy('nombre')->get(['id_carrera', 'nombre']);
            } catch (\Throwable $e2) {
                $unidadesAcademicas = collect();
            }
        }

        // Periodo actual por defecto
        try {
            $periodoActual = SemesterHelper::getCurrentPeriod();
        } catch (\Throwable $e) {
            $periodoActual = Carbon::now()->year . '-' . (Carbon::now()->month >= 8 ? 2 : 1);
        }

        $periodo = $request->get('periodo', $periodoActual);

        $defaultInicio = Carbon::now()->startOfMonth()->format('Y-m-d');
        $defaultFin = Carbon::now()->endOfMonth()->format('Y-m-d');

        if (!empty($periodo)) {
            try {
                $limitesPeriodo = SemesterHelper::getLimitesPeriodo($periodo);
                if (!empty($limitesPeriodo['inicio'])) {
                    $defaultInicio = Carbon::parse($limitesPeriodo['inicio'])->format('Y-m-d');
                }
                if (!empty($limitesPeriodo['fin'])) {
                    $finPeriodo = Carbon::parse($limitesPeriodo['fin']);
                    $defaultFin = $finPeriodo->gt(Carbon::today()) ? Carbon::today()->format('Y-m-d') : $finPeriodo->format('Y-m-d');
                }
            } catch (\Throwable $e) {
                // Mantener fechas del mes por defecto
            }
        }

        // Obtener filtros de la request
        $fechaInicio = $request->get('fecha_inicio', $defaultInicio) ?: $defaultInicio;
        $fechaFin = $request->get('fecha_fin', $defaultFin) ?: $defaultFin;
        $search = $request->get('search', '');
        $ua = $request->get('ua', '');
        $estado = $request->get('estado', '');
        $piso = $request->get('piso', '');
        $tipoUsuario = $request->get('tipo_usuario', '');
        $espacio = $request->get('espacio', '');

        // Obtener accesos registrados con filtros
        try {
            $accesosColeccion = $this->obtenerAccesosRegistrados($fechaInicio, $fechaFin, $piso, $tipoUsuario, $espacio, $search, $ua, $estado);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Error en obtenerAccesosRegistrados: ' . $e->getMessage());
            $accesosColeccion = collect();
        }

        $totalAccesos = $accesosColeccion->count();
        $usuariosUnicos = $accesosColeccion->unique('run')->count();
        $espaciosUtilizados = $accesosColeccion->unique('espacio')->count();
        $enCursoCount = $accesosColeccion->where('hora_salida', 'En curso')->count();

        // Paginar a 15 registros por página manteniendo los filtros GET
        $perPage = 15;
        $currentPage = \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPage();
        $currentItems = $accesosColeccion->slice(($currentPage - 1) * $perPage, $perPage)->values();
        $accesos = new \Illuminate\Pagination\LengthAwarePaginator(
            $currentItems,
            $totalAccesos,
            $perPage,
            $currentPage,
            [
                'path' => \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPath(),
                'query' => $request->query(),
            ]
        );

        return view('reportes.accesos', compact(
            'accesos',
            'totalAccesos',
            'usuariosUnicos',
            'espaciosUtilizados',
            'enCursoCount',
            'fechaInicio',
            'fechaFin',
            'periodo',
            'periodosDisponibles',
            'periodosLimites',
            'unidadesAcademicas',
            'search',
            'ua',
            'estado',
            'piso',
            'tipoUsuario',
            'espacio',
            'pisos',
            'espacios',
            'tiposUsuario'
        ));
    }

    // Método para limpiar filtros
    public function limpiarFiltrosAccesos()
    {
        return redirect()->route('reportes.accesos')->with('success', 'Filtros limpiados correctamente');
    }

    public function exportAccesos($format)
    {
        try {
            // Obtener todos los accesos para exportar
            $accesos = $this->obtenerAccesosRegistrados(
                Carbon::now()->startOfMonth()->format('Y-m-d'),
                Carbon::now()->endOfMonth()->format('Y-m-d')
            );

            if ($accesos->isEmpty()) {
                return redirect()->back()->with('error', 'No hay datos para exportar');
            }

            if ($format === 'excel') {
                return $this->exportarAccesosExcel($accesos);
            } elseif ($format === 'pdf') {
                return $this->exportarAccesosPDF($accesos);
            }

            return redirect()->back()->with('error', 'Formato de exportación no válido');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Error al exportar: ' . $e->getMessage());
        }
    }

    public function exportAccesosConFiltros(Request $request, $format)
    {
        try {
            // Obtener filtros de la request
            $fechaInicio = $request->get('fecha_inicio', Carbon::now()->startOfMonth()->format('Y-m-d'));
            $fechaFin = $request->get('fecha_fin', Carbon::now()->endOfMonth()->format('Y-m-d'));
            $piso = $request->get('piso');
            $tipoUsuario = $request->get('tipo_usuario');
            $espacio = $request->get('espacio');
            $search = $request->get('search');
            $ua = $request->get('ua');
            $estado = $request->get('estado');

            // Obtener accesos con filtros aplicados
            $accesos = $this->obtenerAccesosRegistrados($fechaInicio, $fechaFin, $piso, $tipoUsuario, $espacio, $search, $ua, $estado);

            if ($accesos->isEmpty()) {
                return redirect()->back()->with('error', 'No hay datos para exportar con los filtros aplicados');
            }

            if ($format === 'excel') {
                return $this->exportarAccesosExcel($accesos);
            } elseif ($format === 'pdf') {
                return $this->exportarAccesosPDF($accesos);
            }

            return redirect()->back()->with('error', 'Formato de exportación no válido');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Error al exportar: ' . $e->getMessage());
        }
    }

    public function getDetallesAcceso($id)
    {
        $reserva = Reserva::with(['user', 'espacio.piso.facultad.sede.universidad'])
            ->where('id_reserva', $id)
            ->first();

        if (!$reserva) {
            return response()->json(['error' => 'Acceso no encontrado'], 404);
        }

        $detalles = [
            'id' => $reserva->id_reserva,
            'usuario' => [
                'nombre' => $reserva->user->name ?? 'Usuario no encontrado',
                'run' => $reserva->user->run ?? 'N/A',
                'email' => $reserva->user->email ?? 'N/A',
                'celular' => $reserva->user->celular ?? 'N/A',
                'tipo_usuario' => $this->determinarTipoUsuario($reserva->user),
                'universidad' => $reserva->user->universidad->nombre_universidad ?? 'N/A',
                'facultad' => $reserva->user->facultad->nombre_facultad ?? 'N/A',
                'carrera' => $reserva->user->carrera->nombre_carrera ?? 'N/A',
            ],
            'espacio' => [
                'nombre' => $reserva->espacio->nombre_espacio ?? 'Espacio no encontrado',
                'tipo' => $reserva->espacio->tipo_espacio ?? 'N/A',
                'capacidad' => $reserva->espacio->capacidad ?? 'N/A',
                'piso' => $reserva->espacio->piso->numero_piso ?? 'N/A',
                'facultad' => $reserva->espacio->piso->facultad->nombre_facultad ?? 'N/A',
                'sede' => $reserva->espacio->piso->facultad->sede->nombre_sede ?? 'N/A',
                'universidad' => $reserva->espacio->piso->facultad->sede->universidad->nombre_universidad ?? 'N/A',
            ],
            'reserva' => [
                'fecha' => Carbon::parse($reserva->fecha_reserva)->format('d/m/Y'),
                'hora_entrada' => $reserva->hora,
                'hora_salida' => $reserva->hora_salida ? Carbon::parse($reserva->hora_salida)->format('H:i:s') : 'En curso',
                'tipo_reserva' => $reserva->tipo_reserva ?? 'Directa',
                'estado' => $reserva->estado,
                'duracion' => $this->calcularDuracion($reserva->hora, $reserva->hora_salida),
            ],
            'incidencias' => $this->obtenerIncidencias($reserva->id_reserva)
        ];

        return response()->json($detalles);
    }

    /** Identificar problemas específicos de una área académica */

    /**
     * Obtener accesos registrados con filtros
     */
    public function obtenerAccesosRegistrados($fechaInicio, $fechaFin, $piso = null, $tipoUsuario = null, $espacio = null, $search = null, $ua = null, $estado = null)
    {
        // OPTIMIZACIÓN: Seleccionar solo los campos necesarios y limitar resultados
        $query = Reserva::select([
            'id_reserva',
            'run_profesor',
            'run_solicitante',
            'id_espacio',
            'id_asignatura',
            'fecha_reserva',
            'hora',
            'hora_salida',
            'tipo_reserva',
            'estado'
        ])
            ->with([
                'profesor:run_profesor,name,email,id_area_academica,id_carrera,id_facultad',
                'profesor.areaAcademica:id_area_academica,nombre_area_academica',
                'profesor.carrera:id_carrera,nombre,id_area_academica',
                'profesor.carrera.areaAcademica:id_area_academica,nombre_area_academica',
                'asignatura:id_asignatura,codigo_asignatura,nombre_asignatura,seccion,id_carrera',
                'asignatura.carrera:id_carrera,nombre,id_area_academica',
                'asignatura.carrera.areaAcademica:id_area_academica,nombre_area_academica',
                'solicitante:run_solicitante,nombre,correo,tipo_solicitante',
                'espacio:id_espacio,nombre_espacio,piso_id',
                'espacio.piso:id,numero_piso,id_facultad',
                'espacio.piso.facultad:id_facultad,nombre_facultad'
            ])
            ->whereBetween('fecha_reserva', [$fechaInicio, $fechaFin])
            ->where(function ($q) use ($estado) {
                if ($estado === 'activa') {
                    $q->where('estado', 'activa');
                } elseif ($estado === 'finalizada') {
                    $q->where('estado', 'finalizada');
                } else {
                    $q->whereIn('estado', ['activa', 'finalizada']);
                }
            })
            ->whereNotNull('hora')
            ->orderBy('fecha_reserva', 'desc')
            ->orderBy('hora', 'desc');

        // Filtrar por piso
        if (!empty($piso)) {
            $query->whereHas('espacio.piso', function ($q) use ($piso) {
                $q->where('numero_piso', $piso);
            });
        }

        // Filtrar por tipo de usuario
        if (!empty($tipoUsuario)) {
            if ($tipoUsuario === 'profesor') {
                $query->whereNotNull('run_profesor');
            } elseif ($tipoUsuario === 'solicitante') {
                $query->whereNotNull('run_solicitante');
            } elseif ($tipoUsuario === 'estudiante') {
                $query->whereHas('solicitante', function ($q) {
                    $q->where('tipo_solicitante', 'estudiante');
                });
            } elseif ($tipoUsuario === 'administrativo') {
                $query->whereHas('solicitante', function ($q) {
                    $q->where('tipo_solicitante', 'personal');
                });
            }
        }

        // Filtrar por espacio
        if (!empty($espacio)) {
            $query->whereHas('espacio', function ($q) use ($espacio) {
                $q->where('nombre_espacio', 'like', '%' . $espacio . '%');
            });
        }

        // OPTIMIZACIÓN: Limitar a 500 registros máximo para evitar timeout
        $query->limit(500);

        // OPTIMIZACIÓN: Usar chunk para procesar en lotes pequeños
        $accesos = collect();

        $query->chunk(100, function ($reservas) use (&$accesos) {
            foreach ($reservas as $reserva) {
                // Determinar si es profesor o solicitante
                $esProfesor = !empty($reserva->run_profesor);
                $esSolicitante = !empty($reserva->run_solicitante);

                if ($esProfesor && $reserva->profesor) {
                    $usuario = $reserva->profesor->name;
                    $run = $reserva->profesor->run_profesor;
                    $email = $reserva->profesor->email;
                    $tipoUsuario = 'profesor';
                } elseif ($esSolicitante && $reserva->solicitante) {
                    $usuario = $reserva->solicitante->nombre;
                    $tipoUsuario = ucfirst($reserva->solicitante->tipo_solicitante ?? 'Solicitante');
                    $run = $reserva->solicitante->run_solicitante;
                    $email = $reserva->solicitante->correo;
                } else {
                    $usuario = 'Usuario no identificado';
                    $run = 'N/A';
                    $email = 'N/A';
                    $tipoUsuario = 'desconocido';
                }

                // Obtener Asignatura vinculada o buscarla por planificación (incluyendo profesores colaboradores)
                $asignaturaModel = $reserva->asignatura;
                if (!$asignaturaModel && $esProfesor && !empty($reserva->run_profesor)) {
                    $diaSemana = Carbon::parse($reserva->fecha_reserva)->format('l');
                    $diasMap = [
                        'Monday' => 'Lunes', 'Tuesday' => 'Martes', 'Wednesday' => 'Miércoles',
                        'Thursday' => 'Jueves', 'Friday' => 'Viernes', 'Saturday' => 'Sábado', 'Sunday' => 'Domingo'
                    ];
                    $diaEsp = $diasMap[$diaSemana] ?? $diaSemana;
                    $diaNorm = \App\Helpers\ModulosHelper::normalizarDia($diaEsp);
                    $diasPosibles = array_unique([strtolower($diaEsp), $diaNorm, 'miércoles', 'miercoles', 'sábado', 'sabado']);

                    // 1. Buscar en planificación regular del profesor
                    $planAsig = Planificacion_Asignatura::withoutGlobalScope('tenant')
                        ->with(['asignatura.carrera.areaAcademica', 'modulo'])
                        ->where('id_espacio', $reserva->id_espacio)
                        ->whereHas('horario', function ($q) use ($reserva) {
                            $q->where('run_profesor', $reserva->run_profesor);
                        })
                        ->whereHas('modulo', function ($q) use ($diasPosibles) {
                            $q->whereIn('dia', $diasPosibles);
                        })
                        ->first();

                    if ($planAsig && $planAsig->asignatura) {
                        $asignaturaModel = $planAsig->asignatura;
                    } else {
                        // 2. Buscar en planificación de profesor colaborador
                        $planColab = \App\Models\PlanificacionProfesorColaborador::withoutGlobalScope('tenant')
                            ->with(['profesorColaborador.asignatura.carrera.areaAcademica', 'modulo'])
                            ->where('id_espacio', $reserva->id_espacio)
                            ->whereHas('profesorColaborador', function ($q) use ($reserva) {
                                $q->where('run_profesor_colaborador', $reserva->run_profesor);
                            })
                            ->whereHas('modulo', function ($q) use ($diasPosibles) {
                                $q->whereIn('dia', $diasPosibles);
                            })
                            ->first();

                        if ($planColab && $planColab->profesorColaborador?->asignatura) {
                            $asignaturaModel = $planColab->profesorColaborador->asignatura;
                        } else {
                            // 3. Buscar si el profesor colaborador está asociado a alguna asignatura directamente
                            $colabDirecto = \App\Models\ProfesorColaborador::withoutGlobalScope('tenant')
                                ->with(['asignatura.carrera.areaAcademica'])
                                ->where('run_profesor_colaborador', $reserva->run_profesor)
                                ->first();

                            if ($colabDirecto && $colabDirecto->asignatura) {
                                $asignaturaModel = $colabDirecto->asignatura;
                            }
                        }
                    }
                }

                // Obtener Asignatura
                $asignatura = 'N/A';
                if ($asignaturaModel) {
                    $nombreAsig = $asignaturaModel->nombre_asignatura;
                    $codAsig = $asignaturaModel->codigo_asignatura;
                    $secAsig = $asignaturaModel->seccion;
                    if ($codAsig && $secAsig) {
                        $asignatura = "{$nombreAsig} ({$codAsig}-{$secAsig})";
                    } elseif ($codAsig) {
                        $asignatura = "{$nombreAsig} ({$codAsig})";
                    } else {
                        $asignatura = $nombreAsig;
                    }
                } elseif (!empty($reserva->id_asignatura)) {
                    $asignatura = $reserva->id_asignatura;
                }

                // Obtener Carrera / UA: Priorizar la Carrera de la asignatura o profesor
                $ua = 'N/A';
                if ($asignaturaModel && $asignaturaModel->carrera && !empty($asignaturaModel->carrera->nombre)) {
                    $ua = $asignaturaModel->carrera->nombre;
                } elseif ($esProfesor && $reserva->profesor && $reserva->profesor->carrera && !empty($reserva->profesor->carrera->nombre)) {
                    $ua = $reserva->profesor->carrera->nombre;
                } elseif ($asignaturaModel && $asignaturaModel->carrera && $asignaturaModel->carrera->areaAcademica) {
                    $ua = $asignaturaModel->carrera->areaAcademica->nombre_area_academica;
                } elseif ($esProfesor && $reserva->profesor && $reserva->profesor->areaAcademica) {
                    $ua = $reserva->profesor->areaAcademica->nombre_area_academica;
                }

                if ($ua === 'N/A' && isset($reserva->espacio->piso->facultad->nombre_facultad)) {
                    $ua = $reserva->espacio->piso->facultad->nombre_facultad;
                }

                $idCarrera = null;
                if ($asignaturaModel && $asignaturaModel->carrera) {
                    $idCarrera = $asignaturaModel->carrera->id_carrera;
                } elseif ($esProfesor && $reserva->profesor && $reserva->profesor->carrera) {
                    $idCarrera = $reserva->profesor->carrera->id_carrera;
                } elseif (!empty($reserva->profesor->id_carrera)) {
                    $idCarrera = $reserva->profesor->id_carrera;
                }

                $accesos->push([
                    'id' => $reserva->id_reserva,
                    'usuario' => $usuario ?? 'N/A',
                    'run' => $run ?? 'N/A',
                    'email' => $email ?? 'N/A',
                    'tipo_usuario' => $tipoUsuario,
                    'ua' => $ua,
                    'id_ua' => $idCarrera,
                    'asignatura' => $asignatura,
                    'espacio' => $reserva->espacio->nombre_espacio ?? 'Espacio no encontrado',
                    'id_espacio' => $reserva->espacio->id_espacio ?? '',
                    'piso' => $reserva->espacio->piso->numero_piso ?? 'N/A',
                    'facultad' => $reserva->espacio->piso->facultad->nombre_facultad ?? 'N/A',
                    'fecha' => $reserva->fecha_reserva,
                    'hora_entrada' => $reserva->hora,
                    'hora_salida' => $reserva->hora_salida ? Carbon::parse($reserva->hora_salida)->format('H:i:s') : 'En curso',
                    'tipo_reserva' => $reserva->tipo_reserva ?? 'Directa',
                    'estado' => $reserva->estado,
                    'duracion' => $this->calcularDuracion($reserva->hora, $reserva->hora_salida),
                    'incidencias' => []  // Optimización: evitar consultas adicionales
                ]);
            }
        });

        // Filtrar por UA si se proporcionó
        if (!empty($ua)) {
            $accesos = $accesos->filter(function ($item) use ($ua) {
                return (isset($item['id_ua']) && (string)$item['id_ua'] === (string)$ua)
                    || stripos($item['ua'] ?? '', (string)$ua) !== false;
            })->values();
        }

        // Filtrar por término de búsqueda (Docente, RUN, Asignatura o Espacio)
        if (!empty(trim($search ?? ''))) {
            $searchTrim = trim($search);
            $cleanRunSearch = preg_replace('/[^0-9kK]/', '', $searchTrim);
            $palabras = array_values(array_filter(explode(' ', mb_strtolower($searchTrim))));

            $accesos = $accesos->filter(function ($item) use ($cleanRunSearch, $palabras, $searchTrim) {
                if (!empty($cleanRunSearch) && strlen($cleanRunSearch) >= 3) {
                    $itemRun = preg_replace('/[^0-9kK]/', '', $item['run'] ?? '');
                    if (str_contains($itemRun, $cleanRunSearch)) {
                        return true;
                    }
                }

                if (!empty($item['id_espacio']) && stripos($item['id_espacio'], $searchTrim) !== false) {
                    return true;
                }

                $textoCompleto = mb_strtolower(implode(' ', [
                    $item['usuario'] ?? '',
                    $item['asignatura'] ?? '',
                    $item['espacio'] ?? '',
                    $item['email'] ?? '',
                    $item['ua'] ?? ''
                ]));

                foreach ($palabras as $p) {
                    if (!str_contains($textoCompleto, $p)) {
                        return false;
                    }
                }
                return true;
            })->values();
        }

        // Filtrar por estado adicional si aplica (En curso vs Finalizada)
        if (!empty($estado)) {
            if ($estado === 'activa') {
                $accesos = $accesos->filter(function ($item) {
                    return $item['estado'] === 'activa' || $item['hora_salida'] === 'En curso';
                })->values();
            } elseif ($estado === 'finalizada') {
                $accesos = $accesos->filter(function ($item) {
                    return $item['estado'] === 'finalizada' && $item['hora_salida'] !== 'En curso';
                })->values();
            }
        }

        return $accesos;
    }

    /**
     * Determinar el tipo de usuario basado en los campos del modelo
     */
    private function determinarTipoUsuario($profesor)
    {
        if (!$profesor) {
            return 'externo';
        }

        if ($profesor->tipo_profesor) {
            return 'profesor';
        }

        return 'externo';
    }

    /**
     * Calcular duración de la reserva
     */
    private function calcularDuracion($horaEntrada, $horaSalida)
    {
        if (!$horaSalida) {
            return 'En curso';
        }

        $entrada = Carbon::parse($horaEntrada);
        $salida = Carbon::parse($horaSalida);
        $duracion = $entrada->diffInMinutes($salida);

        if ($duracion < 60) {
            return $duracion . ' min';
        } else {
            $horas = floor($duracion / 60);
            $minutos = $duracion % 60;
            return $horas . 'h ' . $minutos . 'min';
        }
    }

    /**
     * Obtener incidencias de la reserva
     */
    private function obtenerIncidencias($idReserva)
    {
        // Aquí puedes implementar la lógica para obtener incidencias
        // Por ahora retornamos un array vacío
        return [];
    }

    /**
     * Obtener pisos disponibles (con caché)
     */
    private function obtenerPisosDisponibles()
    {
        return Cache::remember('reportes.pisos_disponibles', 3600, function () {
            return Piso::whereHas('facultad', function ($query) {
                $query->where('id_facultad', 'IT_TH');
            })
                ->orderBy('numero_piso')
                ->pluck('numero_piso', 'numero_piso');
        });
    }

    /**
     * Obtener espacios disponibles (con caché)
     */
    private function obtenerEspaciosDisponibles()
    {
        return Cache::remember('reportes.espacios_disponibles', 3600, function () {
            return Espacio::whereHas('piso.facultad', function ($query) {
                $query->where('id_facultad', 'IT_TH');
            })
                ->orderBy('nombre_espacio')
                ->pluck('nombre_espacio', 'nombre_espacio');
        });
    }

    /**
     * Obtener tipos de usuario
     */
    private function obtenerTiposUsuario()
    {
        return [
            'profesor' => 'Profesor',
            'solicitante' => 'Solicitante',
            'estudiante' => 'Estudiante',
            'administrativo' => 'Personal Administrativo'
        ];
    }

    /**
     * Exportar accesos a Excel
     */
    private function exportarAccesosExcel($accesos)
    {
        try {
            // Obtener código de espacio
            $codigoEspacio = $accesos->first()['id_espacio'] ?? 'sin_codigo';
            // Obtener año y semestre usando el helper
            $anio = SemesterHelper::getCurrentAcademicYear();
            $semestre = SemesterHelper::getCurrentSemester();
            $filename = 'accesos_registrados_' . $codigoEspacio . '_' . $anio . '_semestre_' . $semestre . '.xlsx';
            return Excel::download(new AccesosExport($accesos), $filename);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Error al exportar a Excel: ' . $e->getMessage());
        }
    }

    /**
     * Exportar accesos a PDF
     */
    private function exportarAccesosPDF($accesos)
    {
        try {
            $data = [
                'accesos' => $accesos,
                'fecha_generacion' => Carbon::now()->format('d/m/Y H:i:s'),
                'total_accesos' => $accesos->count(),
                'usuarios_unicos' => $accesos->unique('run')->count(),
                'espacios_utilizados' => $accesos->unique('espacio')->count(),
                'en_curso' => $accesos->where('hora_salida', 'En curso')->count()
            ];

            // Obtener código de espacio
            $codigoEspacio = $accesos->first()['id_espacio'] ?? 'sin_codigo';
            // Obtener año y semestre usando el helper
            $anio = SemesterHelper::getCurrentAcademicYear();
            $semestre = SemesterHelper::getCurrentSemester();
            $filename = 'accesos_registrados_' . $codigoEspacio . '_' . $anio . '_semestre_' . $semestre . '.pdf';
            $pdf = Pdf::loadView('reportes.pdf.accesos', $data);
            return $pdf->download($filename);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Error al exportar a PDF: ' . $e->getMessage());
        }
    }

    /**
     * Obtener tipos de espacio disponibles
     */
    private function obtenerTiposEspacioDisponibles()
    {
        return Espacio::select('tipo_espacio')
            ->distinct()
            ->orderBy('tipo_espacio')
            ->pluck('tipo_espacio', 'tipo_espacio');
    }

    /**
     * Obtener días disponibles
     */
    private function obtenerDiasDisponibles()
    {
        return [
            'lunes' => 'Lunes',
            'martes' => 'Martes',
            'miercoles' => 'Miércoles',
            'jueves' => 'Jueves',
            'viernes' => 'Viernes',
            'sabado' => 'Sábado'
        ];
    }

    private function generarDatosOcupacionHorarios($fechaInicio, $fechaFin, $piso = null, $tipoUsuario = null, $tipoEspacioFiltro = null, $diaFiltro = null)
    {
        $modulosHorarios = $this->getModulosHorarios();

        $dias = ['lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado'];

        // Aplicar filtro de día si está especificado
        if (!empty($diaFiltro) && in_array($diaFiltro, $dias)) {
            $dias = [$diaFiltro];
        }

        // Obtener tipos de espacio
        $tiposQuery = Espacio::query();
        if (!empty($piso)) {
            $tiposQuery->whereHas('piso', function ($q) use ($piso) {
                $q->where('numero_piso', $piso);
            });
        }
        $tiposEspacio = $tiposQuery->distinct()->pluck('tipo_espacio');

        // Aplicar filtro de tipo de espacio si está especificado
        if (!empty($tipoEspacioFiltro) && in_array($tipoEspacioFiltro, $tiposEspacio->toArray())) {
            $tiposEspacio = collect([$tipoEspacioFiltro]);
        }

        $ocupacionHorarios = [];

        foreach ($tiposEspacio as $tipo) {
            $ocupacionHorarios[$tipo] = [];

            foreach ($dias as $dia) {
                $ocupacionHorarios[$tipo][$dia] = [];

                foreach ($modulosHorarios as $moduloNum => $horario) {
                    // Contar reservas para este tipo de espacio, día y módulo
                    $reservasQuery = Reserva::whereBetween('fecha_reserva', [$fechaInicio, $fechaFin])
                        ->where('estado', 'activa')
                        ->whereRaw('DAYOFWEEK(fecha_reserva) = ?', [$this->obtenerNumeroDia($dia)])
                        ->whereTime('hora', '>=', $horario['inicio'])
                        ->whereTime('hora', '<', $horario['fin'])
                        ->whereHas('espacio', function ($q) use ($tipo, $piso) {
                            $q->where('tipo_espacio', $tipo);
                            if (!empty($piso)) {
                                $q->whereHas('piso', function ($q2) use ($piso) {
                                    $q2->where('numero_piso', $piso);
                                });
                            }
                        });

                    if (!empty($tipoUsuario)) {
                        $reservasQuery->whereHas('user', function ($q) use ($tipoUsuario) {
                            if ($tipoUsuario === 'profesor') {
                                $q->whereNotNull('tipo_profesor');
                            } elseif ($tipoUsuario === 'estudiante') {
                                $q->whereNull('tipo_profesor')->whereNotNull('id_carrera');
                            } elseif ($tipoUsuario === 'administrativo') {
                                $q->whereNull('tipo_profesor')->whereNull('id_carrera')->whereNotNull('id_facultad');
                            } else {
                                $q->whereNull('tipo_profesor')->whereNull('id_carrera')->whereNull('id_facultad');
                            }
                        });
                    }

                    $totalReservas = $reservasQuery->count();

                    // Calcular capacidad máxima para este módulo
                    $espaciosDelTipo = Espacio::where('tipo_espacio', $tipo);
                    if (!empty($piso)) {
                        $espaciosDelTipo->whereHas('piso', function ($q) use ($piso) {
                            $q->where('numero_piso', $piso);
                        });
                    }
                    $totalEspacios = $espaciosDelTipo->count();

                    // Calcular porcentaje de ocupación
                    $porcentajeOcupacion = $totalEspacios > 0 ? round(($totalReservas / $totalEspacios) * 100) : 0;

                    $ocupacionHorarios[$tipo][$dia][$moduloNum] = $porcentajeOcupacion;
                }
            }
        }

        return $ocupacionHorarios;
    }

    /**
     * Calcular horarios pico basados en los datos de ocupación
     */
    private function calcularHorariosPico($ocupacionHorarios)
    {
        $horariosLunes = \App\Helpers\ModulosHelper::getHorariosModulos()['lunes'] ?? [];
        $modulosPico = [];
        foreach ($horariosLunes as $num => $h) {
            $modulosPico[$num] = substr($h['inicio'], 0, 5) . '-' . substr($h['fin'], 0, 5);
        }

        $horariosPico = [];
        $promediosModulos = [];

        // Calcular promedio de ocupación por módulo
        foreach ($modulosPico as $moduloNum => $horario) {
            $sumaOcupacion = 0;
            $contador = 0;

            foreach ($ocupacionHorarios as $tipo => $dias) {
                foreach ($dias as $dia => $modulosData) {
                    if (isset($modulosData[$moduloNum])) {
                        $sumaOcupacion += $modulosData[$moduloNum];
                        $contador++;
                    }
                }
            }

            $promedio = $contador > 0 ? $sumaOcupacion / $contador : 0;
            $promediosModulos[$moduloNum] = [
                'horario' => $horario,
                'promedio' => $promedio
            ];
        }

        // Ordenar por promedio de ocupación (descendente)
        uasort($promediosModulos, function ($a, $b) {
            return $b['promedio'] <=> $a['promedio'];
        });

        // Tomar los 3 horarios con mayor ocupación
        $contador = 0;
        foreach ($promediosModulos as $moduloNum => $data) {
            if ($contador >= 3)
                break;

            $nivelDemanda = 'Baja demanda';
            $colorClase = 'bg-[#E5FFF2] text-[#05CD99]';

            if ($data['promedio'] >= 80) {
                $nivelDemanda = 'Alta demanda';
                $colorClase = 'bg-[#FFE5E5] text-[#F97E5E]';
            } elseif ($data['promedio'] >= 40) {
                $nivelDemanda = 'Media demanda';
                $colorClase = 'bg-[#FFF7E5] text-[#F7B267]';
            }

            $horariosPico[] = [
                'horario' => $data['horario'],
                'nivel_demanda' => $nivelDemanda,
                'color_clase' => $colorClase,
                'porcentaje' => round($data['promedio'], 1)
            ];

            $contador++;
        }

        return $horariosPico;
    }

    /**
     * Obtener número de día de la semana para MySQL
     */
    private function obtenerNumeroDia($dia)
    {
        $dias = [
            'lunes' => 2,
            'martes' => 3,
            'miercoles' => 4,
            'jueves' => 5,
            'viernes' => 6,
            'sabado' => 7,
            'domingo' => 1
        ];

        return $dias[$dia] ?? 1;
    }

    /**
     * Obtener hora de inicio o fin de un módulo
     */
    private function obtenerHoraModulo($moduloNum, $tipo = 'inicio')
    {
        $modulosHorarios = $this->getModulosHorarios();

        return $modulosHorarios[$moduloNum][$tipo] ?? '00:00';
    }

    /**
     * Fuente de verdad única para el mapeo de módulos académicos.
     * Equivalente al ModulosSeeder: 15 módulos, 08:10–23:00.
     */
    private function getModulosHorarios(): array
    {
        // Obtener horarios base (lunes por defecto ya que es estándar para reportes visuales)
        $horarios = \App\Helpers\ModulosHelper::getHorariosModulos()['lunes'] ?? [];
        
        $formateados = [];
        foreach ($horarios as $num => $horario) {
            $formateados[$num] = [
                'inicio' => substr($horario['inicio'], 0, 5),
                'fin' => substr($horario['fin'], 0, 5)
            ];
        }
        
        return $formateados;
    }

    /**
     * Obtener módulo por hora
     */
    private function obtenerModuloPorHora($hora)
    {
        $horaInt = (int) $hora;

        if ($horaInt >= 8 && $horaInt < 9)
            return 1;
        if ($horaInt >= 9 && $horaInt < 10)
            return 2;
        if ($horaInt >= 10 && $horaInt < 11)
            return 3;
        if ($horaInt >= 11 && $horaInt < 12)
            return 4;
        if ($horaInt >= 12 && $horaInt < 13)
            return 5;
        if ($horaInt >= 13 && $horaInt < 14)
            return 6;
        if ($horaInt >= 14 && $horaInt < 15)
            return 7;
        if ($horaInt >= 15 && $horaInt < 16)
            return 8;
        if ($horaInt >= 16 && $horaInt < 17)
            return 9;
        if ($horaInt >= 17 && $horaInt < 18)
            return 10;
        if ($horaInt >= 18 && $horaInt < 19)
            return 11;
        if ($horaInt >= 19 && $horaInt < 20)
            return 12;
        if ($horaInt >= 20 && $horaInt < 21)
            return 13;
        if ($horaInt >= 21 && $horaInt < 22)
            return 14;
        if ($horaInt >= 22 && $horaInt < 23)
            return 15;

        return 1;  // Por defecto
    }

    public function exportHorariosEspacios(Request $request, $format)
    {
        try {
            // Obtener parámetros
            $fechaInicio = $request->get('fecha_inicio');
            $fechaFin = $request->get('fecha_fin');
            $moduloInicio = $request->get('modulo_inicio', 0);
            $moduloFin = $request->get('modulo_fin', 14);
            $busqueda = $request->get('busqueda', '');
            $tipoEspacio = $request->get('tipo_espacio', '');
            $piso = $request->get('piso', '');
            $estado = $request->get('estado', '');

            // Obtener espacios filtrados
            $espaciosQuery = Espacio::with(['piso.facultad']);

            if (!empty($tipoEspacio)) {
                $espaciosQuery->where('tipo_espacio', $tipoEspacio);
            }
            if (!empty($piso)) {
                $espaciosQuery->whereHas('piso', function ($q) use ($piso) {
                    $q->where('numero_piso', $piso);
                });
            }
            if (!empty($estado)) {
                $espaciosQuery->where('estado', $estado);
            }
            if (!empty($busqueda)) {
                $espaciosQuery->where('nombre_espacio', 'like', '%' . $busqueda . '%');
            }

            $espacios = $espaciosQuery->get();

            // Obtener datos de ocupación por horarios
            $ocupacionHorarios = $this->calcularOcupacionHorarios($espacios, Carbon::parse($fechaInicio)->month, Carbon::parse($fechaInicio)->year, ['lunes', 'martes', 'miercoles', 'jueves', 'viernes']);

            // Preparar datos para exportación
            $datosExport = [];
            $modulosBase = $this->getModulosHorarios();
            $modulosDia = [];
            foreach ($modulosBase as $num => $horario) {
                // array is 0-indexed for this specific logic
                $modulosDia[$num - 1] = $horario['inicio'] . '-' . $horario['fin'];
            }

            // Determinar el día de la semana de la fecha consultada para usar la ocupación de ese día
            $fechaCarbon = Carbon::parse($fechaInicio);
            $diaSemana = strtolower($fechaCarbon->locale('es')->isoFormat('dddd'));
            $mapaAcentos = [
                'miércoles' => 'miercoles',
                'sábado'    => 'sabado',
            ];
            $diaKey = $mapaAcentos[$diaSemana] ?? $diaSemana;

            foreach ($espacios as $espacio) {
                $fila = [
                    'espacio' => $espacio->nombre_espacio . ' (' . $espacio->id_espacio . ')',
                    'tipo' => $espacio->tipo_espacio,
                    'piso' => $espacio->piso ? $espacio->piso->numero_piso : 'N/A',
                    'facultad' => $espacio->piso && $espacio->piso->facultad ? $espacio->piso->facultad->nombre_facultad : 'N/A'
                ];

                // Agregar columnas de módulos
                for ($i = $moduloInicio; $i <= $moduloFin; $i++) {
                    $moduloReal = $i + 1;
                    // Obtener ocupación del día específico
                    $ocupacion = 0;
                    if (isset($ocupacionHorarios[$espacio->id_espacio][$diaKey][$moduloReal])) {
                        $ocupacion = $ocupacionHorarios[$espacio->id_espacio][$diaKey][$moduloReal];
                    }
                    $fila['modulo_' . $moduloReal] = $ocupacion . '%';
                }

                $datosExport[] = $fila;
            }

            if ($format === 'excel') {
                return $this->exportarHorariosExcel($datosExport, $fechaInicio, $moduloInicio, $moduloFin, $modulosDia);
            } elseif ($format === 'pdf') {
                return $this->exportarHorariosPDF($datosExport, $fechaInicio, $moduloInicio, $moduloFin, $modulosDia);
            }

            return redirect()->back()->with('error', 'Formato de exportación no válido');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Error al exportar horarios: ' . $e->getMessage());
        }
    }

    private function exportarHorariosExcel($datos, $fecha, $moduloInicio, $moduloFin, $modulosDia)
    {
        $filename = 'ocupacion_horarios_' . $fecha . '_modulos_' . ($moduloInicio + 1) . '_' . ($moduloFin + 1) . '.xlsx';

        return Excel::download(new class($datos, $moduloInicio, $moduloFin, $modulosDia) implements \Maatwebsite\Excel\Concerns\FromArray, \Maatwebsite\Excel\Concerns\WithHeadings, \Maatwebsite\Excel\Concerns\WithStyles {
            private $datos;
            private $moduloInicio;
            private $moduloFin;
            private $modulosDia;

            public function __construct($datos, $moduloInicio, $moduloFin, $modulosDia)
            {
                $this->datos = $datos;
                $this->moduloInicio = $moduloInicio;
                $this->moduloFin = $moduloFin;
                $this->modulosDia = $modulosDia;
            }

            public function array(): array
            {
                return $this->datos;
            }

            public function headings(): array
            {
                $headers = ['Espacio', 'Tipo', 'Piso', 'Facultad'];

                for ($i = $this->moduloInicio; $i <= $this->moduloFin; $i++) {
                    $headers[] = 'Módulo ' . ($i + 1) . ' (' . $this->modulosDia[$i] . ')';
                }

                return $headers;
            }

            public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet)
            {
                return [
                    1 => ['font' => ['bold' => true]],
                ];
            }
        }, $filename);
    }

    private function exportarHorariosPDF($datos, $fecha, $moduloInicio, $moduloFin, $modulosDia)
    {
        $data = [
            'datos' => $datos,
            'fecha' => Carbon::parse($fecha)->format('d/m/Y'),
            'moduloInicio' => $moduloInicio + 1,
            'moduloFin' => $moduloFin + 1,
            'modulosDia' => $modulosDia,
            'fecha_generacion' => Carbon::now()->format('d/m/Y H:i:s'),
            'total_registros' => count($datos)
        ];

        $filename = 'ocupacion_horarios_' . $fecha . '_modulos_' . ($moduloInicio + 1) . '_' . ($moduloFin + 1) . '.pdf';
        $pdf = Pdf::loadView('reportes.pdf.horarios', $data);
        return $pdf->download($filename);
    }

    private function exportarResumenExcel($datos)
    {
        $filename = 'analisis_espacios_' . date('Y-m-d_H-i-s') . '.xlsx';

        return Excel::download(new class($datos) implements \Maatwebsite\Excel\Concerns\FromArray, \Maatwebsite\Excel\Concerns\WithHeadings, \Maatwebsite\Excel\Concerns\WithStyles {
            private $datos;

            public function __construct($datos)
            {
                $this->datos = $datos;
            }

            public function array(): array
            {
                return $this->datos;
            }

            public function headings(): array
            {
                return [
                    'ID Espacio',
                    'Nombre',
                    'Tipo de Espacio',
                    'Piso',
                    'Facultad',
                    'Estado',
                    'Puestos Disponibles',
                    'Total Reservas',
                    'Horas Utilizadas',
                    'Promedio Utilización',
                    'Estado Utilización'
                ];
            }

            public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet)
            {
                return [
                    1 => ['font' => ['bold' => true]],
                ];
            }
        }, $filename);
    }

    private function exportarResumenPDF($datos, $tipoEspacioFiltro = '', $pisoFiltro = '', $estadoFiltro = '', $busqueda = '')
    {
        $data = [
            'datos' => $datos,
            'fecha_generacion' => Carbon::now()->format('d/m/Y H:i:s'),
            'periodo' => Carbon::now()->format('m/Y'),
            'total_registros' => count($datos),
            'filtros_aplicados' => [
                'tipo_espacio' => $tipoEspacioFiltro,
                'piso' => $pisoFiltro,
                'estado' => $estadoFiltro,
                'busqueda' => $busqueda
            ]
        ];

        $filename = 'analisis_espacios_' . date('Y-m-d_H-i-s') . '.pdf';
        $pdf = Pdf::loadView('reportes.pdf.espacios', $data);
        return $pdf->download($filename);
    }

    /**
     * Obtiene el histórico de reservas por tipo de espacio
     */
    public function getHistoricoTipoEspacio(Request $request)
    {
        try {
            $request->validate([
                'fecha_inicio' => 'required|date',
                'fecha_fin' => 'required|date|after_or_equal:fecha_inicio',
                'tipo_espacio' => 'nullable|string',
                'page' => 'nullable|integer|min:1'
            ]);

            $query = Reserva::with(['espacio.piso.facultad', 'solicitante', 'profesor'])
                ->whereBetween('fecha_reserva', [
                    $request->fecha_inicio,
                    $request->fecha_fin
                ]);

            // Filtrar por tipo de espacio si se especifica
            if ($request->filled('tipo_espacio')) {
                $query->whereHas('espacio', function ($q) use ($request) {
                    $q->where('tipo_espacio', $request->tipo_espacio);
                });
            }

            // Obtener datos paginados
            $reservas = $query
                ->orderBy('fecha_reserva', 'desc')
                ->orderBy('hora', 'asc')
                ->paginate(15);

            // Calcular KPIs con estados correctos
            $total = $query->count();
            $finalizadas = $query->where('estado', 'finalizada')->count();
            $activas = $query->where('estado', 'activa')->count();

            // Formatear datos para la respuesta
            $data = $reservas->getCollection()->map(function ($reserva) {
                // Determinar si es profesor o solicitante
                $usuario = 'N/A';
                $tipoUsuario = 'N/A';
                $run = 'N/A';
                $email = 'N/A';

                if ($reserva->profesor) {
                    $usuario = $reserva->profesor->name ?? 'Profesor no encontrado';
                    $tipoUsuario = 'Profesor';
                    $run = $reserva->profesor->run_profesor ?? 'N/A';
                    $email = $reserva->profesor->email ?? 'N/A';
                } elseif ($reserva->solicitante) {
                    $usuario = $reserva->solicitante->nombre ?? 'Solicitante no encontrado';
                    $tipoUsuario = ucfirst($reserva->solicitante->tipo_solicitante ?? 'Solicitante');
                    $run = $reserva->solicitante->run_solicitante ?? 'N/A';
                    $email = $reserva->solicitante->correo ?? 'N/A';
                }

                // Calcular duración
                $duracion = 'N/A';
                if ($reserva->hora && $reserva->hora_salida) {
                    $inicio = Carbon::parse($reserva->hora);
                    $fin = Carbon::parse($reserva->hora_salida);
                    $diff = $inicio->diffInMinutes($fin);

                    if ($diff >= 60) {
                        $horas = floor($diff / 60);
                        $minutos = $diff % 60;
                        $duracion = $minutos > 0 ? "{$horas}h {$minutos}min" : "{$horas}h";
                    } else {
                        $duracion = "{$diff} min";
                    }
                } elseif ($reserva->hora && $reserva->estado === 'activa') {
                    $duracion = 'En curso';
                }

                // Formatear hora de salida
                $horaSalida = 'N/A';
                if ($reserva->hora_salida) {
                    $horaSalida = Carbon::parse($reserva->hora_salida)->format('H:i:s');
                } elseif ($reserva->estado === 'activa') {
                    $horaSalida = 'En curso';
                }

                return [
                    'profesor_solicitante' => $usuario,
                    'run' => $run,
                    'email' => $email,
                    'espacio' => ($reserva->espacio->nombre_espacio ?? 'N/A') . ' (' . ($reserva->espacio->id_espacio ?? 'N/A') . ', Piso ' . ($reserva->espacio->piso->numero_piso ?? 'N/A') . ')',
                    'facultad' => $reserva->espacio->piso->facultad->nombre_facultad ?? 'N/A',
                    'fecha' => Carbon::parse($reserva->fecha_reserva)->format('d/m/Y'),
                    'hora_inicio' => $reserva->hora ? Carbon::parse($reserva->hora)->format('H:i:s') : 'N/A',
                    'hora_termino' => $horaSalida,
                    'duracion' => $duracion,
                    'tipo_usuario' => $tipoUsuario,
                    'estado' => $reserva->estado
                ];
            });

            return response()->json([
                'data' => $data,
                'current_page' => $reservas->currentPage(),
                'last_page' => $reservas->lastPage(),
                'per_page' => $reservas->perPage(),
                'total' => $total,
                'finalizadas' => $finalizadas,
                'activas' => $activas
            ]);
        } catch (\Exception $e) {
            \Log::error('Error en getHistoricoTipoEspacio: ' . $e->getMessage());
            return response()->json([
                'error' => 'Error interno del servidor',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Exportar datos del histórico por tipo de espacio
     */
    public function exportTipoEspacio(Request $request, $format)
    {
        try {
            // Obtener parámetros de filtro
            $fechaInicio = $request->get('fecha_inicio', now()->startOfMonth()->format('Y-m-d'));
            $fechaFin = $request->get('fecha_fin', now()->endOfMonth()->format('Y-m-d'));
            $tipoEspacio = $request->get('tipo_espacio', '');

            // Obtener datos del histórico
            $query = Reserva::with(['espacio.piso.facultad', 'solicitante', 'profesor'])
                ->whereBetween('fecha_reserva', [$fechaInicio, $fechaFin]);

            // Filtrar por tipo de espacio si se especifica
            if (!empty($tipoEspacio)) {
                $query->whereHas('espacio', function ($q) use ($tipoEspacio) {
                    $q->where('tipo_espacio', $tipoEspacio);
                });
            }

            $reservas = $query
                ->orderBy('fecha_reserva', 'desc')
                ->orderBy('hora', 'asc')
                ->get();

            // Formatear datos para exportación
            $datos = $reservas->map(function ($reserva) {
                // Determinar si es profesor o solicitante
                $usuario = 'N/A';
                $tipoUsuario = 'N/A';
                $run = 'N/A';
                $email = 'N/A';

                if ($reserva->profesor) {
                    $usuario = $reserva->profesor->name ?? 'Profesor no encontrado';
                    $tipoUsuario = 'Profesor';
                    $run = $reserva->profesor->run_profesor ?? 'N/A';
                    $email = $reserva->profesor->email ?? 'N/A';
                } elseif ($reserva->solicitante) {
                    $usuario = $reserva->solicitante->nombre ?? 'Solicitante no encontrado';
                    $tipoUsuario = ucfirst($reserva->solicitante->tipo_solicitante ?? 'Solicitante');
                    $run = $reserva->solicitante->run_solicitante ?? 'N/A';
                    $email = $reserva->solicitante->correo ?? 'N/A';
                }

                // Calcular duración
                $duracion = 'N/A';
                if ($reserva->hora && $reserva->hora_salida) {
                    $inicio = Carbon::parse($reserva->hora);
                    $fin = Carbon::parse($reserva->hora_salida);
                    $diff = $inicio->diffInMinutes($fin);

                    if ($diff >= 60) {
                        $horas = floor($diff / 60);
                        $minutos = $diff % 60;
                        $duracion = $minutos > 0 ? "{$horas}h {$minutos}min" : "{$horas}h";
                    } else {
                        $duracion = "{$diff} min";
                    }
                } elseif ($reserva->hora && $reserva->estado === 'activa') {
                    $duracion = 'En curso';
                }

                // Formatear hora de salida
                $horaSalida = 'N/A';
                if ($reserva->hora_salida) {
                    $horaSalida = Carbon::parse($reserva->hora_salida)->format('H:i:s');
                } elseif ($reserva->estado === 'activa') {
                    $horaSalida = 'En curso';
                }

                return [
                    'profesor_solicitante' => $usuario,
                    'run' => $run,
                    'email' => $email,
                    'espacio' => ($reserva->espacio->nombre_espacio ?? 'N/A') . ' (' . ($reserva->espacio->id_espacio ?? 'N/A') . ', Piso ' . ($reserva->espacio->piso->numero_piso ?? 'N/A') . ')',
                    'facultad' => $reserva->espacio->piso->facultad->nombre_facultad ?? 'N/A',
                    'fecha' => Carbon::parse($reserva->fecha_reserva)->format('d/m/Y'),
                    'hora_inicio' => $reserva->hora ? Carbon::parse($reserva->hora)->format('H:i:s') : 'N/A',
                    'hora_termino' => $horaSalida,
                    'duracion' => $duracion,
                    'tipo_usuario' => $tipoUsuario,
                    'estado' => $reserva->estado
                ];
            });

            $total_reservas = $reservas->count();
            $completadas = $reservas->where('estado', 'finalizada')->count();
            $canceladas = $reservas->where('estado', 'cancelada')->count();
            $en_progreso = $reservas->where('estado', 'activa')->count();

            if ($format === 'excel') {
                return $this->exportarHistoricoTipoEspacioExcel($datos, $fechaInicio, $fechaFin, $tipoEspacio);
            } elseif ($format === 'pdf') {
                return $this->exportarHistoricoTipoEspacioPDF($datos, $fechaInicio, $fechaFin, $tipoEspacio, $total_reservas, $completadas, $canceladas, $en_progreso);
            }

            return redirect()->back()->with('error', 'Formato de exportación no válido');
        } catch (\Exception $e) {
            \Log::error('Error en exportTipoEspacio: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Error al exportar: ' . $e->getMessage());
        }
    }

    /**
     * Exportar histórico a Excel
     */
    private function exportarHistoricoTipoEspacioExcel($datos, $fechaInicio, $fechaFin, $tipoEspacio)
    {
        try {
            $filename = 'historico_tipo_espacio_' . date('Y-m-d_H-i-s') . '.xlsx';

            return Excel::download(new class($datos, $fechaInicio, $fechaFin, $tipoEspacio) implements \Maatwebsite\Excel\Concerns\FromArray, \Maatwebsite\Excel\Concerns\WithHeadings, \Maatwebsite\Excel\Concerns\WithStyles {
                private $datos;
                private $fechaInicio;
                private $fechaFin;
                private $tipoEspacio;

                public function __construct($datos, $fechaInicio, $fechaFin, $tipoEspacio)
                {
                    $this->datos = $datos;
                    $this->fechaInicio = $fechaInicio;
                    $this->fechaFin = $fechaFin;
                    $this->tipoEspacio = $tipoEspacio;
                }

                public function array(): array
                {
                    return $this->datos->toArray();
                }

                public function headings(): array
                {
                    return [
                        'Profesor/Solicitante',
                        'RUN',
                        'Email',
                        'Espacio',
                        'Facultad',
                        'Fecha',
                        'Hora Entrada',
                        'Hora Salida',
                        'Duración',
                        'Tipo Usuario',
                        'Estado'
                    ];
                }

                public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet)
                {
                    $sheet->getStyle('A1:K1')->getFont()->setBold(true);
                    $sheet->getStyle('A1:K1')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('E2E8F0');

                    foreach (range('A', 'K') as $col) {
                        $sheet->getColumnDimension($col)->setAutoSize(true);
                    }

                    return $sheet;
                }
            }, $filename);
        } catch (\Exception $e) {
            \Log::error('Error al exportar a Excel: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Exportar histórico a PDF
     */
    private function exportarHistoricoTipoEspacioPDF($datos, $fechaInicio, $fechaFin, $tipoEspacio, $total_reservas, $completadas, $canceladas, $en_progreso)
    {
        try {
            $datosPDF = $datos->map(function ($registro) {
                return [
                    'fecha' => $registro['fecha'],
                    'hora_inicio' => $registro['hora_inicio'],
                    'hora_fin' => $registro['hora_termino'],
                    'espacio' => $registro['espacio'],
                    'tipo_espacio' => 'N/A',
                    'piso' => 'N/A',
                    'facultad' => $registro['facultad'],
                    'usuario' => $registro['profesor_solicitante'],
                    'tipo_usuario' => $registro['tipo_usuario'],
                    'horas_utilizadas' => 0,
                    'duracion' => $registro['duracion'],
                    'estado' => $registro['estado']
                ];
            });

            $data = [
                'titulo' => 'Histórico por Tipo de Espacio',
                'datos' => $datosPDF,
                'fecha_generacion' => Carbon::now()->format('d/m/Y H:i:s'),
                'fecha_inicio' => Carbon::parse($fechaInicio)->format('d/m/Y'),
                'fecha_fin' => Carbon::parse($fechaFin)->format('d/m/Y'),
                'filtros_aplicados' => [
                    'tipo_espacio' => $tipoEspacio ?: 'Todos',
                    'piso' => '',
                    'estado' => '',
                    'busqueda' => ''
                ],
                'resumen' => [
                    'Total Reservas' => $total_reservas,
                    'Completadas' => $completadas,
                    'Canceladas' => $canceladas,
                    'En Progreso' => $en_progreso
                ]
            ];

            $filename = 'historico_tipo_espacio_' . date('Y-m-d_H-i-s') . '.pdf';
            $pdf = Pdf::loadView('reportes.pdf.historico-espacios', $data);
            return $pdf->download($filename);
        } catch (\Exception $e) {
            \Log::error('Error al exportar a PDF: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Obtener el nombre del usuario (profesor o solicitante) de una reserva
     */
    private function obtenerNombreUsuario($reserva)
    {
        if ($reserva->profesor) {
            return $reserva->profesor->name ?? 'Profesor no encontrado';
        } elseif ($reserva->solicitante) {
            return $reserva->solicitante->nombre ?? 'Solicitante no encontrado';
        }
        return 'Usuario no encontrado';
    }

    /**
     * Obtener el tipo de usuario (profesor o solicitante) de una reserva
     */
    private function obtenerTipoUsuario($reserva)
    {
        if ($reserva->profesor) {
            return 'Profesor';
        } elseif ($reserva->solicitante) {
            return ucfirst($reserva->solicitante->tipo_solicitante ?? 'Solicitante');
        }
        return 'N/A';
    }

    /**
     * Reporte de Salas de Estudio
     */
    public function salasEstudio(Request $request)
    {
        $fechaInicio = $request->input('fecha_inicio', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $fechaFin = $request->input('fecha_fin', Carbon::now()->endOfMonth()->format('Y-m-d'));
        $salaId = $request->input('sala_id');

        // Obtener todas las salas de estudio (flexible por tipo o nombre)
        $salasEstudio = Espacio::where(function ($q) {
            $q->where('tipo_espacio', 'Sala de Estudio')
              ->orWhere('tipo_espacio', 'like', '%estudio%')
              ->orWhere('nombre_espacio', 'like', '%estudio%');
        })->get();

        $espaciosIds = $salasEstudio->pluck('id_espacio')->filter()->toArray();

        // Construir query base: restringir estrictamente a salas de estudio
        $query = Reserva::with(['solicitante', 'profesor', 'espacio'])
            ->where(function ($q) use ($espaciosIds) {
                if (!empty($espaciosIds)) {
                    $q->whereIn('id_espacio', $espaciosIds);
                } else {
                    $q->whereHas('espacio', function ($qe) {
                        $qe->where('tipo_espacio', 'Sala de Estudio')
                           ->orWhere('tipo_espacio', 'like', '%estudio%')
                           ->orWhere('nombre_espacio', 'like', '%estudio%');
                    });
                }
            })
            ->whereBetween('fecha_reserva', [$fechaInicio, $fechaFin])
            ->orderBy('fecha_reserva', 'desc')
            ->orderBy('hora', 'desc');

        if ($salaId) {
            $query->where('id_espacio', $salaId);
        }

        $reservas = $query->get();

        // Agrupar reservas por sesiones y por espacio
        $gruposPorSala = [];
        $reservasPorEspacio = $reservas->groupBy('id_espacio');

        foreach ($reservasPorEspacio as $espacioId => $reservasSala) {
            $sala = $salasEstudio->firstWhere('id_espacio', $espacioId)
                 ?? $reservasSala->first()?->espacio
                 ?? (object)[
                     'id_espacio' => $espacioId,
                     'nombre_espacio' => 'Sala ' . $espacioId,
                     'capacidad_maxima' => 6
                 ];

            $grupos = $this->agruparReservasPorSesion($reservasSala->sortBy('hora'));

            if (count($grupos) > 0) {
                $gruposPorSala[$espacioId] = [
                    'sala' => $sala,
                    'grupos' => $grupos
                ];
            }
        }

        // KPIs
        $totalAccesos = $reservas->count();
        $totalGrupos = collect($gruposPorSala)->sum(function ($item) {
            return count($item['grupos']);
        });
        $salasUsadas = $reservas->pluck('id_espacio')->unique()->count();
        $promedioPersonasPorGrupo = $totalGrupos > 0 ? round($totalAccesos / $totalGrupos, 1) : 0;

        return view('reportes.salas-estudio', compact(
            'reservas',
            'gruposPorSala',
            'salasEstudio',
            'fechaInicio',
            'fechaFin',
            'salaId',
            'totalAccesos',
            'totalGrupos',
            'salasUsadas',
            'promedioPersonasPorGrupo'
        ));
    }

    /**
     * Agrupar reservas por sesión
     * Un grupo se forma cuando hay solapamiento de tiempo entre reservas
     */
    private function agruparReservasPorSesion($reservas)
    {
        $grupos = [];
        $grupoActual = [];
        $horaFinGrupo = null;

        foreach ($reservas as $reserva) {
            // Asegurar que fecha_reserva es un objeto Carbon
            $fechaReserva = $reserva->fecha_reserva instanceof Carbon
                ? $reserva->fecha_reserva
                : Carbon::parse($reserva->fecha_reserva);

            $horaEntrada = Carbon::parse($fechaReserva->format('Y-m-d') . ' ' . $reserva->hora);
            $horaSalida = $reserva->hora_salida
                ? Carbon::parse($fechaReserva->format('Y-m-d') . ' ' . $reserva->hora_salida)
                : $horaEntrada->copy()->addHours(2);

            // Si el grupo está vacío o hay solapamiento, agregar al grupo actual
            if (empty($grupoActual) || ($horaFinGrupo && $horaEntrada->lte($horaFinGrupo))) {
                $grupoActual[] = $reserva;

                // Actualizar hora fin del grupo (la más tardía)
                if (!$horaFinGrupo || $horaSalida->gt($horaFinGrupo)) {
                    $horaFinGrupo = $horaSalida;
                }
            } else {
                // No hay solapamiento, guardar grupo anterior y crear uno nuevo
                if (count($grupoActual) > 0) {
                    $primeraReserva = $grupoActual[0];
                    $primeraFecha = $primeraReserva->fecha_reserva instanceof Carbon
                        ? $primeraReserva->fecha_reserva
                        : Carbon::parse($primeraReserva->fecha_reserva);

                    $grupos[] = [
                        'reservas' => $grupoActual,
                        'hora_inicio' => Carbon::parse($primeraFecha->format('Y-m-d') . ' ' . $primeraReserva->hora),
                        'hora_fin' => $horaFinGrupo,
                        'fecha' => $primeraFecha
                    ];
                }

                $grupoActual = [$reserva];
                $horaFinGrupo = $horaSalida;
            }
        }

        // Agregar el último grupo
        if (count($grupoActual) > 0) {
            $primeraReserva = $grupoActual[0];
            $primeraFecha = $primeraReserva->fecha_reserva instanceof Carbon
                ? $primeraReserva->fecha_reserva
                : Carbon::parse($primeraReserva->fecha_reserva);

            $grupos[] = [
                'reservas' => $grupoActual,
                'hora_inicio' => Carbon::parse($primeraFecha->format('Y-m-d') . ' ' . $primeraReserva->hora),
                'hora_fin' => $horaFinGrupo,
                'fecha' => $primeraFecha
            ];
        }

        return $grupos;
    }

    /**
     * Exportar reporte de salas de estudio
     */
    public function exportSalasEstudio(Request $request, $format)
    {
        $fechaInicio = $request->input('fecha_inicio', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $fechaFin = $request->input('fecha_fin', Carbon::now()->endOfMonth()->format('Y-m-d'));
        $salaId = $request->input('sala_id');

        // Obtener datos (mismo código que en salasEstudio)
        $salasEstudio = Espacio::where(function ($q) {
            $q->where('tipo_espacio', 'Sala de Estudio')
              ->orWhere('tipo_espacio', 'like', '%estudio%')
              ->orWhere('nombre_espacio', 'like', '%estudio%');
        })->get();

        $espaciosIds = $salasEstudio->pluck('id_espacio')->filter()->toArray();

        $query = Reserva::with(['solicitante', 'profesor', 'espacio'])
            ->where(function ($q) use ($espaciosIds) {
                if (!empty($espaciosIds)) {
                    $q->whereIn('id_espacio', $espaciosIds);
                } else {
                    $q->whereHas('espacio', function ($qe) {
                        $qe->where('tipo_espacio', 'Sala de Estudio')
                           ->orWhere('tipo_espacio', 'like', '%estudio%')
                           ->orWhere('nombre_espacio', 'like', '%estudio%');
                    });
                }
            })
            ->whereBetween('fecha_reserva', [$fechaInicio, $fechaFin])
            ->orderBy('fecha_reserva', 'desc')
            ->orderBy('hora', 'desc');

        if ($salaId) {
            $query->where('id_espacio', $salaId);
        }

        $reservas = $query->get();

        $gruposPorSala = [];
        $reservasPorEspacio = $reservas->groupBy('id_espacio');

        foreach ($reservasPorEspacio as $espacioId => $reservasSala) {
            $sala = $salasEstudio->firstWhere('id_espacio', $espacioId)
                 ?? $reservasSala->first()?->espacio
                 ?? (object)[
                     'id_espacio' => $espacioId,
                     'nombre_espacio' => 'Sala ' . $espacioId,
                     'capacidad_maxima' => 6
                 ];

            $grupos = $this->agruparReservasPorSesion($reservasSala);

            if (count($grupos) > 0) {
                $gruposPorSala[$espacioId] = [
                    'sala' => $sala,
                    'grupos' => $grupos
                ];
            }
        }

        // Obtener vetos activos
        $vetosActivos = \App\Models\VetoSalaEstudio::with(['solicitante'])
            ->where('estado', 'activo')
            ->orderBy('fecha_veto', 'desc')
            ->get();

        if ($format === 'pdf') {
            $pdf = PDF::loadView('reportes.pdf.salas-estudio', compact('gruposPorSala', 'fechaInicio', 'fechaFin', 'vetosActivos'));
            return $pdf->download('reporte-salas-estudio-' . now()->format('Y-m-d') . '.pdf');
        }

        // Para Excel, crear Export class más tarde
        return back()->with('error', 'Formato no soportado aún');
    }

    public function usoAuditorio(Request $request)
    {
        $fechaInicio = $request->get('fecha_inicio', now()->startOfMonth()->format('Y-m-d'));
        $fechaFin = $request->get('fecha_fin', now()->endOfMonth()->format('Y-m-d'));

        $data = $this->prepareAuditorioReportData($fechaInicio, $fechaFin);

        return view('reportes.uso-auditorio', array_merge($data, [
            'fechaInicio' => $fechaInicio,
            'fechaFin' => $fechaFin,
        ]));
    }

    public function exportUsoAuditorio(Request $request, $format)
    {
        try {
            $fechaInicio = $request->get('fecha_inicio', now()->startOfMonth()->format('Y-m-d'));
            $fechaFin = $request->get('fecha_fin', now()->endOfMonth()->format('Y-m-d'));

            $dataReporte = $this->prepareAuditorioReportData($fechaInicio, $fechaFin);
            $reservas = $dataReporte['reservasRaw'];
            $historico = $dataReporte['historico'];

            if ($format === 'excel') {
                $filename = 'uso_auditorio_' . date('Y-m-d_H-i-s') . '.xlsx';

                // Formatear datos para Excel (usar estructura similar a la tabla pero con más info si se desea)
                $excelData = $historico->map(function ($h) {
                    return [
                        'Usuario' => $h['usuario'],
                        'Auditorio' => $h['espacio'],
                        'Fecha' => $h['fecha'],
                        'Hora Entrada' => $h['hora_inicio'],
                        'Hora Salida' => $h['hora_fin'],
                        'Duración' => $h['duracion'],
                        'Motivo/Asig' => $h['asignatura'],
                        'Estado' => $h['estado'],
                    ];
                });

                return Excel::download(new class($excelData) implements \Maatwebsite\Excel\Concerns\FromArray, \Maatwebsite\Excel\Concerns\WithHeadings, \Maatwebsite\Excel\Concerns\WithStyles {
                    private $datos;

                    public function __construct($datos)
                    {
                        $this->datos = $datos;
                    }

                    public function array(): array
                    {
                        return $this->datos->toArray();
                    }

                    public function headings(): array
                    {
                        return ['Usuario', 'Auditorio', 'Fecha', 'Hora Entrada', 'Hora Salida', 'Duración', 'Motivo/Asignatura', 'Estado'];
                    }

                    public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet)
                    {
                        $sheet->getStyle('A1:H1')->getFont()->setBold(true);
                        $sheet->getStyle('A1:H1')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('E2E8F0');
                        foreach (range('A', 'H') as $col) {
                            $sheet->getColumnDimension($col)->setAutoSize(true);
                        }
                        return $sheet;
                    }
                }, $filename);
            } elseif ($format === 'pdf') {
                $datosPDF = $reservas->map(function ($reserva) {
                    $usuario = $reserva->profesor->name ?? $reserva->solicitante->nombre ?? 'N/A';
                    $tipoUsuario = 'N/A';
                    if ($reserva->profesor) {
                        $tipoUsuario = 'Profesor';
                    } elseif ($reserva->solicitante) {
                        $tipoUsuario = ucfirst($reserva->solicitante->tipo_solicitante ?? 'Solicitante');
                    }

                    $duracion = 'N/A';
                    $horasUtilizadas = 0;
                    if ($reserva->hora && $reserva->hora_salida) {
                        $inicio = Carbon::parse($reserva->hora);
                        $fin = Carbon::parse($reserva->hora_salida);
                        $diff = $inicio->diffInMinutes($fin);
                        $horasUtilizadas = $diff / 60;
                        $duracion = $diff >= 60
                            ? floor($diff / 60) . 'h ' . ($diff % 60 > 0 ? ($diff % 60) . 'min' : '')
                            : $diff . ' min';
                    } elseif ($reserva->estado === 'activa') {
                        $duracion = 'En curso';
                    }

                    return [
                        'fecha' => Carbon::parse($reserva->fecha_reserva)->format('d/m/Y'),
                        'hora_inicio' => $reserva->hora ? Carbon::parse($reserva->hora)->format('H:i') : 'N/A',
                        'hora_fin' => $reserva->hora_salida ? Carbon::parse($reserva->hora_salida)->format('H:i') : ($reserva->estado === 'activa' ? 'En curso' : 'N/A'),
                        'espacio' => $reserva->espacio->nombre_espacio ?? 'N/A',
                        'tipo_espacio' => $reserva->espacio->tipo_espacio ?? 'Auditorio',
                        'piso' => $reserva->espacio->piso->numero_piso ?? 'N/A',
                        'facultad' => $reserva->espacio->piso->facultad->nombre_facultad ?? 'N/A',
                        'usuario' => $usuario,
                        'tipo_usuario' => $tipoUsuario,
                        'horas_utilizadas' => round($horasUtilizadas, 1),
                        'duracion' => $duracion,
                        'estado' => ucfirst($reserva->estado)
                    ];
                });

                $pdfData = [
                    'titulo' => 'Reporte de Uso del Auditorio',
                    'datos' => $datosPDF,
                    'fecha_inicio' => Carbon::parse($fechaInicio)->format('d/m/Y'),
                    'fecha_fin' => Carbon::parse($fechaFin)->format('d/m/Y'),
                    'fecha_generacion' => now()->format('d/m/Y H:i:s'),
                    'filtros_aplicados' => [
                        'tipo_espacio' => 'Auditorio',
                        'piso' => '',
                        'estado' => '',
                        'busqueda' => ''
                    ],
                    'resumen' => [
                        'Total Eventos' => $dataReporte['totalReservas'],
                        'Finalizadas' => $reservas->where('estado', 'finalizada')->count(),
                        'En Curso' => $reservas->where('estado', 'activa')->count(),
                        'Horas Utilizadas' => $dataReporte['horasUtilizadas'] . 'h',
                    ],
                ];

                $filename = 'uso_auditorio_' . date('Y-m-d_H-i-s') . '.pdf';
                return Pdf::loadView('reportes.pdf.historico-espacios', $pdfData)->download($filename);
            }

            return redirect()->back()->with('error', 'Formato de exportación no válido');
        } catch (\Exception $e) {
            \Log::error('Error en exportUsoAuditorio: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Error al exportar: ' . $e->getMessage());
        }
    }

    /**
     * Prepara los datos para el reporte de uso de auditorio (Web y Exportación)
     */
    private function prepareAuditorioReportData($fechaInicio, $fechaFin)
    {
        $inicio = Carbon::parse($fechaInicio)->startOfDay();
        $fin = Carbon::parse($fechaFin)->endOfDay();

        $auditorios = Espacio::where('tipo_espacio', 'Auditorio')->get();
        $idsAuditorios = $auditorios->pluck('id_espacio');
        $totalAuditorios = $auditorios->count();

        $totalOcupados = Espacio::where('tipo_espacio', 'Auditorio')->where('estado', 'Ocupado')->count();

        $reservasRaw = Reserva::whereIn('id_espacio', $idsAuditorios)
            ->whereBetween('fecha_reserva', [$fechaInicio, $fechaFin])
            ->with(['espacio', 'profesor', 'solicitante', 'asignatura'])
            ->orderBy('fecha_reserva', 'desc')
            ->orderBy('hora', 'asc')
            ->get();

        // Cálculo de horas
        $horasUtilizadas = $reservasRaw->sum(function ($r) {
            if ($r->hora && $r->hora_salida) {
                return Carbon::parse($r->hora)->diffInHours(Carbon::parse($r->hora_salida), true);
            }
            return 0;
        });

        $horasDisponibles = 0;
        for ($fecha = $inicio->copy(); $fecha->lte($fin); $fecha->addDay()) {
            if ($fecha->isWeekday() || $fecha->isSaturday()) {
                $horasDisponibles += $totalAuditorios * $this->occupancyService->horasPorTurno(null, $fecha);
            }
        }

        $promedioUtilizacion = $horasDisponibles > 0 ? round(($horasUtilizadas / $horasDisponibles) * 100) : 0;

        $historico = $reservasRaw->map(function ($reserva) {
            $usuario = $reserva->profesor->name ?? $reserva->solicitante->nombre ?? 'N/A';
            $run = $reserva->profesor->run_profesor ?? $reserva->solicitante->run_solicitante ?? 'N/A';

            $duracion = 'N/A';
            if ($reserva->hora && $reserva->hora_salida) {
                $diff = Carbon::parse($reserva->hora)->diffInMinutes(Carbon::parse($reserva->hora_salida));
                $duracion = $diff >= 60
                    ? floor($diff / 60) . 'h ' . ($diff % 60 > 0 ? ($diff % 60) . 'min' : '')
                    : $diff . ' min';
            } elseif ($reserva->estado === 'activa') {
                $duracion = 'En curso';
            }

            return [
                'fecha' => Carbon::parse($reserva->fecha_reserva)->format('d/m/Y'),
                'espacio' => $reserva->espacio->nombre_espacio ?? 'N/A',
                'usuario' => $usuario,
                'run' => $run,
                'asignatura' => $reserva->asignatura->nombre_asignatura ?? $reserva->motivo ?? '',
                'hora_inicio' => $reserva->hora ? Carbon::parse($reserva->hora)->format('H:i') : 'N/A',
                'hora_fin' => $reserva->hora_salida ? Carbon::parse($reserva->hora_salida)->format('H:i') : ($reserva->estado === 'activa' ? 'En curso' : 'N/A'),
                'duracion' => $duracion,
                'estado' => ucfirst($reserva->estado)
            ];
        });

        return [
            'totalAuditorios' => $totalAuditorios,
            'totalOcupados' => $totalOcupados,
            'totalReservas' => $reservasRaw->count(),
            'promedioUtilizacion' => $promedioUtilizacion,
            'horasUtilizadas' => round($horasUtilizadas, 1),
            'historico' => $historico,
            'reservasRaw' => $reservasRaw
        ];
    }

    /**
     * Reporte de Cumplimiento de Clases Impartidas vs No Registradas por Escuela
     */
    public function cumplimientoEscuelas(Request $request)
    {
        $periodo = $request->get('periodo', SemesterHelper::getCurrentPeriod());
        $limites = SemesterHelper::getLimitesPeriodo($periodo);

        $defaultInicio = $limites['inicio']->format('Y-m-d');
        $defaultFin = $limites['fin']->gt(Carbon::today())
            ? Carbon::today()->format('Y-m-d')
            : $limites['fin']->format('Y-m-d');

        $fechaInicio = $request->get('fecha_inicio', $defaultInicio);
        $fechaFin = $request->get('fecha_fin', $defaultFin);
        $escuelaFiltro = $request->get('escuela', '');

        $tenantId = \App\Models\Tenant::current()?->id ?? 'default';
        $versionStamp = TodasClasesService::getCacheVersionStamp($fechaInicio, $fechaFin);
        $cacheKey = "cumplimiento_escuelas_{$tenantId}_{$periodo}_{$fechaInicio}_{$fechaFin}_{$versionStamp}";

        $computeBaseData = function () use ($fechaInicio, $fechaFin, $periodo) {
            $servicio = new TodasClasesService();
            $todasLasClases = $servicio->obtenerTodasLasClases(
                $fechaInicio,
                $fechaFin,
                $periodo
            );

            $clasesAgrupadas = collect($todasLasClases)->groupBy(function ($item) {
                $fecha = ($item['fecha'] instanceof Carbon)
                    ? $item['fecha']->format('Y-m-d')
                    : Carbon::parse($item['fecha'])->format('Y-m-d');
                return $fecha . '_' . ($item['espacio'] ?? '') . '_' . ($item['run_profesor'] ?? '') . '_' . ($item['id_asignatura'] ?? '');
            });

            $escuelasData = [];
            $totalGeneral = 0;
            $impartidasGeneral = 0;
            $noRegistradasGeneral = 0;
            $realizadasGeneral = 0;
            $recuperadasGeneral = 0;
            $justificadasGeneral = 0;

            $clasesDetalleBase = collect();

            foreach ($clasesAgrupadas as $bloqueItems) {
                $estados = $bloqueItems->pluck('estado')->unique()->values()->toArray();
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

                if (in_array('No Registrada', $estados, true) || in_array('Pendiente de Recuperación', $estados, true)) {
                    $estadoBloque = in_array('Pendiente de Recuperación', $estados, true) ? 'Pendiente de Recuperación' : 'No Registrada';
                    $noRegistradasGeneral++;
                    $escuelasData[$escuelaNombre]['no_registradas']++;
                    $escuelasData[$escuelaNombre]['total']++;
                } elseif (in_array('Recuperada', $estados, true)) {
                    $estadoBloque = 'Recuperada';
                    $recuperadasGeneral++;
                    $impartidasGeneral++;
                    $escuelasData[$escuelaNombre]['recuperadas']++;
                    $escuelasData[$escuelaNombre]['impartidas']++;
                    $escuelasData[$escuelaNombre]['total']++;
                } elseif (in_array('Justificada', $estados, true) || in_array('Feriado/Justificado', $estados, true)) {
                    $estadoBloque = 'Justificada';
                    $justificadasGeneral++;
                    $impartidasGeneral++;
                    $escuelasData[$escuelaNombre]['justificadas']++;
                    $escuelasData[$escuelaNombre]['impartidas']++;
                    $escuelasData[$escuelaNombre]['total']++;
                } elseif (in_array('Planificada', $estados, true)) {
                    continue;
                } else {
                    $estadoBloque = 'Realizada';
                    $realizadasGeneral++;
                    $impartidasGeneral++;
                    $escuelasData[$escuelaNombre]['realizadas']++;
                    $escuelasData[$escuelaNombre]['impartidas']++;
                    $escuelasData[$escuelaNombre]['total']++;
                }

                $totalGeneral++;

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

            foreach ($escuelasData as &$esc) {
                $pct = $esc['total'] > 0 ? round(($esc['impartidas'] / $esc['total']) * 100, 1) : 0;
                $esc['pct'] = $pct;
                $esc['badge_color'] = $pct >= 90
                    ? 'bg-emerald-100 text-emerald-800 border-emerald-300'
                    : ($pct >= 75 ? 'bg-amber-100 text-amber-800 border-amber-300' : 'bg-rose-100 text-rose-800 border-rose-300');
                $esc['bar_color'] = $pct >= 90
                    ? 'bg-emerald-500'
                    : ($pct >= 75 ? 'bg-amber-500' : 'bg-rose-500');
            }
            unset($esc);

            uasort($escuelasData, function ($a, $b) {
                return $b['total'] <=> $a['total'];
            });

            $pctGeneral = $totalGeneral > 0 ? round(($impartidasGeneral / $totalGeneral) * 100, 1) : 0;
            $escuelasDisponibles = array_keys($escuelasData);
            sort($escuelasDisponibles);

            return [
                'escuelasData'         => $escuelasData,
                'clasesDetalleBase'    => $clasesDetalleBase->values()->all(),
                'totalGeneral'         => $totalGeneral,
                'impartidasGeneral'    => $impartidasGeneral,
                'noRegistradasGeneral' => $noRegistradasGeneral,
                'realizadasGeneral'    => $realizadasGeneral,
                'recuperadasGeneral'   => $recuperadasGeneral,
                'justificadasGeneral'  => $justificadasGeneral,
                'pctGeneral'           => $pctGeneral,
                'escuelasDisponibles'  => $escuelasDisponibles,
            ];
        };

        try {
            $cached = Cache::remember($cacheKey, 1800, $computeBaseData);
        } catch (\Throwable $e) {
            $cached = $computeBaseData();
        }

        $escuelasData = $cached['escuelasData'];
        $totalGeneral = $cached['totalGeneral'];
        $impartidasGeneral = $cached['impartidasGeneral'];
        $noRegistradasGeneral = $cached['noRegistradasGeneral'];
        $realizadasGeneral = $cached['realizadasGeneral'];
        $recuperadasGeneral = $cached['recuperadasGeneral'];
        $justificadasGeneral = $cached['justificadasGeneral'];
        $pctGeneral = $cached['pctGeneral'];
        $escuelasDisponibles = $cached['escuelasDisponibles'];

        $clasesFiltradasDetalle = collect($cached['clasesDetalleBase']);
        if (!empty($escuelaFiltro)) {
            $clasesFiltradasDetalle = $clasesFiltradasDetalle->filter(function ($item) use ($escuelaFiltro) {
                return ($item['escuela_nombre_norm'] ?? '') === $escuelaFiltro
                    || ($item['id_escuela_norm'] ?? '') === $escuelaFiltro;
            })->values();
        }

        $periodosDisponibles = SemesterHelper::getPeriodosDisponibles();

        return view('reportes.cumplimiento-escuelas', compact(
            'escuelasData',
            'clasesFiltradasDetalle',
            'totalGeneral',
            'impartidasGeneral',
            'noRegistradasGeneral',
            'realizadasGeneral',
            'recuperadasGeneral',
            'justificadasGeneral',
            'pctGeneral',
            'fechaInicio',
            'fechaFin',
            'periodo',
            'escuelaFiltro',
            'escuelasDisponibles',
            'periodosDisponibles'
        ));
    }

    /**
     * Exportación de Cumplimiento de Escuelas (Excel y PDF)
     */
    public function exportCumplimientoEscuelas(Request $request, $format)
    {
        $periodo = $request->get('periodo', SemesterHelper::getCurrentPeriod());
        $limites = SemesterHelper::getLimitesPeriodo($periodo);

        $defaultInicio = $limites['inicio']->format('Y-m-d');
        $defaultFin = $limites['fin']->gt(Carbon::today())
            ? Carbon::today()->format('Y-m-d')
            : $limites['fin']->format('Y-m-d');

        $fechaInicio = $request->get('fecha_inicio', $defaultInicio);
        $fechaFin = $request->get('fecha_fin', $defaultFin);
        $escuelaFiltro = $request->get('escuela', '');

        $servicio = new TodasClasesService();
        $todasLasClases = $servicio->obtenerTodasLasClases(
            $fechaInicio,
            $fechaFin,
            $periodo
        );

        $clasesAgrupadas = collect($todasLasClases)->groupBy(function ($item) {
            $fecha = ($item['fecha'] instanceof Carbon)
                ? $item['fecha']->format('Y-m-d')
                : Carbon::parse($item['fecha'])->format('Y-m-d');
            return $fecha . '_' . ($item['espacio'] ?? '') . '_' . ($item['run_profesor'] ?? '') . '_' . ($item['id_asignatura'] ?? '');
        });

        $escuelasData = [];
        $totalGeneral = 0;
        $impartidasGeneral = 0;
        $noRegistradasGeneral = 0;
        $realizadasGeneral = 0;
        $recuperadasGeneral = 0;
        $justificadasGeneral = 0;

        $clasesFiltradasDetalle = collect();

        foreach ($clasesAgrupadas as $bloqueItems) {
            $estados = $bloqueItems->pluck('estado')->unique()->values()->toArray();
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

            if (in_array('No Registrada', $estados, true) || in_array('Pendiente de Recuperación', $estados, true)) {
                $estadoBloque = in_array('Pendiente de Recuperación', $estados, true) ? 'Pendiente de Recuperación' : 'No Registrada';
                $noRegistradasGeneral++;
                $escuelasData[$escuelaNombre]['no_registradas']++;
                $escuelasData[$escuelaNombre]['total']++;
            } elseif (in_array('Recuperada', $estados, true)) {
                $estadoBloque = 'Recuperada';
                $recuperadasGeneral++;
                $impartidasGeneral++;
                $escuelasData[$escuelaNombre]['recuperadas']++;
                $escuelasData[$escuelaNombre]['impartidas']++;
                $escuelasData[$escuelaNombre]['total']++;
            } elseif (in_array('Justificada', $estados, true) || in_array('Feriado/Justificado', $estados, true)) {
                $estadoBloque = 'Justificada';
                $justificadasGeneral++;
                $impartidasGeneral++;
                $escuelasData[$escuelaNombre]['justificadas']++;
                $escuelasData[$escuelaNombre]['impartidas']++;
                $escuelasData[$escuelaNombre]['total']++;
            } elseif (in_array('Planificada', $estados, true)) {
                continue;
            } else {
                $estadoBloque = 'Realizada';
                $realizadasGeneral++;
                $impartidasGeneral++;
                $escuelasData[$escuelaNombre]['realizadas']++;
                $escuelasData[$escuelaNombre]['impartidas']++;
                $escuelasData[$escuelaNombre]['total']++;
            }

            $totalGeneral++;

            if (empty($escuelaFiltro) || $escuelaNombre === $escuelaFiltro || $idEscuela === $escuelaFiltro) {
                $primerItem['estado_bloque'] = $estadoBloque;
                $clasesFiltradasDetalle->push($primerItem);
            }
        }

        foreach ($escuelasData as &$esc) {
            $esc['pct'] = $esc['total'] > 0 ? round(($esc['impartidas'] / $esc['total']) * 100, 1) : 0;
        }
        unset($esc);

        uasort($escuelasData, function ($a, $b) {
            return $b['total'] <=> $a['total'];
        });

        $pctGeneral = $totalGeneral > 0 ? round(($impartidasGeneral / $totalGeneral) * 100, 1) : 0;
        $nombreArchivo = 'cumplimiento_escuelas_' . $fechaInicio . '_' . $fechaFin;

        if ($format === 'excel' || $format === 'xlsx') {
            return Excel::download(
                new CumplimientoEscuelasExport($escuelasData, $clasesFiltradasDetalle, $fechaInicio, $fechaFin, $periodo),
                $nombreArchivo . '.xlsx'
            );
        }

        if ($format === 'pdf') {
            $pdf = Pdf::loadView('reportes.pdf.cumplimiento-escuelas', compact(
                'escuelasData',
                'totalGeneral',
                'impartidasGeneral',
                'noRegistradasGeneral',
                'realizadasGeneral',
                'recuperadasGeneral',
                'justificadasGeneral',
                'pctGeneral',
                'fechaInicio',
                'fechaFin',
                'periodo'
            ))->setPaper('a4', 'landscape');

            return $pdf->download($nombreArchivo . '.pdf');
        }

        return redirect()->back()->with('error', 'Formato de exportación no soportado.');
    }
}