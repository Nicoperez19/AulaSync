function confirmDeleteByFormId(id) {
    const submitForm = () => {
        const form = document.getElementById('delete-form-' + id);
        if (form) form.submit();
    };

    if (typeof window.Swal === 'undefined') {
        submitForm();
        return;
    }

    window.Swal.fire({
        title: '¿Estás seguro?',
        text: 'Esta acción no se puede deshacer',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#D12420',
        cancelButtonColor: '#8D8D8D',
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar',
    }).then((result) => {
        if (result.isConfirmed) {
            submitForm();
        }
    });
}

const DELETE_HANDLER_NAMES = [
    'deleteAreaAcademica',
    'deleteAsistente',
    'deleteCampus',
    'deleteCarrera',
    'deleteConfiguracion',
    'deleteEscuela',
    'deleteFacultad',
    'deleteJefeCarrera',
    'deleteProfessor',
    'deleteSede',
    'deleteSubject',
    'deleteUniversity',
    'deleteUser',
    'deleteVisitante',
];

DELETE_HANDLER_NAMES.forEach((name) => {
    window[name] = confirmDeleteByFormId;
});
