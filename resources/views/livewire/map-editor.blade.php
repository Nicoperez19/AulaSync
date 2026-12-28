<div class="py-6">
    <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
        <div class="mb-4">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
                <!-- Universidad -->
                <div>
                    <label class="block mb-1">Universidad</label>
                    <select id="selectedUniversidad" name="selectedUniversidad" class="w-full p-2 border rounded">
                        <option value="">Seleccione</option>
                        @foreach($universidades as $uni)
                            <option value="{{ $uni->id_universidad }}">{{ $uni->nombre_universidad }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- Facultad -->
                <div>
                    <label class="block mb-1">Facultad</label>
                    <select id="selectedFacultad" name="selectedFacultad" class="w-full p-2 border rounded" disabled>
                        <option value="">Seleccione</option>
                    </select>
                </div>

                <!-- Piso -->
                <div>
                    <label class="block mb-1">Piso</label>
                    <select id="selectedPiso" name="selectedPiso" class="w-full p-2 border rounded" disabled>
                        <option value="">Seleccione</option>
                    </select>
                </div>

                <!-- Espacio -->
                <div>
                    <label class="block mb-1">Espacio</label>
                    <select id="selectedEspacio" name="selectedEspacio" class="w-full p-2 border rounded" disabled>
                        <option value="">Seleccione</option>
                    </select>
                </div>
            </div>
        </div>

        <form action="{{ route('mapas.store') }}" method="POST">
            @csrf
            <div class="mb-4">
                <input type="text" name="mapName" placeholder="Nombre del mapa" class="w-full p-2 mb-2 border rounded"
                    required>
                <button type="submit" class="px-4 py-2 text-white bg-blue-500 rounded">Guardar Mapa</button>
                <button type="button" id="clearCanvas" class="px-4 py-2 ml-2 text-white bg-red-500 rounded">Borrar
                    Bloques</button>
            </div>

            <button type="button" id="addBlock" class="px-4 py-2 mb-4 text-white bg-gray-700 rounded">Agregar
                Bloque</button>

            <canvas id="myCanvas" width="500" height="500" style="border:1px solid #000000;"></canvas>

            <input type="hidden" name="canvasData" id="canvasData">
        </form>
    </div>
</div>

@vite('resources/js/pages/livewire-map-editor.js')
