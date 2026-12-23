<div class="p-6" x-data="{
        pagina: 0,
        paginaAnterior: -1,
        totalPaginas: Math.ceil({{ count($this->getTodosLosEspacios()) }} / 13),
        transicionando: false
    }"
    x-init="
        // Emitir página inicial
        window.dispatchEvent(new CustomEvent('actualizar-pagina', { detail: { pagina: pagina + 1, total: totalPaginas } }));

        // Emitir información de feriado
        window.dispatchEvent(new CustomEvent('actualizar-feriado', {
            detail: {
                esFeriado: {{ $esFeriado ? 'true' : 'false' }},
                nombreFeriado: '{{ $nombreFeriado }}'
            }
        }));

        // Emitir información de periodo no iniciado
        window.dispatchEvent(new CustomEvent('actualizar-periodo', {
            detail: {
                periodoNoIniciado: {{ $periodoNoIniciado ? 'true' : 'false' }},
                nombrePeriodo: '{{ $nombrePeriodo }}'
            }
        }));

        // Animación inicial
        setTimeout(() => {
            const initialPage = document.querySelector('[data-pagina=\'0\']');
            if (initialPage) {
                Array.from(initialPage.querySelectorAll('tbody tr')).forEach((row, idx) => {
                    row.style.opacity = '0';
                    row.style.transform = 'translateX(-100%)';
                    setTimeout(() => {
                        row.style.opacity = '1';
                        row.style.transform = 'translateX(0)';
                    }, idx * 150);
                });
            }
        }, 100);

        // Actualizar página cada 12 segundos con animación
        setInterval(() => {
            if (totalPaginas > 1) {
                paginaAnterior = pagina;
                pagina = (pagina + 1) % totalPaginas;
                window.dispatchEvent(new CustomEvent('actualizar-pagina', { detail: { pagina: pagina + 1, total: totalPaginas } }));
            }
        }, 12000)
    ">

    {{-- Selector de Sedes --}}
    @if ($mostrarSelectorSedes)
        <div class="flex items-center justify-center min-h-96 bg-gradient-to-br from-gray-50 to-gray-100 rounded-lg border-2 border-dashed border-red-300 p-8">
            <div class="text-center max-w-md">
                <div class="mb-6 flex justify-center">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="w-20 h-20 text-red-500">
                        <path fill-rule="evenodd" d="M3 6a3 3 0 0 1 3-3h12a3 3 0 0 1 3 3v12a3 3 0 0 1-3 3H6a3 3 0 0 1-3-3V6Zm4.5 7.5a.75.75 0 0 0-1.5 0v2.25a.75.75 0 0 0 1.5 0v-2.25Zm3.75-1.5a.75.75 0 0 1 .75-.75h2.25a.75.75 0 0 1 .75.75v4.5a.75.75 0 0 1-.75.75h-2.25a.75.75 0 0 1-.75-.75v-4.5Zm4.5 1.5a.75.75 0 0 0-1.5 0v1.5a.75.75 0 0 0 1.5 0v-1.5Z" clip-rule="evenodd" />
                    </svg>
                </div>
                <h2 class="text-2xl font-bold text-gray-800 mb-2">Selecciona una Sede</h2>
                <p class="text-gray-600 mb-6">Elige la sede para visualizar el estado de los espacios en tiempo real</p>
                
                @if (count($tenantsDisponibles) > 0)
                    <div class="grid grid-cols-1 gap-3">
                        @foreach ($tenantsDisponibles as $tenant)
                            <button 
                                wire:click="seleccionarSede({{ $tenant['id'] }})"
                                class="w-full px-6 py-4 bg-white border-2 border-gray-200 rounded-lg hover:border-red-500 hover:bg-red-50 transition-all duration-200 text-left group">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <h3 class="font-semibold text-gray-800 group-hover:text-red-600 text-lg">
                                            {{ $tenant['sede']['nombre_sede'] ?? 'Sede ' . $tenant['name'] }}
                                        </h3>
                                        <p class="text-sm text-gray-500">{{ $tenant['name'] }}</p>
                                    </div>
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-6 h-6 text-gray-400 group-hover:text-red-500 transition-colors">
                                        <path d="M9 5l7 7-7 7"></path>
                                    </svg>
                                </div>
                            </button>
                        @endforeach
                    </div>
                @else
                    <div class="bg-yellow-50 border-l-4 border-yellow-400 p-4 rounded">
                        <p class="text-yellow-800 text-sm">No hay sedes disponibles configuradas en el sistema.</p>
                    </div>
                @endif
            </div>
        </div>
    @elseif (count($pisos) > 0)

        <div class="relative w-full bg-gray-100 rounded-lg shadow-sm border border-gray-300 overflow-hidden">
            @if (count($this->getTodosLosEspacios()) > 0)
                @php $totalPaginas = ceil(count($this->getTodosLosEspacios()) / 13); @endphp
                <table class="w-full table-fixed">
                    <colgroup>
                        <col style="width: 14%">
                        <col style="width: 8%">
                        <col style="width: 32%">
                        <col style="width: 16%">
                        <col style="width: 11%">
                        <col style="width: 9%">
                        <col style="width: 10%">
                    </colgroup>
                    <thead>
                        <tr class="bg-red-600 text-white border-b border-gray-300">
                            <th class="px-3 py-1 text-left text-sm font-semibold uppercase tracking-wider border-r border-gray-300">
                                <i class="fas fa-clock mr-2"></i>Modulo
                            </th>
                            <th class="px-3 py-1 text-left text-sm font-semibold uppercase tracking-wider border-r border-gray-300">
                                <i class="fas fa-door-open mr-2"></i>Espacio
                            </th>
                            <th class="px-3 py-1 text-left text-sm font-semibold uppercase tracking-wider border-r border-gray-300">
                                <i class="fas fa-book mr-2"></i>Clase
                            </th>
                            <th class="px-3 py-1 text-left text-sm font-semibold uppercase tracking-wider border-r border-gray-300">
                                <i class="fas fa-graduation-cap mr-2"></i>Carrera
                            </th>
                            <th class="px-3 py-1 text-left text-sm font-semibold uppercase tracking-wider border-r border-gray-300">
                                <i class="fas fa-users mr-2"></i>Asistencia
                            </th>
                            <th class="px-3 py-1 text-left text-sm font-semibold uppercase tracking-wider border-r border-gray-300">
                                <i class="fas fa-door-open mr-2"></i>Cap. Sala
                            </th>
                            <th class="px-3 py-1 text-left text-sm font-semibold uppercase tracking-wider">
                                <i class="fas fa-circle-info mr-2"></i>Estado
                            </th>
                        </tr>
                    </thead>
                </table>
                <div class="relative">
                    @for ($i = 0; $i < $totalPaginas; $i++)
                        <div x-show="pagina === {{ $i }}"
                             data-pagina="{{ $i }}"
                             x-init="$watch('pagina', value => {
                                 if (value === {{ $i }}) {
                                     $nextTick(() => {
                                         Array.from($el.querySelectorAll('tbody tr')).forEach((row, idx) => {
                                             row.style.opacity = '0';
                                             row.style.transform = 'translateX(-100%)';
                                             setTimeout(() => {
                                                 row.style.opacity = '1';
                                                 row.style.transform = 'translateX(0)';
                                             }, idx * 150);
                                         });
                                     });
                                 }
                             })"
                             x-transition:leave="transition-opacity ease-in-out duration-500 absolute inset-0"
                             x-transition:leave-start="opacity-100"
                             x-transition:leave-end="opacity-0"
                             @transitionstart.self="
                                 if ($event.propertyName === 'opacity' && getComputedStyle($el).opacity === '1') {
                                     Array.from($el.querySelectorAll('tbody tr')).forEach((row, idx) => {
                                         setTimeout(() => {
                                             row.style.transform = 'translateX(150%)';
                                             row.style.opacity = '0';
                                         }, idx * 120);
                                     });
                                 }
                             "
                             class="w-full">
                            <table class="w-full table-fixed">
                                <colgroup>
                                    <col style="width: 14%">
                                    <col style="width: 8%">
                                    <col style="width: 32%">
                                    <col style="width: 16%">
                                    <col style="width: 11%">
                                    <col style="width: 9%">
                                    <col style="width: 10%">
                                </colgroup>
                                <tbody class="divide-y divide-gray-200">
                                @foreach (array_slice($this->getTodosLosEspacios(), $i * 13, 13) as $index => $espacio)
                                    <tr class="{{ $index % 2 === 0 ? 'bg-white' : 'bg-gray-50' }} hover:bg-gray-100 h-10 border-b border-gray-200 transition-all duration-1000 ease-in-out">
                                        <!-- Columna 1: Modulo -->
                                            <td class="px-3 py-1 text-sm align-middle border-r border-gray-200">
                                                @if($espacio['estado'] === 'Disponible' && !empty($espacio['rango_disponibilidad']))
                                                    {{-- Mostrar rango de disponibilidad cuando el espacio está disponible --}}
                                                    <div class="font-medium text-gray-900 text-sm">
                                                        <div class="flex items-center gap-2 text-base font-semibold text-green-600">
                                                            {{ $espacio['rango_disponibilidad']['desde'] }} - {{ $espacio['rango_disponibilidad']['hasta'] }}
                                                        </div>
                                                        <div class="text-gray-600">
                                                            {{ substr($espacio['rango_disponibilidad']['hora_desde'], 0, 5) }} - {{ substr($espacio['rango_disponibilidad']['hora_hasta'], 0, 5) }}
                                                        </div>
                                                    </div>
                                                @elseif(($espacio['tiene_clase'] ?? false) && !empty($espacio['datos_clase']) && !empty($espacio['datos_clase']['modulo_inicio']) && !empty($espacio['datos_clase']['modulo_fin']))
                                                    <div class="font-medium text-gray-900 text-sm">
                                                        <div class="flex items-center gap-2 text-base font-semibold">

                                                           {{ $espacio['datos_clase']['modulo_inicio'] }} - {{ $espacio['datos_clase']['modulo_fin'] }}

                                                        </div>
                                                        <div class="text-gray-600">

                                                            {{ $espacio['datos_clase']['hora_inicio'] ?? '--:--' }} - {{ $espacio['datos_clase']['hora_fin'] ?? '--:--' }}
                                                        </div>
                                                    </div>
                                                @elseif(($espacio['tiene_reserva_profesor'] ?? false) && !empty($espacio['datos_profesor']))
                                                    <div class="font-medium text-gray-900 text-sm">
                                                        <div class="flex items-center gap-2 text-base font-semibold">
                                                            @if(!empty($espacio['datos_profesor']['modulo_inicio']) && !empty($espacio['datos_profesor']['modulo_fin']))
                                                                {{ $espacio['datos_profesor']['modulo_inicio'] }} - {{ $espacio['datos_profesor']['modulo_fin'] }}
                                                            @else
                                                                {{ $this->moduloActual['numero'] ?? '--' }}
                                                            @endif
                                                        </div>
                                                        <div class="text-gray-600">
                                                            {{ isset($espacio['datos_profesor']['hora_inicio']) ? substr($espacio['datos_profesor']['hora_inicio'], 0, 5) : '--:--' }} - {{ isset($espacio['datos_profesor']['hora_salida']) ? substr($espacio['datos_profesor']['hora_salida'], 0, 5) : '--:--' }}
                                                        </div>
                                                    </div>
                                                @elseif(($espacio['tiene_reserva_solicitante'] ?? false) && !empty($espacio['datos_solicitante']))
                                                    <div class="font-medium text-gray-900 text-sm">
                                                        <div class="flex items-center gap-2 text-base font-semibold">
                                                            @if(!empty($espacio['datos_solicitante']['modulo_inicio']) && !empty($espacio['datos_solicitante']['modulo_fin']))
                                                                {{ $espacio['datos_solicitante']['modulo_inicio'] }} - {{ $espacio['datos_solicitante']['modulo_fin'] }}
                                                            @else
                                                                {{ $this->moduloActual['numero'] ?? '--' }}
                                                            @endif
                                                        </div>
                                                        <div class="text-gray-600">
                                                            {{ isset($espacio['datos_solicitante']['hora_inicio']) ? substr($espacio['datos_solicitante']['hora_inicio'], 0, 5) : '--:--' }} - {{ isset($espacio['datos_solicitante']['hora_salida']) ? substr($espacio['datos_solicitante']['hora_salida'], 0, 5) : '--:--' }}
                                                        </div>
                                                    </div>
                                                @elseif(!empty($espacio['proxima_clase']) && is_array($espacio['proxima_clase']))
                                                     <div class="flex items-center gap-2 text-base font-semibold">

                                                           {{ $espacio['proxima_clase']['modulo_inicio'] ?? '--' }} - {{ $espacio['proxima_clase']['modulo_fin'] ?? '--' }}
                                                        </div>
                                                        <div class="text-gray-600">
                                                            {{ $espacio['proxima_clase']['hora_inicio'] ?? '--:--' }} - {{ $espacio['proxima_clase']['hora_fin'] ?? '--:--' }}
                                                        </div>
                                                    </div>
                                                @elseif($this->moduloActual && !empty($this->moduloActual['numero']))
                                                    @if(($this->moduloActual['tipo'] ?? 'modulo') === 'break')
                                                        <span class="text-base font-semibold text-gray-600">
                                                          ------
                                                        </span>
                                                    @else
                                                        <div class="font-medium text-gray-900 text-sm">
                                                            @if(!empty($espacio['rango_disponibilidad']))
                                                                <div class="flex items-center gap-2 text-base font-semibold text-green-600">
                                                                    {{ $espacio['rango_disponibilidad']['desde'] }} - {{ $espacio['rango_disponibilidad']['hasta'] }}
                                                                </div>
                                                                <div class="text-gray-600">
                                                                    {{ substr($espacio['rango_disponibilidad']['hora_desde'], 0, 5) }} - {{ substr($espacio['rango_disponibilidad']['hora_hasta'], 0, 5) }}
                                                                </div>
                                                            @else
                                                                <div class="flex items-center gap-2 text-base font-semibold">
                                                                    {{ $this->moduloActual['numero'] }}
                                                                </div>
                                                                <div class="text-gray-600">
                                                                    {{ substr($this->moduloActual['inicio'], 0, 5) }} - {{ substr($this->moduloActual['fin'], 0, 5) }}
                                                                </div>
                                                            @endif
                                                        </div>
                                                    @endif
                                                @endif
                                            </td>
                                        <!-- Columna 2: Espacio -->
                                        <td class="px-3 py-1 text-sm align-middle border-r border-gray-200">
                                            <div class="font-semibold text-blue-700 text-sm">{{ $espacio['id_espacio'] }}</div>
                                            <div class="text-gray-600 text-xs">{{ $espacio['piso'] ?? 'N/A' }}</div>
                                        </td>
                                        <!-- Columna 3: Estado -->
                                         <td class="px-3 py-1 text-sm align-middle border-r border-gray-200">
                                            @php
                                                $asignatura = $espacio['datos_clase']['nombre_asignatura'] ?? $espacio['proxima_clase']['nombre_asignatura'] ?? null;
                                                $esColaborador = $espacio['datos_clase']['es_colaborador'] ?? false;
                                            @endphp
                                            @if (($espacio['tiene_reserva_solicitante'] ?? false) && !empty($espacio['datos_solicitante']))
                                                <div class="font-medium text-gray-900 text-sm flex items-start justify-between gap-2">
                                                    <div class="flex-1">
                                                        @if(!empty($espacio['datos_solicitante']['nombre_actividad']))
                                                            <div class="font-semibold">{{ $espacio['datos_solicitante']['nombre_actividad'] }}</div>
                                                        @endif
                                                        <div>Solicitante: {{ $espacio['datos_solicitante']['nombre'] ?? 'N/A' }}</div>
                                                        @if(!empty($espacio['datos_solicitante']['descripcion_actividad']))
                                                            <div class="text-xs text-gray-500 truncate" title="{{ $espacio['datos_solicitante']['descripcion_actividad'] }}">{{ Str::limit($espacio['datos_solicitante']['descripcion_actividad'], 50) }}</div>
                                                        @endif
                                                    </div>
                                                    @if($espacio['es_programada'] ?? false)
                                                        <span class="px-2 py-0.5 bg-indigo-200 text-indigo-700 text-xs font-semibold rounded whitespace-nowrap">PROGRAMADO</span>
                                                    @endif
                                                </div>
                                            @elseif (($espacio['tiene_reserva_profesor'] ?? false) && !empty($espacio['datos_profesor']) && !empty($espacio['datos_profesor']['nombre']))
                                                <div class="font-medium text-gray-900 text-sm flex items-start justify-between gap-2">
                                                    <div class="flex-1">
                                                         <div>
                                                             @if(!empty($espacio['datos_profesor']['nombre_actividad']))
                                                                 <span class="font-semibold text-blue-600">{{ $espacio['datos_profesor']['nombre_actividad'] }}</span>
                                                             @elseif(($espacio['datos_profesor']['tipo_reserva'] ?? '') === 'espontanea')
                                                                 <span class="font-semibold text-gray-700">Reserva Espontánea</span>
                                                             @elseif(!empty($espacio['datos_profesor']['codigo_asignatura']) && ($espacio['datos_profesor']['tipo_reserva'] ?? '') === 'clase')
                                                                 <span class="font-semibold">{{ $espacio['datos_profesor']['codigo_asignatura'] }} - </span>
                                                                 {{ $espacio['datos_profesor']['nombre_asignatura'] ?? $asignatura ?? 'Sin asignatura' }}
                                                             @else
                                                                 {{ $espacio['datos_profesor']['nombre_asignatura'] ?? $asignatura ?? 'Sin asignatura' }}
                                                             @endif
                                                         </div>
                                                         <div class="text-xs text-gray-500">
                                                             {{ ($espacio['datos_profesor']['tipo_reserva'] ?? '') === 'espontanea' ? 'Profesor' : 'Prof' }}: {{ $espacio['datos_profesor']['nombre'] ?? 'N/A' }}
                                                         </div>
                                                         @if(!empty($espacio['datos_profesor']['descripcion_actividad']))
                                                             <div class="text-xs text-gray-500 truncate" title="{{ $espacio['datos_profesor']['descripcion_actividad'] }}">{{ Str::limit($espacio['datos_profesor']['descripcion_actividad'], 50) }}</div>
                                                         @endif
                                                    </div>
                                                    @if(!empty($espacio['datos_profesor']['es_programada']))
                                                        <span class="px-2 py-0.5 bg-indigo-200 text-indigo-700 text-xs font-semibold rounded whitespace-nowrap">PROGRAMADO</span>
                                                    @endif
                                                </div>
                                            @elseif (($espacio['tiene_clase'] ?? false) && !empty($espacio['datos_clase']))
                                                @if($esColaborador)
                                                    <!-- Clase Colaboradora: mostrar información básica sin etiqueta temporal -->
                                                    @php
                                                        $tipoClase = $espacio['datos_clase']['tipo_clase'] ?? null;
                                                        $etiquetaConfig = [
                                                            'reforzamiento' => ['bg' => 'bg-orange-200', 'text' => 'text-orange-700', 'label' => 'REFORZAMIENTO'],
                                                            'recuperacion' => ['bg' => 'bg-green-200', 'text' => 'text-green-700', 'label' => 'RECUPERACIÓN'],
                                                            'actividad_externa' => ['bg' => 'bg-sky-200', 'text' => 'text-sky-700', 'label' => 'ACT. EXTERNA'],
                                                            'actividad_interna' => ['bg' => 'bg-indigo-200', 'text' => 'text-indigo-700', 'label' => 'ACT. INTERNA'],
                                                        ];
                                                        $etiqueta = ($tipoClase && $tipoClase !== 'temporal') ? ($etiquetaConfig[$tipoClase] ?? null) : null;
                                                    @endphp
                                                    <div class="font-medium text-gray-900 text-sm flex items-start justify-between gap-2">
                                                        <div class="flex-1">
                                                            <div>{{ $asignatura ?? 'Sin asignatura' }}</div>
                                                            @if(!empty($espacio['datos_clase']['profesor_titular']))
                                                                <div>Prof: {{ $espacio['datos_clase']['profesor_titular'] }}</div>
                                                                <div class="text-xs text-gray-600">Colab: {{ $espacio['datos_clase']['profesor']['name'] ?? 'N/A' }}</div>
                                                            @else
                                                                <div>Prof: {{ $espacio['datos_clase']['profesor']['name'] ?? 'N/A' }}</div>
                                                            @endif
                                                        </div>
                                                        @if(!empty($etiqueta))
                                                            <span class="px-2 py-0.5 {{ $etiqueta['bg'] }} {{ $etiqueta['text'] }} text-xs font-semibold rounded whitespace-nowrap">{{ $etiqueta['label'] }}</span>
                                                        @endif
                                                    </div>
                                                @else
                                                    <!-- Clase Regular -->
                                                    <div class="font-medium text-gray-900 text-sm">
                                                        @if(!empty($espacio['es_recuperacion']) && $espacio['es_recuperacion'])
                                                            <!-- Clase de recuperación con tag a la derecha -->
                                                            <div class="flex items-start justify-between gap-2">
                                                                <div class="flex-1">
                                                                    <div>
                                                                        @if(!empty($espacio['datos_clase']['codigo_asignatura']))
                                                                            <span class="font-semibold">{{ $espacio['datos_clase']['codigo_asignatura'] }} - </span>
                                                                        @endif
                                                                        {{ $asignatura ?? 'Sin asignatura' }}
                                                                    </div>
                                                                    <div>Prof: {{ $espacio['datos_clase']['profesor']['name'] ?? 'N/A' }}</div>
                                                                </div>
                                                                <span class="px-2 py-0.5 bg-green-200 text-green-700 text-xs font-semibold rounded whitespace-nowrap">RECUPERACIÓN</span>
                                                            </div>
                                                        @else
                                                            <!-- Clase normal -->
                                                            <div>
                                                                @if(!empty($espacio['datos_clase']['codigo_asignatura']))
                                                                    <span class="font-semibold ">{{ $espacio['datos_clase']['codigo_asignatura'] }} - </span>
                                                                @endif
                                                                {{ $asignatura ?? 'Sin asignatura' }}
                                                            </div>
                                                            <div>Prof: {{ $espacio['datos_clase']['profesor']['name'] ?? 'N/A' }}</div>
                                                        @endif
                                                    </div>
                                                @endif
                                            @elseif(!empty($espacio['proxima_clase']) && is_array($espacio['proxima_clase']))
                                                <div class="font-medium text-gray-700 text-sm">
                                                    <div>
                                                        @if(!empty($espacio['proxima_clase']['codigo_asignatura']))
                                                            <span class="font-semibold ">{{ $espacio['proxima_clase']['codigo_asignatura'] }} - </span>
                                                        @endif
                                                        Próxima: {{ $asignatura ?? 'Clase programada' }}
                                                    </div>
                                                    <div>Prof: {{ $espacio['proxima_clase']['profesor'] ?? '-' }}</div>
                                                </div>
                                            @elseif($asignatura)
                                                <div class="font-medium text-gray-900 text-sm">
                                                    <div>{{ $asignatura }}</div>
                                                </div>
                                            @else
                                                <span class="text-gray-400 italic text-sm">-</span>
                                            @endif
                                        </td>

                                        <!-- Columna 4: Carrera -->
                                        <td class="px-3 py-1 text-sm align-middle border-r border-gray-200">
                                            @php
                                                $esColaborador = $espacio['datos_clase']['es_colaborador'] ?? false;
                                            @endphp
                                            @if($esColaborador)
                                                <!-- No mostrar carrera para clases colaboradoras -->
                                                <span class="text-gray-400 italic text-sm">-</span>
                                            @elseif(($espacio['tiene_reserva_solicitante'] ?? false) && !empty($espacio['datos_solicitante']))
                                                {{-- Para solicitantes, mostrar tipo de solicitante --}}
                                                <span class="font-medium text-gray-700 text-sm">{{ ucfirst($espacio['datos_solicitante']['tipo_solicitante'] ?? 'Externo') }}</span>
                                            @elseif (($espacio['tiene_reserva_profesor'] ?? false) && !empty($espacio['datos_profesor']['carrera']))
                                                {{-- PRIORIDAD 1: Si hay reserva de profesor activa, mostrar SU carrera (ej: adelantó clase) --}}
                                                <span class="font-medium text-gray-700 text-sm">{{ $espacio['datos_profesor']['carrera'] }}</span>
                                            @elseif (($espacio['tiene_clase'] ?? false) && !empty($espacio['datos_clase']['carrera']))
                                                {{-- PRIORIDAD 2: Si hay clase programada sin reserva activa, mostrar carrera de la planificación --}}
                                                <span class="font-medium text-gray-700 text-sm">{{ $espacio['datos_clase']['carrera'] }}</span>
                                            @else
                                                <span class="text-gray-400 italic text-sm">-</span>
                                            @endif
                                        </td>

                                        <!-- Columna 5: Asistencia (Actual / Total Inscritos) -->
                                        <td class="px-3 py-1 text-sm align-middle border-r border-gray-200">
                                            @php
                                                $asistenciaActual = $espacio['asistencia_actual'] ?? 0;
                                                $totalInscritos = $espacio['total_inscritos'] ?? 0;
                                                $capacidadSala = $espacio['capacidad_maxima'] ?? 0;
                                                
                                                // Calcular porcentaje basado en total inscritos si existe, sino usar capacidad sala
                                                $base = $totalInscritos > 0 ? $totalInscritos : $capacidadSala;
                                                $porcentaje = $base > 0 ? round(($asistenciaActual / $base) * 100) : 0;

                                                // Determinar color según porcentaje de asistencia
                                                $colorClase = '';
                                                if ($porcentaje >= 90) {
                                                    $colorClase = 'text-green-600 font-bold';
                                                } elseif ($porcentaje >= 70) {
                                                    $colorClase = 'text-blue-600 font-semibold';
                                                } elseif ($porcentaje >= 50) {
                                                    $colorClase = 'text-yellow-600 font-medium';
                                                } elseif ($porcentaje > 0) {
                                                    $colorClase = 'text-orange-600';
                                                } else {
                                                    $colorClase = 'text-gray-500';
                                                }
                                            @endphp

                                            @if($totalInscritos > 0 || $asistenciaActual > 0)
                                                <div class="flex flex-col gap-1">
                                                    <div class="{{ $colorClase }} text-sm">
                                                        {{ $asistenciaActual }} / {{ $totalInscritos }}
                                                    </div>
                                                    @if($totalInscritos > 0)
                                                    <div class="w-full bg-gray-200 rounded-full h-2">
                                                        <div class="h-2 rounded-full {{ $porcentaje >= 90 ? 'bg-green-600' : ($porcentaje >= 70 ? 'bg-blue-500' : ($porcentaje >= 50 ? 'bg-yellow-500' : ($porcentaje > 0 ? 'bg-orange-500' : 'bg-gray-400'))) }}"
                                                             style="width: {{ min($porcentaje, 100) }}%"></div>
                                                    </div>
                                                    @endif
                                                </div>
                                            @else
                                                <span class="text-gray-500 text-sm italic">-</span>
                                            @endif
                                        </td>

                                        <!-- Columna 6: Capacidad de la Sala -->
                                        <td class="px-3 py-1 text-sm align-middle border-r border-gray-200">
                                            @if($capacidadSala > 0)
                                                <div class="text-center font-semibold text-gray-800 text-sm">
                                                    {{ $capacidadSala }}
                                                </div>
                                            @else
                                                <span class="text-gray-400 text-sm italic">-</span>
                                            @endif
                                        </td>

                                        <!-- Columna 7: Status -->
                                      <td class="px-3 py-1 text-sm align-middle">
                                            <span class="w-4 h-4 rounded-full {{ $this->getEstadoColor($espacio['estado'], $espacio['tiene_clase'] ?? false, $espacio['tiene_reserva_solicitante'] ?? false, $espacio['tiene_reserva_profesor'] ?? false) }} flex-shrink-0 inline-block mr-2"></span>
                                            <span class="font-medium text-gray-900 text-sm">{{ $espacio['estado'] }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endfor
                </div>
            @else
                <!-- Mensaje cuando hay pisos pero no espacios -->
                <div class="flex items-center justify-center min-h-96 bg-gray-50 p-8">
                    <div class="text-center">
                        <div class="mb-4 flex justify-center">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="w-16 h-16 text-gray-400">
                                <path fill-rule="evenodd" d="M2.25 6a3 3 0 0 1 3-3h13.5a3 3 0 0 1 3 3v12a3 3 0 0 1-3 3H5.25a3 3 0 0 1-3-3V6Zm3.97.97a.75.75 0 1 1 1.06-1.06l2.25 2.25 4.25-4.25a.75.75 0 1 1 1.06 1.06l-4.83 4.83a.75.75 0 0 1-1.06 0L6.22 6.97Z" clip-rule="evenodd" />
                            </svg>
                        </div>
                        <h3 class="text-lg font-semibold text-gray-700 mb-2">No hay espacios registrados en esta sede</h3>
                        <p class="text-gray-600 mb-4">No se encontraron espacios asociados a los pisos de la sede seleccionada.</p>
                    </div>
                </div>
            @endif
        </div>
    @else
        <!-- Mensaje cuando no hay datos -->
        <div class="flex items-center justify-center min-h-96 bg-gray-50 rounded-lg border-2 border-dashed border-gray-300 p-8">
            <div class="text-center">
                <div class="mb-4 flex justify-center">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="w-16 h-16 text-gray-400">
                        <path fill-rule="evenodd" d="M2.25 6a3 3 0 0 1 3-3h13.5a3 3 0 0 1 3 3v12a3 3 0 0 1-3 3H5.25a3 3 0 0 1-3-3V6Zm3.97.97a.75.75 0 1 1 1.06-1.06l2.25 2.25 4.25-4.25a.75.75 0 1 1 1.06 1.06l-4.83 4.83a.75.75 0 0 1-1.06 0L6.22 6.97Z" clip-rule="evenodd" />
                    </svg>
                </div>
                <h3 class="text-lg font-semibold text-gray-700 mb-2">No hay datos disponibles</h3>
                <p class="text-gray-600 mb-4">Intenta recargar la página o selecciona una sede diferente</p>
            </div>
        </div>
    @endif

    <!-- Leyenda de colores -->

    </div>

    <script>
        // Actualizar datos cada 15 segundos para mantenerlo sincronizado en tiempo real
        setInterval(() => {
            @this.actualizarAutomaticamente();
        }, 15000); // 15 segundos

        // [NUEVO] Escuchar cambios en localStorage para sincronizar entre pestañas
        window.addEventListener('storage', (e) => {
            if (e.key === 'reserva_cambiada' || e.key === 'espacio_cambiado') {
                console.log('🔄 Cambio detectado en localStorage, actualizando tablero...');
                @this.actualizarDatos();
            }
        });

        // Refresh completo de página cada hora para limpiar caché
        setTimeout(function() {
            location.reload();
        }, 3600000); // 1 hora = 3600000 milisegundos

        // Escuchar eventos de Livewire para actualizar el feriado cuando se recarguen los datos
        document.addEventListener('livewire:load', function() {
            Livewire.on('datosActualizados', function() {
                window.dispatchEvent(new CustomEvent('actualizar-feriado', {
                    detail: {
                        esFeriado: {{ $esFeriado ? 'true' : 'false' }},
                        nombreFeriado: '{{ $nombreFeriado }}'
                    }
                }));
                
                window.dispatchEvent(new CustomEvent('actualizar-periodo', {
                    detail: {
                        periodoNoIniciado: {{ $periodoNoIniciado ? 'true' : 'false' }},
                        nombrePeriodo: '{{ $nombrePeriodo }}'
                    }
                }));
            });
        });
    </script>
</div>
