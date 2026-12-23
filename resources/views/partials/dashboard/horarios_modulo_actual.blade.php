<!-- Encabezado unificado: Día/Módulo + Leyenda de Estado + Actualizar -->
<div class="flex flex-col xl:flex-row justify-between items-start xl:items-center gap-3 mb-5 bg-white border border-slate-200/80 px-4 py-3 rounded-2xl shadow-2xs">
    @if($moduloActualNum)
        <div class="flex flex-wrap items-center gap-2.5 text-sm font-bold text-slate-800">
            <i class="fa-regular fa-clock text-slate-600 text-base"></i>
            <span>{{ ucfirst($diaActual) }} · Módulo {{ $moduloActualNum }}</span>
            <span class="px-2.5 py-0.5 text-xs font-semibold text-slate-600 bg-slate-100 rounded-lg">
                {{ substr($moduloActualHorario['inicio'], 0, 5) }} – {{ substr($moduloActualHorario['fin'], 0, 5) }}
            </span>
        </div>
    @else
        <div class="flex items-center gap-2 text-sm font-semibold text-slate-600">
            <i class="fa-regular fa-clock text-slate-400"></i>
            <span>{{ ucfirst($diaActual) }} · Sin módulo activo</span>
        </div>
    @endif

    <div class="flex flex-wrap items-center gap-4 sm:gap-5 w-full xl:w-auto justify-between xl:justify-end">
        <!-- Un solo código de color: Estado -->
        <div class="flex flex-wrap items-center gap-3 sm:gap-4 text-xs text-slate-600">
            <span class="flex items-center gap-1.5">
                <span class="inline-block w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                <span>Disponible</span>
            </span>
            <span class="flex items-center gap-1.5">
                <span class="inline-block w-2.5 h-2.5 rounded-full bg-indigo-600"></span>
                <span>En sala</span>
            </span>
            <span class="flex items-center gap-1.5">
                <span class="inline-block w-2.5 h-2.5 rounded-full bg-amber-500"></span>
                <span>En espera</span>
            </span>
            <span class="flex items-center gap-1.5">
                <span class="inline-block w-2.5 h-2.5 rounded-full bg-blue-500"></span>
                <span>Finalizada</span>
            </span>
            <span class="flex items-center gap-1.5">
                <span class="inline-block w-2.5 h-2.5 rounded-full bg-rose-500"></span>
                <span>Ausente</span>
            </span>
        </div>

        <div class="hidden sm:block w-px h-6 bg-slate-200"></div>

        <!-- Botón Actualizar -->
        <button onclick="cargarHorarioActual()" class="flex items-center gap-2 px-3.5 py-1.5 text-xs font-semibold text-slate-700 bg-white border border-slate-200 rounded-xl hover:bg-slate-50 hover:text-[#D12420] transition-colors duration-200 shadow-2xs shrink-0" id="btn-actualizar">
            <i id="btn-sync-icon" class="fas fa-sync-alt text-slate-500"></i>
            <span>Actualizar</span>
        </button>
    </div>
</div>

@if(!$moduloActualNum)
    <div class="text-slate-500 text-center py-12 bg-white rounded-2xl border border-slate-200/80">
        <i class="far fa-calendar-times text-3xl text-slate-300 mb-2 block"></i>
        <p class="font-medium text-slate-600">No hay módulo actual en este momento.</p>
    </div>
@elseif($asignaciones->isEmpty())
    <div class="text-center text-slate-500 py-12 bg-white rounded-2xl border border-slate-200/80">
        <i class="fas fa-info-circle text-2xl text-slate-300 mb-2 block"></i>
        No hay asignaciones para este módulo.
    </div>
@else
    @php
        $chunks = $asignaciones->chunk(8);
        $totalDisponibles = $asignaciones->filter(fn ($a) => ($a->estado_presencia ?? ($a->profesor_presente ? 'en_sala' : 'ausente')) === 'disponible')->count();
        $pisosUnicos = $asignaciones->map(fn ($a) => $a->espacio->piso->numero_piso ?? null)->filter()->unique();
        $pisoTitulo = $pisosUnicos->count() === 1 ? 'Piso ' . $pisosUnicos->first() : 'Espacios del módulo';
    @endphp

    <div class="relative w-full" id="carousel-container" data-current-slide="0" data-total-slides="{{ $chunks->count() }}">
        <!-- Piso y paginación fuera de las tarjetas -->
        <div class="flex flex-wrap items-center justify-between gap-3 mb-3.5 px-1">
            <div class="flex items-center gap-2.5">
                <h4 class="text-base font-bold text-slate-800">{{ $pisoTitulo }}</h4>
                <span class="px-2.5 py-0.5 text-xs font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200/80 rounded-full">
                    {{ $totalDisponibles }} {{ $totalDisponibles === 1 ? 'disponible' : 'disponibles' }}
                </span>
            </div>

            @if($chunks->count() > 1)
                <div class="flex items-center gap-2.5">
                    <span class="text-xs font-medium text-slate-500">
                        Vista <span id="carousel-page-label">1</span> de {{ $chunks->count() }}
                    </span>
                    <div class="flex items-center gap-1.5">
                        <button onclick="prevSlide()" id="btn-prev" aria-label="Anterior"
                            class="flex items-center justify-center w-8 h-8 bg-white border border-slate-200 rounded-lg text-slate-600 hover:text-[#D12420] hover:border-slate-300 shadow-2xs transition">
                            <i class="fas fa-chevron-left text-xs"></i>
                        </button>
                        <button onclick="nextSlide()" id="btn-next" aria-label="Siguiente"
                            class="flex items-center justify-center w-8 h-8 bg-white border border-slate-200 rounded-lg text-slate-600 hover:text-[#D12420] hover:border-slate-300 shadow-2xs transition">
                            <i class="fas fa-chevron-right text-xs"></i>
                        </button>
                    </div>
                </div>
            @endif
        </div>

        <!-- Viewport del Carousel -->
        <div class="overflow-hidden w-full" id="carousel-viewport">
            <div class="flex transition-transform duration-[1200ms] ease-in-out" id="carousel-slides" style="transform: translateX(0%);">
                @foreach($chunks as $index => $chunk)
                    <div class="w-full flex-shrink-0 pb-1">
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                            @foreach($chunk as $asig)
                                @php
                                    $estadoPres = $asig->estado_presencia ?? ($asig->profesor_presente ? 'en_sala' : 'ausente');
                                    $tipoNombre = $asig->espacio->tipo_espacio ?? 'Otro';
                                    $tipoLower = mb_strtolower($tipoNombre);
                                    $tipoIcon = match (true) {
                                        str_contains($tipoLower, 'laboratorio') => 'fa-flask',
                                        str_contains($tipoLower, 'estudio') => 'fa-book-open',
                                        str_contains($tipoLower, 'auditorio') => 'fa-users',
                                        str_contains($tipoLower, 'aula') || str_contains($tipoLower, 'clase') || str_contains($tipoLower, 'sala') => 'fa-chalkboard',
                                        default => 'fa-cube',
                                    };

                                    $estadoMeta = match ($estadoPres) {
                                        'disponible' => ['bar' => 'bg-emerald-500', 'dot' => 'bg-emerald-500', 'pill' => 'text-emerald-700 bg-emerald-50 border-emerald-200/90', 'label' => 'Disponible'],
                                        'en_sala' => ['bar' => 'bg-indigo-600', 'dot' => 'bg-indigo-600', 'pill' => 'text-indigo-700 bg-indigo-50 border-indigo-200/90', 'label' => 'En sala'],
                                        'finalizada' => ['bar' => 'bg-blue-500', 'dot' => 'bg-blue-500', 'pill' => 'text-blue-700 bg-blue-50 border-blue-200/90', 'label' => 'Finalizada'],
                                        'espera' => ['bar' => 'bg-amber-500', 'dot' => 'bg-amber-500', 'pill' => 'text-amber-700 bg-amber-50 border-amber-200/90', 'label' => 'En espera'],
                                        'proxima' => ['bar' => 'bg-amber-500', 'dot' => 'bg-amber-500 animate-pulse', 'pill' => 'text-amber-800 bg-amber-50 border-amber-300/90', 'label' => 'Próxima'],
                                        'mantencion' => ['bar' => 'bg-slate-400', 'dot' => 'bg-slate-400', 'pill' => 'text-slate-600 bg-slate-100 border-slate-300', 'label' => 'Mantención'],
                                        default => ['bar' => 'bg-rose-500', 'dot' => 'bg-rose-500', 'pill' => 'text-rose-700 bg-rose-50 border-rose-200/90', 'label' => 'Ausente'],
                                    };
                                @endphp
                                <div class="relative bg-white rounded-2xl border border-slate-200/80 px-4 py-3.5 pl-5 flex flex-col justify-between gap-2.5 shadow-2xs hover:shadow-sm transition-all duration-200 overflow-hidden">
                                    <!-- Franja lateral: solo responde al estado -->
                                    <div class="absolute left-0 top-0 bottom-0 w-[4px] {{ $estadoMeta['bar'] }}"></div>

                                    <!-- Línea 1: Código de sala + Badge de estado -->
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="font-bold text-base text-slate-800 leading-none truncate">{{ $asig->espacio->id_espacio }}</span>
                                        <span class="text-[11px] font-semibold border px-2.5 py-0.5 rounded-full flex items-center gap-1.5 shrink-0 {{ $estadoMeta['pill'] }}">
                                            <span class="w-1.5 h-1.5 rounded-full {{ $estadoMeta['dot'] }}"></span>
                                            {{ $estadoMeta['label'] }}
                                        </span>
                                    </div>

                                    <!-- Línea 2: Tipo discreto en gris (o asignatura/docente si está ocupada) -->
                                    @if(in_array($estadoPres, ['disponible', 'mantencion'], true))
                                        <div class="flex items-center gap-2 text-xs text-slate-500 truncate" title="{{ $tipoNombre }}">
                                            <i class="fa-solid {{ $tipoIcon }} text-slate-400 text-[11px] shrink-0"></i>
                                            <span class="truncate">{{ $tipoNombre }}</span>
                                        </div>
                                    @else
                                        <div class="flex items-center gap-2 text-xs text-slate-500 truncate" title="{{ $asig->nombre_asignatura }} · {{ $asig->profesor_name }}">
                                            <i class="fa-regular fa-user text-slate-400 text-[11px] shrink-0"></i>
                                            <span class="truncate">{{ $asig->nombre_asignatura }} · {{ $asig->profesor_name }}</span>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <!-- Indicadores de posición -->
        @if($chunks->count() > 1)
            <div class="flex justify-center items-center gap-2 mt-4" id="carousel-indicators">
                @foreach($chunks as $index => $chunk)
                    <button onclick="goToSlide({{ $index }})" class="h-2 rounded-full transition-all duration-200 {{ $index === 0 ? 'bg-[#D12420] w-6' : 'bg-slate-300 w-2 hover:bg-slate-400' }}" id="indicator-{{ $index }}"></button>
                @endforeach
            </div>
        @endif
    </div>
@endif
