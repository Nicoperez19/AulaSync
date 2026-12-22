<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 pr-6 md:flex-row md:items-center md:justify-between">
            <div class="flex items-center gap-3 min-w-0">
                <div class="p-2 rounded-xl bg-light-cloud-blue shrink-0">
                    <i class="text-2xl text-white fas fa-ticket-alt" aria-hidden="true"></i>
                </div>
                <div class="min-w-0">
                    <h2 class="text-2xl font-bold leading-tight text-gray-800">Ticket #{{ $ticket->id }}</h2>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                <x-back-button :href="$isTecnico ? route('soporte.index') : route('soporte.contactar')" />
            </div>
        </div>
    </x-slot>

    <div class="pb-10">
        @if(session('success'))
            <div class="mb-4 flex items-center gap-3 p-4 bg-green-50 border border-green-200 rounded-xl text-green-800 text-sm">
                <i class="fas fa-check-circle text-green-500"></i>
                {{ session('success') }}
            </div>
        @endif
        @if(session('error'))
            <div class="mb-4 flex items-center gap-3 p-4 bg-red-50 border border-red-200 rounded-xl text-red-800 text-sm">
                <i class="fas fa-exclamation-circle text-red-500"></i>
                {{ session('error') }}
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

            {{-- ── Columna principal: descripción + conversación unificada ──────────────── --}}
            <div class="lg:col-span-2 space-y-5">

                {{-- Card 1: Descripción inicial + Evidencia adjunta --}}
                <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between px-5 py-3.5 border-b border-gray-100 bg-gray-50/70">
                        <div class="flex items-center gap-3">
                            <div class="w-8 h-8 bg-blue-100 rounded-full flex items-center justify-center text-sm font-bold text-blue-600 shrink-0">
                                {{ strtoupper(substr($ticket->user?->name ?? 'U', 0, 1)) }}
                            </div>
                            <div>
                                <p class="text-sm font-semibold text-gray-800 leading-tight">{{ $ticket->user?->name ?? 'Usuario desconocido' }}</p>
                                <p class="text-xs text-gray-400 mt-0.5">{{ $ticket->created_at->format('d/m/Y H:i') }} · Creó el ticket</p>
                            </div>
                        </div>
                        <span class="rounded-lg border border-gray-200 bg-white px-2.5 py-1 text-xs font-medium text-gray-500">Descripción inicial</span>
                    </div>

                    <div class="px-5 py-5 sm:px-6 space-y-5">
                        <p class="text-sm text-gray-700 whitespace-pre-wrap leading-relaxed">{{ $ticket->description }}</p>

                        @if(!empty($ticket->attachments))
                            <div class="pt-4 border-t border-gray-100">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-400 mb-3">
                                    <i class="fas fa-paperclip mr-1"></i> Evidencia adjunta ({{ count($ticket->attachments) }})
                                </p>
                                <div class="space-y-2">
                                    @foreach($ticket->attachments as $index => $file)
                                        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-gray-50/50 px-3.5 py-2.5">
                                            <div class="flex items-center gap-3 min-w-0">
                                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white border border-gray-200 text-gray-500">
                                                    <i class="fas {{ str_starts_with($file['mime'] ?? '', 'image/') ? 'fa-image text-blue-500' : 'fa-file-alt text-gray-500' }}"></i>
                                                </span>
                                                <div class="min-w-0">
                                                    <p class="truncate text-xs font-semibold text-gray-800">{{ $file['name'] ?? 'Archivo' }}</p>
                                                    <p class="text-[11px] text-gray-400">
                                                        {{ str_starts_with($file['mime'] ?? '', 'image/') ? 'Imagen' : 'Archivo' }}
                                                        @if(!empty($file['size']))
                                                            · {{ number_format($file['size'] / 1024, 0) }} KB
                                                        @endif
                                                    </p>
                                                </div>
                                            </div>
                                            <div class="flex items-center gap-1.5 shrink-0">
                                                <a href="{{ route('soporte.attachment', ['ticket' => $ticket, 'index' => $index]) }}"
                                                   target="_blank"
                                                   class="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 transition">
                                                    <i class="far fa-eye text-gray-500"></i>
                                                    <span>Ver</span>
                                                </a>
                                                <a href="{{ route('soporte.attachment', ['ticket' => $ticket, 'index' => $index]) }}"
                                                   download="{{ $file['name'] ?? 'evidencia' }}"
                                                   title="Descargar"
                                                   class="inline-flex items-center justify-center rounded-lg border border-gray-200 bg-white p-1.5 text-xs text-gray-600 hover:bg-gray-50 transition">
                                                    <i class="fas fa-download"></i>
                                                </a>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                </section>

                {{-- Card 2: Conversación + Formulario de respuesta --}}
                <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between border-b border-gray-100 bg-gray-50/70 px-5 py-3.5">
                        <h3 class="flex items-center gap-2 text-sm font-bold text-gray-800">
                            <i class="fas fa-comments text-[#D12420]"></i>
                            <span>Conversación</span>
                        </h3>
                        <span class="rounded-full bg-white border border-gray-200 px-2.5 py-0.5 text-xs font-semibold text-gray-600">{{ $ticket->replies->count() }} {{ $ticket->replies->count() === 1 ? 'respuesta' : 'respuestas' }}</span>
                    </div>

                    <div class="p-5 sm:p-6 space-y-4">
                        @forelse($ticket->replies as $reply)
                            <article class="overflow-hidden rounded-xl border border-gray-200 bg-white {{ $reply->is_staff_reply ? 'border-l-4 border-l-[#D12420]' : '' }}">
                                <div class="flex items-center justify-between px-4 py-2.5 border-b border-gray-100 {{ $reply->is_staff_reply ? 'bg-red-50/40' : 'bg-gray-50' }}">
                                    <div class="flex items-center gap-2">
                                        <div class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold {{ $reply->is_staff_reply ? 'bg-red-100 text-[#D12420]' : 'bg-gray-200 text-gray-600' }}">
                                            {{ strtoupper(substr($reply->user?->name ?? 'U', 0, 1)) }}
                                        </div>
                                        <div>
                                            <p class="text-sm font-semibold text-gray-800 flex items-center gap-1.5">
                                                {{ $reply->user?->name ?? 'Usuario' }}
                                                @if($reply->is_staff_reply)
                                                    <span class="px-1.5 py-0.5 text-[11px] bg-red-100 text-[#D12420] rounded font-semibold">Soporte</span>
                                                @endif
                                            </p>
                                            <p class="text-xs text-gray-400">{{ $reply->created_at->format('d/m/Y H:i') }}</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="px-4 py-3.5">
                                    <p class="text-sm text-gray-700 whitespace-pre-wrap leading-relaxed">{{ $reply->message }}</p>
                                </div>
                            </article>
                        @empty
                            <div class="py-6 text-center">
                                <span class="mx-auto mb-2.5 flex h-11 w-11 items-center justify-center rounded-full bg-gray-100 text-gray-400">
                                    <i class="fas fa-comments text-base"></i>
                                </span>
                                <p class="text-sm font-semibold text-gray-700">Sin respuestas aún</p>
                                <p class="mt-0.5 text-xs text-gray-400">Envía la primera respuesta para iniciar el seguimiento.</p>
                            </div>
                        @endforelse
                    </div>

                    <div class="border-t border-gray-100 p-5 sm:p-6 bg-gray-50/30">
                        @if(!$ticket->isClosed())
                            <form method="POST" action="{{ route('soporte.reply', $ticket) }}">
                                @csrf
                                <textarea
                                    name="message"
                                    rows="4"
                                    placeholder="{{ $isTecnico ? 'Escribe tu respuesta al usuario...' : 'Agrega información adicional o consulta el estado...' }}"
                                    class="w-full px-4 py-3 text-sm bg-white border {{ $errors->has('message') ? 'border-red-400' : 'border-gray-300' }} rounded-xl focus:ring-2 focus:ring-[#D12420]/30 focus:border-[#D12420] resize-none"
                                    required
                                >{{ old('message') }}</textarea>
                                <div class="flex flex-wrap items-center justify-between gap-3 mt-3">
                                    <p class="text-xs text-gray-400">Máx. 5000 caracteres</p>
                                    <button type="submit"
                                            class="inline-flex items-center gap-2 px-4 py-2 bg-[#D12420] text-white text-xs font-semibold rounded-xl hover:bg-[#950101] transition-colors shadow-xs">
                                        <i class="fas fa-paper-plane"></i>
                                        <span>Enviar respuesta</span>
                                    </button>
                                </div>
                            </form>
                        @else
                            <div class="text-center py-2 text-sm text-gray-500">
                                <i class="fas fa-lock mr-1 text-gray-400"></i>
                                Este ticket está cerrado.
                                <form method="POST" action="{{ route('soporte.reopen', $ticket) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="ml-2 text-[#D12420] font-semibold underline text-xs hover:text-[#950101]">
                                        Reabrir ticket
                                    </button>
                                </form>
                            </div>
                        @endif
                    </div>
                </section>

            </div>

            {{-- ── Columna lateral: Acciones de soporte + Detalles del ticket ─────────────────────── --}}
            <div class="space-y-5 lg:sticky lg:top-24 lg:self-start">

                {{-- Card 1: Acciones de soporte --}}
                @if($isTecnico || (!$ticket->isClosed() && $ticket->user_id === Auth::id()))
                    <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm space-y-4">
                        <h3 class="flex items-center gap-2 border-b border-gray-100 pb-3 text-sm font-bold text-gray-800">
                            <i class="fas fa-screwdriver-wrench text-[#D12420]"></i>
                            <span>Acciones de soporte</span>
                        </h3>

                        @if(!$ticket->isClosed() && ($ticket->user_id === Auth::id() || $isTecnico))
                            <form method="POST" action="{{ route('soporte.close', $ticket) }}">
                                @csrf
                                <button type="submit"
                                        class="w-full px-4 py-2 text-xs font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-xl hover:bg-emerald-100 transition-colors">
                                    <i class="fas fa-check mr-1.5"></i> Marcar como resuelto
                                </button>
                            </form>
                        @endif

                        @if($isTecnico)
                            {{-- Estado --}}
                            <div>
                                <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wider mb-1.5">Estado</p>
                                <form method="POST" action="{{ route('soporte.status', $ticket) }}" class="flex gap-2">
                                    @csrf
                                    @method('PATCH')
                                    <select name="status"
                                            class="flex-1 px-3 py-2 text-xs font-medium border border-gray-300 rounded-xl focus:ring-2 focus:ring-[#D12420]/30 focus:border-[#D12420]">
                                        <option value="open" {{ $ticket->status === 'open' ? 'selected' : '' }}>Abierto</option>
                                        <option value="in_progress" {{ $ticket->status === 'in_progress' ? 'selected' : '' }}>En proceso</option>
                                        <option value="closed" {{ $ticket->status === 'closed' ? 'selected' : '' }}>Cerrado</option>
                                    </select>
                                    <button type="submit"
                                            class="px-3.5 py-2 bg-slate-800 text-white text-xs font-semibold rounded-xl hover:bg-slate-900 transition-colors">
                                        OK
                                    </button>
                                </form>
                            </div>

                            {{-- Asignar a --}}
                            @if($tecnicos->isNotEmpty())
                                <div>
                                    <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wider mb-1.5">Asignado a</p>
                                    <form method="POST" action="{{ route('soporte.assign', $ticket) }}" class="flex gap-2">
                                        @csrf
                                        @method('PATCH')
                                        <select name="assigned_to"
                                                class="flex-1 px-3 py-2 text-xs font-medium border border-gray-300 rounded-xl focus:ring-2 focus:ring-[#D12420]/30 focus:border-[#D12420]">
                                            <option value="">Sin asignar</option>
                                            @foreach($tecnicos as $t)
                                                <option value="{{ $t->run }}" {{ $ticket->assigned_to === $t->run ? 'selected' : '' }}>
                                                    {{ $t->name }}
                                                </option>
                                            @endforeach
                                        </select>
                                        <button type="submit"
                                                class="px-3.5 py-2 bg-slate-800 text-white text-xs font-semibold rounded-xl hover:bg-slate-900 transition-colors">
                                            OK
                                        </button>
                                    </form>
                                </div>
                            @endif
                        @endif
                    </section>
                @endif

                {{-- Card 2: Detalles del ticket --}}
                <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-100 bg-gray-50/70 px-5 py-3.5">
                        <h3 class="flex items-center gap-2 text-sm font-bold text-gray-800">
                            <i class="fas fa-circle-info text-gray-500"></i>
                            <span>Detalles del ticket</span>
                        </h3>
                    </div>
                    <dl class="divide-y divide-gray-100 px-5 text-xs">
                        <div class="flex items-center justify-between py-3 gap-2">
                            <dt class="text-gray-400">Solicitante</dt>
                            <dd class="font-semibold text-gray-800 text-right truncate">{{ $ticket->user?->name ?? 'Usuario desconocido' }}</dd>
                        </div>
                        <div class="flex items-center justify-between py-3 gap-2">
                            <dt class="text-gray-400">Creado</dt>
                            <dd class="font-semibold text-gray-800">{{ $ticket->created_at->format('d/m/Y H:i') }}</dd>
                        </div>
                        <div class="flex items-center justify-between py-3 gap-2">
                            <dt class="text-gray-400">Última actividad</dt>
                            <dd class="font-semibold text-gray-800">{{ $ticket->updated_at->diffForHumans() }}</dd>
                        </div>
                        <div class="flex items-center justify-between py-3 gap-2">
                            <dt class="text-gray-400">Categoría</dt>
                            <dd class="font-semibold text-gray-800 text-right">{{ $ticket->categoryLabel() }}</dd>
                        </div>
                        <div class="flex items-center justify-between py-3 gap-2">
                            <dt class="text-gray-400">Prioridad</dt>
                            <dd>
                                @php $pc = $ticket->priorityColor(); @endphp
                                <span class="inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-semibold {{ $pc === 'red' ? 'bg-red-50 text-[#D12420]' : ($pc === 'yellow' ? 'bg-amber-50 text-amber-700' : 'bg-gray-100 text-gray-600') }}">
                                    {{ $ticket->priorityLabel() }}
                                </span>
                            </dd>
                        </div>
                        <div class="flex items-center justify-between py-3 gap-2">
                            <dt class="text-gray-400">Asignado a</dt>
                            <dd class="font-semibold text-gray-800 text-right truncate">{{ $ticket->assignedTo?->name ?? 'Sin asignar' }}</dd>
                        </div>
                        @if($ticket->closed_at)
                            <div class="flex items-center justify-between py-3 gap-2">
                                <dt class="text-gray-400">Cerrado el</dt>
                                <dd class="font-semibold text-gray-800">{{ $ticket->closed_at->format('d/m/Y H:i') }}</dd>
                            </div>
                        @endif
                    </dl>
                </section>

            </div>
        </div>
    </div>
</x-app-layout>
