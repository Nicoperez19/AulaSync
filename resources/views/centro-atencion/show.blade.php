<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 pr-6 md:flex-row md:items-center md:justify-between">
            <div class="flex items-center gap-3 min-w-0">
                <div class="p-2 rounded-xl bg-light-cloud-blue shrink-0">
                    <i class="text-2xl text-white fas fa-ticket-alt" aria-hidden="true"></i>
                </div>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2 mb-0.5">
                        <span class="font-mono text-xs text-gray-400">#{{ $ticket->id }}</span>
                        @php $sc = $ticket->statusColor(); @endphp
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium
                            {{ $sc === 'blue' ? 'bg-blue-100 text-blue-700' : ($sc === 'yellow' ? 'bg-yellow-100 text-yellow-700' : 'bg-green-100 text-green-700') }}">
                            <span class="w-1.5 h-1.5 rounded-full {{ $sc === 'blue' ? 'bg-blue-500' : ($sc === 'yellow' ? 'bg-yellow-500' : 'bg-green-500') }}"></span>
                            {{ $ticket->statusLabel() }}
                        </span>
                        @php $pc = $ticket->priorityColor(); @endphp
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium
                            {{ $pc === 'red' ? 'bg-red-100 text-red-700' : ($pc === 'yellow' ? 'bg-yellow-100 text-yellow-700' : 'bg-gray-100 text-gray-600') }}">
                            {{ $ticket->priorityLabel() }}
                        </span>
                        <span class="inline-flex items-center rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">{{ $ticket->categoryLabel() }}</span>
                    </div>
                    <h2 class="text-2xl font-bold leading-tight text-gray-800 truncate">{{ $ticket->title }}</h2>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                <x-back-button :href="$isTecnico ? route('soporte.index') : route('soporte.contactar')" />
            </div>
        </div>
    </x-slot>

    <div class="pb-10">
        @if(session('success'))
            <div class="mb-4 flex items-center gap-3 p-4 bg-green-50 border border-green-200 rounded-lg text-green-800">
                <i class="fas fa-check-circle text-green-500"></i>
                {{ session('success') }}
            </div>
        @endif
        @if(session('error'))
            <div class="mb-4 flex items-center gap-3 p-4 bg-red-50 border border-red-200 rounded-lg text-red-800">
                <i class="fas fa-exclamation-circle text-red-500"></i>
                {{ session('error') }}
            </div>
        @endif

        {{-- Resumen en un solo lugar, antes de la conversación y las acciones --}}
        <section class="mb-5 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5">
            <h3 class="mb-4 flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-gray-500">
                <i class="fas fa-circle-info text-[#950101]"></i>Resumen del ticket #{{ $ticket->id }}
            </h3>
            <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="min-w-0 rounded-xl bg-gray-50 p-3">
                    <dt class="text-[11px] font-semibold uppercase tracking-wide text-gray-400">Solicitante</dt>
                    <dd class="mt-1 truncate text-sm font-semibold text-gray-800">{{ $ticket->user?->name ?? 'Usuario desconocido' }}</dd>
                </div>
                <div class="min-w-0 rounded-xl bg-gray-50 p-3">
                    <dt class="text-[11px] font-semibold uppercase tracking-wide text-gray-400">Creado</dt>
                    <dd class="mt-1 text-sm font-semibold text-gray-800">{{ $ticket->created_at->format('d/m/Y H:i') }}</dd>
                </div>
                <div class="min-w-0 rounded-xl bg-gray-50 p-3">
                    <dt class="text-[11px] font-semibold uppercase tracking-wide text-gray-400">Asignado a</dt>
                    <dd class="mt-1 truncate text-sm font-semibold text-gray-800">{{ $ticket->assignedTo?->name ?? 'Sin asignar' }}</dd>
                </div>
                <div class="min-w-0 rounded-xl bg-gray-50 p-3">
                    <dt class="text-[11px] font-semibold uppercase tracking-wide text-gray-400">Última actividad</dt>
                    <dd class="mt-1 text-sm font-semibold text-gray-800">{{ $ticket->updated_at->diffForHumans() }}</dd>
                </div>
            </dl>
            @if($ticket->closed_at)
                <p class="mt-3 text-xs text-gray-500"><i class="fas fa-lock mr-1"></i>Cerrado el {{ $ticket->closed_at->format('d/m/Y H:i') }}</p>
            @endif
        </section>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

            {{-- ── Columna principal: descripción + conversación ──────────────── --}}
            <div class="lg:col-span-2 space-y-5">

                {{-- Descripción del ticket --}}
                <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100 bg-gray-50">
                        <div class="flex items-center gap-2">
                            <div class="w-8 h-8 bg-blue-100 rounded-full flex items-center justify-center text-sm font-bold text-blue-600">
                                {{ strtoupper(substr($ticket->user?->name ?? 'U', 0, 1)) }}
                            </div>
                            <div>
                                <p class="text-sm font-semibold text-gray-800">{{ $ticket->user?->name ?? 'Usuario desconocido' }}</p>
                                <p class="text-xs text-gray-400">{{ $ticket->created_at->format('d/m/Y H:i') }} · Creó el ticket</p>
                            </div>
                        </div>
                        <span class="text-xs text-gray-400">Descripción inicial</span>
                    </div>
                    <div class="px-5 py-5 sm:px-6 space-y-4">
                        <p class="text-sm text-gray-700 whitespace-pre-wrap leading-relaxed">{{ $ticket->description }}</p>

                        @if(!empty($ticket->attachments))
                            <div class="pt-4 border-t border-gray-100">
                                <p class="text-xs font-semibold uppercase tracking-wide text-gray-400 mb-2.5">
                                    <i class="fas fa-paperclip mr-1"></i> Evidencia adjunta ({{ count($ticket->attachments) }})
                                </p>
                                <div class="flex flex-wrap gap-2.5">
                                    @foreach($ticket->attachments as $index => $file)
                                        <a href="{{ route('soporte.attachment', ['ticket' => $ticket, 'index' => $index]) }}"
                                           target="_blank"
                                           class="inline-flex items-center gap-2 rounded-xl border border-gray-200 bg-gray-50 px-3 py-2 text-xs font-medium text-gray-700 transition hover:border-[#D12420] hover:bg-red-50/40 hover:text-[#D12420]">
                                            <i class="fas {{ str_starts_with($file['mime'] ?? '', 'image/') ? 'fa-image text-blue-500' : 'fa-file-alt text-gray-500' }}"></i>
                                            <span class="max-w-[200px] truncate">{{ $file['name'] ?? 'Archivo' }}</span>
                                            @if(!empty($file['size']))
                                                <span class="text-[11px] text-gray-400">({{ number_format($file['size'] / 1024, 0) }} KB)</span>
                                            @endif
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                </section>

                {{-- Hilo de respuestas --}}
                <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between border-b border-gray-100 bg-gray-50 px-5 py-3.5">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-gray-600">
                            <i class="fas fa-comments mr-2 text-[#950101]"></i>Conversación
                        </h3>
                        <span class="rounded-full bg-white border border-gray-200 px-2.5 py-0.5 text-xs font-semibold text-gray-600">{{ $ticket->replies->count() }} respuestas</span>
                    </div>
                    <div class="p-5 space-y-4 sm:p-6">
                        @forelse($ticket->replies as $reply)
                            <article class="overflow-hidden rounded-xl border border-gray-200 bg-white {{ $reply->is_staff_reply ? 'border-l-4 border-l-[#950101]' : '' }}">
                                <div class="flex items-center justify-between px-4 py-2.5 border-b border-gray-100
                                            {{ $reply->is_staff_reply ? 'bg-blue-50/70' : 'bg-gray-50' }}">
                                    <div class="flex items-center gap-2">
                                        <div class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold
                                                    {{ $reply->is_staff_reply ? 'bg-blue-200 text-blue-700' : 'bg-gray-200 text-gray-600' }}">
                                            {{ strtoupper(substr($reply->user?->name ?? 'U', 0, 1)) }}
                                        </div>
                                        <div>
                                            <p class="text-sm font-semibold text-gray-800 flex items-center gap-1.5">
                                                {{ $reply->user?->name ?? 'Usuario' }}
                                                @if($reply->is_staff_reply)
                                                    <span class="px-1.5 py-0.5 text-[11px] bg-blue-100 text-blue-600 rounded font-medium">Técnico</span>
                                                @endif
                                            </p>
                                            <p class="text-xs text-gray-400">{{ $reply->created_at->format('d/m/Y H:i') }}</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="px-4 py-4">
                                    <p class="text-sm text-gray-700 whitespace-pre-wrap leading-relaxed">{{ $reply->message }}</p>
                                </div>
                            </article>
                        @empty
                            <div class="text-center py-6 text-sm text-gray-400">
                                <i class="fas fa-comments text-2xl mb-2 block text-gray-300"></i>
                                Sin respuestas aún
                            </div>
                        @endforelse
                    </div>
                </section>

                {{-- Formulario de respuesta --}}
                @if(!$ticket->isClosed())
                    <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
                        <h3 class="mb-1 text-sm font-bold text-gray-800">
                            <i class="fas fa-reply mr-2 text-[#950101]"></i>Agregar respuesta
                        </h3>
                        <p class="mb-4 text-xs text-gray-500">La respuesta quedará registrada en el historial del ticket.</p>
                        <form method="POST" action="{{ route('soporte.reply', $ticket) }}">
                            @csrf
                            @if($errors->has('message'))
                                <p class="mb-2 text-xs text-red-600">{{ $errors->first('message') }}</p>
                            @endif
                            <textarea
                                name="message"
                                rows="4"
                                placeholder="{{ $isTecnico ? 'Escribe tu respuesta al usuario...' : 'Agrega información adicional o consulta el estado...' }}"
                                class="w-full px-4 py-2.5 text-sm border {{ $errors->has('message') ? 'border-red-400' : 'border-gray-300' }} rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent resize-none"
                                required
                            >{{ old('message') }}</textarea>
                            <div class="flex items-center justify-between mt-3">
                                <p class="text-xs text-gray-400">Máximo 5000 caracteres</p>
                                <button type="submit"
                                        class="px-5 py-2 bg-blue-600 text-white text-sm font-semibold rounded-lg hover:bg-blue-700 transition-colors">
                                    <i class="fas fa-paper-plane mr-1"></i> Enviar
                                </button>
                            </div>
                        </form>
                    </div>
                @else
                    <div class="text-center py-4 text-sm text-gray-500 bg-white rounded-xl shadow-sm">
                        <i class="fas fa-lock mr-1 text-gray-400"></i>
                        Este ticket está cerrado.
                        <form method="POST" action="{{ route('soporte.reopen', $ticket) }}" class="inline">
                            @csrf
                            <button type="submit" class="ml-2 text-blue-600 underline text-xs hover:text-blue-700">
                                Reabrir ticket
                            </button>
                        </form>
                    </div>
                @endif

            </div>

            {{-- ── Columna lateral: metadatos y acciones ─────────────────────── --}}
            <div class="space-y-5 lg:sticky lg:top-24 lg:self-start">

                {{-- Acciones del técnico --}}
                @if($isTecnico)
                <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                    <h3 class="mb-4 flex items-center gap-2 border-b border-gray-100 pb-3 text-sm font-bold text-gray-800">
                        <i class="fas fa-screwdriver-wrench text-[#950101]"></i>Acciones de soporte
                    </h3>

                    {{-- Cambiar estado --}}
                    <div>
                        <p class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-2">Cambiar estado</p>
                        <form method="POST" action="{{ route('soporte.status', $ticket) }}" class="flex gap-2">
                            @csrf
                            @method('PATCH')
                            <select name="status"
                                    class="flex-1 px-3 py-1.5 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                                <option value="open" {{ $ticket->status === 'open' ? 'selected' : '' }}>Abierto</option>
                                <option value="in_progress" {{ $ticket->status === 'in_progress' ? 'selected' : '' }}>En proceso</option>
                                <option value="closed" {{ $ticket->status === 'closed' ? 'selected' : '' }}>Cerrado</option>
                            </select>
                            <button type="submit"
                                    class="px-3 py-1.5 bg-gray-700 text-white text-xs font-medium rounded-lg hover:bg-gray-800 transition-colors">
                                OK
                            </button>
                        </form>
                    </div>

                    {{-- Asignar técnico --}}
                    @if($tecnicos->isNotEmpty())
                    <div>
                        <p class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-2">Asignar a</p>
                        <form method="POST" action="{{ route('soporte.assign', $ticket) }}" class="flex gap-2">
                            @csrf
                            @method('PATCH')
                            <select name="assigned_to"
                                    class="flex-1 px-3 py-1.5 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                                <option value="">Sin asignar</option>
                                @foreach($tecnicos as $t)
                                    <option value="{{ $t->run }}" {{ $ticket->assigned_to === $t->run ? 'selected' : '' }}>
                                        {{ $t->name }}
                                    </option>
                                @endforeach
                            </select>
                            <button type="submit"
                                    class="px-3 py-1.5 bg-gray-700 text-white text-xs font-medium rounded-lg hover:bg-gray-800 transition-colors">
                                OK
                            </button>
                        </form>
                    </div>
                    @endif
                </div>
                @endif

                {{-- Acción: cerrar ticket (dueño) --}}
                @if(!$ticket->isClosed() && $ticket->user_id === Auth::id())
                    <div class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
                    <p class="text-xs text-gray-500 mb-2">¿Se resolvió el problema?</p>
                    <form method="POST" action="{{ route('soporte.close', $ticket) }}">
                        @csrf
                        <button type="submit"
                                class="w-full px-4 py-2 text-sm font-medium text-green-700 bg-green-50 border border-green-200 rounded-lg hover:bg-green-100 transition-colors">
                            <i class="fas fa-check mr-1"></i> Marcar como resuelto
                        </button>
                    </form>
                </div>
                @endif

            </div>
        </div>
    </div>
</x-app-layout>
