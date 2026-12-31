'use strict';

// Inicializa cada sección documental con su destino y contexto propios.
document.querySelectorAll('[data-document-manager]').forEach(function (manager) {
    const find = key => manager.querySelector('[data-doc-' + key + ']');
    const form = find('form'), input = find('input'), zone = find('zone');
    const choose = find('choose'), selection = find('selection'), status = find('status'), body = find('body');
    const endpoint = manager.dataset.endpoint;
    const params = JSON.parse(manager.dataset.params);
    const canDelete = manager.dataset.canDelete === '1';
    const physical = manager.dataset.physical === '1';
    let csrf = manager.dataset.csrf, pending = [], uploading = false;

    // Construye URLs del módulo conservando sus parámetros de contexto.
    function url(action, extra = {}) {
        return endpoint + '?' + new URLSearchParams({...params, accion: action, ...extra});
    }
    // Comprueba respuestas JSON sin exponer errores internos.
    async function responseData(response) {
        const data = await response.json().catch(() => ({}));
        if (!response.ok || data.error) throw new Error(data.error || 'No se pudo completar la operación.');
        return data;
    }
    // Presenta archivos pendientes y permite retirarlos antes de cargar.
    function renderPending() {
        selection.replaceChildren();
        selection.hidden = !pending.length;
        pending.forEach(function (item) {
            const row = document.createElement('div'), name = document.createElement('span'), remove = document.createElement('button');
            row.className = 'empresa-file-selection';
            name.className = 'empresa-file-name';
            name.textContent = item.file.name + (item.message ? ' · ' + item.message : '');
            remove.type = 'button';
            remove.className = 'btn btn-sm empresa-file-remove';
            remove.textContent = 'Quitar';
            remove.disabled = uploading;
            remove.addEventListener('click', function () {
                pending = pending.filter(entry => entry !== item);
                renderPending();
            });
            row.append(name, remove);
            selection.append(row);
        });
    }
    // Acumula selecciones sin duplicar el mismo archivo.
    function addFiles(files) {
        if (uploading) return;
        Array.from(files || []).forEach(function (file) {
            if (!pending.some(item => item.file.name === file.name && item.file.size === file.size && item.file.lastModified === file.lastModified))
                pending.push({file, message: ''});
        });
        input.value = '';
        status.textContent = '';
        renderPending();
    }
    choose.addEventListener('click', function () { input.click(); });
    input.addEventListener('change', function () { addFiles(input.files); });
    // Admite arrastrar y soltar sin navegar fuera de la aplicación.
    ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(function (type) {
        zone.addEventListener(type, function (event) {
            event.preventDefault();
            event.stopPropagation();
            if (type === 'dragenter' || type === 'dragover') zone.classList.add('is-dragging');
            else if (type === 'drop' || !zone.contains(event.relatedTarget)) zone.classList.remove('is-dragging');
            if (type === 'drop') addFiles(event.dataTransfer.files);
        });
    });
    // Actualiza la tabla desde el destino autorizado.
    async function load() {
        try {
            const data = await responseData(await fetch(url('listar')));
            if (data.csrf) csrf = data.csrf;
            manager.querySelector('[data-doc-path]').textContent = data.ruta || 'Carpeta a�n no disponible';
            body.replaceChildren();
            if (!data.documentos.length) {
                const cell = body.insertRow().insertCell();
                cell.colSpan = canDelete ? 4 : 3;
                cell.textContent = 'No hay documentos disponibles.';
            }
            data.documentos.forEach(function (doc) {
                const row = body.insertRow();
                row.insertCell().textContent = doc.nombre;
                const viewUrl = url('ver', physical ? {nombre: doc.nombre} : doc.id ? {id: doc.id} : {nombre: doc.nombre});
                row.insertCell().append(DigitAppDocumentType.render(doc.nombre, viewUrl));
                const link = document.createElement('a');
                link.className = 'btn btn-secondary btn-sm';
                link.textContent = 'Ver / descargar';
                link.href = viewUrl;
                link.target = '_blank';
                link.rel = 'noopener';
                row.insertCell().append(link);
                if (canDelete) {
                    const cell = row.insertCell();
                    if (doc.id || physical || endpoint.includes('administrativos_empresa.php')) {
                        const button = document.createElement('button');
                        button.type = 'button';
                        button.className = 'btn btn-outline-danger btn-sm';
                        button.textContent = 'Eliminar';
                        button.addEventListener('click', async function () {
                            if (!await DigitAppFeedback.confirm('�Deseas eliminar este documento?', {title:'Eliminar documento', confirmText:'Aceptar'})) return;
                            const word = 'borrar';
                            button.disabled = true;
                            try {
                                const response = await fetch(physical || !doc.id ? url('borrar') : '../backend/documentos/eliminar.php', {
                                    method: 'POST',
                                    body: new URLSearchParams({id: String(doc.id || ''), nombre: doc.nombre, csrf, confirmacion: word})
                                });
                                const result = await responseData(response);
                                await load();
                                DigitAppFeedback.message(result.aviso || 'Documento eliminado.', result.aviso ? 'error' : 'success');
                            } catch (error) {
                                DigitAppFeedback.message(error.message, 'error');
                                button.disabled = false;
                            }
                        });
                        cell.append(button);
                    } else {
                        cell.textContent = '—';
                        cell.title = 'Archivo sin registro documental';
                    }
                }
            });
        } catch (error) { status.textContent = error.message; }
    }
    // Carga cada archivo por separado y conserva los fallidos para reintentar.
    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (uploading) return;
        if (!pending.length) { status.textContent = 'Selecciona archivos antes de cargar.'; return; }
        uploading = true;
        const button = form.querySelector('[type=submit]');
        button.disabled = choose.disabled = true;
        let saved = 0;
        try {
            for (const item of pending.slice()) {
                item.message = 'Cargando';
                renderPending();
                try {
                    const data = new FormData();
                    data.append('archivo', item.file);
                    data.append('csrf', csrf);
                    await responseData(await fetch(url('cargar'), {method: 'POST', body: data}));
                    pending = pending.filter(entry => entry !== item);
                    saved++;
                } catch (error) { item.message = error.message; }
            }
            if (saved) await load();
            status.textContent = saved + ' archivo(s) cargado(s).' + (pending.length ? ' Revisa los archivos pendientes.' : '');
        } finally {
            uploading = false;
            button.disabled = choose.disabled = false;
            renderPending();
        }
    });
    document.addEventListener('digitapp:documentos-actualizados', load);
    load();
});
