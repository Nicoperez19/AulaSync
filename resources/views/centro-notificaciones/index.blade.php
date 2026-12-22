<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-2 pr-6 md:flex-row md:items-center md:justify-between">
            <div class="flex items-center gap-3">
                <div class="p-2 rounded-xl bg-light-cloud-blue">
                    <i class="text-2xl text-white fa-solid fa-bell"></i>
                </div>
                <div>
                    <h2 class="text-2xl font-bold leading-tight">Centro de Notificaciones</h2>
                    <p class="text-sm text-gray-500">Historial completo de avisos: clases no realizadas, reagendamientos y respuestas de Soporte</p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <a href="{{ route('dashboard') }}"
                   class="inline-flex items-center gap-2 px-4 py-2 bg-white hover:bg-slate-50 border border-slate-200 hover:border-slate-300 text-slate-700 text-sm font-semibold rounded-xl shadow-xs transition-colors duration-150">
                    Volver
                </a>
            </div>
        </div>
    </x-slot>

    <div class="space-y-6">
        <livewire:notificaciones-center />
    </div>
</x-app-layout>
