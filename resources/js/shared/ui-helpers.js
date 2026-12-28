window.actualizarNombreArchivo = function (input) {
    if (input?.files?.[0]) {
        const target = document.getElementById('texto_archivo_nombre');
        if (target) {
            const file = input.files[0];
            target.innerHTML = `<span class="text-emerald-600 font-bold"><i class="fa-solid fa-check-circle mr-1"></i> Archivo seleccionado:</span> ${file.name} (${(file.size / 1024 / 1024).toFixed(2)} MB)`;
        }
    }
};

window.togglePasswordVisibility = function () {
    const passwordInput = document.getElementById('init_password');
    const toggleIcon = document.getElementById('toggleIcon');
    if (!passwordInput || !toggleIcon) return;

    if (passwordInput.type === 'password') {
        passwordInput.type = 'text';
        toggleIcon.classList.remove('fa-eye');
        toggleIcon.classList.add('fa-eye-slash');
    } else {
        passwordInput.type = 'password';
        toggleIcon.classList.remove('fa-eye-slash');
        toggleIcon.classList.add('fa-eye');
    }
};

document.addEventListener('DOMContentLoaded', () => {
    const loading = document.getElementById('loadingIndicator');
    if (loading) {
        setTimeout(() => {
            loading.style.display = 'none';
        }, 500);
    }
});

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        const modal = document.getElementById('modal-generar-snapshot');
        if (modal && !modal.classList.contains('hidden')) {
            modal.classList.add('hidden');
        }
    }
});
