<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 pr-6 md:flex-row md:items-center md:justify-between">
            <div class="flex items-center gap-3 min-w-0">
                <div class="p-2 rounded-xl bg-light-cloud-blue shrink-0">
                    <i class="text-2xl text-white fas fa-comments" aria-hidden="true"></i>
                </div>
                <div class="min-w-0">
                    <h2 class="text-2xl font-bold leading-tight text-gray-800">Ticket #{{ $ticket->id }}</h2>
                    <p class="text-sm text-gray-500 truncate">{{ $ticket->title }}</p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                <x-back-button :href="route('soporte.contactar')" />
            </div>
        </div>
    </x-slot>

    @php
        $sc = $ticket->statusColor();
        $stepLevel = $ticket->isClosed() ? 3 : ($ticket->isInProgress() ? 2 : 1);
    @endphp

    <div class="space-y-5 pb-10">
        @if(session('success'))
            <div class="flex items-center gap-3 p-4 bg-green-50 border border-green-200 rounded-xl text-green-800 text-sm">
                <i class="fas fa-check-circle text-green-500"></i>
                {{ session('success') }}
            </div>
        @endif
        @if(session('error'))
            <div class="flex items-center gap-3 p-4 bg-red-50 border border-red-200 rounded-xl text-red-800 text-sm">
                <i class="fas fa-exclamation-circle text-red-500"></i>
                {{ session('error') }}
            </div>
        @endif

        {{-- ═════════════ CARD 1: RESUMEN + PROGRESO + METADATOS ═════════════ --}}
        <section class="rounded-2xl border border-gray-200 bg-white p-5 sm:p-6 shadow-sm">
            {{-- Título + estado --}}
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="flex items-start gap-3.5 min-w-0">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-red-50 text-[#D12420]">
                        <i class="fas fa-comments text-base"></i>
                    </span>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-lg font-bold text-gray-900">{{ $ticket->title }}</h3>
                            <span class="rounded-md bg-gray-100 px-2 py-0.5 font-mono text-xs font-semibold text-gray-500">#{{ $ticket->id }}</span>
                        </div>
                        <p class="mt-0.5 text-xs text-gray-500">
                            {{ $ticket->categoryLabel() }} · Creado el {{ $ticket->created_at->format('d/m/Y \a \l\a\s H:i') }}
                        </p>
                    </div>
                </div>

                <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold
                    {{ $sc === 'blue' ? 'bg-blue-50 text-blue-700' : ($sc === 'yellow' ? 'bg-amber-50 text-amber-700' : 'bg-slate-100 text-slate-700') }}">
                    <span class="h-1.5 w-1.5 rounded-full {{ $sc === 'blue' ? 'bg-blue-500' : ($sc === 'yellow' ? 'bg-amber-500' : 'bg-slate-500') }}"></span>
                    {{ $ticket->statusLabel() }}
                </span>
            </div>

            {{-- Stepper de 3 pasos --}}
            <div class="mt-7 grid grid-cols-3 items-start">
                {{-- Paso 1: Enviado --}}
                <div class="relative text-center">
                    <div class="absolute left-1/2 top-3.5 h-0.5 w-full {{ $stepLevel >= 2 ? 'bg-emerald-300' : 'bg-gray-200' }}"></div>
                    <span class="relative z-10 mx-auto flex h-7 w-7 items-center justify-center rounded-full bg-emerald-500 text-xs text-white shadow-2xs">
                        <i class="fas fa-check text-[11px]"></i>
                    </span>
                    <p class="mt-2 text-xs font-bold text-gray-800">Enviado</p>
                    <p class="text-[11px] text-gray-400">{{ $ticket->created_at->format('d/m · H:i') }}</p>
                </div>

                {{-- Paso 2: En revisión --}}
                <div class="relative text-center">
                    <div class="absolute left-1/2 top-3.5 h-0.5 w-full border-t-2 border-dashed {{ $stepLevel >= 3 ? 'border-slate-300' : 'border-gray-200' }}"></div>
                    <span class="relative z-10 mx-auto flex h-7 w-7 items-center justify-center rounded-full border-2 text-xs
                        {{ $stepLevel >= 2 ? 'border-amber-400 bg-amber-50 text-amber-600' : 'border-gray-200 bg-white text-gray-300' }}">
                        @if($stepLevel >= 3)
                            <i class="fas fa-check text-[11px] text-emerald-500"></i>
                        @elseif($stepLevel === 2)
                            <i class="fas fa-circle text-[8px]"></i>
                        @endif
                    </span>
                    <p class="mt-2 text-xs font-bold {{ $stepLevel >= 2 ? 'text-gray-800' : 'text-gray-400' }}">En revisión</p>
                    <p class="text-[11px] text-gray-400 truncate px-1">{{ $ticket->assignedTo?->name ?? 'Sin asignar' }}</p>
                </div>

                {{-- Paso 3: Cerrado --}}
                <div class="relative text-center">
                    <span class="relative z-10 mx-auto flex h-7 w-7 items-center justify-center rounded-full border-2 text-xs
                        {{ $ticket->isClosed() ? 'border-slate-700 bg-slate-800 text-white' : 'border-gray-200 bg-white text-gray-300' }}">
                        <i class="fas fa-lock text-[10px]"></i>
                    </span>
                    <p class="mt-2 text-xs font-bold {{ $ticket->isClosed() ? 'text-gray-800' : 'text-gray-400' }}">Cerrado</p>
                    <p class="text-[11px] text-gray-400">
                        {{ $ticket->closed_at ? $ticket->closed_at->locale('es')->diffForHumans() : 'Pendiente' }}
                    </p>
                </div>
            </div>

            {{-- Metadatos en 4 columnas --}}
            <dl class="mt-6 grid grid-cols-2 gap-4 border-t border-gray-100 pt-4 sm:grid-cols-4 text-xs">
                <div>
                    <dt class="text-gray-400">Categoría</dt>
                    <dd class="mt-0.5 font-semibold text-gray-800">{{ $ticket->categoryLabel() }}</dd>
                </div>
                <div>
                    <dt class="text-gray-400">Responsable</dt>
                    <dd class="mt-0.5 font-semibold text-gray-800 truncate">{{ $ticket->assignedTo?->name ?? 'Sin asignar' }}</dd>
                </div>
                <div>
                    <dt class="text-gray-400">Última actividad</dt>
                    <dd class="mt-0.5 font-semibold text-gray-800">{{ $ticket->updated_at->locale('es')->diffForHumans() }}</dd>
                </div>
                <div>
                    <dt class="text-gray-400">Respuestas</dt>
                    <dd class="mt-0.5 font-semibold text-gray-800">{{ $ticket->replies->count() }} {{ $ticket->replies->count() === 1 ? 'mensaje' : 'mensajes' }}</dd>
                </div>
            </dl>
        </section>

        {{-- ═════════════ CARD 2: BANNER DE SOLICITUD CERRADA ═════════════ --}}
        @if($ticket->isClosed())
            <section class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-4 shadow-sm">
                <div class="flex items-center gap-3.5">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-500">
                        <i class="fas fa-lock"></i>
                    </span>
                    <div>
                        <p class="text-sm font-bold text-gray-800">Esta solicitud está cerrada</p>
                        <p class="text-xs text-gray-500">Ya no admite nuevos mensajes. Si el problema continúa, puedes reabrirla para que el equipo la revise.</p>
                    </div>
                </div>
                <form method="POST" action="{{ route('soporte.reopen', $ticket) }}">
                    @csrf
                    <button type="submit"
                            class="inline-flex items-center justify-center rounded-xl bg-[#D12420] px-4 py-2 text-xs font-semibold text-white shadow-xs transition hover:bg-[#950101]">
                        Reabrir solicitud
                    </button>
                </form>
            </section>
        @endif

        {{-- ═════════════ CARD 3: DETALLE Y SEGUIMIENTO ═════════════ --}}
        <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-100 px-5 py-4 sm:px-6">
                <h3 class="text-sm font-bold text-gray-800">Detalle y seguimiento</h3>
            </div>

            <div class="divide-y divide-gray-100">
                {{-- Solicitud inicial --}}
                <div class="p-5 sm:p-6 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2.5">
                            <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-bold text-blue-600">
                                {{ strtoupper(substr($ticket->user?->name ?? 'U', 0, 1)) }}
                            </div>
                            <span class="text-sm font-semibold text-gray-800">{{ $ticket->user?->name ?? 'Usuario' }}</span>
                            <span class="rounded-md bg-gray-100 px-2 py-0.5 text-[11px] font-medium text-gray-600">Tú</span>
                            <span class="rounded-md border border-gray-200 bg-white px-2 py-0.5 text-[11px] font-medium text-gray-500">Solicitud inicial</span>
                        </div>
                        <span class="text-xs text-gray-400">{{ $ticket->created_at->format('d/m/Y · H:i') }}</span>
                    </div>

                    <p class="pl-10 text-sm text-gray-700 whitespace-pre-wrap leading-relaxed">{{ $ticket->description }}</p>

                    @if(!empty($ticket->attachments))
                        <div class="pl-10 space-y-2">
                            @foreach($ticket->attachments as $index => $file)
                                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-gray-50/50 px-3.5 py-2.5">
                                    <div class="flex items-center gap-3 min-w-0">
                                        @if(str_starts_with($file['mime'] ?? '', 'image/'))
                                            <img src="{{ route('soporte.attachment', ['ticket' => $ticket, 'index' => $index]) }}"
                                                 alt="{{ $file['name'] ?? 'Evidencia' }}"
                                                 class="h-10 w-10 shrink-0 rounded-lg object-cover border border-gray-200 bg-white">
                                        @else
                                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-white border border-gray-200 text-gray-500">
                                                <i class="fas fa-file-alt"></i>
                                            </span>
                                        @endif
                                        <div class="min-w-0">
                                            <p class="text-xs font-semibold text-gray-800">
                                                {{ str_starts_with($file['mime'] ?? '', 'image/') ? 'Imagen adjunta' : 'Archivo adjunto' }}
                                            </p>
                                            <p class="truncate text-xs text-gray-500">
                                                {{ $file['name'] ?? 'Archivo' }}
                                                @if(!empty($file['size']))
                                                    · {{ number_format($file['size'] / 1024, 0) }} KB
                                                @endif
                                            </p>
                                        </div>
                                    </div>
                                    <a href="{{ route('soporte.attachment', ['ticket' => $ticket, 'index' => $index]) }}"
                                       target="_blank"
                                       class="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 transition">
                                        <i class="far fa-eye text-gray-500"></i>
                                        <span>{{ str_starts_with($file['mime'] ?? '', 'image/') ? 'Ver imagen' : 'Ver archivo' }}</span>
                                    </a>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- Respuestas de soporte y conversación --}}
                @if($ticket->replies->isNotEmpty())
                    <div class="p-5 sm:p-6 space-y-4">
                        @foreach($ticket->replies as $reply)
                            <article class="rounded-xl border border-gray-200 p-4 {{ $reply->is_staff_reply ? 'border-l-4 border-l-[#D12420] bg-red-50/20' : 'bg-gray-50/50' }}">
                                <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                                    <div class="flex items-center gap-2">
                                        <div class="flex h-7 w-7 items-center justify-center rounded-full text-xs font-bold {{ $reply->is_staff_reply ? 'bg-red-100 text-[#D12420]' : 'bg-blue-100 text-blue-600' }}">
                                            {{ strtoupper(substr($reply->user?->name ?? 'U', 0, 1)) }}
                                        </div>
                                        <span class="text-sm font-semibold text-gray-800">{{ $reply->user?->name ?? 'Soporte' }}</span>
                                        <span class="rounded-md px-2 py-0.5 text-[11px] font-semibold {{ $reply->is_staff_reply ? 'bg-red-100 text-[#D12420]' : 'bg-gray-100 text-gray-600' }}">
                                            {{ $reply->is_staff_reply ? 'Soporte' : 'Tú' }}
                                        </span>
                                    </div>
                                    <span class="text-xs text-gray-400">{{ $reply->created_at->format('d/m/Y · H:i') }}</span>
                                </div>
                                <p class="pl-9 text-sm text-gray-700 whitespace-pre-wrap leading-relaxed">{{ $reply->message }}</p>
                            </article>
                        @endforeach
                    </div>
                @else
                    <div class="px-5 py-5 text-center text-xs text-gray-400">
                        <i class="far fa-comment-dots mr-1"></i>
                        {{ $ticket->isClosed() ? 'No hubo respuestas de soporte antes del cierre de esta solicitud.' : 'Aún no hay respuestas de soporte. Puedes enviar un mensaje abajo para continuar el seguimiento.' }}
                    </div>
                @endif

                {{-- Formulario para continuar conversación cuando está abierta --}}
                @if(!$ticket->isClosed())
                    <div class="p-5 sm:p-6 bg-gray-50/30">
                        <form method="POST" action="{{ route('soporte.reply', $ticket) }}" x-data="{ count: {{ mb_strlen(old('message', '')) }} }">
                            @csrf
                            <textarea
                                name="message"
                                rows="3"
                                maxlength="5000"
                                @input="count = $el.value.length"
                                placeholder="Escribe un mensaje para continuar la conversación con soporte..."
                                class="w-full px-4 py-3 text-sm bg-white border {{ $errors->has('message') ? 'border-red-400' : 'border-gray-300' }} rounded-xl focus:ring-2 focus:ring-[#D12420]/30 focus:border-[#D12420] resize-none"
                                required
                            >{{ old('message') }}</textarea>
                            <div class="flex flex-wrap items-center justify-between gap-3 mt-3">
                                <p class="text-xs text-gray-400"><span x-text="count">0</span> / 5000 caracteres</p>
                                <button type="submit"
                                        class="inline-flex items-center gap-2 px-4 py-2 bg-[#D12420] text-white text-xs font-semibold rounded-xl hover:bg-[#950101] transition-colors shadow-xs">
                                    <i class="fas fa-paper-plane"></i>
                                    <span>Enviar mensaje</span>
                                </button>
                            </div>
                        </form>
                    </div>
                @endif
            </div>
        </section>
    </div>
</x-app-layout>
