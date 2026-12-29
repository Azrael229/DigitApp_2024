'use strict';

// Configura el envío únicamente con contactos y cotizaciones de la oportunidad abierta.
document.addEventListener('DOMContentLoaded', function () {
    const button = document.getElementById('op-enviar-propuesta');
    const id = new URLSearchParams(location.search).get('id');
    if (!button || !/^[1-9]\d*$/.test(id || '')) return;
    const endpoint = '../backend/oportunidades/enviar_propuesta.php?id=' + encodeURIComponent(id);
    // Recupera el aviso durante su vigencia incluso después de recargar.
    function showResult(result, expires) {
        const remaining = expires - Date.now();
        if (remaining <= 0) return;
        const rows = [
            [result.contacto === 'enviado', result.contacto === 'omitido' ? 'Contacto: omitido por selección' : 'Contacto: enviado'],
            [result.internos, result.internos ? 'Correos internos: enviados' : 'Correos internos: sin confirmar'],
            [result.pdf, result.pdf ? 'PDF: guardado en su carpeta' : 'PDF: guardado no confirmado. No reenvíes el correo.']
        ];
        const content = document.createElement('div');
        rows.forEach(([ok, label]) => {
            const line = document.createElement('p');
            const mark = document.createElement('span');
            mark.textContent = ok ? '\u2713 ' : '\u2717 ';
            mark.style.color = ok ? '#39d98a' : '#ff6262';
            line.append(mark, document.createTextNode(label));
            content.append(line);
        });
        Swal.fire({
            titleText: result.pdf ? 'Propuesta enviada' : 'Envío con advertencias',
            html: content, showConfirmButton: false, allowOutsideClick: false,
            timer: remaining, timerProgressBar: true,
            background: getComputedStyle(document.documentElement).getPropertyValue('--bg-deep').trim(),
            color: '#ffffff', customClass: {popup: 'digitapp-dialog'}
        });
        setTimeout(() => { try {
            const saved = JSON.parse(sessionStorage.getItem('digitapp:propuesta-resultado') || 'null');
            if (saved && saved.expires <= Date.now()) sessionStorage.removeItem('digitapp:propuesta-resultado');
        } catch (_) {} }, remaining);
    }
    try {
        const saved = JSON.parse(sessionStorage.getItem('digitapp:propuesta-resultado') || 'null');
        if (saved) showResult(saved.result, saved.expires);
    } catch (_) {}
    let dialog;
    // Construye el formulario compartiendo los estilos de los diálogos del proyecto.
    async function open() {
        try {
            const response = await fetch(endpoint, {cache:'no-store'});
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || 'No se pudo preparar la propuesta.');
            if (dialog) dialog.remove();
            dialog = document.createElement('dialog');
            dialog.className = 'document-send-dialog proposal-send-dialog';
            dialog.innerHTML = `<form class="p-3"><h2 class="h5">Enviar propuesta</h2>
                <div class="mb-3"><label class="form-label">Contactos de la empresa</label><div data-contacts></div><div class="small">Opcional. Sin contacto seleccionado se enviará solo a las copias internas.</div></div>
                <div class="mb-3"><label class="form-label">Remitente</label><select class="form-select" name="remitente"><option value="notificaciones">Notificaciones SERVICOM</option><option value="usuario">Correo del usuario</option></select></div>
                <div class="mb-3"><label class="form-label">Cotizaciones relacionadas</label><div data-quotes></div></div>
                <div class="mb-3"><label class="form-label">Fichas y documentos de productos</label><div data-product-files></div></div>
                <p class="small">Copias internas ✓ contacto@servicombasculas.com.mx · israel@servicombasculas.com.mx</p>
                <div class="mb-3"><label class="form-label">Asunto</label><input class="form-control" name="asunto" required maxlength="250"></div>
                <div class="mb-3"><label class="form-label" for="propuesta-mensaje">Mensaje del correo</label><textarea class="form-control" id="propuesta-mensaje" name="mensaje" rows="10" maxlength="30000" required></textarea><button type="button" class="btn btn-sm btn-outline-secondary mt-2" data-reset>Restablecer mensaje</button></div>
                <div class="d-flex justify-content-end gap-2"><button type="button" class="btn btn-secondary" data-cancel>Cancelar</button><button class="btn btn-primary" type="submit">Enviar correo</button></div></form>`;
            const form = dialog.querySelector('form');
            form.elements.asunto.value = 'Envío de cotización – ' + (data.descripcion || '');
            form.elements.remitente.options[1].textContent = 'Usuario · ' + data.correo_usuario;
            // Inserta etiquetas como texto para evitar interpretar nombres como HTML.
            function check(container, name, value, label, checked, disabled) {
                const row = document.createElement('label');
                row.className = 'd-block';
                const input = document.createElement('input');
                input.type = 'checkbox'; input.name = name; input.value = value;
                input.checked = checked; input.disabled = disabled;
                row.append(input, document.createTextNode(' ' + label)); container.append(row);
            }
            data.contactos.forEach(c => check(form.querySelector('[data-contacts]'), 'contactos[]', c.id,
                c.nombre + ' · ' + (c.correo || 'Sin correo'), String(c.id) === String(data.contacto_id) && Boolean(c.correo), !c.correo));
            data.cotizaciones.forEach(c => check(form.querySelector('[data-quotes]'), 'cotizaciones[]', c.id_coti,
                c.cot_numero || '#' + c.id_coti, false, false));
            function refreshFiles() {
                const container = form.querySelector('[data-product-files]');
                const selected = new Set(Array.from(form.querySelectorAll('[name="cotizaciones[]"]:checked')).map(i => Number(i.value)));
                const previous = new Set(Array.from(container.querySelectorAll('input:checked')).map(i => i.value));
                container.replaceChildren();
                (data.archivos_producto || []).filter(f => f.cotizaciones.some(id => selected.has(Number(id)))).forEach(f =>
                    check(container, 'archivos_producto[]', f.id, f.producto + ' · ' + f.nombre, previous.has(String(f.id)), false));
                if (!container.children.length) container.textContent = 'Sin documentos para las cotizaciones seleccionadas.';
            }
            refreshFiles();
            form.addEventListener('change', event => { if (event.target.name === 'cotizaciones[]') refreshFiles(); });
            const message = form.elements.mensaje;
            let generated = '';
            function buildMessage() {
                const contacts = Array.from(form.querySelectorAll('[name="contactos[]"]:checked'))
                    .map(input => data.contactos.find(c => String(c.id) === input.value)?.nombre).filter(Boolean);
                const selected = new Set(Array.from(form.querySelectorAll('[name="cotizaciones[]"]:checked')).map(input => input.value));
                const summaries = data.cotizaciones.filter(c => selected.has(String(c.id_coti))).map(c => c.mensaje);
                return [contacts.length ? 'Hola ' + contacts.join(' y ') + ',' : 'Hola, equipo SERVICOM:', '',
                    'Compartimos las siguientes cotizaciones:', '', ...summaries.flatMap(s => [s, '']),
                    'Quedamos atentos a sus comentarios.'].join('\n');
            }
            function refreshMessage() {
                const next = buildMessage();
                if (message.value === generated) message.value = next;
                generated = next;
            }
            refreshMessage();
            form.addEventListener('change', function (event) {
                if (event.target.name === 'contactos[]' || event.target.name === 'cotizaciones[]') refreshMessage();
            });
            form.querySelector('[data-reset]').onclick = async function () {
                if (message.value !== generated && !await DigitAppFeedback.confirm('¿Restablecer el mensaje automático? Se perderán las modificaciones del texto.')) return;
                message.value = generated;
            };
            form.querySelector('[data-cancel]').onclick = () => dialog.close();
            form.addEventListener('submit', async function (event) {
                event.preventDefault();
                const fields = new FormData(form); fields.append('csrf', data.csrf);
                const submit = form.querySelector('[type=submit]'); submit.disabled = true;
                try {
                    const result = await fetch(endpoint, {method:'POST', body:fields});
                    const body = await result.json();
                    if (!result.ok && !body.enviado) throw new Error(body.error || 'No se pudo enviar.');
                    if (!body.resultado) throw new Error('No se pudo confirmar el resultado. Revisa el servidor antes de reenviar.');
                    dialog.close();
                    const expires = Date.now() + 5000;
                    try { sessionStorage.setItem('digitapp:propuesta-resultado', JSON.stringify({result:body.resultado, expires})); }
                    catch (_) { showResult(body.resultado, expires); return; }
                    location.reload();
                } catch (error) { DigitAppFeedback.message(error.message, 'error'); }
                finally { submit.disabled = false; }
            });
            document.body.append(dialog); dialog.showModal();
        } catch (error) { DigitAppFeedback.message(error.message, 'error'); }
    }
    button.classList.remove('d-none');
    button.addEventListener('click', open);
});
