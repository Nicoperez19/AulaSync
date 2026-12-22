<?php

use App\Http\Controllers\Api\ApiReservaController;
use App\Http\Controllers\AreaAcademicaController;
use App\Http\Controllers\AsignaturaController;
use App\Http\Controllers\AsistenteAcademicoController;
use App\Http\Controllers\AuditoriaClaseController;
use App\Http\Controllers\CampusController;
use App\Http\Controllers\CarreraController;
use App\Http\Controllers\ClasesNoRealizadasController;
use App\Http\Controllers\ConfiguracionController;
use App\Http\Controllers\ControlDocenteController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataLoadController;
use App\Http\Controllers\DiaFeriadoController;
use App\Http\Controllers\EscuelaController;
use App\Http\Controllers\EspacioController;
use App\Http\Controllers\FacultadController;
use App\Http\Controllers\HorariosController;
use App\Http\Controllers\JefeCarreraController;
use App\Http\Controllers\ManualController;
use App\Http\Controllers\MapasController;
use App\Http\Controllers\ModuloActualController;
use App\Http\Controllers\OcupacionHistoricoController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PisoController;
use App\Http\Controllers\PlanoDigitalController;
use App\Http\Controllers\ProfesorColaboradorController;
use App\Http\Controllers\ProfesorController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QrPersonalController;
use App\Http\Controllers\QuickActionsController;
use App\Http\Controllers\IncidenciaEspacioController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReservasController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SedeController;
use App\Http\Controllers\SedeSelectionController;
use App\Http\Controllers\SupportTicketController;
use App\Http\Controllers\TenantInitializationController;
use App\Http\Controllers\UniversidadController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VisitanteController;
use App\Livewire\CorreosMasivosManager;
use Illuminate\Support\Facades\Route;

/*
 * |--------------------------------------------------------------------------
 * | Web Routes
 * |--------------------------------------------------------------------------
 * |
 * | Here is where you can register web routes for your application. These
 * | routes are loaded by the RouteServiceProvider within a group which
 * | contains the "web" middleware group. Now create something great!
 * |
 */

// ===================================================
// SEDE SELECTION ROUTES (Public - No subdomain)
// ===================================================
Route::middleware(['auth'])->group(function () {
    Route::get('/sedes/selection', [SedeSelectionController::class, 'index'])->name('sedes.selection');
    Route::get('/sedes/redirect/{sede}', [SedeSelectionController::class, 'redirect'])->name('sedes.redirect');
});

// ===================================================
// TENANT INITIALIZATION ROUTES
// ===================================================
Route::prefix('tenant/initialization')->name('tenant.initialization.')->group(function () {
    Route::get('/', [TenantInitializationController::class, 'index'])->name('index');
    Route::post('/verify-password', [TenantInitializationController::class, 'verifyPassword'])->name('verify-password');
    Route::post('/store-admin', [TenantInitializationController::class, 'storeAdmin'])->name('store-admin');
    Route::post('/login-admin', [TenantInitializationController::class, 'loginAdmin'])->name('login-admin');
    Route::post('/store-logo', [TenantInitializationController::class, 'storeLogo'])->name('store-logo');
    Route::post('/confirm-sede', [TenantInitializationController::class, 'confirmSedeInfo'])->name('confirm-sede');
    Route::post('/upload-bulk', [TenantInitializationController::class, 'uploadBulkData'])->name('upload-bulk');
    Route::post('/process-bulk', [DataLoadController::class, 'upload'])->name('process-bulk');
    Route::post('/complete-bulk', [TenantInitializationController::class, 'completeBulkLoad'])->name('complete-bulk');
    Route::post('/skip-bulk', [TenantInitializationController::class, 'skipBulkLoad'])->name('skip-bulk');
    Route::post('/store-periods', [TenantInitializationController::class, 'storeAcademicPeriods'])->name('store-periods');
    Route::post('/skip-periods', [TenantInitializationController::class, 'skipAcademicPeriods'])->name('skip-periods');
    Route::post('/skip-plan', [TenantInitializationController::class, 'skipDigitalPlan'])->name('skip-plan');
    Route::post('/complete', [TenantInitializationController::class, 'complete'])->name('complete');
    Route::get('/success', [TenantInitializationController::class, 'success'])->name('success');
    Route::get('/previous', [TenantInitializationController::class, 'previousStep'])->name('previous');
    Route::get('/cancel', [TenantInitializationController::class, 'cancel'])->name('cancel');
    // Pisos - para agregar pisos en el wizard
    Route::post('/pisos', [PisoController::class, 'store'])->name('pisos.store');
    // Rutas API para obtener pisos y espacios en el wizard
    Route::get('/pisos/{facultadId}', [PisoController::class, 'getPisos'])->name('pisos.get');
    Route::get('/espacios-por-piso/{pisoId}', [PisoController::class, 'getEspaciosPorPiso'])->name('espacios.get-por-piso');
});

Route::get('/', function () {
    return view('auth/login');
})->middleware('guest');

// Rutas públicas de módulos actuales (sin autenticación)
Route::middleware(['tenant', 'extend.execution:180'])->group(function () {
    Route::get('/modulos-actuales', [ModuloActualController::class, 'index'])->name('modulos.actuales');
    Route::get('/modulos-actuales/actualizar-datos', [ModuloActualController::class, 'actualizarDatos'])->name('modulos.actuales.datos');
});

// Ruta Keep-Alive de sesión y refresco de CSRF token
Route::middleware(['tenant'])->get('/keep-alive', function () {
    return response()->json([
        'status' => 'ok',
        'timestamp' => now()->format('Y-m-d H:i:s'),
        'csrf_token' => csrf_token(),
    ]);
})->name('web.keep-alive');

// Manual de Usuario - accesible para cualquier usuario autenticado
Route::middleware(['auth'])->group(function () {
    Route::get('/ayuda', [ManualController::class, 'index'])->name('manual.index');
    Route::get('/ayuda/images/{file}', [ManualController::class, 'serveImage'])
        ->where('file', '[a-zA-Z0-9_\-\.]+')
        ->name('manual.image');
});

// Centro de Notificaciones (disponible en todas las sedes: usa la sede activa en sesión)
Route::middleware(['auth', 'tenant.init', 'role_or_permission:Administrador|Supervisor|manejo de incidencias|acciones rapidas'])->group(function () {
    Route::view('/centro-notificaciones', 'centro-notificaciones.index')->name('notificaciones.index');
    Route::redirect('/notificaciones', '/centro-notificaciones');
});

// Contactar Soporte (vista para usuarios sin perfil de soporte)
Route::middleware(['auth', 'tenant.init'])->group(function () {
    Route::get('/contactar-soporte', [SupportTicketController::class, 'contactar'])->name('soporte.contactar');
    Route::get('/contactar-soporte/{ticket}', [SupportTicketController::class, 'contactarShow'])->name('soporte.contactar.show');
});

// Soporte Técnico (sistema de tickets)
Route::middleware(['auth', 'tenant.init'])->prefix('soporte')->name('soporte.')->group(function () {
    Route::get('/dashboard', [SupportTicketController::class, 'dashboard'])
        ->middleware(['role:Soporte|Administrador|Supervisor|Super Admin', 'permission:reportes'])
        ->name('dashboard');
    Route::get('/reportes', [SupportTicketController::class, 'reportes'])
        ->middleware(['role:Soporte|Administrador|Supervisor|Super Admin', 'permission:reportes'])
        ->name('reportes');
    Route::get('/reportes/exportar/{formato}', [SupportTicketController::class, 'exportReportes'])
        ->where('formato', 'excel|pdf')
        ->middleware(['role:Soporte|Administrador|Supervisor|Super Admin', 'permission:reportes'])
        ->name('reportes.export');
    Route::redirect('/', '/soporte/tickets');
    Route::get('/tickets', [SupportTicketController::class, 'index'])->name('index');
    Route::get('/nuevo-ticket', [SupportTicketController::class, 'create'])->name('create');
    Route::redirect('/nuevo', '/soporte/nuevo-ticket');
    Route::post('/', [SupportTicketController::class, 'store'])->name('store');
    Route::get('/{ticket}', [SupportTicketController::class, 'show'])->name('show');
    Route::get('/{ticket}/evidencia/{index}', [SupportTicketController::class, 'downloadAttachment'])->whereNumber('index')->name('attachment');
    Route::post('/{ticket}/responder', [SupportTicketController::class, 'reply'])->name('reply');
    Route::patch('/{ticket}/estado', [SupportTicketController::class, 'updateStatus'])
        ->middleware('role:Soporte|Técnico|Administrador|Supervisor|Super Admin')
        ->name('status');
    Route::patch('/{ticket}/asignar', [SupportTicketController::class, 'assign'])
        ->middleware('role:Soporte|Técnico|Administrador|Supervisor|Super Admin')
        ->name('assign');
    Route::patch('/{ticket}/acciones', [SupportTicketController::class, 'updateActions'])
        ->middleware('role:Soporte|Técnico|Administrador|Supervisor|Super Admin')
        ->name('actions');
    Route::post('/{ticket}/cerrar', [SupportTicketController::class, 'close'])->name('close');
    Route::post('/{ticket}/reabrir', [SupportTicketController::class, 'reopen'])->name('reopen');
});

// Dashboard - Administrador, Supervisor, Director o permiso dashboard
Route::middleware(['auth', 'tenant.init', 'role_or_permission:Administrador|Supervisor|Director|Estudiante en Práctica|dashboard', 'extend.execution:300'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/horarios-actual', [DashboardController::class, 'horariosActualAjax'])->name('dashboard.horarios-actual');
    Route::get('/dashboard/ocupacion-datos', [DashboardController::class, 'ocupacionDatosAjax'])->name('dashboard.ocupacion-datos');
    Route::get('/dashboard/ocupacion/export/{format}', [DashboardController::class, 'exportOcupacion'])->name('dashboard.ocupacion.export');
    Route::get('/dashboard/status-clases', [DashboardController::class, 'statusClasesAjax'])->name('dashboard.status-clases');
});

Route::middleware(['auth', 'tenant.init', 'role:Administrador'])->group(function () {
    Route::get('/user/user_index', [UserController::class, 'index'])->name('users.index');
    Route::post('/user/user_store', [UserController::class, 'store'])->name('users.add');
    Route::delete('/user/user_delete/{run}', [UserController::class, 'destroy'])->name('users.delete');
    Route::get('/user/user_edit/{run}', [UserController::class, 'edit'])->name('users.edit');
    Route::put('user/user_update/{run}', [UserController::class, 'update'])->name('users.update');

    // Rutas para QR Personal (requiere permiso adicional 'generar qr personal')
    Route::post('/user/qr-personal/{run}/generar', [QrPersonalController::class, 'generar'])->name('users.qr.generar');
    Route::get('/user/qr-personal/{run}/descargar', [QrPersonalController::class, 'descargar'])->name('users.qr.descargar');
    Route::get('/user/qr-personal/{run}/preview', [QrPersonalController::class, 'preview'])->name('users.qr.preview');
    Route::delete('/user/qr-personal/{run}/anular', [QrPersonalController::class, 'anular'])->name('users.qr.anular');
    Route::get('/user/qr-personal/{run}/verificar', [QrPersonalController::class, 'verificar'])->name('users.qr.verificar');
});

// Administración de Correos Masivos - Administrador y Supervisor
Route::middleware(['auth', 'role:Administrador|Supervisor'])->group(function () {
    Route::get('/correos-masivos', CorreosMasivosManager::class)->name('correos-masivos.index');
});

// Estadísticas de clases no realizadas - Administrador y Supervisor
Route::middleware(['auth', 'permission:reportes'])->group(function () {
    Route::get('/clases-no-realizadas', [ClasesNoRealizadasController::class, 'index'])->name('clases-no-realizadas.index');
    Route::get('/clases-no-realizadas/export-all-excel', [ClasesNoRealizadasController::class, 'exportAllExcel'])->name('clases-no-realizadas.export-all-excel');
});

// Clases Temporales - Administrador y Supervisor
Route::middleware(['auth', 'role:Administrador|Supervisor'])->group(function () {
    Route::get('/clases-temporales', [ProfesorColaboradorController::class, 'index'])->name('clases-temporales.index');
    Route::post('/clases-temporales', [ProfesorColaboradorController::class, 'store'])->name('clases-temporales.store');
    Route::get('/clases-temporales/create', [ProfesorColaboradorController::class, 'create'])->name('clases-temporales.create');
    Route::get('/clases-temporales/{profesorColaborador}', [ProfesorColaboradorController::class, 'show'])->name('clases-temporales.show');
    Route::get('/clases-temporales/{profesorColaborador}/edit', [ProfesorColaboradorController::class, 'edit'])->name('clases-temporales.edit');
    Route::put('/clases-temporales/{profesorColaborador}', [ProfesorColaboradorController::class, 'update'])->name('clases-temporales.update');
    Route::patch('/clases-temporales/{profesorColaborador}', [ProfesorColaboradorController::class, 'update']);
    Route::delete('/clases-temporales/{profesorColaborador}', [ProfesorColaboradorController::class, 'destroy'])->name('clases-temporales.destroy');
});

// APIs de Clases Temporales
Route::middleware(['auth', 'role:Administrador|Supervisor'])->group(function () {
    Route::post('/api/clases-temporales/salas-disponibles', [ProfesorColaboradorController::class, 'getSalasDisponibles'])->name('clases-temporales.getSalasDisponibles');
    Route::get('/api/clases-temporales/horarios-ocupados', [ProfesorColaboradorController::class, 'getHorariosOcupados'])->name('clases-temporales.getHorariosOcupados');
});

// Horarios profesores - Solo Administrador y Supervisor
Route::middleware(['auth', 'permission:horarios profesores'])->group(function () {
    Route::get('/horarios/horarios_index', [HorariosController::class, 'index'])->name('horarios.index');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/horarios/{run}', [HorariosController::class, 'getHorarioProfesor'])->name('horarios.get');
    Route::get('/horarios/{run}/export-pdf', [HorariosController::class, 'exportHorarioProfesorPDF'])->name('horarios.export-pdf');

    // Rutas con tiempo de ejecución extendido para el módulo de visualización (dentro del auth)
    Route::middleware(['extend.execution:180'])->group(function () {
        // Estas rutas permanecen autenticadas para funcionalidad completa
        // La ruta pública se define más abajo
    });

    // Autocomplete de usuarios (email)
    Route::get('/api/usuarios/autocomplete', [UserController::class, 'autocomplete'])->name('usuarios.autocomplete');
    // Endpoint para obtener módulos disponibles de un espacio (usado por reservas)
    Route::get('/api/espacio/{idEspacio}/modulos-disponibles', [EspacioController::class, 'modulosDisponibles'])->name('espacio.modulos.disponibles');
});

// Horarios por espacios - Solo Administrador y Supervisor
Route::middleware(['auth', 'permission:horarios por espacios'])->group(function () {
    Route::get('/spacetime/spacetime_index', [HorariosController::class, 'showEspacios'])->name('horarios_espacios.index');
    Route::get('/horarios-espacios', [HorariosController::class, 'getHorariosEspacios'])->name('horarios.espacios.get');
    Route::get('/espacios', action: [HorariosController::class, 'showEspacios'])->name('espacios.show');
    Route::get('/espacios/{idEspacio}/export-pdf', [HorariosController::class, 'exportHorarioEspacioPDF'])->name('espacios.export-pdf');
    Route::get('/horarios-por-periodo', [HorariosController::class, 'getHorariosPorPeriodo'])->name('horarios.por-periodo');
});

Route::group(['middleware' => ['permission:mantenedor de roles']], function () {
    Route::get('/rol/rol_index', [RoleController::class, 'index'])->name('roles.index');
    Route::delete('/rol/rol_delete/{id}', [RoleController::class, 'destroy'])->name('roles.delete');
    Route::get('/rol/rol_edit/{id}', [RoleController::class, 'edit'])->name('roles.edit');
    Route::put('/rol/rol_update/{id}', [RoleController::class, 'update'])->name('roles.update');
    Route::post('/rol/rol_store', [RoleController::class, 'store'])->name('roles.add');
});

Route::group(['middleware' => ['permission:mantenedor de permisos']], function () {
    Route::get('/permission/permission_index', [PermissionController::class, 'index'])->name('permissions.index');
    Route::delete('/permission/permission_delete/{id}', [PermissionController::class, 'destroy'])->name('permission.delete');
    Route::get('/permission/permission_edit/{id}', [PermissionController::class, 'edit'])->name('permissions.edit');
    Route::put('/permission/permission_update/{id}', [PermissionController::class, 'update'])->name('permissions.update');
    Route::post('/permission/permission_store', [PermissionController::class, 'store'])->name('permission.add');
});

// Control Docente - Vista combinada Ausencias + Recuperación
Route::group(['middleware' => ['auth']], function () {
    Route::get('/control-docente/ausencias-recuperacion', [ControlDocenteController::class, 'ausenciasRecuperacion'])
        ->name('control-docente.ausencias-recuperacion')
        ->middleware('permission:gestionar licencias profesores|gestionar recuperacion clases');
});

// Ausencias de Profesores (ruta legacy, redirige a la vista combinada)
Route::group(['middleware' => ['auth', 'permission:gestionar licencias profesores']], function () {
    Route::get('/ausencias-profesores', function () {
        return redirect()->route('control-docente.ausencias-recuperacion', ['tab' => 'ausencias']);
    })->name('ausencias-profesores');
});

// Recuperación de Clases (ruta legacy, redirige a la vista combinada)
Route::group(['middleware' => ['auth', 'permission:gestionar recuperacion clases']], function () {
    Route::get('/recuperacion-clases', function () {
        return redirect()->route('control-docente.ausencias-recuperacion', ['tab' => 'recuperacion']);
    })->name('recuperacion-clases.index');
});

// Calendario Académico: accesible por Administrador, Supervisor o quien tenga permiso de feriados
Route::middleware(['auth', 'role_or_permission:Administrador|Supervisor|mantenedor de feriados'])->group(function () {
    Route::get('/dias-feriados', [DiaFeriadoController::class, 'index'])->name('dias-feriados.index');
});

Route::group(['middleware' => ['permission:mantenedor de universidades']], function () {
    Route::get('/universities', [UniversidadController::class, 'index'])->name('universities.index');
    Route::post('/universities', [UniversidadController::class, 'store'])->name('universities.store');
    Route::get('/universities/{id}/edit', [UniversidadController::class, 'edit'])->name('universities.edit');
    Route::put('/universities/{id}', [UniversidadController::class, 'update'])->name('universities.update');
    Route::delete('/universities/{id}', [UniversidadController::class, 'destroy'])->name('universities.delete');
});

Route::group(['middleware' => ['permission:mantenedor de sedes']], function () {
    Route::get('/sedes', [SedeController::class, 'index'])->name('sedes.index');
    Route::post('/sedes', [SedeController::class, 'store'])->name('sedes.store');
    Route::get('/sedes/{id}/edit', [SedeController::class, 'edit'])->name('sedes.edit');
    Route::put('/sedes/{id}', [SedeController::class, 'update'])->name('sedes.update');
    Route::delete('/sedes/{id}', [SedeController::class, 'destroy'])->name('sedes.destroy');
});

Route::group(['middleware' => ['permission:mantenedor de configuracion']], function () {
    Route::get('/configuracion', [ConfiguracionController::class, 'index'])->name('configuracion.index');
    Route::post('/configuracion', [ConfiguracionController::class, 'store'])->name('configuracion.store');
    Route::post('/configuracion/guardar-general', [ConfiguracionController::class, 'guardarGeneral'])->name('configuracion.guardar-general');
    Route::delete('/configuracion/eliminar-logo/{id_sede}', [ConfiguracionController::class, 'eliminarLogo'])->name('configuracion.eliminar-logo');
    Route::get('/configuracion/{id}/edit', [ConfiguracionController::class, 'edit'])->name('configuracion.edit');
    Route::put('/configuracion/{id}', [ConfiguracionController::class, 'update'])->name('configuracion.update');
    Route::delete('/configuracion/{id}', [ConfiguracionController::class, 'destroy'])->name('configuracion.destroy');
});

Route::group(['middleware' => ['permission:mantenedor de escuelas']], function () {
    Route::get('/escuelas', [EscuelaController::class, 'index'])->name('escuelas.index');
    Route::post('/escuelas', [EscuelaController::class, 'store'])->name('escuelas.store');
    Route::get('/escuelas/{id}/edit', [EscuelaController::class, 'edit'])->name('escuelas.edit');
    Route::put('/escuelas/{id}', [EscuelaController::class, 'update'])->name('escuelas.update');
    Route::delete('/escuelas/{id}', [EscuelaController::class, 'destroy'])->name('escuelas.destroy');
});

Route::group(['middleware' => ['permission:mantenedor de jefes de carrera']], function () {
    Route::get('/jefes-carrera', [JefeCarreraController::class, 'index'])->name('jefes-carrera.index');
    Route::post('/jefes-carrera', [JefeCarreraController::class, 'store'])->name('jefes-carrera.store');
    Route::get('/jefes-carrera/{id}/edit', [JefeCarreraController::class, 'edit'])->name('jefes-carrera.edit');
    Route::put('/jefes-carrera/{id}', [JefeCarreraController::class, 'update'])->name('jefes-carrera.update');
    Route::delete('/jefes-carrera/{id}', [JefeCarreraController::class, 'destroy'])->name('jefes-carrera.destroy');
});

Route::group(['middleware' => ['permission:mantenedor de asistentes academicos']], function () {
    Route::get('/asistentes-academicos', [AsistenteAcademicoController::class, 'index'])->name('asistentes-academicos.index');
    Route::post('/asistentes-academicos', [AsistenteAcademicoController::class, 'store'])->name('asistentes-academicos.store');
    Route::get('/asistentes-academicos/{id}/edit', [AsistenteAcademicoController::class, 'edit'])->name('asistentes-academicos.edit');
    Route::put('/asistentes-academicos/{id}', [AsistenteAcademicoController::class, 'update'])->name('asistentes-academicos.update');
    Route::delete('/asistentes-academicos/{id}', [AsistenteAcademicoController::class, 'destroy'])->name('asistentes-academicos.destroy');
});

Route::group(['middleware' => ['permission:mantenedor de facultades']], function () {
    Route::get('/faculties', [FacultadController::class, 'index'])->name('faculties.index');
    Route::post('/faculties', [FacultadController::class, 'store'])->name('faculties.add');
    Route::get('/faculties/{id}/edit', [FacultadController::class, 'edit'])->name('faculties.edit');
    Route::put('/faculties/{id}', [FacultadController::class, 'update'])->name('faculties.update');
    Route::delete('/faculties/{id}', [FacultadController::class, 'destroy'])->name('faculties.delete');
});

Route::group(['middleware' => ['permission:mantenedor de campus']], function () {
    Route::get('/campus', [CampusController::class, 'index'])->name('campus.index');
    Route::post('/campus', [CampusController::class, 'store'])->name('campus.store');
    Route::get('/campus/{id}/edit', [CampusController::class, 'edit'])->name('campus.edit');
    Route::put('/campus/{id}', [CampusController::class, 'update'])->name('campus.update');
    Route::delete('/campus/{id}', [CampusController::class, 'destroy'])->name('campus.destroy');
});

Route::group(['middleware' => ['permission:mantenedor de carreras']], function () {
    Route::get('/careers', [CarreraController::class, 'index'])->name('careers.index');
    Route::post('/careers', [CarreraController::class, 'store'])->name('careers.add');
    Route::get('/careers/{id}/edit', [CarreraController::class, 'edit'])->name('careers.edit');
    Route::put('/careers/{id}', [CarreraController::class, 'update'])->name('careers.update');
    Route::delete('/careers/{id}', [CarreraController::class, 'destroy'])->name('careers.delete');
});

Route::group(['middleware' => ['permission:mantenedor de areas academicas']], function () {
    Route::get('/academic_areas', [AreaAcademicaController::class, 'index'])->name('academic_areas.index');
    Route::post('/academic_areas', [AreaAcademicaController::class, 'store'])->name('academic_areas.add');
    Route::get('/academic_areas/{id}/edit', [AreaAcademicaController::class, 'edit'])->name('academic_areas.edit');
    Route::put('/academic_areas/{id}', [AreaAcademicaController::class, 'update'])->name('academic_areas.update');
    Route::delete('/academic_areas/{id}', [AreaAcademicaController::class, 'destroy'])->name('academic_areas.delete');
});

Route::group(['middleware' => ['permission:mantenedor de profesores']], function () {
    Route::get('/professors', [ProfesorController::class, 'index'])->name('professors.index');
    Route::post('/professors', [ProfesorController::class, 'store'])->name('professors.add');
    Route::get('/professors/{id}/edit', [ProfesorController::class, 'edit'])->name('professors.edit');
    Route::put('/professors/{id}', [ProfesorController::class, 'update'])->name('professors.update');
    Route::delete('/professors/{id}', [ProfesorController::class, 'destroy'])->name('professors.delete');
});

Route::group(['middleware' => ['permission:mantenedor de visitantes']], function () {
    Route::get('/visitantes', [VisitanteController::class, 'index'])->name('visitantes.index');
    Route::post('/visitantes', [VisitanteController::class, 'store'])->name('visitantes.add');
    Route::get('/visitantes/{id}/edit', [VisitanteController::class, 'edit'])->name('visitantes.edit');
    Route::put('/visitantes/{id}', [VisitanteController::class, 'update'])->name('visitantes.update');
    Route::delete('/visitantes/{id}', [VisitanteController::class, 'destroy'])->name('visitantes.delete');
});

Route::group(['middleware' => ['permission:mantenedor de pisos']], function () {
    Route::get('/floors', [PisoController::class, 'index'])->name('floors_index');
    Route::post('/facultad/{facultadId}/agregar-piso', [PisoController::class, 'agregarPiso'])->name('floors.agregarPiso');
    Route::delete('/facultad/{facultadId}/eliminar-piso', [PisoController::class, 'eliminarPiso'])->name('floors.eliminarPiso');
});

Route::group(['middleware' => ['auth', 'permission:mantenedor de mapas']], function () {
    Route::get('/mapas', [MapasController::class, 'index'])->name('mapas.index');
    Route::get('/mapas/create', [MapasController::class, 'create'])->name('mapas.create');
    Route::get('/mapas/add', [MapasController::class, 'create'])->name('mapas.add');
    Route::post('/mapas/store', [MapasController::class, 'store'])->name('mapas.store');
    Route::get('/mapas/{id}/edit', [MapasController::class, 'edit'])->name('mapas.edit');
    Route::put('/mapas/{id}', [MapasController::class, 'update'])->name('mapas.update');
    Route::get('/sedes/{universidadId}', [MapasController::class, 'getSedes']);
    Route::get('/facultades-por-sede/{sedeId}', [MapasController::class, 'getFacultadesPorSede']);
    Route::get('/pisos/{facultadId}', [MapasController::class, 'getPisos']);
    Route::get('/espacios-por-piso/{pisoId}', [MapasController::class, 'getEspaciosPorPiso']);
    Route::get('/espacios-por-facultad/{facultadId}', [MapasController::class, 'getEspaciosPorFacultad']);
    Route::get('/mapa/{mapa}/bloques', [MapasController::class, 'getBloques'])->name('mapa.bloques');
});

Route::group(['middleware' => ['permission:mantenedor de espacios']], function () {
    Route::get('spaces', [EspacioController::class, 'index'])->name('spaces_index');
    Route::get('spaces/{id_espacio}/edit', [EspacioController::class, 'edit'])->name('spaces.edit');
    Route::post('/spaces', [EspacioController::class, 'store'])->name(name: 'spaces.store');
    Route::put('spaces/{id_espacio}', [EspacioController::class, 'update'])->name('spaces.update');
    Route::delete('/spaces/{id}', [EspacioController::class, 'destroy'])->name('spaces.delete');
    Route::get('/pisos/{facultadId}', [EspacioController::class, 'getPisos']);
    Route::get('/spaces/{id_espacio}/download-qr', [EspacioController::class, 'downloadQR'])->name('spaces.download-qr');
    Route::get('/spaces/download-all-qr', [EspacioController::class, 'downloadAllQR'])->name('spaces.download-all-qr');
    Route::get('/spaces/download-all-qr-pdf', [EspacioController::class, 'downloadAllQRPdf'])->name('spaces.download-all-qr-pdf');
    Route::get('/sedes/{universidadId}', [EspacioController::class, 'getSedes']);
    Route::get('/facultades-por-sede/{sedeId}', [EspacioController::class, 'getFacultadesPorSede']);
    // Endpoint para obtener facultades por universidad (usado por reservas)
    Route::get('/facultades/{universidadId}', [EspacioController::class, 'getFacultades']);
});

Route::group(['middleware' => ['permission:mantenedor de reservas']], function () {
    Route::get('/reservas/export-excel', [ReservasController::class, 'exportExcel'])->name('reservas.export-excel');
    Route::get('/reservas', [ReservasController::class, 'index'])->name('reservas.index');
    Route::get('/reservas/create', [ReservasController::class, 'create'])->name('reservas.add');
    Route::post('/reservas', [ReservasController::class, 'store'])->name('reservas.store');
    Route::get('/reservas/{id_reserva}/comprobante', [ReservasController::class, 'descargarComprobante'])->name('reservas.comprobante');
    Route::get('/reservas/{id_reserva}/edit', [ReservasController::class, 'edit'])->name('reservas.edit');
    Route::put('/reservas/{id_reserva}', [ReservasController::class, 'update'])->name('reservas.update');
    Route::delete('/reservas/{id_reserva}', [ReservasController::class, 'destroy'])->name('reservas.delete');
    Route::get('/espacios-disponibles', [ReservasController::class, 'getEspaciosDisponibles']);

    // Registro administrativo de entrada/salida en nombre de un docente
    Route::post('/reservas/{id}/admin-entrada', [ApiReservaController::class, 'registrarEntradaAdmin'])->name('reservas.admin.entrada');
    Route::post('/reservas/{id}/admin-salida', [ApiReservaController::class, 'registrarSalidaAdmin'])->name('reservas.admin.salida');
});

// Solicitudes y Reservas (Reporte de Ocupación de Reservas de Docentes y Externos)
Route::group(['middleware' => ['auth', 'role_or_permission:Administrador|Supervisor|Director|Estudiante en Práctica|reportes|mantenedor de reservas']], function () {
    Route::get('/solicitudes-reservas', [ReservasController::class, 'solicitudesReservas'])->name('solicitudes-reservas.index');
});

Route::group(['middleware' => ['permission:mantenedor de asignaturas']], function () {
    Route::get('/asignaturas', [AsignaturaController::class, 'index'])->name('asignaturas.index');
    Route::post('/asignaturas', [AsignaturaController::class, 'store'])->name('asignaturas.store');
    Route::get('/asignaturas/{id_asignatura}/edit', [AsignaturaController::class, 'edit'])->name('asignaturas.edit');
    Route::put('/asignaturas/{id_asignatura}', [AsignaturaController::class, 'update'])->name('asignaturas.update');
    Route::delete('/asignaturas/{id_asignatura}', [AsignaturaController::class, 'destroy'])->name('asignaturas.destroy');
});

Route::group(['middleware' => ['permission:mantenedor de carga de datos']], function () {
    Route::get('/data', [DataLoadController::class, 'index'])->name('data.index');
    Route::post('/data_loads/upload', [DataLoadController::class, 'upload'])->name('data.upload');
    Route::delete('/data/{dataLoad}', [DataLoadController::class, 'destroy'])->name('data.destroy');
    Route::get('/data/detalle/{id}', [DataLoadController::class, 'detalleJson'])->name('data.detalle');
    Route::get('/data/download/{id}', [DataLoadController::class, 'download'])->name('data.download');
    Route::get('/data/progress/{id}', [DataLoadController::class, 'progress'])->name('data.progress');
    Route::post('/data/limpiar', [DataLoadController::class, 'limpiarPeriodo'])->name('data.limpiar');

    // Carga Masiva de Estudiantes (Superadmin / Administrador)
    Route::get('/estudiantes/carga-masiva', [\App\Http\Controllers\EstudianteCargaMasivaController::class, 'index'])->name('estudiantes.carga-masiva.index');
    Route::post('/estudiantes/carga-masiva', [\App\Http\Controllers\EstudianteCargaMasivaController::class, 'procesar'])->name('estudiantes.carga-masiva.procesar');
    Route::get('/estudiantes/carga-masiva/plantilla', [\App\Http\Controllers\EstudianteCargaMasivaController::class, 'descargarPlantilla'])->name('estudiantes.carga-masiva.plantilla');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
});

// Monitoreo de espacios - Todos los roles autorizados
Route::group(['middleware' => ['auth', 'session.timeout', 'role_or_permission:Administrador|Supervisor|Director|monitoreo de espacios']], function () {
    Route::get('/plano-digital', [PlanoDigitalController::class, 'index'])->name('plano.index');
    Route::get('/plano-digital/{id}', [PlanoDigitalController::class, 'show'])->name('plano.show');
    Route::get('/plano/{id}/bloques', [PlanoDigitalController::class, 'bloques'])->name('plano.bloques');
    Route::get('/plano/{id}/modulo-actual', [PlanoDigitalController::class, 'getModuloActual'])->name('plano.modulo-actual');
    Route::get('/plano/{id}/data', [PlanoDigitalController::class, 'getPlanoData'])->name('plano.data');
    Route::post('/api/forzar-cierre-espacio', [PlanoDigitalController::class, 'forzarCierreYTomarEspacio'])->name('api.forzar-cierre-espacio');
    Route::get('/api/profesor/{run}', [ProfesorController::class, 'getProfesor'])->name('profesor.get');
});

// Reportes - Solo Administrador y Supervisor
Route::prefix('reportes')->middleware(['auth', 'permission:reportes'])->group(function () {
    Route::get('tipo-espacio', [ReportController::class, 'tipoEspacio'])->name('reportes.tipo-espacio');
    Route::get('tipo-espacio/datos-historicos', [ReportController::class, 'getHistoricoTipoEspacio'])->name('reportes.tipo-espacio.historico');
    Route::get('tipo-espacio/debug-planificacion', [ReportController::class, 'debugPlanificacion'])->name('reportes.tipo-espacio.debug');
    Route::get('tipo-espacio/export/{format}', [ReportController::class, 'exportTipoEspacio'])->name('reportes.tipo-espacio.export');
    Route::get('espacios', [ReportController::class, 'espacios'])->name('reportes.espacios');
    Route::get('accesos', [ReportController::class, 'accesos'])->name('reportes.accesos');
    Route::get('accesos/limpiar', [ReportController::class, 'limpiarFiltrosAccesos'])->name('reportes.accesos.limpiar');
    Route::get('accesos/{id}/detalles', [ReportController::class, 'getDetallesAcceso'])->name('reportes.accesos.detalles');
    Route::get('espacios/export/{format}', [ReportController::class, 'exportEspacios'])->name('reportes.espacios.export');
    Route::get('accesos/export/{format}', [ReportController::class, 'exportAccesos'])->name('reportes.accesos.export');
    Route::post('accesos/export/{format}', [ReportController::class, 'exportAccesosConFiltros'])->name('reportes.accesos.export.filtros');

    // Reportes de Salas de Estudio
    Route::get('salas-estudio', [ReportController::class, 'salasEstudio'])->name('reportes.salas-estudio');
    Route::get('salas-estudio/export/{format}', [ReportController::class, 'exportSalasEstudio'])->name('reportes.salas-estudio.export');

    // Reporte de Uso del Auditorio
    Route::get('uso-auditorio', [ReportController::class, 'usoAuditorio'])->name('reportes.uso-auditorio');
    Route::get('uso-auditorio/datos-historicos', [ReportController::class, 'getHistoricoAuditorio'])->name('reportes.uso-auditorio.historico');
    Route::get('uso-auditorio/export/{format}', [ReportController::class, 'exportUsoAuditorio'])->name('reportes.uso-auditorio.export');

    // Histórico de Ocupación Semanal
    Route::get('ocupacion-semanal', [OcupacionHistoricoController::class, 'index'])->name('reportes.ocupacion-semanal.index');
    Route::get('ocupacion-semanal/export/{id}/{format}', [OcupacionHistoricoController::class, 'export'])->name('reportes.ocupacion-semanal.export');
    Route::post('ocupacion-semanal/generar', [OcupacionHistoricoController::class, 'generarManual'])->name('reportes.ocupacion-semanal.generar');

    // Auditoría de Clases y Justificaciones
    Route::get('auditoria-clases', [AuditoriaClaseController::class, 'index'])->name('reportes.auditoria-clases.index');
    Route::get('auditoria-clases/export/{format}', [AuditoriaClaseController::class, 'export'])->name('reportes.auditoria-clases.export');
    Route::get('auditoria-clases/historial/{claseId}', [AuditoriaClaseController::class, 'historialAjax'])->name('reportes.auditoria-clases.historial');

    // Auditoría de Reagendamientos
    Route::get('auditoria-reagendamientos', [AuditoriaClaseController::class, 'reagendamientos'])->name('reportes.auditoria-reagendamientos.index');
    Route::get('auditoria-reagendamientos/export/{format}', [AuditoriaClaseController::class, 'exportReagendamientos'])->name('reportes.auditoria-reagendamientos.export');

    // Reporte de Cumplimiento de Clases por Escuela / Área Académica
    Route::get('cumplimiento-escuelas', [ReportController::class, 'cumplimientoEscuelas'])->name('reportes.cumplimiento-escuelas');
    Route::get('cumplimiento-escuelas/export/{format}', [ReportController::class, 'exportCumplimientoEscuelas'])->name('reportes.cumplimiento-escuelas.export');
});

require __DIR__ . '/auth.php';
require __DIR__ . '/docente.php';

// Rutas para Acciones Rápidas (Mantenedores)
Route::middleware(['auth', 'tenant'])->prefix('quick-actions')->name('quick-actions.')->group(function () {
    Route::get('/', [QuickActionsController::class, 'index'])->name('index');
    Route::get('/crear-reserva', [QuickActionsController::class, 'crearReserva'])->name('crear-reserva');
    Route::get('/gestionar-reservas', [QuickActionsController::class, 'gestionarReservas'])->name('gestionar-reservas');
    Route::get('/gestionar-espacios', [QuickActionsController::class, 'gestionarEspacios'])->name('gestionar-espacios');
    Route::get('/gestionar-salas-estudio', [QuickActionsController::class, 'gestionarSalasEstudio'])->name('gestionar-salas-estudio');
    Route::get('/api/reservas-salas-estudio', [QuickActionsController::class, 'getReservasSalasEstudio'])->name('api.reservas-salas-estudio');
    Route::post('/api/sala-estudio/procesar-escaneo', [QuickActionsController::class, 'procesarEscaneoSalaEstudio'])->name('api.sala-estudio.procesar-escaneo');
    Route::post('/api/sala-estudio/verificar-notificaciones', [QuickActionsController::class, 'verificarNotificacionesSalasEstudio'])->name('api.sala-estudio.verificar-notificaciones');

    // API endpoints para quick actions
    Route::get('/dashboard-data', [QuickActionsController::class, 'getDashboardData'])->name('dashboard-data');
    Route::get('/api/espacios', [QuickActionsController::class, 'getEspacios'])->name('api.espacios');
    Route::post('/api/espacios/liberacion-masiva', [QuickActionsController::class, 'liberacionMasiva'])->name('api.espacios.liberacion-masiva');

    // Fallas e incidencias en espacios (trazabilidad de Mantenimiento)
    Route::get('/incidencias', [IncidenciaEspacioController::class, 'index'])->name('incidencias.index');
    Route::get('/incidencias/export/{format}', [IncidenciaEspacioController::class, 'export'])->whereIn('format', ['excel', 'xlsx', 'pdf'])->name('incidencias.export');
    Route::post('/api/incidencias', [IncidenciaEspacioController::class, 'store'])->name('api.incidencias.store');
    Route::get('/api/incidencias/{id}', [IncidenciaEspacioController::class, 'show'])->whereNumber('id')->name('api.incidencias.show');
    Route::put('/api/incidencias/{id}/estado', [IncidenciaEspacioController::class, 'cambiarEstado'])->whereNumber('id')->name('api.incidencias.estado');
    Route::post('/api/incidencias/{id}/comentarios', [IncidenciaEspacioController::class, 'comentar'])->whereNumber('id')->name('api.incidencias.comentar');
    Route::get('/api/reservas', [QuickActionsController::class, 'getReservas'])->name('api.reservas');

    // API para buscar personas por RUN (autocompletado)
    Route::get('/api/buscar-personas', [QuickActionsController::class, 'buscarPersonas'])->name('api.buscar-personas');

    // API para buscar asignaturas (autocompletado)
    Route::get('/api/buscar-asignaturas', [QuickActionsController::class, 'buscarAsignaturas'])->name('api.buscar-asignaturas');

    // API para verificar conflictos de planificación antes de crear reserva
    Route::post('/api/verificar-conflictos', [QuickActionsController::class, 'verificarConflictos'])->name('api.verificar-conflictos');

    // API para crear reserva
    Route::post('/api/crear-reserva', [QuickActionsController::class, 'procesarCrearReserva'])->name('api.crear-reserva');

    // API para obtener reservas
    Route::get('/api/reservas', [QuickActionsController::class, 'getReservas'])->name('api.reservas');

    // API para cambiar estado de espacio
    Route::put('/api/espacio/{codigo}/estado', [QuickActionsController::class, 'cambiarEstadoEspacio'])->name('quick-actions.api.cambiar-estado-espacio');

    // API para cambiar estado de reserva
    Route::put('/api/reserva/{id}/estado', [QuickActionsController::class, 'cambiarEstadoReserva'])->name('quick-actions.api.cambiar-estado-reserva');

    // API para cancelar/eliminar definitivamente una reserva
    Route::delete('/api/reserva/{id}', [QuickActionsController::class, 'eliminarReserva'])->name('quick-actions.api.eliminar-reserva');

    // Ruta para editar reserva
    Route::get('/editar-reserva/{id}', [QuickActionsController::class, 'editarReserva'])->name('editar-reserva');
    Route::put('/api/reserva/{id}', [QuickActionsController::class, 'actualizarReserva'])->name('api.actualizar-reserva');

    // Debug para verificar estructura de personas
    Route::put('/api/espacio/{codigo}/estado', [QuickActionsController::class, 'cambiarEstadoEspacio'])->name('api.espacio.estado');
    Route::put('/api/reserva/{id}/estado', [QuickActionsController::class, 'cambiarEstadoReserva'])->name('api.reserva.estado');
});

// Ruta para obtener el token CSRF
Route::get('/csrf-token', function () {
    return response()->json(['token' => csrf_token()]);
});
