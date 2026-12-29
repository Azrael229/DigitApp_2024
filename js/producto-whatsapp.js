'use strict';

// Copia una sola entrada con imagen y texto cuando el navegador lo permite.
document.addEventListener('click', async event => {
    const service = event.target.closest('.servicio-copiar');
    if (service) {
        const text = 'Descripción: ' + service.dataset.descripcion + '\nPrecio al público: $ ' + service.dataset.precio + ' MXN';
        try {
            await navigator.clipboard.writeText(text);
            DigitAppFeedback.message('Datos del servicio copiados al portapapeles.', 'success');
        } catch (_) { DigitAppFeedback.message('No se pudo acceder al portapapeles.', 'error'); }
        return;
    }
    const button = event.target.closest('.producto-whatsapp');
    if (!button) return;
    button.disabled = true;
    const d = button.dataset;
    const text = [
        d.marca && 'Marca: ' + d.marca,
        d.modelo && 'Modelo: ' + d.modelo,
        'Descripción: ' + d.descripcion,
        'Precio al público: $ ' + d.precio + ' MXN',
        'Tiempo de entrega: ' + (d.entrega || 'Por confirmar')
    ].filter(Boolean).join('\n');
    async function imagePng() {
        const base = '../backend/documentos/productos.php?producto=' + encodeURIComponent(d.id);
        const response = await fetch(base + '&accion=listar');
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || 'No se pudo consultar la imagen.');
        const image = data.archivos.find(f => f.tipo === 'imagen' && Number(f.es_principal));
        if (!image) throw new Error('El producto no tiene imagen principal.');
        const result = await fetch(base + '&accion=archivo&id=' + encodeURIComponent(image.id));
        if (!result.ok) throw new Error('No se pudo recuperar la imagen.');
        const blob = await result.blob();
        if (blob.type === 'image/png') return blob;
        const bitmap = await createImageBitmap(blob);
        try {
            const canvas = document.createElement('canvas');
            canvas.width = bitmap.width; canvas.height = bitmap.height;
            canvas.getContext('2d').drawImage(bitmap, 0, 0);
            return await new Promise((resolve, reject) => canvas.toBlob(
                value => value ? resolve(value) : reject(new Error('No se pudo preparar la imagen.')), 'image/png'));
        } finally { bitmap.close(); }
    }
    try {
        if (!navigator.clipboard || typeof ClipboardItem === 'undefined') throw new Error('El navegador no permite copiar imágenes.');
        const png = imagePng();
        await navigator.clipboard.write([new ClipboardItem({
            'image/png': png,
            'text/plain': new Blob([text], {type:'text/plain'})
        })]);
        DigitAppFeedback.message('Imagen y datos copiados al portapapeles.', 'success');
    } catch (error) {
        // Si falta la imagen o el navegador rechaza el formato, ofrece copiar el texto.
        const result = await Swal.fire({
            icon:'info', title:'No se pudo copiar la imagen y el texto',
            text: error.message || 'El navegador no admite este formato.',
            showCancelButton:true, confirmButtonText:'Copiar solo texto', cancelButtonText:'Cerrar',
            background:getComputedStyle(document.documentElement).getPropertyValue('--bg-deep').trim(),
            color:'#ffffff',
            customClass:{popup:'digitapp-dialog', confirmButton:'digitapp-confirm'}
        });
        if (result.isConfirmed) {
            try {
                await navigator.clipboard.writeText(text);
                DigitAppFeedback.message('Texto copiado al portapapeles.', 'success');
            } catch (_) { DigitAppFeedback.message('No se pudo acceder al portapapeles.', 'error'); }
        }
    } finally { button.disabled = false; }
});
