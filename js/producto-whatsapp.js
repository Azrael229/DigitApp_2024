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
    const button = event.target.closest('.producto-whatsapp, .producto-copiar-imagen');
    if (!button) return;
    button.disabled = true;
    const d = button.dataset;
    const text = [d.marca && 'Marca: ' + d.marca, d.modelo && 'Modelo: ' + d.modelo,
        'Descripción: ' + d.descripcion, 'Precio al público: $ ' + d.precio + ' MXN',
        'Tiempo de entrega: ' + (d.entrega || 'Por confirmar')].filter(Boolean).join('\n');
    try {
        if (button.classList.contains('producto-copiar-imagen')) {
            const response = await fetch('../backend/documentos/productos.php?producto=' + encodeURIComponent(d.id) + '&accion=principal_imagen');
            if (!response.ok) throw new Error('El producto no tiene imagen principal.');
            const blob = await response.blob();
            const bitmap = await createImageBitmap(blob);
            const canvas = document.createElement('canvas');
            canvas.width = bitmap.width; canvas.height = bitmap.height;
            canvas.getContext('2d').drawImage(bitmap, 0, 0); bitmap.close();
            const png = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
            if (!png) throw new Error('No se pudo preparar la imagen.');
            await navigator.clipboard.write([new ClipboardItem({'image/png': png})]);
            DigitAppFeedback.message('Imagen copiada.', 'success');
        } else {
            await navigator.clipboard.writeText(text);
            DigitAppFeedback.message('Información copiada.', 'success');
        }
    } catch (error) { DigitAppFeedback.message(error.message || 'No se pudo acceder al portapapeles.', 'error'); }
    finally { button.disabled = false; }
});
