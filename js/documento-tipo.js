'use strict';

// Presentación compartida de tipos de archivo en las tablas documentales.
window.DigitAppDocumentType = (() => {
    const groups = [
        ['pdf','PDF','pdf','#ef5555'], ['xlsx xls xlsm','Excel','excel','#2db673'],
        ['doc docx','Word','word','#54a3ff'], ['mp4 mov webm avi','Video','play','#ae85f5'],
        ['mp3 ogg opus wav m4a aac','Audio','music','#3ac4c7'],
        ['jpg jpeg png svg bmp gif webp','Imagen','image','#a7bbca'],
        ['xml json ndjson html htm','Código','code','#f4a340'], ['zip rar 7z','Comprimido','zip','#e5bd4d'],
        ['txt rtf','Texto','text','#a7bbca'], ['db accdb sqlite','Base de datos','binary','#a7bbca'],
        ['ini','Configuración','text','#a7bbca']
    ];
    function render(name, viewUrl) {
        const ext = String(name).split('.').length > 1 ? String(name).split('.').pop().toLowerCase() : '';
        const group = groups.find(([extensions]) => extensions.split(' ').includes(ext));
        const wrapper = document.createElement('span');
        wrapper.className = 'document-type';
        if (group && group[1] === 'Imagen' && viewUrl) {
            const img = document.createElement('img');
            img.className = 'document-preview-thumbnail'; img.src = viewUrl; img.alt = 'Vista previa de imagen'; img.loading = 'lazy';
            wrapper.append(img); return wrapper;
        }
        const icon = document.createElement('i');
        icon.className = 'bi bi-file-earmark-' + (group ? group[2] : 'fill') + (group ? '-fill' : '') + ' document-type-icon';
        icon.style.color = group ? group[3] : '#a7bbca';
        icon.setAttribute('aria-hidden', 'true');
        const label = document.createElement('span'); label.textContent = group ? group[1] : 'Archivo';
        wrapper.append(icon, label); return wrapper;
    }
    return {render};
})();
