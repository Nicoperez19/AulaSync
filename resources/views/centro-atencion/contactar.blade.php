<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-4">
                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-light-cloud-blue text-white shadow-sm">
                    <i class="fas fa-headset text-xl" aria-hidden="true"></i>
                </span>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-light-cloud-blue">Contactar Soporte</p>
                    <h2 class="text-2xl font-bold text-gray-800">Mis solicitudes de soporte</h2>
                    <p class="mt-0.5 text-sm text-gray-500">Consulta el estado de tus solicitudes de soporte</p>
                </div>
            </div>
            @if(!$isTecnico)
                <a href="{{ route('soporte.create') }}"
                   class="inline-flex items-center justify-center gap-2 rounded-lg bg-red-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-red-700">
                    <i class="fas fa-plus" aria-hidden="true"></i>
                    Nuevo Ticket
                </a>
            @endif
        </div>
    </x-slot>

    <div class="space-y-4 pb-8">
        @if(session('success'))
            <div class="flex items-center gap-3 p-4 bg-green-50 border border-green-200 rounded-lg text-green-800">
                <i class="fas fa-check-circle text-green-500"></i>
                {{ session('success') }}
            </div>
        @endif
        @if(session('error'))
            <div class="flex items-center gap-3 p-4 bg-red-50 border border-red-200 rounded-lg text-red-800">
                <i class="fas fa-exclamation-circle text-red-500"></i>
                {{ session('error') }}
            </div>
        @endif

        {{-- Distribución de solicitudes por estado --}}
        <section class="rounded-2xl border border-gray-100 bg-white p-4 shadow-sm sm:p-5" aria-label="Gráfico de columnas de solicitudes por estado">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Estado actual</p>
                    <h3 class="mt-1 text-lg font-bold text-gray-800">Estado de mis tickets</h3>
                    <p class="mt-1 text-sm text-gray-500">Distribución de tus solicitudes de soporte</p>
                </div>
                <span class="inline-flex items-center justify-center rounded-lg bg-blue-100 px-3 py-1.5 text-xs font-medium text-blue-700">{{ $chartTotal }} en total</span>
            </div>
            <div class="mt-3 grid grid-cols-3 gap-4 px-2" role="img" aria-label="{{ $chartTotal }} solicitudes: {{ $stats['open'] }} abiertas, {{ $stats['in_progress'] }} en proceso y {{ $stats['closed'] }} cerradas">
                @foreach($statusRows as $status)
                    <div class="min-w-0 text-center">
                        <div class="flex h-28 flex-col items-center justify-end border-b border-gray-200">
                            <span class="mb-2 text-sm font-bold text-gray-800">{{ $status['value'] }}</span>
                            <div class="w-full max-w-20 rounded-t-lg transition-all" style="height: {{ $status['height'] }}%; min-height: {{ $status['value'] ? '8px' : '0' }}; background-color: {{ $status['color'] }}" aria-hidden="true"></div>
                        </div>
                        <span class="mt-2 block text-xs font-medium text-gray-600">{{ $status['label'] }}</span>
                        <span class="mt-0.5 block text-[11px] text-gray-400">{{ $status['percent'] }}%</span>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Filtros --}}
        <div class="bg-white rounded-xl shadow-sm p-4">
            <form method="GET" action="{{ route('soporte.contactar') }}" class="flex flex-wrap gap-3 items-end">
                <div class="flex-1 min-w-[180px]">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Buscar</label>
                    <input type="text" name="search" value="{{ request('search') }}" x-on:input.debounce.500ms="$el.form.requestSubmit()"
                           placeholder="Título o descripción..."
                           class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-light-cloud-blue focus:border-transparent">
                </div>
                <div class="min-w-[140px]">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Estado</label>
                    <select name="status" x-on:change="$el.form.requestSubmit()" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-light-cloud-blue">
                        <option value="">Todos</option>
                        <option value="open" {{ request('status') === 'open' ? 'selected' : '' }}>Abierto</option>
                        <option value="in_progress" {{ request('status') === 'in_progress' ? 'selected' : '' }}>En proceso</option>
                        <option value="closed" {{ request('status') === 'closed' ? 'selected' : '' }}>Cerrado</option>
                    </select>
                </div>
                <div class="min-w-[140px]">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Prioridad</label>
                    <select name="priority" x-on:change="$el.form.requestSubmit()" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-light-cloud-blue">
                        <option value="">Todas</option>
                        <option value="high" {{ request('priority') === 'high' ? 'selected' : '' }}>Alta</option>
                        <option value="medium" {{ request('priority') === 'medium' ? 'selected' : '' }}>Media</option>
                        <option value="low" {{ request('priority') === 'low' ? 'selected' : '' }}>Baja</option>
                    </select>
                </div>
                <div class="flex gap-2">
                    @if(request()->hasAny(['search','status','priority']))
                        <a href="{{ route('soporte.contactar') }}"
                           class="px-4 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors">
                            Limpiar
                        </a>
                    @endif
                </div>
            </form>
        </div>

        {{-- Tabla de solicitudes propias --}}
        <div class="bg-white rounded-xl shadow-sm overflow-hidden">
            @if($tickets->isEmpty())
                <div class="py-16 text-center">
                    <i class="fas fa-ticket-alt text-4xl text-gray-300 mb-4 block"></i>
                    <p class="text-gray-500 font-medium">No tienes solicitudes de soporte</p>
                    @if(!$isTecnico)
                        <p class="text-sm text-gray-400 mt-1">
                            ¿Necesitas ayuda?
                            <a href="{{ route('soporte.create') }}" class="text-light-cloud-blue underline">Crea un nuevo ticket</a>
                        </p>
                    @endif
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-[#950101] text-white border-b border-[#7B0101]">
                            <tr>
                                <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wide">#</th>
                                <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wide">Título</th>
                                <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wide">Tipo de problema</th>
                                <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wide">Prioridad</th>
                                <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wide">Estado</th>
                                <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wide">Respuestas</th>
                                <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wide">Fecha</th>
                                <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wide">Acción</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($tickets as $ticket)
                                @php
                                    $pc = $ticket->priorityColor();
                                    $sc = $ticket->statusColor();
                                @endphp
                                <tr class="hover:bg-gray-50 transition-colors {{ $ticket->isClosed() ? 'opacity-75' : '' }}">
                                    <td class="px-4 py-3 text-center font-mono text-gray-400 text-xs">#{{ $ticket->id }}</td>
                                    <td class="px-4 py-3 text-center">
                                        <p class="mx-auto max-w-[240px] truncate font-medium text-gray-800" title="{{ $ticket->title }}">{{ $ticket->title }}</p>
                                        <p class="mx-auto max-w-[240px] truncate text-xs text-gray-400">{{ Str::limit($ticket->description, 60) }}</p>
                                    </td>
                                    <td class="px-4 py-3 text-center text-xs text-gray-600">{{ $ticket->categoryLabel() }}</td>
                                    <td class="px-4 py-3 text-center">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium
                                            {{ $pc === 'red' ? 'bg-red-100 text-red-700' : ($pc === 'yellow' ? 'bg-yellow-100 text-yellow-700' : 'bg-gray-100 text-gray-600') }}">
                                            {{ $ticket->priorityLabel() }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium
                                            {{ $sc === 'blue' ? 'bg-blue-100 text-blue-700' : ($sc === 'yellow' ? 'bg-yellow-100 text-yellow-700' : 'bg-green-100 text-green-700') }}">
                                            <span class="w-1.5 h-1.5 rounded-full {{ $sc === 'blue' ? 'bg-blue-500' : ($sc === 'yellow' ? 'bg-yellow-500' : 'bg-green-500') }}"></span>
                                            {{ $ticket->statusLabel() }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-gray-100 text-gray-600 text-xs font-bold">{{ $ticket->replies->count() }}</span>
                                    </td>
                                    <td class="px-4 py-3 text-center text-xs text-gray-400">{{ $ticket->created_at->diffForHumans() }}</td>
                                    <td class="px-4 py-3 text-center">
                                        <a href="{{ route('soporte.show', $ticket) }}"
                                           class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium text-green-700 bg-green-50 rounded-lg hover:bg-green-100 transition-colors">
                                            <i class="fas fa-eye"></i> Ver estado
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if($tickets->hasPages())
                    <div class="px-4 py-3 border-t border-gray-100">
                        {{ $tickets->links() }}
                    </div>
                @endif
            @endif
        </div>
    </div>
</x-app-layout>
