import Swal from 'sweetalert2';

// Exponer Swal globalmente para todo el sistema
window.Swal = Swal;

// Paleta de colores oficial del sistema SIA
const SYSTEM_COLORS = {
    primary: '#D12420',        // Rojo Institucional UCSC / SIA
    primaryDark: '#950101',    // Carmesí Oscuro
    success: '#10B981',        // Verde Confirmar / Aceptar / Continuar
    successHover: '#059669',   // Verde Intenso Hover
    danger: '#D12420',         // Rojo Peligro / Eliminar / Error
    dangerHover: '#950101',    // Carmesí Oscuro Hover
    warning: '#F59E0B',        // Ámbar Advertencia
    secondary: '#8D8D8D',      // Gris Neutro para Cancelar
    secondaryHover: '#737373', // Gris Neutro Hover
    border: '#C0C0C0',         // Gris Plata
    canvas: '#F1EFF2',         // Fondo Lienzo
    dark: '#191919',           // Negro Obsidiana
};

const originalFire = Swal.fire.bind(Swal);

function normalizeSwalOptions(rawOptions) {
    const options = { ...rawOptions };
    const titleLower = (options.title || '').toString().toLowerCase();
    const textLower = (options.text || '').toString().toLowerCase();
    const isDelete = options.isDelete ||
        titleLower.includes('eliminar') ||
        titleLower.includes('borrar') ||
        textLower.includes('eliminar') ||
        textLower.includes('borrar') ||
        options.confirmButtonColor === '#d33';

    if (options.cancelButtonColor === '#3085d6' || options.cancelButtonColor === '#d33') {
        options.cancelButtonColor = SYSTEM_COLORS.secondary;
    }

    if (options.confirmButtonColor === '#d33') {
        options.confirmButtonColor = SYSTEM_COLORS.danger;
    } else if (options.confirmButtonColor === '#3085d6' || options.confirmButtonColor === '#3B82F6' || options.confirmButtonColor === '#2563eb') {
        options.confirmButtonColor = SYSTEM_COLORS.success;
    } else if (options.confirmButtonColor === '#b91c1c') {
        options.confirmButtonColor = isDelete ? SYSTEM_COLORS.danger : SYSTEM_COLORS.primary;
    }

    if (options.showCancelButton) {
        if (isDelete) {
            options.icon = options.icon || 'warning';
            options.confirmButtonColor = options.confirmButtonColor || SYSTEM_COLORS.danger;
            options.confirmButtonText = options.confirmButtonText || 'Sí, eliminar';
        } else {
            options.icon = options.icon || 'question';
            options.confirmButtonColor = options.confirmButtonColor || SYSTEM_COLORS.success;
            options.confirmButtonText = options.confirmButtonText || 'Confirmar';
        }
        options.cancelButtonColor = options.cancelButtonColor || SYSTEM_COLORS.secondary;
        options.cancelButtonText = options.cancelButtonText || 'Cancelar';
    } else if (options.icon === 'success') {
        options.confirmButtonColor = options.confirmButtonColor || SYSTEM_COLORS.success;
        options.confirmButtonText = options.confirmButtonText || 'Aceptar';
    } else if (options.icon === 'error') {
        options.confirmButtonColor = options.confirmButtonColor || SYSTEM_COLORS.danger;
        options.confirmButtonText = options.confirmButtonText || 'Entendido';
    } else if (options.icon === 'warning' || options.icon === 'info') {
        options.confirmButtonColor = options.confirmButtonColor || SYSTEM_COLORS.primary;
        options.confirmButtonText = options.confirmButtonText || (options.icon === 'warning' ? 'Entendido' : 'Aceptar');
    } else {
        options.confirmButtonColor = options.confirmButtonColor || SYSTEM_COLORS.success;
        options.confirmButtonText = options.confirmButtonText || 'Aceptar';
    }

    return options;
}

// Interceptor Global para unificar cualquier llamada a Swal.fire
Swal.fire = function (...args) {
    let options = {};
    if (args.length === 1 && typeof args[0] === 'object' && args[0] !== null) {
        options = { ...args[0] };
    } else if (args.length > 0) {
        if (typeof args[0] === 'string') options.title = args[0];
        if (typeof args[1] === 'string') options.text = args[1];
        if (typeof args[2] === 'string') options.icon = args[2];
    }

    return originalFire(normalizeSwalOptions(options));
};

// Interceptor para Swal.mixin
const originalMixin = Swal.mixin.bind(Swal);
Swal.mixin = function (mixinOptions) {
    const mixinInstance = originalMixin(mixinOptions);
    mixinInstance.fire = function (...args) {
        let merged = { ...mixinOptions };
        if (args.length === 1 && typeof args[0] === 'object' && args[0] !== null) {
            merged = { ...merged, ...args[0] };
        } else if (args.length > 0) {
            if (typeof args[0] === 'string') merged.title = args[0];
            if (typeof args[1] === 'string') merged.text = args[1];
            if (typeof args[2] === 'string') merged.icon = args[2];
        }
        return Swal.fire(merged);
    };
    return mixinInstance;
};

// Métodos helper estandarizados en Swal
Swal.confirmDelete = function (config = {}) {
    if (typeof config === 'string') config = { text: config };
    return Swal.fire({
        title: config.title || '¿Estás seguro?',
        text: config.text || 'Esta acción no se puede deshacer.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: SYSTEM_COLORS.danger,
        cancelButtonColor: SYSTEM_COLORS.secondary,
        confirmButtonText: config.confirmButtonText || 'Sí, eliminar',
        cancelButtonText: config.cancelButtonText || 'Cancelar',
        ...config,
    });
};

Swal.confirmAction = function (config = {}) {
    if (typeof config === 'string') config = { text: config };
    return Swal.fire({
        title: config.title || '¿Estás seguro?',
        text: config.text || '',
        icon: config.icon || 'question',
        showCancelButton: true,
        confirmButtonColor: SYSTEM_COLORS.success,
        cancelButtonColor: SYSTEM_COLORS.secondary,
        confirmButtonText: config.confirmButtonText || 'Confirmar',
        cancelButtonText: config.cancelButtonText || 'Cancelar',
        ...config,
    });
};

Swal.success = function (title, text = '', options = {}) {
    return Swal.fire({
        title: title || '¡Éxito!',
        text,
        icon: 'success',
        confirmButtonColor: SYSTEM_COLORS.success,
        confirmButtonText: 'Aceptar',
        ...options,
    });
};

Swal.error = function (title, text = '', options = {}) {
    return Swal.fire({
        title: title || '¡Error!',
        text,
        icon: 'error',
        confirmButtonColor: SYSTEM_COLORS.danger,
        confirmButtonText: 'Entendido',
        ...options,
    });
};

Swal.warning = function (title, text = '', options = {}) {
    return Swal.fire({
        title: title || 'Atención',
        text,
        icon: 'warning',
        confirmButtonColor: SYSTEM_COLORS.primary,
        confirmButtonText: 'Entendido',
        ...options,
    });
};

Swal.info = function (title, text = '', options = {}) {
    return Swal.fire({
        title: title || 'Información',
        text,
        icon: 'info',
        confirmButtonColor: SYSTEM_COLORS.primary,
        confirmButtonText: 'Aceptar',
        ...options,
    });
};

Swal.toastSuccess = function (title) {
    return Swal.fire({
        toast: true,
        position: 'top-end',
        icon: 'success',
        title,
        showConfirmButton: false,
        timer: 3000,
        timerProgressBar: true,
    });
};

Swal.toastError = function (title) {
    return Swal.fire({
        toast: true,
        position: 'top-end',
        icon: 'error',
        title,
        showConfirmButton: false,
        timer: 3000,
        timerProgressBar: true,
    });
};

// Helpers globales para formularios y alertas comunes
window.confirmDelete = function (formId, message = '¿Estás seguro de que deseas eliminar este elemento?') {
    const submitTarget = () => {
        const form = document.getElementById(formId) || document.getElementById('delete-form-' + formId);
        if (form) form.submit();
    };
    Swal.confirmDelete({ text: message }).then((result) => {
        if (result.isConfirmed) submitTarget();
    });
};

window.confirmUpdate = function (formId, message = '¿Estás seguro de que deseas guardar los cambios?') {
    Swal.confirmAction({ text: message, confirmButtonText: 'Sí, guardar' }).then((result) => {
        if (result.isConfirmed) {
            const form = document.getElementById(formId);
            if (form) form.submit();
        }
    });
};

window.mostrarSweetAlertNoMapas = function (event) {
    event?.preventDefault();
    Swal.warning('No hay mapas disponibles', 'No se han encontrado mapas digitales en el sistema. Por favor póngase en contacto con el administrador del sistema.');
};

window.mostrarSweetAlertNoProfesores = function (event) {
    event?.preventDefault();
    Swal.warning('No hay profesores disponibles', 'No se han encontrado profesores en el sistema. Por favor, contacte al administrador para cargar los datos de profesores.');
};

window.mostrarSweetAlertNoEspacios = function (event) {
    event?.preventDefault();
    Swal.warning('No hay espacios disponibles', 'No se han encontrado espacios en el sistema. Por favor, contacte al administrador para cargar los espacios.');
};

function showExpiredModal(loginUrl = '/login') {
    Swal.fire({
        title: '¡Sesión Expirada!',
        text: 'Tu sesión ha caducado por inactividad. Por favor, inicia sesión nuevamente para continuar.',
        icon: 'warning',
        showCancelButton: false,
        confirmButtonColor: SYSTEM_COLORS.primary,
        confirmButtonText: 'Iniciar Sesión',
        allowOutsideClick: false,
    }).then(() => {
        window.location.href = loginUrl;
    });
}
window.showExpiredModal = showExpiredModal;

function escapeHtml(str) {
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function processFlashMessages() {
    const el = document.getElementById('sweetalert-flash-data');
    if (!el || el.dataset.processed === '1') return;
    el.dataset.processed = '1';

    let payload = {};
    try {
        payload = JSON.parse(el.dataset.flash || '{}');
    } catch {
        payload = {};
    }

    if (payload.success) {
        Swal.success('¡Éxito!', payload.success);
    } else if (payload.error) {
        Swal.error('¡Error!', payload.error);
    } else if (payload.warning) {
        Swal.warning('Atención', payload.warning);
    } else if (payload.info) {
        Swal.info('Información', payload.info);
    }

    if (Array.isArray(payload.errors) && payload.errors.length > 0) {
        const items = payload.errors.map((err) => `<li>${escapeHtml(err)}</li>`).join('');
        Swal.fire({
            title: payload.errorsTitle || '¡Error de Validación!',
            html: `<ul class="text-left list-disc pl-5 space-y-1">${items}</ul>`,
            icon: 'error',
            confirmButtonColor: SYSTEM_COLORS.danger,
            confirmButtonText: 'Entendido',
        });
    }
}

function registerLivewire419Hook() {
    if (!window.Livewire || window.__swalLivewire419Registered) return;
    window.__swalLivewire419Registered = true;

    const getLoginUrl = () => document.getElementById('sweetalert-flash-data')?.dataset.loginUrl || '/login';

    if (typeof window.Livewire.hook === 'function') {
        window.Livewire.hook('request', ({ fail }) => {
            fail(({ status, preventDefault }) => {
                if (status === 419) {
                    preventDefault();
                    showExpiredModal(getLoginUrl());
                }
            });
        });
    }

    if (typeof window.Livewire.onError === 'function') {
        window.Livewire.onError((statusCode) => {
            if (statusCode === 419) {
                showExpiredModal(getLoginUrl());
                return false;
            }
        });
    }
}

document.addEventListener('DOMContentLoaded', () => {
    registerLivewire419Hook();
    processFlashMessages();
});

document.addEventListener('livewire:navigated', () => {
    registerLivewire419Hook();
    processFlashMessages();
});
