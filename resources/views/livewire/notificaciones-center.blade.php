<div class="w-full pb-10 space-y-5">
    {{-- ═════════════ NAVPILLS / ESTADÍSTICAS (interactivas al hacer clic, igual que Control Docente) ═════════════ --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        {{-- Todas --}}
        <button type="button" wire:click="$set('estado', '')" wire:key="estado-todas"
            class="text-left stat-card bg-slate-50 hover:bg-slate-100/70 border {{ $estado === '' ? 'border-[#D12420] ring-2 ring-[#D12420]/20' : 'border-[#C0C0C0]' }} rounded-xl p-4 shadow-sm transition cursor-pointer dark:bg-dark-eval-1 dark:hover:bg-dark-eval-2">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-slate-700 dark:text-gray-300 text-xs font-semibold uppercase tracking-wider">Todas las notificaciones</p>
                    <p class="text-3xl font-black text-[#191919] dark:text-white mt-1">{{ $total }}</p>
                </div>
                <div class="p-3 bg-slate-100 dark:bg-dark-eval-3 rounded-lg text-[#D12420]">
                    <i class="fa-solid fa-bell text-xl"></i>
                </div>
            </div>
        </button>

        {{-- Sin leer --}}
        <button type="button" wire:click="$set('estado', 'no_leidas')" wire:key="estado-no_leidas"
            class="text-left stat-card bg-red-50 hover:bg-red-100/70 border {{ $estado === 'no_leidas' ? 'border-red-500 ring-2 ring-red-500/20' : 'border-red-200' }} rounded-xl p-4 shadow-sm transition cursor-pointer dark:bg-red-950/30 dark:hover:bg-red-950/50">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-red-700 dark:text-red-300 text-xs font-semibold uppercase tracking-wider">Sin leer</p>
                    <p class="text-3xl font-black text-red-950 dark:text-red-100 mt-1">{{ $sinLeer }}</p>
                </div>
                <div class="p-3 bg-red-100 dark:bg-red-900/40 rounded-lg text-red-600 dark:text-red-300">
                    <i class="fa-solid fa-envelope text-xl"></i>
                </div>
            </div>
        </button>

        {{-- Leídas --}}
        <button type="button" wire:click="$set('estado', 'leidas')" wire:key="estado-leidas"
            class="text-left stat-card bg-emerald-50 hover:bg-emerald-100/70 border {{ $estado === 'leidas' ? 'border-emerald-500 ring-2 ring-emerald-500/20' : 'border-emerald-200' }} rounded-xl p-4 shadow-sm transition cursor-pointer dark:bg-emerald-950/30 dark:hover:bg-emerald-950/50">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-emerald-700 dark:text-emerald-300 text-xs font-semibold uppercase tracking-wider">Leídas</p>
                    <p class="text-3xl font-black text-emerald-950 dark:text-emerald-100 mt-1">{{ $leidas }}</p>
                </div>
                <div class="p-3 bg-emerald-100 dark:bg-emerald-900/40 rounded-lg text-emerald-600 dark:text-emerald-300">
                    <i class="fa-solid fa-envelope-open text-xl"></i>
                </div>
            </div>
        </button>
    </div>

    {{-- ═════════════ FILTROS Y ACCIONES ═════════════ --}}
    <div class="p-4 sm:p-5 space-y-4 bg-white border border-gray-200 shadow-sm rounded-2xl dark:bg-dark-eval-1 dark:border-gray-700">

        {{-- Fila 1: Título filtros + Acciones masivas --}}
        <div class="flex flex-wrap items-center justify-between gap-3 pb-3.5 border-b border-gray-200 dark:border-gray-700">
            <h3 class="text-sm font-bold text-gray-700 dark:text-gray-200 uppercase tracking-wider flex items-center gap-2">
                <i class="fa-solid fa-filter text-[#950101]"></i> Filtros
            </h3>

            <div class="flex flex-wrap items-center gap-2.5">
                <button type="button" wire:click="marcarTodasComoLeidas" wire:loading.attr="disabled"
                    @disabled($sinLeer === 0)
                    class="inline-flex items-center gap-2 h-9 px-3.5 text-sm font-semibold text-[#D12420] transition bg-red-50/70 border border-red-200 rounded-xl hover:bg-red-100 disabled:opacity-50 disabled:cursor-not-allowed dark:bg-red-900/20 dark:border-red-800 dark:text-red-300">
                    <i class="fa-solid fa-check-double text-xs"></i>
                    <span>Marcar todas como leídas</span>
                    @if ($sinLeer > 0)
                        <span class="px-1.5 py-0.5 text-xs font-bold rounded-full bg-white text-[#D12420] border border-red-200 dark:bg-black/30">{{ $sinLeer }}</span>
                    @endif
                </button>

                <button type="button" wire:click="eliminarLeidas" wire:loading.attr="disabled"
                    wire:confirm="¿Eliminar las {{ $leidas }} notificaciones leídas? Esta acción no se puede deshacer."
                    @disabled($leidas === 0)
                    class="inline-flex items-center gap-2 h-9 px-3.5 text-sm font-semibold text-slate-600 transition bg-white border border-slate-200 rounded-xl hover:bg-slate-50 disabled:opacity-50 disabled:cursor-not-allowed dark:bg-dark-eval-2 dark:border-gray-600 dark:text-gray-300">
                    <i class="fa-regular fa-trash-can text-xs"></i>
                    <span>Eliminar leídas</span>
                    @if ($leidas > 0)
                        <span class="px-1.5 py-0.5 text-xs font-bold rounded-full bg-slate-100 text-slate-700 dark:bg-dark-eval-3 dark:text-gray-200">{{ $leidas }}</span>
                    @endif
                </button>
            </div>
        </div>

        {{-- Fila 2: Búsqueda, Tipo, Rango de Fechas y Atajos --}}
        <div class="flex flex-wrap items-center gap-3">
            <div class="relative flex-1 min-w-[240px]">
                <i class="absolute text-gray-400 -translate-y-1/2 fa-solid fa-magnifying-glass left-3.5 top-1/2 text-sm"></i>
                <input type="search" wire:model.live.debounce.350ms="search"
                    placeholder="Buscar en título, mensaje, sala o profesor..."
                    class="notif-input w-full pl-10" aria-label="Buscar notificaciones">
                <span wire:loading wire:target="search" class="absolute -translate-y-1/2 right-3 top-1/2">
                    <i class="text-gray-400 fa-solid fa-circle-notch fa-spin"></i>
                </span>
            </div>

            <div class="relative min-w-[200px]">
                <i class="absolute text-gray-400 -translate-y-1/2 pointer-events-none fa-solid fa-filter left-3.5 top-1/2 text-xs"></i>
                <select wire:model.live="tipo" class="notif-input w-full pl-9 pr-8" aria-label="Filtrar por tipo">
                    <option value="">Todos los tipos</option>
                    @foreach ($tiposDisponibles as $clave => $etiqueta)
                        <option value="{{ $clave }}">{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span class="text-sm font-semibold text-slate-700 dark:text-gray-300">Fecha:</span>
                <label class="flex items-center gap-1.5 text-sm text-slate-500 dark:text-gray-400">
                    <span>Desde</span>
                    <input type="date" wire:model.live="desde" max="{{ now()->toDateString() }}" class="notif-input">
                </label>
                <label class="flex items-center gap-1.5 text-sm text-slate-500 dark:text-gray-400">
                    <span>Hasta</span>
                    <input type="date" wire:model.live="hasta" max="{{ now()->toDateString() }}" class="notif-input">
                </label>

                <div class="inline-flex items-center gap-1 bg-gray-100 p-1 rounded-xl border border-gray-200 ml-1 dark:bg-dark-eval-3 dark:border-gray-700">
                    @foreach (['hoy' => 'Hoy', '7d' => '7 días', '30d' => '30 días'] as $clave => $texto)
                        <button type="button" wire:click="rangoRapido('{{ $clave }}')"
                            class="px-2.5 py-1 text-xs font-semibold text-gray-600 rounded-lg transition-all duration-200 hover:bg-white hover:text-[#D12420] hover:shadow-sm whitespace-nowrap dark:text-gray-300 dark:hover:bg-dark-eval-2 dark:hover:text-white">
                            {{ $texto }}
                        </button>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Fila 3: Contador de resultados y Limpiar filtros --}}
        <div class="flex flex-wrap items-center justify-between gap-2 pt-0.5">
            <p class="text-xs text-slate-500 dark:text-gray-400" wire:loading.remove wire:target="search,tipo,estado,desde,hasta,rangoRapido,limpiarFiltros">
                Mostrando {{ $mostradas }} de {{ $coincidencias }} {{ $coincidencias === 1 ? 'notificación' : 'notificaciones' }}
                @if ($hayFiltros && $total !== $coincidencias)
                    (de {{ $total }} en total)
                @endif
            </p>

        </div>
    </div>

    {{-- ═════════════ LISTA ═════════════ --}}
    <div class="relative space-y-5" wire:loading.class="opacity-60" wire:target="search,tipo,estado,desde,hasta,rangoRapido,limpiarFiltros">

        @forelse ($grupos as $dia => $items)
            <section wire:key="dia-{{ \Illuminate\Support\Str::slug($dia) }}">
                <h3 class="flex items-center gap-3 mb-2 text-xs font-bold tracking-wider text-gray-500 uppercase dark:text-gray-400">
                    <span>{{ $dia }}</span>
                    <span class="flex-1 h-px bg-gray-200 dark:bg-gray-700"></span>
                    <span class="px-2 py-0.5 text-[11px] bg-gray-200 rounded-full dark:bg-dark-eval-3">{{ $items->count() }}</span>
                </h3>

                <div class="space-y-3">
                    @foreach ($items as $n)
                        @php($m = \App\Models\Notificacion::metaTipo($n->tipo))

                        <article wire:key="n-{{ $n->id }}"
                            class="group relative flex gap-4 p-4 pl-5 overflow-hidden transition border shadow-sm rounded-xl hover:shadow-lg hover:-translate-y-0.5
                                {{ $n->leida
                                    ? 'bg-white border-gray-200 dark:bg-dark-eval-1 dark:border-gray-700'
                                    : 'bg-gradient-to-r from-red-50/80 to-white border-red-200 dark:from-red-900/20 dark:to-dark-eval-1 dark:border-red-900/50' }}">

                            <span class="absolute inset-y-0 left-0 w-1.5 {{ $n->leida ? 'opacity-30' : '' }} notif-barra--{{ $m['color'] }}"></span>

                            <div class="flex items-center justify-center flex-shrink-0 w-12 h-12 text-xl text-white shadow-lg rounded-xl notif-icono--{{ $m['color'] }}">
                                <i class="fa-solid {{ $m['icon'] }}"></i>
                            </div>

                            <div class="flex-1 min-w-0 cursor-pointer" wire:click="abrir({{ $n->id }})">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h4 class="text-base font-bold text-gray-900 dark:text-white {{ $n->leida ? 'font-semibold' : '' }}">
                                        {{ $n->titulo }}
                                    </h4>
                                    @unless ($n->leida)
                                        <span class="px-2 py-0.5 text-[10px] font-black tracking-wide text-white uppercase rounded-full bg-[#D2091E]">Nueva</span>
                                    @endunless
                                    <span class="px-2 py-0.5 text-[11px] font-semibold rounded-full ring-1 notif-chip--{{ $m['color'] }}">{{ $m['label'] }}</span>
                                </div>

                                <p class="mt-1 text-sm text-gray-600 break-words dark:text-gray-300">{{ $n->mensajeFormateado() }}</p>

                                <p class="mt-2 text-xs text-gray-400" title="{{ $n->created_at->format('d-m-Y H:i') }}">
                                    <i class="mr-1 fa-regular fa-clock"></i>
                                    {{ $n->created_at->locale('es')->diffForHumans() }}
                                    · {{ $n->created_at->format('d-m-Y H:i') }}
                                    @if ($n->leida && $n->fecha_lectura)
                                        · <i class="fa-solid fa-check"></i> leída {{ $n->fecha_lectura->locale('es')->diffForHumans() }}
                                    @endif
                                </p>
                            </div>

                            {{-- Acciones por notificación --}}
                            <div class="flex flex-col items-end justify-center flex-shrink-0 gap-1.5 sm:flex-row sm:items-center">
                                <button type="button" wire:click="abrir({{ $n->id }})" title="Abrir"
                                    class="flex items-center justify-center w-9 h-9 text-gray-500 transition rounded-lg hover:text-white hover:bg-[#D2091E] bg-gray-100 dark:bg-dark-eval-3">
                                    <i class="fa-solid fa-arrow-up-right-from-square"></i>
                                </button>

                                @if ($n->leida)
                                    <button type="button" wire:click="marcarComoNoLeida({{ $n->id }})" title="Marcar como no leída"
                                        class="flex items-center justify-center text-gray-500 transition bg-gray-100 rounded-lg w-9 h-9 hover:text-white hover:bg-gray-700 dark:bg-dark-eval-3">
                                        <i class="fa-regular fa-envelope"></i>
                                    </button>
                                @else
                                    <button type="button" wire:click="marcarComoLeida({{ $n->id }})" title="Marcar como leída"
                                        class="flex items-center justify-center text-gray-500 transition bg-gray-100 rounded-lg w-9 h-9 hover:text-white hover:bg-emerald-600 dark:bg-dark-eval-3">
                                        <i class="fa-solid fa-check"></i>
                                    </button>
                                @endif

                                <button type="button" wire:click="eliminar({{ $n->id }})"
                                    wire:confirm="¿Eliminar esta notificación?" title="Eliminar"
                                    class="flex items-center justify-center text-gray-500 transition bg-gray-100 rounded-lg w-9 h-9 hover:text-white hover:bg-red-600 dark:bg-dark-eval-3">
                                    <i class="fa-regular fa-trash-can"></i>
                                </button>
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @empty
            <div class="flex flex-col items-center px-6 py-16 text-center bg-white border border-gray-200 border-dashed rounded-2xl dark:bg-dark-eval-1 dark:border-gray-700">
                @if ($hayFiltros)
                    <div class="flex items-center justify-center w-20 h-20 mb-4 text-3xl text-gray-400 bg-gray-100 rounded-full dark:bg-dark-eval-3">
                        <i class="fa-solid fa-magnifying-glass"></i>
                    </div>
                    <p class="text-lg font-bold text-gray-700 dark:text-gray-200">Sin resultados</p>
                    <p class="mt-1 text-sm text-gray-500">Ninguna notificación coincide con los filtros aplicados.</p>
                    <button type="button" wire:click="limpiarFiltros"
                        class="inline-flex items-center gap-2 px-4 py-2 mt-5 text-sm font-bold text-white rounded-lg bg-[#D2091E] hover:bg-[#B30719]">
                        <i class="fa-solid fa-filter-circle-xmark"></i> Limpiar filtros
                    </button>
                @else
                    <div class="flex items-center justify-center w-20 h-20 mb-4 text-3xl text-gray-300 bg-gray-100 rounded-full dark:bg-dark-eval-3">
                        <i class="fa-solid fa-bell-slash"></i>
                    </div>
                    <p class="text-lg font-bold text-gray-700 dark:text-gray-200">No tienes notificaciones</p>
                    <p class="mt-1 text-sm text-gray-500">Cuando haya avisos nuevos en esta sede, aparecerán aquí.</p>
                @endif
            </div>
        @endforelse

        @if ($mostradas < $coincidencias)
            <div class="flex justify-center pt-1">
                <button type="button" wire:click="mostrarMas" wire:loading.attr="disabled"
                    class="inline-flex items-center gap-2 px-5 py-2.5 text-sm font-bold text-[#D2091E] transition bg-white border-2 border-[#D2091E] rounded-full hover:bg-[#D2091E] hover:text-white dark:bg-dark-eval-1">
                    <i class="fa-solid fa-chevron-down" wire:loading.remove wire:target="mostrarMas"></i>
                    <i class="fa-solid fa-circle-notch fa-spin" wire:loading wire:target="mostrarMas"></i>
                    Mostrar más ({{ $coincidencias - $mostradas }} restantes)
                </button>
            </div>
        @endif
    </div>
</div>
