// Notificar otras pestañas cuando se crea una nueva reserva desde este modal
        document.addEventListener('DOMContentLoaded', function () {
            const btn = document.getElementById('btn-submit-reserva');
            if (!btn) return;
            const form = btn.closest('form');
            if (!form) return;

            form.addEventListener('submit', function (e) {
                // Validación cliente para evitar errores de validación del servidor
                const fechaInput = form.querySelector('[name="fecha_reserva"]');
                const espacioChecked = form.querySelector('input[name="id_espacio"]:checked');
                const horaInput = form.querySelector('[name="hora"]'); // hidden que debe llenarse desde el select
                const idUsuarioInput = form.querySelector('[name="id_usuario"]');

                if (!fechaInput || !fechaInput.value) {
                    e.preventDefault();
                    window.Swal?.warning('Dato requerido', 'Debe seleccionar una fecha para la reserva.');
                    return;
                }

                if (!espacioChecked) {
                    e.preventDefault();
                    window.Swal?.warning('Dato requerido', 'Debe seleccionar un espacio para reservar.');
                    return;
                }

                if (!horaInput || !horaInput.value) {
                    e.preventDefault();
                    window.Swal?.warning('Dato requerido', 'Debe seleccionar el módulo (hora de inicio) antes de enviar.');
                    return;
                }

                if (!idUsuarioInput || !idUsuarioInput.value) {
                    e.preventDefault();
                    window.Swal?.warning('Dato requerido', 'Debe seleccionar un usuario válido desde las sugerencias (correo).');
                    return;
                }

                // Guardar info en localStorage como antes
                const idEspacio = espacioChecked ? espacioChecked.value : null;
                localStorage.setItem('reserva_creada', JSON.stringify({ id_espacio: idEspacio, ts: Date.now() }));
            });
        });

let _adminReservaId = null;
        let _adminAccion = null; // 'entrada' | 'salida'
        const _csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

        function abrirModalAdmin(accion, reservaId, docente, sala, fecha, horario) {
            _adminReservaId = reservaId;
            _adminAccion = accion;

            const header = document.getElementById('modal-admin-header');
            const titulo = document.getElementById('modal-admin-titulo');
            const icono = document.getElementById('modal-admin-icono');
            const btnConfirmar = document.getElementById('btn-confirmar-admin');
            const campoHoraReal = document.getElementById('campo-hora-real');
            const errorDiv = document.getElementById('modal-admin-error');

            document.getElementById('modal-admin-docente').textContent = docente || '—';
            document.getElementById('modal-admin-sala').textContent = sala || '—';
            document.getElementById('modal-admin-fecha').textContent = fecha || '—';
            document.getElementById('modal-admin-horario').textContent = horario || '—';
            errorDiv.classList.add('hidden');
            errorDiv.textContent = '';

            if (accion === 'entrada') {
                header.className = 'px-6 py-4 flex items-center justify-between bg-emerald-600';
                icono.textContent = '🟢';
                titulo.textContent = 'Registrar Entrada (Admin)';
                btnConfirmar.className = btnConfirmar.className.replace(/bg-\S+/g, '') + ' bg-emerald-600 hover:bg-emerald-700';
                campoHoraReal.classList.remove('hidden');
                // Prellenar con hora actual
                const now = new Date();
                document.getElementById('input-hora-real').value =
                    String(now.getHours()).padStart(2,'0') + ':' + String(now.getMinutes()).padStart(2,'0');
            } else {
                header.className = 'px-6 py-4 flex items-center justify-between bg-rose-600';
                icono.textContent = '🔴';
                titulo.textContent = 'Registrar Salida (Admin)';
                btnConfirmar.className = btnConfirmar.className.replace(/bg-\S+/g, '') + ' bg-rose-600 hover:bg-rose-700';
                campoHoraReal.classList.add('hidden');
            }

            const modal = document.getElementById('modal-admin-registro');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function cerrarModalAdmin() {
            const modal = document.getElementById('modal-admin-registro');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            _adminReservaId = null;
            _adminAccion = null;
        }

        async function confirmarRegistroAdmin() {
            if (!_adminReservaId || !_adminAccion) return;

            const btn = document.getElementById('btn-confirmar-admin');
            const spinner = document.getElementById('btn-spinner');
            const texto = document.getElementById('btn-confirmar-texto');
            const errorDiv = document.getElementById('modal-admin-error');

            btn.disabled = true;
            spinner.classList.remove('hidden');
            texto.textContent = 'Procesando...';
            errorDiv.classList.add('hidden');

            try {
                const url = `/reservas/${_adminReservaId}/admin-${_adminAccion}`;
                const body = {};

                if (_adminAccion === 'entrada') {
                    const horaReal = document.getElementById('input-hora-real')?.value;
                    if (horaReal) body.hora_inicio_real = horaReal;
                }

                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': _csrfToken,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify(body),
                });

                const data = await response.json();

                if (data.success) {
                    cerrarModalAdmin();
                    // Recargar la página para reflejar el cambio de estado
                    window.location.reload();
                } else {
                    errorDiv.textContent = data.message || 'Ocurrió un error al procesar la solicitud.';
                    errorDiv.classList.remove('hidden');
                }
            } catch (err) {
                errorDiv.textContent = 'Error de conexión. Intente nuevamente.';
                errorDiv.classList.remove('hidden');
            } finally {
                btn.disabled = false;
                spinner.classList.add('hidden');
                texto.textContent = 'Confirmar';
            }
        }

        // Cerrar modal al hacer clic fuera
        document.getElementById('modal-admin-registro')?.addEventListener('click', function(e) {
            if (e.target === this) cerrarModalAdmin();
        });
