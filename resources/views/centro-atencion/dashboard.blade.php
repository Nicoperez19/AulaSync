<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex items-center gap-3.5">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[#D12420] text-white shadow-sm">
                    <i class="fas fa-headset text-lg" aria-hidden="true"></i>
                </span>
                <div>
                    <h2 class="text-2xl font-bold text-gray-800 leading-tight">Centro de Atención</h2>
                    <p class="mt-0.5 text-sm text-gray-500">Resumen operativo y seguimiento de soporte.</p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 w-full lg:w-auto">
                <span class="inline-flex items-center gap-2 rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-semibold text-gray-700 shadow-2xs">
                    <i class="fa-regular fa-calendar text-gray-400"></i>
                    <span>{{ $periodoActualLabel }} (18 sem.)</span>
                </span>

                @if($canFilterSede)
                    <form method="GET" action="{{ route('soporte.dashboard') }}" class="inline-flex flex-1 sm:flex-initial items-center">
                        @if($ticketFilter !== 'todos')
                            <input type="hidden" name="ticket_filter" value="{{ $ticketFilter }}">
                        @endif
                        <div class="relative w-full sm:w-auto">
                            <i class="fa-solid fa-location-dot pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs text-gray-400"></i>
                            <select id="id_sede" name="id_sede" x-on:change="$el.form.requestSubmit()"
                                class="w-full sm:w-auto rounded-xl border-gray-200 bg-white py-2 pl-8 pr-8 text-xs font-semibold text-gray-700 shadow-2xs focus:border-[#D12420] focus:ring-[#D12420]">
                                <option value="">Todas las sedes</option>
                                @foreach($sedes as $sede)
                                    <option value="{{ $sede->id_sede }}" @selected((string) request('id_sede') === (string) $sede->id_sede)>{{ $sede->nombre_sede }}</option>
                                @endforeach
                            </select>
                        </div>
                    </form>
                @endif

                <a href="{{ route('soporte.index') }}"
                   class="inline-flex w-full sm:w-auto items-center justify-center gap-2 rounded-xl bg-[#D12420] px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-[#950101]">
                    <i class="fas fa-ticket-alt" aria-hidden="true"></i>
                    <span>Ver todos los tickets</span>
                </a>
            </div>
        </div>
    </x-slot>

    @php
        $totalBase = max(1, (int) $stats['total']);
        $pctOpen = round(($stats['open'] / $totalBase) * 100);
        $pctInProgress = round(($stats['in_progress'] / $totalBase) * 100);
        $pctClosed = round(($stats['closed'] / $totalBase) * 100);

        $ingresados18w = collect($weeklySeries)->sum('ingresados');
        $cerrados18w = collect($weeklySeries)->sum('cerrados');
        $avgMinutes = $reportStats['average_resolution_minutes'] ?? null;
        $avgResLabel = $avgMinutes !== null
            ? intdiv((int) round($avgMinutes), 60) . ' h ' . ((int) round($avgMinutes) % 60) . ' m'
            : 'Sin datos';
    @endphp

    <div class="space-y-5 pb-10">

        {{-- ═════════════ FILA 1: 4 TARJETAS KPI ═════════════ --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            {{-- 1. Pendientes de atención --}}
            <div class="relative overflow-hidden rounded-2xl border border-red-100 bg-gradient-to-br from-red-50/90 to-white p-5 shadow-xs">
                <div class="pointer-events-none absolute -right-6 -top-6 h-24 w-24 rounded-full border-[12px] border-red-100/70"></div>
                <div class="relative">
                    <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-red-100 text-[#D12420]">
                        <i class="fas fa-inbox text-sm" aria-hidden="true"></i>
                    </span>
                    <p class="mt-3 text-xs font-semibold text-[#D12420]">Pendientes de atención</p>
                    <p class="mt-1 text-3xl font-extrabold tracking-tight text-gray-900">{{ $pendingTotal }}</p>
                    <div class="mt-2 flex flex-col gap-0.5">
                        @if($urgentPendingCount > 0)
                            <span class="inline-flex w-fit items-center rounded-md bg-red-100 px-2 py-0.5 text-[11px] font-bold text-[#D12420]">
                                {{ $urgentPendingCount }} {{ $urgentPendingCount === 1 ? 'urgente' : 'urgentes' }} (Alta)
                            </span>
                        @endif
                        <span class="text-xs text-gray-500">Carga activa actual</span>
                    </div>
                </div>
            </div>

            {{-- 2. Abiertos --}}
            <div class="flex flex-col justify-between rounded-2xl border border-gray-200/80 bg-white p-5 shadow-xs">
                <div>
                    <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-blue-50">
                        <span class="h-3 w-3 rounded-full bg-blue-500"></span>
                    </span>
                    <p class="mt-3 text-xs font-semibold text-gray-500">Abiertos</p>
                    <div class="mt-1 flex items-baseline justify-between">
                        <p class="text-3xl font-extrabold tracking-tight text-gray-900">{{ $stats['open'] }}</p>
                        <span class="rounded-md bg-blue-50 px-2 py-0.5 text-xs font-bold text-blue-700">{{ $pctOpen }}%</span>
                    </div>
                </div>
                <div class="mt-3">
                    <div class="h-1.5 w-full overflow-hidden rounded-full bg-gray-100">
                        <div class="h-full rounded-full bg-blue-500" style="width: {{ $pctOpen }}%"></div>
                    </div>
                    <p class="mt-2 text-xs text-gray-400">En espera de atención</p>
                </div>
            </div>

            {{-- 3. En proceso --}}
            <div class="flex flex-col justify-between rounded-2xl border border-gray-200/80 bg-white p-5 shadow-xs">
                <div>
                    <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-amber-50">
                        <span class="h-3 w-3 rounded-full bg-amber-400"></span>
                    </span>
                    <p class="mt-3 text-xs font-semibold text-gray-500">En proceso</p>
                    <div class="mt-1 flex items-baseline justify-between">
                        <p class="text-3xl font-extrabold tracking-tight text-gray-900">{{ $stats['in_progress'] }}</p>
                        <span class="rounded-md bg-amber-50 px-2 py-0.5 text-xs font-bold text-amber-700">{{ $pctInProgress }}%</span>
                    </div>
                </div>
                <div class="mt-3">
                    <div class="h-1.5 w-full overflow-hidden rounded-full bg-gray-100">
                        <div class="h-full rounded-full bg-amber-400" style="width: {{ $pctInProgress }}%"></div>
                    </div>
                    <p class="mt-2 text-xs text-gray-400">Actualmente atendidos</p>
                </div>
            </div>

            {{-- 4. Cerrados --}}
            <div class="flex flex-col justify-between rounded-2xl border border-gray-200/80 bg-white p-5 shadow-xs">
                <div>
                    <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-50">
                        <span class="h-3 w-3 rounded-full bg-emerald-500"></span>
                    </span>
                    <p class="mt-3 text-xs font-semibold text-gray-500">Cerrados</p>
                    <div class="mt-1 flex items-baseline justify-between">
                        <p class="text-3xl font-extrabold tracking-tight text-gray-900">{{ $stats['closed'] }}</p>
                        <span class="rounded-md bg-emerald-50 px-2 py-0.5 text-xs font-bold text-emerald-700">{{ $pctClosed }}%</span>
                    </div>
                </div>
                <div class="mt-3">
                    <div class="h-1.5 w-full overflow-hidden rounded-full bg-gray-100">
                        <div class="h-full rounded-full bg-emerald-500" style="width: {{ $pctClosed }}%"></div>
                    </div>
                    <p class="mt-2 text-xs text-gray-400">Resueltos en el período</p>
                </div>
            </div>
        </div>

        {{-- ═════════════ FILA 2: TICKETS POR ATENDER (MÁX. 6) ═════════════ --}}
        <section class="overflow-hidden rounded-2xl border border-gray-200/80 bg-white shadow-xs">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-4">
                <div>
                    <h3 class="text-base font-bold text-gray-900">Tickets por atender</h3>
                    <p class="mt-0.5 text-xs text-gray-500">Ordenados por prioridad y antigüedad.</p>
                </div>

                <div class="inline-flex flex-wrap items-center gap-1 rounded-xl bg-gray-100 p-1 w-full sm:w-auto" role="group" aria-label="Filtrar tickets por atender">
                    @foreach(['todos' => 'Todos', 'alta' => 'Alta', 'abiertos' => 'Abiertos', 'en_proceso' => 'En proceso'] as $key => $label)
                        <a href="{{ route('soporte.dashboard', array_filter(['id_sede' => $selectedSedeId, 'ticket_filter' => $key === 'todos' ? null : $key])) }}"
                           class="flex-1 sm:flex-initial text-center rounded-lg px-3 py-1 text-xs font-semibold transition {{ $ticketFilter === $key ? 'bg-[#D12420] text-white shadow-2xs' : 'text-gray-600 hover:text-gray-900' }}">
                            {{ $label }}
                        </a>
                    @endforeach
                </div>
            </div>

            @if($tickets->isEmpty())
                <div class="py-12 text-center text-sm text-gray-500">No hay tickets pendientes con este filtro.</div>
            @else
                {{-- Vista móvil / tablet (< md): tarjetas apiladas --}}
                <div class="divide-y divide-gray-100 md:hidden">
                    @foreach($tickets as $ticket)
                        @php
                            $pc = $ticket->priorityColor();
                            $sc = $ticket->statusColor();
                            $sedeNombre = $sedes->firstWhere('id_sede', $ticket->id_sede)?->nombre_sede ?? 'Sin sede';
                        @endphp
                        <div class="p-4 space-y-2.5">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <span class="font-mono text-xs text-gray-400">#TK-{{ $ticket->id }}</span>
                                    <h4 class="font-semibold text-gray-800 text-sm leading-snug">{{ $ticket->title }}</h4>
                                    <p class="text-xs text-gray-400 mt-0.5">{{ $ticket->user?->name ?? 'Usuario' }} · {{ $sedeNombre }}</p>
                                </div>
                                @if($ticket->isOpen())
                                    <a href="{{ route('soporte.show', $ticket) }}"
                                       class="shrink-0 inline-flex items-center rounded-lg border border-red-200 bg-white px-3 py-1.5 text-xs font-semibold text-[#D12420] hover:bg-red-50">
                                        Atender
                                    </a>
                                @else
                                    <a href="{{ route('soporte.show', $ticket) }}"
                                       class="shrink-0 inline-flex items-center rounded-lg border border-gray-200 bg-gray-50 px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-100">
                                        Ver
                                    </a>
                                @endif
                            </div>
                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 font-semibold
                                    {{ $pc === 'red' ? 'bg-red-50 text-[#D12420]' : ($pc === 'yellow' ? 'bg-amber-50 text-amber-700' : 'bg-gray-100 text-gray-600') }}">
                                    {{ $ticket->priorityLabel() }}
                                </span>
                                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 font-semibold
                                    {{ $sc === 'blue' ? 'bg-blue-50 text-blue-700' : ($sc === 'yellow' ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700') }}">
                                    {{ $ticket->statusLabel() }}
                                </span>
                                <span class="text-gray-400">{{ $ticket->categoryLabel() }}</span>
                                <span class="ml-auto text-gray-500 font-medium">{{ $ticket->created_at->locale('es')->diffForHumans(null, true) }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>

                {{-- Vista escritorio (>= md): tabla --}}
                <div class="hidden md:block overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="border-b border-gray-100 bg-gray-50/70">
                            <tr>
                                <th class="px-5 py-3 text-left text-[11px] font-semibold uppercase tracking-wider text-gray-400">Ticket / Asunto</th>
                                <th class="px-4 py-3 text-left text-[11px] font-semibold uppercase tracking-wider text-gray-400">Sede / Tipo</th>
                                <th class="px-4 py-3 text-center text-[11px] font-semibold uppercase tracking-wider text-gray-400">Prioridad</th>
                                <th class="px-4 py-3 text-center text-[11px] font-semibold uppercase tracking-wider text-gray-400">Estado</th>
                                <th class="px-4 py-3 text-right text-[11px] font-semibold uppercase tracking-wider text-gray-400">Espera</th>
                                <th class="px-5 py-3 text-right text-[11px] font-semibold uppercase tracking-wider text-gray-400">Acción</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($tickets as $ticket)
                                @php
                                    $pc = $ticket->priorityColor();
                                    $sc = $ticket->statusColor();
                                    $sedeNombre = $sedes->firstWhere('id_sede', $ticket->id_sede)?->nombre_sede ?? 'Sin sede';
                                @endphp
                                <tr class="transition-colors hover:bg-gray-50/80">
                                    <td class="px-5 py-3.5">
                                        <div class="flex items-center gap-2">
                                            <span class="font-mono text-xs text-gray-400">#TK-{{ $ticket->id }}</span>
                                            <span class="max-w-[300px] truncate font-semibold text-gray-800" title="{{ $ticket->title }}">{{ $ticket->title }}</span>
                                        </div>
                                        <p class="mt-0.5 text-xs text-gray-400">{{ $ticket->user?->name ?? 'Usuario' }}</p>
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <p class="text-xs font-medium text-gray-700">{{ $sedeNombre }}</p>
                                        <p class="text-xs text-gray-400">{{ $ticket->categoryLabel() }}</p>
                                    </td>
                                    <td class="px-4 py-3.5 text-center">
                                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold
                                            {{ $pc === 'red' ? 'bg-red-50 text-[#D12420]' : ($pc === 'yellow' ? 'bg-amber-50 text-amber-700' : 'bg-gray-100 text-gray-600') }}">
                                            {{ $ticket->priorityLabel() }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3.5 text-center">
                                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold
                                            {{ $sc === 'blue' ? 'bg-blue-50 text-blue-700' : ($sc === 'yellow' ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700') }}">
                                            {{ $ticket->statusLabel() }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3.5 text-right text-xs font-medium text-gray-600">
                                        {{ $ticket->created_at->locale('es')->diffForHumans(null, true) }}
                                    </td>
                                    <td class="px-5 py-3.5 text-right">
                                        @if($ticket->isOpen())
                                            <a href="{{ route('soporte.show', $ticket) }}"
                                               class="inline-flex items-center rounded-lg border border-red-200 bg-white px-3 py-1 text-xs font-semibold text-[#D12420] transition hover:bg-red-50">
                                                Atender
                                            </a>
                                        @else
                                            <a href="{{ route('soporte.show', $ticket) }}"
                                               class="inline-flex items-center px-2 py-1 text-xs font-semibold text-gray-600 transition hover:text-gray-900">
                                                Ver
                                            </a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 bg-gray-50/40 px-5 py-3 text-xs">
                <span class="text-gray-500">Mostrando {{ $tickets->count() }} de {{ $pendingTotal }} pendientes</span>
                <a href="{{ route('soporte.index') }}" class="inline-flex items-center gap-1 font-semibold text-[#D12420] hover:text-[#950101]">
                    <span>Abrir bandeja</span>
                    <i class="fas fa-arrow-right text-[10px]" aria-hidden="true"></i>
                </a>
            </div>
        </section>

        {{-- ═════════════ FILA 3: GRÁFICOS OPERATIVOS ═════════════ --}}
        <div class="grid grid-cols-1 gap-5 lg:grid-cols-12" x-data="{ modoEfectividad: 'semanas' }">
            {{-- Efectividad de cierre --}}
            <section class="rounded-2xl border border-gray-200/80 bg-white p-5 shadow-xs lg:col-span-8">
                <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="text-base font-bold text-gray-900">Efectividad de cierre</h3>
                        <p class="mt-0.5 text-xs text-gray-500">{{ $ingresados18w }} ingresados · {{ $cerrados18w }} cerrados · 18 semanas</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <div class="inline-flex rounded-lg bg-gray-100 p-0.5 text-xs">
                            <button type="button" @click="modoEfectividad = 'semanas'; window.actualizarEfectividadChart('semanas')"
                                :class="modoEfectividad === 'semanas' ? 'bg-white text-gray-900 shadow-2xs' : 'text-gray-500'"
                                class="rounded-md px-2.5 py-1 font-semibold transition">18 sem.</button>
                            <button type="button" @click="modoEfectividad = 'meses'; window.actualizarEfectividadChart('meses')"
                                :class="modoEfectividad === 'meses' ? 'bg-white text-gray-900 shadow-2xs' : 'text-gray-500'"
                                class="rounded-md px-2.5 py-1 font-semibold transition">Por mes</button>
                        </div>
                        <div class="flex items-center gap-3 text-xs text-gray-500">
                            <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-xs bg-slate-400"></span>Ingresados</span>
                            <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-emerald-500"></span>Cerrados</span>
                        </div>
                    </div>
                </div>
                <div class="h-48 sm:h-52">
                    <canvas id="efectividadCierreChart"></canvas>
                </div>
            </section>

            {{-- Tiempo de resolución --}}
            <section class="flex flex-col justify-between rounded-2xl border border-gray-200/80 bg-white p-5 shadow-xs lg:col-span-4">
                <div>
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <h3 class="text-base font-bold text-gray-900">Tiempo de resolución</h3>
                            <p class="mt-0.5 text-xs text-gray-500">Promedio de abierto a cerrado</p>
                        </div>
                        <span class="text-lg font-extrabold text-gray-900">{{ $avgResLabel }}</span>
                    </div>
                    <div class="mt-4 h-36">
                        <canvas id="tiempoResolucionChart"></canvas>
                    </div>
                </div>

                <a href="{{ route('soporte.reportes', array_filter(['fecha_inicio' => $fechaInicio->toDateString(), 'fecha_fin' => $fechaFin->toDateString(), 'id_sede' => $selectedSedeId])) }}"
                   class="mt-4 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-slate-100 px-4 py-2.5 text-xs font-semibold text-gray-700 transition hover:bg-slate-200">
                    <span>Ver reportes completos</span>
                    <i class="fas fa-arrow-right text-[10px]" aria-hidden="true"></i>
                </a>
            </section>
        </div>
    </div>

    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof Chart === 'undefined') return;

            const weeklyData = @json($weeklySeries);
            const monthlyData = @json($monthlySeries);

            const ctxEf = document.getElementById('efectividadCierreChart')?.getContext('2d');
            let efChart = null;
            if (ctxEf) {
                efChart = new Chart(ctxEf, {
                    data: {
                        labels: weeklyData.map(d => d.label),
                        datasets: [
                            {
                                type: 'bar',
                                label: 'Ingresados',
                                data: weeklyData.map(d => d.ingresados),
                                backgroundColor: 'rgba(148, 163, 184, 0.75)',
                                borderRadius: 4,
                                barPercentage: 0.65,
                                order: 2
                            },
                            {
                                type: 'line',
                                label: 'Cerrados',
                                data: weeklyData.map(d => d.cerrados),
                                borderColor: '#10B981',
                                backgroundColor: '#10B981',
                                borderWidth: 2,
                                tension: 0.35,
                                pointRadius: 3.5,
                                pointBackgroundColor: '#10B981',
                                pointBorderColor: '#fff',
                                pointBorderWidth: 1.5,
                                order: 1
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: { grid: { display: false }, ticks: { font: { size: 11 }, color: '#64748B' } },
                            y: { beginAtZero: true, ticks: { precision: 0, font: { size: 11 }, color: '#64748B' }, grid: { color: '#F1F5F9' } }
                        }
                    }
                });
            }

            window.actualizarEfectividadChart = function (modo) {
                if (!efChart) return;
                const src = modo === 'meses' ? monthlyData : weeklyData;
                efChart.data.labels = src.map(d => d.label);
                efChart.data.datasets[0].data = src.map(d => d.ingresados);
                efChart.data.datasets[1].data = src.map(d => d.cerrados);
                efChart.update();
            };

            const ctxRes = document.getElementById('tiempoResolucionChart')?.getContext('2d');
            if (ctxRes) {
                new Chart(ctxRes, {
                    type: 'line',
                    data: {
                        labels: weeklyData.map(d => d.label),
                        datasets: [{
                            label: 'Horas prom.',
                            data: weeklyData.map(d => d.avg_horas ?? 0),
                            borderColor: '#6482B9',
                            backgroundColor: 'rgba(100, 130, 185, 0.14)',
                            borderWidth: 2,
                            fill: true,
                            tension: 0.4,
                            pointRadius: 0,
                            pointHoverRadius: 4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: { grid: { display: false }, ticks: { maxTicksLimit: 6, font: { size: 10 }, color: '#94A3B8' } },
                            y: { beginAtZero: true, ticks: { font: { size: 10 }, color: '#94A3B8', callback: v => v + ' h' }, grid: { color: '#F1F5F9' } }
                        }
                    }
                });
            }
        });
    </script>
    @endpush
</x-app-layout>
