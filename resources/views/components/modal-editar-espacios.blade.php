<!-- Modal para Editar Espacios -->
<div id="modal-editar-espacios" class="fixed inset-0 z-[9999] flex items-center justify-center bg-black bg-opacity-50 hidden">
    <div class="flex flex-col w-full max-w-6xl max-h-screen mx-2 overflow-hidden bg-white rounded-lg shadow-lg md:mx-8">
        <!-- Encabezado -->
        <div class="relative flex items-center justify-between p-4 bg-green-600 text-white">
            <h2 class="text-lg font-bold">Editar Estados de Espacios</h2>
            <button onclick="cerrarModalEditarEspacios()" class="text-white hover:text-gray-200">
                <x-heroicon-s-x-mark class="w-5 h-5" />
            </button>
        </div>

        <!-- Contenido -->
        <div class="p-6 bg-gray-50 overflow-y-auto flex-1">
            <!-- Filtros -->
            <div class="mb-4 flex gap-4 items-center">
                <select 
                    id="filtro-estado-espacio"
                    onchange="filtrarEspacios()"
                    class="px-3 py-2 border border-gray-300 rounded-md">
                    <option value="">Todos los estados</option>
                    <option value="Disponible">Disponibles</option>
                    <option value="Ocupado">Ocupados</option>
                    <option value="Mantenimiento">En mantenimiento</option>
                </select>
                
                <select 
                    id="filtro-piso-espacio"
                    onchange="filtrarEspacios()"
                    class="px-3 py-2 border border-gray-300 rounded-md">
                    <option value="">Todos los pisos</option>
                    <option value="1">Piso 1</option>
                    <option value="2">Piso 2</option>
                    <option value="3">Piso 3</option>
                </select>
                
                <button 
                    onclick="cargarEspacios()"
                    class="px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700">
                    Actualizar
                </button>
            </div>

            <!-- Tabla de espacios -->
            <div class="bg-white rounded-lg border overflow-hidden">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Código</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Nombre</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tipo</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Piso</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Capacidad</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Estado Actual</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="tabla-espacios-body" class="bg-white divide-y divide-gray-200">
                        <tr>
                            <td colspan="7" class="px-6 py-4 text-center text-gray-500">
                                Cargando espacios...
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
