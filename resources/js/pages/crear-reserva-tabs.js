document.addEventListener('DOMContentLoaded', function() {
            const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            window.cargarEspaciosDisponibles = async function() {
                try {
                    const response = await fetch('/quick-actions/api/espacios', {
                        method: 'GET',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': token,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        credentials: 'same-origin'
                    });
                    if (!response.ok) throw new Error(`HTTP error! status: ${response.status}`);
                    const data = await response.json();
                    const select = document.getElementById('espacio-reserva');
                    if (select) {
                        if (data.success && data.espacios && data.espacios.length > 0) {
                            select.innerHTML = '<option value="">Seleccione un espacio</option>';
                            data.espacios.forEach(espacio => {
                                const option = document.createElement('option');
                                option.value = espacio.codigo;
                                const cap = espacio.capacidad || espacio.capacidad_maxima;
                                const capStr = cap ? ` | Cap: ${cap} pers.` : '';
                                const estadoTag = espacio.estado && espacio.estado !== 'Disponible' ? ` [${espacio.estado.toUpperCase()}]` : '';
                                if (espacio.estado === 'Mantenimiento') {
                                    option.disabled = true;
                                }
                                option.textContent = `${espacio.codigo} - ${espacio.nombre} (Piso ${espacio.piso})${capStr}${estadoTag}`;
                                select.appendChild(option);
                            });
                            window.espaciosDisponibles = data.espacios;
                        } else {
                            select.innerHTML = '<option value="">No hay espacios disponibles</option>';
                        }
                    }
                } catch (error) {
                    console.error('Error al cargar espacios:', error);
                }
            };
        });
