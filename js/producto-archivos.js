'use strict';
document.addEventListener('DOMContentLoaded', () => {
    const section = document.querySelector('#producto-archivos');
    if (!section) return;
    const base = '../backend/documentos/productos.php?producto=' + encodeURIComponent(section.dataset.producto);
    const list = section.querySelector('#producto-archivos-lista');
    const body = list.querySelector('[data-producto-body]');
    const form = section.querySelector('form');
    let pending = null;
    if (form) {
        const input = form.querySelector('[type=file]');
        const zone = form.querySelector('[data-producto-zone]');
        const selection = form.querySelector('[data-producto-selection]');
        const status = section.querySelector('[data-producto-status]');
        const choose = form.querySelector('[data-producto-choose]');
        // Selecciona el archivo y ajusta el tipo para imÃ¡genes o documentos PDF.
        function select(file) {
            if (!file) return;
            if (!/\.(jpe?g|png|bmp|pdf)$/i.test(file.name)) {
                status.textContent = 'Selecciona una imagen JPG/PNG/BMP o un PDF.'; return;
            }
            const type = form.querySelector('[name=tipo]');
            const isImage = /\.(jpe?g|png|bmp)$/i.test(file.name);
            if (isImage) type.value = 'imagen';
            else if (type.value === 'imagen') type.value = 'ficha_tecnica';
            pending = file;
            input.value = '';
            status.textContent = '';
            selection.replaceChildren();
            selection.hidden = false;
            const row = document.createElement('div');
            row.className = 'empresa-file-selection';
            const name = document.createElement('span');
            name.className = 'empresa-file-name'; name.textContent = file.name;
            const remove = document.createElement('button');
            remove.type = 'button'; remove.className = 'btn btn-sm empresa-file-remove'; remove.textContent = 'Quitar';
            remove.onclick = () => { pending = null; selection.replaceChildren(); selection.hidden = true; };
            row.append(name, remove); selection.append(row);
        }
        choose.onclick = () => input.click();
        input.onchange = () => select(input.files[0]);
        ['dragenter','dragover','dragleave','drop'].forEach(type => zone.addEventListener(type, event => {
            event.preventDefault(); event.stopPropagation();
            if (type === 'dragenter' || type === 'dragover') zone.classList.add('is-dragging');
            else if (type === 'drop' || !zone.contains(event.relatedTarget)) zone.classList.remove('is-dragging');
            if (type === 'drop') select(event.dataTransfer.files[0]);
        }));
    }
    let csrf = '';
    const labels = {imagen:'Imagen', ficha_tecnica:'Ficha tÃ©cnica', brochure:'Brochure', catalogo:'CatÃ¡logo', otro:'Otro'};
    const element = (tag, text, cls) => {
        const node = document.createElement(tag);
        if (text) node.textContent = text;
        if (cls) node.className = cls;
        return node;
    };
    async function request(url, data) {
        const response = await fetch(url, data ? {method:'POST',body:data} : {});
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || 'No se pudo completar la operaciÃ³n.');
        return result;
    }
    async function load() {
        const data = await request(base + '&accion=listar');
        csrf = data.csrf;
        body.replaceChildren();
        if (!data.archivos.length) {
            const cell = body.insertRow().insertCell(); cell.colSpan = 5;
            cell.textContent = 'Este producto todavÃ­a no tiene archivos.'; return;
        }
        data.archivos.forEach(file => {
            const row = body.insertRow();
            const url = base + '&accion=archivo&id=' + encodeURIComponent(file.id);
            const preview = row.insertCell();
            if (file.tipo === 'imagen') {
                const img = element('img',null,'document-preview-thumbnail'); img.src=url; img.alt=file.nombre_original;
                img.loading='lazy';
                const link = element('a'); link.href=url; link.target='_blank'; link.rel='noopener';
                link.append(img); preview.append(link);
            } else preview.append(element('i',null,'bi bi-file-earmark-pdf fs-4'));
            row.insertCell().textContent=file.nombre_original + (Number(file.es_principal) ? ' Â· Principal' : '');
            row.insertCell().textContent=labels[file.tipo] || file.tipo;
            row.insertCell().textContent=(file.creado_at || '').slice(0, 10) || 'â€”';
            const actions=row.insertCell();
            const link=element('a','Ver','btn btn-sm btn-secondary me-2'); link.href=url; link.target='_blank'; link.rel='noopener'; actions.append(link);
            const download=element('a','Descargar','btn btn-sm btn-secondary me-2'); download.href=url+'&descargar=1'; actions.append(download);
            if (section.dataset.admin==='1') {
                const remove = element('button','Eliminar','btn btn-outline-danger btn-sm ms-2');
                remove.type = 'button';
                // Solicita la misma confirmación que la gestión documental compartida.
                remove.onclick = async () => {
                    const word = await DigitAppFeedback.prompt('Esta acción elimina el archivo definitivamente. Escribe borrar para confirmar.', {title:'Eliminar documento'});
                    if (word === null) return;
                    if (word !== 'borrar') { DigitAppFeedback.message('La palabra de confirmación no coincide.', 'error'); return; }
                    remove.disabled = true;
                    try {
                        const data = new FormData(); data.set('csrf',csrf); data.set('id',file.id); data.set('confirmacion',word);
                        await request(base+'&accion=eliminar',data); await load();
                        DigitAppFeedback.message('Documento eliminado.', 'success');
                    } catch (error) { DigitAppFeedback.message(error.message,'error'); remove.disabled = false; }
                };
                actions.append(remove);
            }
            if (section.dataset.admin==='1' && file.tipo==='imagen' && !Number(file.es_principal)) {
                const button=element('button','Hacer principal','btn btn-sm btn-outline-secondary'); button.type='button';
                button.onclick=async () => { try {
                    const data=new FormData(); data.set('csrf',csrf); data.set('id',file.id);
                    await request(base+'&accion=principal',data); await load();
                } catch(e) { DigitAppFeedback.message(e.message, 'error'); } };
                actions.append(button);
            }
        });
    }
    if (form) form.addEventListener('submit',async event => {
        event.preventDefault();
        const status=section.querySelector('[data-producto-status]');
        if (!pending) { status.textContent='Selecciona un archivo antes de cargar.'; return; }
        const button=form.querySelector('[type=submit]'); button.disabled=true;
        try {
            const data=new FormData(form); data.set('csrf',csrf); data.set('archivo',pending);
            await request(base+'&accion=cargar',data);
            pending=null; form.reset();
            const selection=form.querySelector('[data-producto-selection]');
            selection.replaceChildren(); selection.hidden=true;
            status.textContent='Archivo cargado correctamente.'; await load();
        } catch(e) { status.textContent=e.message; } finally { button.disabled=false; }
    });
    load().catch(e => { list.textContent=e.message; });
});
