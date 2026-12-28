'use strict';
// Configura el correo de una orden con sus contactos y PDF oficiales.
document.addEventListener('click', async function (event) {
    const button=event.target.closest('#os-enviar-documento');
    if (!button || !button.dataset.documentoId) return;
    event.stopImmediatePropagation();
    const url='../backend/documentos/enviar_paquete_orden.php?id='+encodeURIComponent(button.dataset.documentoId);
    let dialog;
    try {
        const response=await fetch(url,{cache:'no-store'});
        const data=await response.json();
        if (!response.ok) throw new Error(data.error || 'No se pudo preparar el envío.');
        dialog=document.createElement('dialog');
        dialog.className='document-send-dialog proposal-send-dialog';
        dialog.innerHTML='<form class="p-3"><h2 class="h5">Enviar orden de servicio</h2><p data-number></p><div class="mb-3"><label class="form-label">Contactos de la empresa</label><div data-contacts></div></div><div class="mb-3"><label class="form-label">Documentos PDF</label><div data-documents></div></div><p class="small">Remitente: Notificaciones SERVICOM</p><p class="small">Copias internas ✓ contacto@servicombasculas.com.mx · israel@servicombasculas.com.mx</p><div class="mb-3"><label class="form-label">Asunto</label><input name="asunto" class="form-control" required maxlength="250"></div><div class="mb-3"><label class="form-label">Mensaje</label><textarea name="mensaje" class="form-control" rows="5" required maxlength="30000"></textarea></div><div class="d-flex justify-content-end gap-2"><button type="button" class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary" type="submit">Enviar correo</button></div></form>';
        const form=dialog.querySelector('form');
        dialog.querySelector('[data-number]').textContent=data.numero;
        // Usa texto para mostrar nombres sin interpretar contenido como HTML.
        function option(container,name,value,label,checked,disabled) {
            const row=document.createElement('label'); row.className='d-block';
            const input=document.createElement('input'); input.type='checkbox'; input.name=name; input.value=value;
            input.checked=checked; input.disabled=disabled;
            row.append(input,document.createTextNode(' '+label)); container.append(row);
        }
        data.contactos.forEach(c=>option(form.querySelector('[data-contacts]'),'contactos[]',c.id,
            c.nombre+' · '+(c.correo || 'Sin correo'),String(c.id)===String(data.contacto_id) && !!c.correo,!c.correo));
        data.documentos.forEach(d=>option(form.querySelector('[data-documents]'),'documentos[]',
            d.tipo+':'+d.id+':'+d.version,(d.tipo==='informe' ? 'Informe ' : 'Orden ')+d.nombre+
            (d.disponible ? ' · V'+d.version : d.estado && d.estado!=='aprobado' ? ' · Pendiente de aprobación' : ' · PDF sin archivar'),
            d.tipo==='orden_servicio' && d.disponible,!d.disponible));
        if (!data.documentos.length) form.querySelector('[data-documents]').textContent='No hay documentos asociados.';
        // Actualiza la propuesta mientras el usuario no haya editado cada campo.
        let subjectEdited=false, bodyEdited=false;
        form.elements.asunto.addEventListener('input',()=>{ subjectEdited=true; });
        form.elements.mensaje.addEventListener('input',()=>{ bodyEdited=true; });
        function updateMessage() {
            const fields=new FormData(form);
            const selected=fields.getAll('documentos[]');
            const order=selected.some(v=>v.startsWith('orden_servicio:'));
            const reports=data.documentos.filter(d=>d.tipo==='informe' && selected.some(v=>v.startsWith('informe:'+d.id+':')));
            const numbers=reports.map(d=>d.nombre).join(', ');
            const contact=data.contactos.find(c=>String(c.id)===String(fields.get('contactos[]')));
            const subject=order && reports.length ? 'SERVICOM envío de órdenes de servicio e informes '+data.numero+' · '+numbers
                : order ? 'SERVICOM envío orden de servicio '+data.numero
                : reports.length ? 'SERVICOM envío informes '+numbers : 'SERVICOM envío de documentación';
            const docs=[order ? 'orden de servicio '+data.numero : '', reports.length ? 'informes '+numbers : ''].filter(Boolean).join(' e ');
            if (!subjectEdited) form.elements.asunto.value=subject;
            if (!bodyEdited) form.elements.mensaje.value='Buen día'+(contact ? ', '+contact.nombre : '')+',\n\nCompartimos la documentación del servicio'+(docs ? ': '+docs : '')+'.\n\nQuedamos atentos a su confirmación.\n\nNotificaciones Servicom';
        }
        form.addEventListener('change', updateMessage);
        updateMessage();
        dialog.querySelector('[data-close]').onclick=()=>dialog.close();
        dialog.onclose=()=>dialog.remove();
        form.onsubmit=async function (submitEvent) {
            submitEvent.preventDefault();
            const fields=new FormData(form); fields.append('csrf',data.csrf);
            if (!fields.getAll('documentos[]').length) { DigitAppFeedback.message('Selecciona al menos un PDF.'); return; }
            const submit=form.querySelector('[type=submit]'); submit.disabled=true;
            try {
                const sent=await fetch(url,{method:'POST',body:fields});
                const result=await sent.json();
                if (!sent.ok) throw new Error(result.error || 'No se pudo confirmar el envío.');
                dialog.close(); DigitAppFeedback.saved('Correo enviado con '+result.documentos+' PDF.');
            } catch (error) { DigitAppFeedback.message(error.message); }
            finally { submit.disabled=false; }
        };
        document.body.append(dialog); dialog.showModal();
    } catch (error) { if (dialog) dialog.remove(); DigitAppFeedback.message(error.message); }
}, true);
