document.getElementById('logo').addEventListener('change', function(e) {
        const file = e.target.files[0];
        if (file) {
            if (!file.type.startsWith('image/')) {
                window.Swal?.warning('Archivo inválido', 'Por favor seleccione un archivo de imagen válido.');
                return;
            }
            
            const reader = new FileReader();
            reader.onload = function(e) {
                const previewContainer = document.getElementById('logo-preview');
                while (previewContainer.firstChild) {
                    previewContainer.removeChild(previewContainer.firstChild);
                }
                const img = document.createElement('img');
                img.src = e.target.result;
                img.alt = 'Vista previa';
                img.className = 'max-w-full h-16 object-contain';
                previewContainer.appendChild(img);
            };
            reader.readAsDataURL(file);
        }
    });
