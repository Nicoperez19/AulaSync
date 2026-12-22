<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-2 pr-6 md:flex-row md:items-center md:justify-between">
            <div class="flex items-center gap-3">
                <div class="p-2 rounded-xl bg-light-cloud-blue">
                    <i class="text-2xl text-white fas fa-ticket-alt" aria-hidden="true"></i>
                </div>
                <div>
                    <h2 class="text-2xl font-bold leading-tight">Nuevo Ticket de Soporte</h2>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <x-button variant="back" href="{{ route('soporte.contactar') }}" class="gap-2">
                    Volver
                </x-button>
            </div>
        </div>
    </x-slot>

    <div class="space-y-6 pb-10">
        <div class="bg-white rounded-2xl border border-gray-200/80 shadow-sm p-6 sm:p-8 dark:bg-dark-eval-1 dark:border-gray-700">

            {{-- Errores --}}
            @if($errors->any())
                <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-xl">
                    <p class="text-sm font-semibold text-red-700 mb-1"><i class="fas fa-exclamation-circle mr-1"></i> Hay errores en el formulario:</p>
                    <ul class="text-sm text-red-600 list-disc list-inside space-y-0.5">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('soporte.store') }}" enctype="multipart/form-data" class="space-y-5">
                @csrf

                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    {{-- Título --}}
                    <div>
                        <label for="title" class="block text-sm font-semibold text-gray-700 dark:text-gray-200 mb-1">
                            Título del problema <span class="text-red-500">*</span>
                        </label>
                        <input
                            type="text"
                            id="title"
                            name="title"
                            value="{{ old('title') }}"
                            placeholder="Ej: No puedo crear una reserva para la Sala A"
                            maxlength="200"
                            class="w-full px-4 py-2.5 text-sm border {{ $errors->has('title') ? 'border-red-400 bg-red-50' : 'border-gray-300' }} rounded-xl focus:ring-2 focus:ring-[#D12420]/30 focus:border-[#D12420] dark:bg-dark-eval-2 dark:border-gray-600 dark:text-white"
                            required
                        >
                        <p class="text-xs text-gray-400 mt-1">Máximo 200 caracteres. Sé descriptivo y concreto.</p>
                    </div>

                    {{-- Tipo de problema --}}
                    <div>
                        <label for="category" class="block text-sm font-semibold text-gray-700 dark:text-gray-200 mb-1">
                            Tipo de problema <span class="text-red-500">*</span>
                        </label>
                        <select id="category" name="category" required
                            class="w-full rounded-xl border {{ $errors->has('category') ? 'border-red-400 bg-red-50' : 'border-gray-300' }} px-4 py-2.5 text-sm focus:border-[#D12420] focus:ring-[#D12420]/30 dark:bg-dark-eval-2 dark:border-gray-600 dark:text-white">
                            <option value="">Selecciona una categoría</option>
                            @foreach($categories as $value => $label)
                                <option value="{{ $value }}" @selected(old('category') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-gray-400">Esto ayuda a clasificar el problema y derivarlo al área correspondiente.</p>
                    </div>
                </div>

                {{-- Descripción --}}
                <div>
                    <label for="description" class="block text-sm font-semibold text-gray-700 dark:text-gray-200 mb-1">
                        Descripción detallada <span class="text-red-500">*</span>
                    </label>
                    <textarea
                        id="description"
                        name="description"
                        rows="6"
                        maxlength="5000"
                        placeholder="Describe el problema con el mayor detalle posible: ¿qué intentabas hacer?, ¿qué pasó?, ¿qué mensaje de error apareció?..."
                        class="w-full px-4 py-2.5 text-sm border {{ $errors->has('description') ? 'border-red-400 bg-red-50' : 'border-gray-300' }} rounded-xl focus:ring-2 focus:ring-[#D12420]/30 focus:border-[#D12420] resize-none dark:bg-dark-eval-2 dark:border-gray-600 dark:text-white"
                        required
                    >{{ old('description') }}</textarea>
                    <p class="text-xs text-gray-400 mt-1">Cuanto más detalle incluyas, más rápido podremos ayudarte.</p>
                </div>

                {{-- Evidencia / Archivos adjuntos --}}
                <div x-data="{ archivos: [] }">
                    <label for="attachments" class="block text-sm font-semibold text-gray-700 dark:text-gray-200 mb-1">
                        Evidencia o archivos adjuntos <span class="text-xs font-normal text-gray-400">(opcional)</span>
                    </label>
                    <label for="attachments"
                        class="flex flex-col items-center justify-center w-full px-4 py-6 border-2 border-dashed {{ $errors->has('attachments') || $errors->has('attachments.*') ? 'border-red-400 bg-red-50/40' : 'border-gray-300 hover:border-[#D12420] bg-gray-50/60 hover:bg-red-50/20' }} rounded-xl cursor-pointer transition-colors dark:bg-dark-eval-2 dark:border-gray-600">
                        <i class="fas fa-cloud-upload-alt text-2xl text-gray-400 mb-2" aria-hidden="true"></i>
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Haz clic para seleccionar archivos o capturas de pantalla</span>
                        <span class="text-xs text-gray-400 mt-1">JPG, PNG, WEBP, PDF, Word, Excel o TXT · Máximo 5 archivos (5 MB c/u)</span>
                        <input
                            id="attachments"
                            name="attachments[]"
                            type="file"
                            multiple
                            accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.txt"
                            class="hidden"
                            @change="archivos = Array.from($event.target.files).map(f => ({ name: f.name, size: (f.size / 1024).toFixed(0) + ' KB' }))"
                        >
                    </label>

                    <template x-if="archivos.length > 0">
                        <ul class="mt-3 space-y-1.5">
                            <template x-for="(archivo, idx) in archivos" :key="idx">
                                <li class="flex items-center justify-between px-3 py-2 text-xs bg-gray-50 border border-gray-200 rounded-lg dark:bg-dark-eval-2 dark:border-gray-600">
                                    <span class="flex items-center gap-2 font-medium text-gray-700 dark:text-gray-200 truncate">
                                        <i class="fas fa-paperclip text-gray-400"></i>
                                        <span x-text="archivo.name" class="truncate"></span>
                                    </span>
                                    <span x-text="archivo.size" class="text-gray-400 shrink-0 ml-2"></span>
                                </li>
                            </template>
                        </ul>
                    </template>
                </div>

                {{-- Botones --}}
                <div class="flex flex-wrap items-center gap-3 pt-2 border-t border-gray-100 dark:border-gray-700">
                    <x-button variant="primary" type="submit" class="gap-2">
                        <i class="fas fa-paper-plane text-xs" aria-hidden="true"></i>
                        <span>Enviar Ticket</span>
                    </x-button>
                    <x-button variant="back" href="{{ route('soporte.contactar') }}">
                        Cancelar
                    </x-button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
