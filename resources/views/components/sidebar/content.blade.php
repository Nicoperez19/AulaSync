<nav aria-label="main" class="flex flex-col gap-1.5 py-1 text-white">
    @php
        $esSuperAdmin = auth()->check() && (auth()->user()->is_superuser || auth()->user()->hasRole('Super Admin') || (string)auth()->user()->run === '19716146');
        $esDocentePuro = auth()->check() && auth()->user()->hasRole('Profesor') && !auth()->user()->hasAnyRole(['Administrador', 'Supervisor', 'Director', 'Super Admin']) && !auth()->user()->is_superuser;
    @endphp

    <!-- Portal Docente y Reportes de Asistencia - Ocultos para administradores; solo visibles para docentes y super admin -->
    @if($esDocentePuro || $esSuperAdmin)
    <x-sidebar.link title="Portal Docente" href="{{ route('docente.dashboard') }}" :isActive="request()->routeIs('docente.dashboard') || request()->routeIs('docente.asistencia.*')">
        <x-slot name="icon">
            <i class="flex-shrink-0 w-6 h-6 text-center fa-solid fa-graduation-cap text-lg flex items-center justify-center" aria-hidden="true"></i>
        </x-slot>
    </x-sidebar.link>

    <x-sidebar.link title="Reportes" href="{{ route('docente.reportes-asistencia.index') }}" :isActive="request()->routeIs('docente.reportes-asistencia.*')">
        <x-slot name="icon">
            <i class="flex-shrink-0 w-6 h-6 text-center fa-solid fa-chart-column text-lg flex items-center justify-center" aria-hidden="true"></i>
        </x-slot>
    </x-sidebar.link>
    @endif

    @if(!$esDocentePuro)
    <!-- Dashboard - Administrador, Supervisor, Director, Estudiante en Práctica o con permiso dashboard -->
    @if(auth()->user()->hasAnyRole(['Administrador', 'Supervisor', 'Director', 'Estudiante en Práctica']) || auth()->user()->can('dashboard'))
    <x-sidebar.link title="Dashboard" href="{{ route('dashboard') }}" :isActive="request()->routeIs('dashboard')">
        <x-slot name="icon">
            <x-icons.dashboard class="flex-shrink-0 w-6 h-6" aria-hidden="true" />
        </x-slot>
    </x-sidebar.link>
    @endif

    @if($esSuperAdmin || auth()->user()?->hasRole('Soporte'))
        <x-sidebar.link title="Centro de Atención" href="{{ route('soporte.dashboard') }}" :isActive="request()->routeIs('soporte.dashboard') || request()->routeIs('soporte.index') || request()->routeIs('soporte.reportes')">
            <x-slot name="icon">
                <x-icons.dashboard class="flex-shrink-0 w-6 h-6" aria-hidden="true" />
            </x-slot>
        </x-sidebar.link>
    @endif

    <!-- Monitoreo de Espacios - Todos los roles autorizados -->
    @if(auth()->user()->can('monitoreo de espacios') || auth()->user()->hasRole('Director'))

        <x-sidebar.link title="Monitoreo de Espacios"
            href="{{ $primerMapa ? route('plano.show', $primerMapa->id_mapa) : '#' }}"
            :isActive="request()->routeIs('plano.show')"
            onclick="{{ !$primerMapa ? 'mostrarSweetAlertNoMapas(event)' : '' }}">
            <x-slot name="icon">
                <x-icons.location class="flex-shrink-0 w-6 h-6" aria-hidden="true" />
            </x-slot>
        </x-sidebar.link>
    @endif

    <!-- Horarios Espacios - Solo Administrador y Supervisor -->
    @can('horarios por espacios')
        <x-sidebar.link title="Horarios por Espacios"
            href="{{ $tieneEspacios ? ($sede ? route('espacios.show', $sede->id_sede) : (auth()->user()->hasAnyRole(['Usuario', 'Estudiante en Práctica']) ? route('espacios.show') : route('dashboard'))) : '#' }}"
            :isActive="request()->routeIs('espacios.show')"
            onclick="{{ !$tieneEspacios ? 'mostrarSweetAlertNoEspacios(event)' : '' }}">
            <x-slot name="icon">
                <x-icons.clock class="flex-shrink-0 w-6 h-6" aria-hidden="true" />
            </x-slot>
        </x-sidebar.link>
    @endcan

    <!-- Horarios Profesores - Solo Administrador y Supervisor -->
    @can('horarios profesores')
        <x-sidebar.link title="Horarios Profesores"
            href="{{ $tieneProfesores ? route('horarios.index') : '#' }}"
            :isActive="request()->routeIs('horarios.index')"
            onclick="{{ !$tieneProfesores ? 'mostrarSweetAlertNoProfesores(event)' : '' }}">
            <x-slot name="icon">
                <x-icons.dashboard class="flex-shrink-0 w-6 h-6" aria-hidden="true" />
            </x-slot>
        </x-sidebar.link>
    @endcan

    <!-- Carga Masiva - Solo Administrador -->
        @can('mantenedor de carga de datos')
        <x-sidebar.link title="Carga Masiva" href="{{ route('data.index') }}" :isActive="request()->routeIs('data.index')">
            <x-slot name="icon">
                <x-icons.upload class="flex-shrink-0 w-6 h-6" aria-hidden="true" />
            </x-slot>
        </x-sidebar.link>

        @if($esSuperAdmin)
            <x-sidebar.link title="Carga de Estudiantes" href="{{ route('estudiantes.carga-masiva.index') }}" :isActive="request()->routeIs('estudiantes.carga-masiva.*')">
                <x-slot name="icon">
                    <i class="flex-shrink-0 w-6 h-6 text-center text-lg fa-solid fa-users-rectangle" aria-hidden="true"></i>
                </x-slot>
            </x-sidebar.link>
        @endif
    @endcan

    <!-- Tablero Académico - Todos los roles autorizados -->
    @if(auth()->user()->can('tablero academico') || auth()->user()->hasRole('Director'))
        <x-sidebar.link title="Tablero Académico" href="{{ route('modulos.actuales') }}"
            :isActive="request()->routeIs('modulos.actuales')">
            <x-slot name="icon">
                <x-icons.table class="flex-shrink-0 w-6 h-6" aria-hidden="true" />
            </x-slot>
        </x-sidebar.link>
    @endif

    <!-- Control Docente - Dropdown con sublinks (ordenados alfabéticamente) -->
    @canany(['gestionar licencias profesores', 'gestionar recuperacion clases', 'reportes', 'mantenedor de reservas'])
        <x-sidebar.dropdown title="Control Docente" :active="request()->routeIs('control-docente.*') || request()->routeIs('clases-no-realizadas.*') || request()->routeIs('clases-temporales.*') || request()->routeIs('reportes.cumplimiento-escuelas') || request()->routeIs('solicitudes-reservas.*') || request()->routeIs('reservas.index')">
            <x-slot name="icon">
                <i class="flex-shrink-0 w-6 h-6 text-center fa-solid fa-clipboard-check" aria-hidden="true"></i>
            </x-slot>

            @canany(['gestionar licencias profesores', 'gestionar recuperacion clases'])
                <x-sidebar.sublink title="Ausencias y Recuperación" href="{{ route('control-docente.ausencias-recuperacion') }}"
                    :isActive="request()->routeIs('control-docente.ausencias-recuperacion')" />
            @endcanany
            @role('Administrador|Supervisor')
                <x-sidebar.sublink title="Clases Temporales" href="{{ route('clases-temporales.index') }}"
                    :isActive="request()->routeIs('clases-temporales.*')" />
            @endrole
            @can('reportes')
                <x-sidebar.sublink title="Control de Clases" href="{{ route('clases-no-realizadas.index') }}"
                    :isActive="request()->routeIs('clases-no-realizadas.*')" />
                <x-sidebar.sublink title="Cumplimiento por Escuela" href="{{ route('reportes.cumplimiento-escuelas') }}"
                    :isActive="request()->routeIs('reportes.cumplimiento-escuelas')" />
            @endcan
            @canany(['reportes', 'mantenedor de reservas'])
                <x-sidebar.sublink title="Solicitudes y Reservas" href="{{ route('solicitudes-reservas.index') }}"
                    :isActive="request()->routeIs('solicitudes-reservas.*') || request()->routeIs('reservas.index')" />
            @endcanany
        </x-sidebar.dropdown>
    @endcanany

    <!-- Auditorías - Link particular con navpills para todas las auditorías -->
    @can('reportes')
        <x-sidebar.link title="Auditorías" href="{{ route('reportes.auditoria-clases.index') }}"
            :isActive="request()->routeIs('reportes.auditoria-clases.*') || request()->routeIs('reportes.auditoria-reagendamientos.*')">
            <x-slot name="icon">
                <i class="flex-shrink-0 w-6 h-6 text-center fa-solid fa-clipboard-user" aria-hidden="true"></i>
            </x-slot>
        </x-sidebar.link>
    @endcan

    <!-- Acciones Rápidas - Solo Administrador y Supervisor -->
    @can('admin panel')
        <x-sidebar.link title="Acciones Rápidas" href="{{ route('quick-actions.index') }}"
            :isActive="request()->routeIs('quick-actions.*')">
            <x-slot name="icon">
                <x-icons.config class="flex-shrink-0 w-6 h-6" aria-hidden="true" />
            </x-slot>
        </x-sidebar.link>
    @endcan

    <!-- Mantenedores - Solo Administrador (ordenados alfabéticamente) -->
    @canany(['mantenedor de roles', 'mantenedor de permisos', 'mantenedor de universidades', 'mantenedor de facultades', 'mantenedor de areas academicas', 'mantenedor de carreras', 'mantenedor de pisos', 'mantenedor de espacios', 'mantenedor de reservas', 'mantenedor de asignaturas', 'mantenedor de mapas', 'mantenedor de campus', 'mantenedor de sedes', 'mantenedor de profesores', 'mantenedor de visitantes', 'mantenedor de feriados', 'mantenedor de configuracion', 'mantenedor de escuelas', 'mantenedor de jefes de carrera', 'mantenedor de asistentes academicos'])
        <x-sidebar.dropdown title="Mantenedores" :active="Str::startsWith(request()->route()->uri(), 'users')">
            <x-slot name="icon">
                <x-icons.config class="flex-shrink-0 w-6 h-6" aria-hidden="true" />
            </x-slot>

            @can('mantenedor de areas academicas')
                <x-sidebar.sublink title="Áreas Académicas" href="{{ route('academic_areas.index') }}"
                    :isActive="request()->routeIs('academic_areas.index')" />
            @endcan

            @can('mantenedor de asignaturas')
                <x-sidebar.sublink title="Asignaturas" href="{{ route('asignaturas.index') }}"
                    :isActive="request()->routeIs('asignaturas.index')" />
            @endcan

            @can('mantenedor de asistentes academicos')
                <x-sidebar.sublink title="Asistentes Académicos" href="{{ route('asistentes-academicos.index') }}"
                    :isActive="request()->routeIs('asistentes-academicos.*')" />
            @endcan

            @if(auth()->user()?->hasAnyRole(['Administrador', 'Supervisor']) || auth()->user()?->can('mantenedor de feriados'))
                <x-sidebar.sublink title="Calendario Académico" href="{{ route('dias-feriados.index') }}"
                    :isActive="request()->routeIs('dias-feriados.*')" />
            @endif

            @can('mantenedor de campus')
                <x-sidebar.sublink title="Campus" href="{{ route('campus.index') }}"
                    :isActive="request()->routeIs('campus.index')" />
            @endcan

            @can('mantenedor de carreras')
                <x-sidebar.sublink title="Carreras" href="{{ route('careers.index') }}"
                    :isActive="request()->routeIs('careers.index')" />
            @endcan

            @can('mantenedor de configuracion')
                <x-sidebar.sublink title="Configuración" href="{{ route('configuracion.index') }}"
                    :isActive="request()->routeIs('configuracion.*')" />
            @endcan

            @hasanyrole('Administrador|Supervisor')
                <x-sidebar.sublink title="Correos Masivos" href="{{ route('correos-masivos.index') }}"
                    :isActive="request()->routeIs('correos-masivos.*')" />
            @endhasanyrole

            @can('mantenedor de escuelas')
                <x-sidebar.sublink title="Escuelas" href="{{ route('escuelas.index') }}"
                    :isActive="request()->routeIs('escuelas.*')" />
            @endcan

            @can('mantenedor de espacios')
                <x-sidebar.sublink title="Espacios" href="{{ route('spaces_index') }}"
                    :isActive="request()->routeIs('spaces_index') || request()->routeIs('spaces.*')" />
            @endcan

            @can('mantenedor de facultades')
                <x-sidebar.sublink title="Facultades" href="{{ route('faculties.index') }}"
                    :isActive="request()->routeIs('faculties.index')" />
            @endcan

            @can('mantenedor de jefes de carrera')
                <x-sidebar.sublink title="Jefes de Carrera" href="{{ route('jefes-carrera.index') }}"
                    :isActive="request()->routeIs('jefes-carrera.*')" />
            @endcan

            @can('mantenedor de mapas')
                <x-sidebar.sublink title="Mapa" href="{{ route('mapas.index') }}"
                    :isActive="request()->routeIs('maps.index')" />
            @endcan

            @can('mantenedor de permisos')
                <x-sidebar.sublink title="Permisos" href="{{ route('permissions.index') }}"
                    :isActive="request()->routeIs('permissions.index')" />
            @endcan

            @can('mantenedor de pisos')
                <x-sidebar.sublink title="Pisos" href="{{ route('floors_index') }}"
                    :isActive="request()->routeIs('floors_index')" />
            @endcan

            @can('mantenedor de profesores')
                <x-sidebar.sublink title="Profesores" href="{{ route('professors.index') }}"
                    :isActive="request()->routeIs('professors.index')" />
            @endcan

            @can('mantenedor de roles')
                <x-sidebar.sublink title="Roles" href="{{ route('roles.index') }}"
                    :isActive="request()->routeIs('roles.index')" />
            @endcan

            @can('mantenedor de sedes')
                <x-sidebar.sublink title="Sedes" href="{{ route('sedes.index') }}"
                    :isActive="request()->routeIs('sedes.index')" />
            @endcan

            @can('mantenedor de universidades')
                <x-sidebar.sublink title="Universidades" href="{{ route('universities.index') }}"
                    :isActive="request()->routeIs('universities.index')" />
            @endcan

            @can('mantenedor de usuarios')
                <x-sidebar.sublink title="Usuarios" href="{{ route('users.index') }}"
                    :isActive="request()->routeIs('users.index')" />
            @endcan

            @can('mantenedor de visitantes')
                <x-sidebar.sublink title="Visitantes" href="{{ route('visitantes.index') }}"
                    :isActive="request()->routeIs('visitantes.index')" />
            @endcan
        </x-sidebar.dropdown>
    @endcanany

    @role('Auxiliar')
    <x-sidebar.dropdown title="Visualizador" :active="Str::startsWith(request()->route()->uri(), 'universidades')">
        <x-slot name="icon">
            <x-icons.university class="flex-shrink-0 w-6 h-6" aria-hidden="true" />
        </x-slot>
        <x-sidebar.sublink title="Mapa" href="{{ route('mapas.index') }}"
            :isActive="request()->routeIs('maps.index')" />
    </x-sidebar.dropdown>
    @endrole
    @endif
</nav>
