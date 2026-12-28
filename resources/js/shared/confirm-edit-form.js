const CONFIRM_FORM_SELECTOR = [
    '#edit-academic-area-form',
    '#edit-subject-form',
    '#edit-campus-form',
    '#edit-career-form',
    '#edit-faculty-form',
    '#edit-role-form',
    '#edit-sede-form',
    'form[data-confirm-submit="true"]',
].join(', ');

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll(CONFIRM_FORM_SELECTOR).forEach((form) => {
        form.addEventListener('submit', (e) => {
            e.preventDefault();

            if (typeof window.Swal === 'undefined') {
                form.submit();
                return;
            }

            window.Swal.fire({
                title: '¿Guardar cambios?',
                text: 'Estás a punto de guardar los cambios realizados.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Sí, guardar',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#10B981',
                cancelButtonColor: '#8D8D8D',
                reverseButtons: true,
            }).then((result) => {
                if (result.isConfirmed) {
                    form.submit();
                }
            });
        });
    });
});
