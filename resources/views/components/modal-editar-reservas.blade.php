<!-- Modal para Editar Reservas -->
<div id="modal-editar-reservas" class="fixed inset-0 z-[9999] flex items-center justify-center bg-black bg-opacity-50 hidden">
    <div class="flex flex-col w-full max-w-6xl max-h-screen mx-2 overflow-hidden bg-white rounded-lg shadow-lg md:mx-8">
        <!-- Encabezado -->
        <div class="relative flex items-center justify-between p-4 bg-blue-600 text-white">
            <h2 class="text-lg font-bold">Editar Reservas</h2>
            <button onclick="cerrarModalEditarReservas()" class="text-white hover:text-gray-200">
                <x-heroicon-s-x-mark class="w-5 h-5" />
            </button>
        </div>

        <!-- Contenido -->
        <div class="p-6 bg-gray-50 overflow-y-auto flex-1">
            <!-- Filtros -->
            <div class="mb-4 flex gap-4 items-center">
                <select 
                    id="filtro-estado-reserva"
                    onchange="filtrarReservas()"
                    class="px-3 py-2 border border-gray-300 rounded-md">
                    <option value="">Todos los estados</option>
                    <option value="activa">Activas</option>
                    <option value="finalizada">Finalizadas</option>
                </select>
                
                <input 
                    type="date"
                    id="filtro-fecha-reserva"
                    onchange="filtrarReservas()"
                    class="px-3 py-2 border border-gray-300 rounded-md"
                />
                
                <button 
                    onclick="cargarReservas()"
                    class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                    Actualizar
                </button>
            </div>

            <!-- Tabla de reservas -->
            <div class="bg-white rounded-lg border overflow-hidden">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ID</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Responsable</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Espacio</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Fecha</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Módulos</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Estado</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="tabla-reservas-body" class="bg-white divide-y divide-gray-200">
                        <tr>
                            <td colspan="7" class="px-6 py-4 text-center text-gray-500">
                                Cargando reservas...
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
