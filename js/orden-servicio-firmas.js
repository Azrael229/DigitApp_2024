'use strict';

// Las firmas solo permanecen en esta vista hasta la primera impresión.
const osSignatures = {cliente: null, tecnico: null};
let osSignaturePad = null;
let osSigningAs = '';
let osSignedFingerprint = '';
let osSignatureOrder = null;
let osSignatureSealed = false;
let osPrintSignatures = null;
let osPrinting = false;
let osSealedVersion = '';
const osSigEl = id => document.getElementById(id);

// Ajusta la resolución del lienzo y conserva los trazos al cambiar el tamaño.
function osResizePad(canvas, pad) {
    const rect = canvas.getBoundingClientRect();
    if (!rect.width || !rect.height) return;
    const ratio = Math.min(window.devicePixelRatio || 1, 2);
    const width = Math.round(rect.width * ratio);
    const height = Math.round(rect.height * ratio);
    if (canvas.width === width && canvas.height === height) return;
    const oldWidth = canvas.width / ratio, oldHeight = canvas.height / ratio;
    const data = pad.toData();
    canvas.width = width;
    canvas.height = height;
    canvas.getContext('2d').scale(ratio, ratio);
    pad.clear();
    if (data.length && oldWidth && oldHeight) {
        data.forEach(group => group.points.forEach(point => {
            point.x *= rect.width / oldWidth;
            point.y *= rect.height / oldHeight;
        }));
        pad.fromData(data);
    }
}

// Actualiza las vistas previas y habilita el sellado al aceptar ambas firmas.
function osSignatureUpdate() {
    for (const key of ['cliente', 'tecnico']) {
        const button = document.querySelector('[data-signature-open="' + key + '"]');
        const preview = button.querySelector('img');
        const label = button.querySelector('.os-signature-label');
        const accepted = !!osSignatures[key];
        if (accepted) preview.src = osSignatures[key];
        else preview.removeAttribute('src');
        preview.classList.toggle('d-none', !accepted);
        label.textContent = accepted ? 'Firma aceptada · Volver a firmar' : 'Firmar como ' + key;
        button.classList.toggle('btn-success', accepted);
        button.classList.toggle('btn-secondary', !accepted);
    }
    const ready = !!osSignatures.cliente && !!osSignatures.tecnico;
    osSigEl('os-signature-status').textContent = osSignatureSealed
        ? (osPrintSignatures || ready ? 'Ambas firmas están listas para imprimir.' : 'Puedes volver a firmar para imprimir con firmas.')
        : (ready ? 'Ambas firmas fueron aceptadas. Ya puedes sellar la orden.' : 'Se requieren ambas firmas para sellar la orden.');
    const seal = osSigEl('os-seal');
    if (seal) seal.disabled = !ready || osSignatureSealed;
    if (osSignatureSealed && ready) osPrintSignatures = {...osSignatureCapture(), modo_firma: 'temporal'};
}

// Abre una superficie exclusiva para la persona seleccionada.
function osOpenSignature(key) {
    const name = osSigEl(key === 'cliente' ? 'os-client-name' : 'os-tech-name');
    if (!name.value.trim()) { name.focus(); return; }
    osSigningAs = key;
    const dialog = osSigEl('os-signature-dialog');
    osSigEl('os-signature-title').textContent = key === 'cliente' ? 'Firma del cliente' : 'Firma del técnico';
    osSigEl('os-signature-declaration').textContent =
        'Al firmar y aceptar, ' + name.value.trim() + ' declara su aceptación del contenido de esta orden de servicio.';
    osSigEl('os-signature-error').classList.add('d-none');
    dialog.showModal();
    const canvas = osSigEl('os-signature-canvas');
    if (!osSignaturePad) osSignaturePad = new SignaturePad(canvas, {minWidth: 0.8, maxWidth: 2.5});
    osResizePad(canvas, osSignaturePad);
    osSignaturePad.clear();
}

// Descarta los trazos sin aceptar o modificar una firma previa.
function osCloseSignature() {
    osSignaturePad?.clear();
    osSigningAs = '';
}

document.querySelectorAll('[data-signature-open]').forEach(button =>
    button.addEventListener('click', () => osOpenSignature(button.dataset.signatureOpen)));
osSigEl('os-signature-clear').addEventListener('click', () => {
    osSignaturePad?.clear();
    osSigEl('os-signature-error').classList.add('d-none');
});
osSigEl('os-signature-cancel').addEventListener('click', () => osSigEl('os-signature-dialog').close());
osSigEl('os-signature-dialog').addEventListener('close', osCloseSignature);
osSigEl('os-signature-accept').addEventListener('click', () => {
    if (!osSignaturePad || osSignaturePad.isEmpty()) {
        osSigEl('os-signature-error').textContent = 'Dibuja la firma antes de aceptar.';
        osSigEl('os-signature-error').classList.remove('d-none');
        return;
    }
    if (!osSigningAs) return;
    if (osSignatureSealed && osPrintSignatures) {
        osPrintSignatures = null;
        osSignatures.cliente = null;
        osSignatures.tecnico = null;
    }
    osSignatures[osSigningAs] = osSignaturePad.toDataURL('image/png');
    osSigEl('os-signature-dialog').close();
    osSignatureUpdate();
});
window.addEventListener('resize', () => {
    if (osSigEl('os-signature-dialog').open && osSignaturePad)
        osResizePad(osSigEl('os-signature-canvas'), osSignaturePad);
});
for (const [id, key] of [['os-client-name', 'cliente'], ['os-tech-name', 'tecnico']]) {
    osSigEl(id).addEventListener('input', () => {
        osSignatures[key] = null;
        if (osSignatureSealed) osPrintSignatures = null;
        osSignatureUpdate();
    });
}

// Mantiene la captura disponible después del sello y descarta firmas de otra versión.
function osSignatureRender(order, fingerprint) {
    osSignatureOrder = order;
    osSignatureSealed = !!order.sellada;
    osSigEl('os-signature-section').classList.remove('d-none');
    osSigEl('os-signature-capture').classList.remove('d-none');
    osSigEl('os-admin-edit-note').classList.toggle('d-none', !order.firmas?.editado_admin_at);
    const version = String(order.id) + ':' + String(order.version);
    if ((!order.sellada && osSignedFingerprint && osSignedFingerprint !== fingerprint)
        || (order.sellada && osSealedVersion && osSealedVersion !== version)) {
        osSignatures.cliente = null;
        osSignatures.tecnico = null;
        osPrintSignatures = null;
        if (osSigEl('os-signature-dialog').open) osSigEl('os-signature-dialog').close();
    }
    osSignedFingerprint = fingerprint;
    osSealedVersion = order.sellada ? version : '';
    if (!osSigEl('os-client-name').value) osSigEl('os-client-name').value = order.entrega_contacto || '';
    if (order.sellada && order.firmas) {
        if (!osSigEl('os-tech-name').value) osSigEl('os-tech-name').value = order.firmas.tecnico?.nombre || '';
    }
    osSignatureUpdate();
}

// Recoge las firmas aceptadas y los nombres asociados.
function osSignatureCapture() {
    const client = osSigEl('os-client-name').value.trim();
    const tech = osSigEl('os-tech-name').value.trim();
    if (!client || !tech || !osSignatures.cliente || !osSignatures.tecnico)
        throw new Error('Se requieren los nombres y ambas firmas aceptadas.');
    return {firma_cliente: osSignatures.cliente, firma_tecnico: osSignatures.tecnico,
        nombre_cliente: client, nombre_tecnico: tech, consentimiento: '1'};
}

// Prepara la primera impresión firmada tras sellar.
function osSignatureKeep(signatures, mode) {
    osPrintSignatures = {...signatures, modo_firma: mode};
    osSignatures.cliente = null;
    osSignatures.tecnico = null;
    osSignatureUpdateAfterPrintPreparation();
}

// Actualiza las vistas sin reemplazar la impresión firmada pendiente.
function osSignatureUpdateAfterPrintPreparation() {
    for (const button of document.querySelectorAll('[data-signature-open]')) {
        button.querySelector('img').removeAttribute('src');
        button.querySelector('img').classList.add('d-none');
        button.querySelector('.os-signature-label').textContent = 'Volver a firmar como ' + button.dataset.signatureOpen;
        button.classList.remove('btn-success');
        button.classList.add('btn-secondary');
    }
    osSigEl('os-signature-status').textContent = 'Orden sellada. La próxima impresión incluirá ambas firmas.';
}

// Descarga y abre el PDF sellado, consumiendo las firmas temporales al generarlo.
async function osPrintOrder(event) {
    event.preventDefault();
    if (!osSignatureOrder || osPrinting) return;
    const signatures = osPrintSignatures ? {...osPrintSignatures} : null;
    const url = '../fpdf/ordenServicioPDF.php?id=' + Number(osSignatureOrder.id) + '&sin_firmas=1';
    if (!osSignatureSealed) {
        window.open(url, '_blank', 'noopener');
        return;
    }
    const tab = window.open('about:blank', '_blank');
    if (tab) tab.opener = null;
    osPrinting = true;
    try {
        const body = new URLSearchParams({id: osSignatureOrder.id, download: '1',
            csrf: document.querySelector('[data-auth-csrf]').dataset.authCsrf, ...(signatures || {})});
        const response = await fetch(signatures ? '../fpdf/ordenServicioPDF.php' : url + '&download=1',
            signatures ? {method: 'POST', body} : {});
        if (!response.ok || !response.headers.get('content-type')?.includes('application/pdf'))
            throw new Error('No se pudo generar el PDF. Intenta nuevamente.');
        const pdfUrl = URL.createObjectURL(await response.blob());
        const filename = response.headers.get('content-disposition')?.match(/filename="?([^";]+)"?/i)?.[1]
            || osSignatureOrder.numero_servicio + '.pdf';
        const link = document.createElement('a');
        link.href = pdfUrl;
        link.download = filename;
        document.body.appendChild(link);
        link.click();
        link.remove();
        if (tab) {
            tab.location.href = pdfUrl;
            tab.focus();
        }
        if (signatures) {
            osPrintSignatures = null;
            osSignatures.cliente = null;
            osSignatures.tecnico = null;
            osSignatureUpdate();
        }
        setTimeout(() => URL.revokeObjectURL(pdfUrl), 300000);
    } catch (error) {
        tab?.close();
        OS.message('mensaje_servicio', error.message);
    } finally {
        osPrinting = false;
    }
}
osSigEl('os-print').addEventListener('click', osPrintOrder);

osSigEl('os-edit').addEventListener('click', event => {
    if (!osSignatureSealed) return;
    event.preventDefault();
    osSigEl('os-admin-dialog').showModal();
});
osSigEl('os-admin-cancel').addEventListener('click', () => osSigEl('os-admin-dialog').close());
osSigEl('os-admin-dialog').addEventListener('close', () => {
    osSigEl('os-admin-password').value = '';
    osSigEl('os-admin-error').classList.add('d-none');
});
osSigEl('os-admin-form').addEventListener('submit', async event => {
    event.preventDefault();
    try {
        await OS.request('authorize_edit', {id: osSignatureOrder.id, version: osSignatureOrder.version,
            admin_password: osSigEl('os-admin-password').value}, true);
        osSigEl('os-admin-dialog').close();
        location.href = 'form_orden_servicio.php?id=' + Number(osSignatureOrder.id);
    } catch (error) {
        osSigEl('os-admin-password').value = '';
        osSigEl('os-admin-error').textContent = error.message;
        osSigEl('os-admin-error').classList.remove('d-none');
    }
});
