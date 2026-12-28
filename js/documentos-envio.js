// Comparte documentos mediante el PDF del servidor y el correo SMTP.
(function () {
    'use strict';
    const types = {'informe-ver-pdf': 'informe', 'informe-enviar-documento': 'informe',
        'os-ver-pdf': 'orden', 'os-enviar-documento': 'orden'};
    const internal = ['contacto@servicombasculas.com.mx', 'israel@servicombasculas.com.mx'];
    let dialog;
    let current;
    // Construye una sola ventana reutilizable para los tres documentos.
    function createDialog() {
        if (dialog) return dialog;
        dialog = document.createElement('dialog');
        dialog.className = 'document-send-dialog';
        dialog.innerHTML = `<form>
            <h2 class="h5">Enviar informe</h2>
            <p class="text-muted" data-doc-number></p><p data-signature-note hidden>Las firmas temporales no están disponibles. El PDF se enviará sin firmas.</p>
            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="document-contact-switch" data-contact-check><label class="form-check-label" for="document-contact-switch">Enviar al contacto</label></div>
            <input type="email" class="form-control mb-3" data-contact-email aria-label="Correo del contacto">
            <div class="mb-2">Copias internas</div>
            <div class="document-internal-copy"><i class="bi bi-check-circle-fill text-success" aria-hidden="true"></i> contacto@servicombasculas.com.mx</div>
            <div class="document-internal-copy"><i class="bi bi-check-circle-fill text-success" aria-hidden="true"></i> israel@servicombasculas.com.mx</div>
            <div class="document-internal-copy mt-3"><i class="bi bi-check-circle-fill text-success" aria-hidden="true"></i> Descargar PDF en este dispositivo</div>
            <label class="form-label mt-3">Asunto<input class="form-control" name="asunto" maxlength="250" required></label>
            <label class="form-label mt-2">Mensaje<textarea class="form-control" name="mensaje" rows="6" maxlength="30000" required></textarea></label>
            <div class="d-flex justify-content-end gap-2 mt-4">
              <button type="button" class="btn btn-secondary" data-close>Cancelar</button>
              <button type="submit" class="btn btn-primary">Enviar correo</button>
            </div></form>`;
        document.body.append(dialog);
        dialog.querySelector('[data-close]').addEventListener('click', () => dialog.close());
        const contact = dialog.querySelector('[data-contact-check]');
        const email = dialog.querySelector('[data-contact-email]');
        contact.addEventListener('change', () => { email.disabled = !contact.checked; email.required = contact.checked; });
        dialog.querySelector('form').addEventListener('submit', send);
        return dialog;
    }
    // Obtiene la ruta del documento sin aceptar rutas de archivos del usuario.
    function endpoint(type, id, action) {
        return '../backend/documentos/api.php?' + new URLSearchParams({tipo: type, id, accion: action});
    }
    // Abre el modal con el contacto vigente y las copias predeterminadas.
    async function open(type, id) {
        try {
            const response = await fetch(endpoint(type, id, 'datos'), {cache: 'no-store'});
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || 'No se pudo preparar el envío.');
            createDialog();
            current = {type, id, csrf: data.csrf};
            dialog.querySelector('[data-doc-number]').textContent = data.numero;
            dialog.querySelector('h2').textContent = type === 'informe' ? 'Enviar informe' : 'Enviar orden de servicio';
            const email = dialog.querySelector('[data-contact-email]');
            const check = dialog.querySelector('[data-contact-check]');
            email.value = data.correo || '';
            check.checked = Boolean(email.value && email.validity.valid);
            email.disabled = !check.checked;
            email.required = check.checked;
            const form = dialog.querySelector('form');
            const label = type === 'informe' ? 'informes ' : 'orden de servicio ';
            form.elements.asunto.value = 'SERVICOM envío ' + label + data.numero;
            form.elements.mensaje.value = 'Buen día' + (data.contacto ? ', ' + data.contacto : '') +
                ',\n\nCompartimos la documentación del servicio: ' + label + data.numero +
                '.\n\nQuedamos atentos a su confirmación.\n\nNotificaciones Servicom';
            dialog.querySelector('[data-signature-note]').hidden = type !== 'orden' || Boolean(window.DigitAppOrderSignatures?.get());
            dialog.showModal();
        } catch (error) { DigitAppFeedback.message(error.message); }
    }
    // Descarga el PDF generado incluso si el servicio de correo falla.
    async function send(event) {
        event.preventDefault();
        const button = dialog.querySelector('[type=submit]');
        const contact = dialog.querySelector('[data-contact-check]').checked
            ? dialog.querySelector('[data-contact-email]').value.trim() : '';
        const cc = [...internal];
        const to = contact ? [contact] : cc.splice(0, 1);
        if (!to.length) { DigitAppFeedback.notify('Selecciona al menos un destinatario.', 'warning'); return; }
        const body = new URLSearchParams({csrf: current.csrf, descargar: '1'});
        const fields = dialog.querySelector('form').elements;
        body.set('asunto', fields.asunto.value);
        body.set('mensaje', fields.mensaje.value);
        const signatures = current.type === 'orden' ? window.DigitAppOrderSignatures?.get() : null;
        if (signatures) Object.entries(signatures).forEach(([key, value]) => body.append(key, value));
        to.forEach(value => body.append('para[]', value));
        cc.filter(value => !to.includes(value)).forEach(value => body.append('cc[]', value));
        button.disabled = true;
        try {
            const response = await fetch(endpoint(current.type, current.id, 'enviar'), {method: 'POST', body});
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || 'No se pudo generar el documento.');
            if (signatures && data.ok) window.DigitAppOrderSignatures?.consume();
            if (data.pdf) {
                const bytes = Uint8Array.from(atob(data.pdf), character => character.charCodeAt(0));
                const url = URL.createObjectURL(new Blob([bytes], {type: 'application/pdf'}));
                const link = document.createElement('a');
                link.href = url;
                link.download = data.nombre;
                document.body.append(link); link.click(); link.remove();
                setTimeout(() => URL.revokeObjectURL(url), 300000);
            }
            dialog.close();
            if (data.ok) DigitAppFeedback.notify('Correo enviado al servicio de correo.', 'success');
            else DigitAppFeedback.message(data.error || 'No se pudo enviar el correo.', 'warning');
        } catch (error) { DigitAppFeedback.message(error.message); }
        finally { button.disabled = false; }
    }
    // Atiende botones compartidos cuando el detalle ya tiene su identificador.
    document.addEventListener('click', event => {
        const button = event.target.closest('button[data-documento], #informe-ver-pdf, #informe-enviar-documento, #os-ver-pdf, #os-enviar-documento');
        if (!button) return;
        const type = button.dataset.documento || types[button.id];
        const id = button.dataset.documentoId;
        if (!type || !id) return;
        const sending = button.dataset.documentoAccion === 'enviar' || button.id.includes('enviar');
        if (sending) open(type, id);
        else {
            // Abre y enfoca la pestaña del PDF cuando el navegador lo permite.
            const tab = window.open('', '_blank');
            if (!tab) { DigitAppFeedback.message('Permite las pestañas emergentes para ver el PDF.', 'warning'); return; }
            tab.opener = null;
            tab.location.href = endpoint(type, id, 'pdf');
            tab.focus();
        }
    });
}());
