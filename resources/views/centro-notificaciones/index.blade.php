<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-2 pr-6 md:flex-row md:items-center md:justify-between">
            <div class="flex items-center gap-3">
                <div class="p-2 rounded-xl bg-light-cloud-blue">
                    <i class="text-2xl text-white fa-solid fa-bell"></i>
                </div>
                <div>
                    <h2 class="text-2xl font-bold leading-tight">Centro de Notificaciones</h2>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <x-button variant="back" href="{{ route('dashboard') }}" class="gap-2">
                    Volver
                </x-button>
            </div>
        </div>
    </x-slot>

    <div class="space-y-6">
        <livewire:notificaciones-center />
    </div>
</x-app-layout>
