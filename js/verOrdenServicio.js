'use strict';

const osDetailId = new URLSearchParams(location.search).get('id');
const osDetailContainer = document.querySelector('.detail-page');
const osIsAdmin = osDetailContainer?.dataset.esAdministrador === '1';
let osDetailVersion = '';
let osDetailAvailableEquipment = [];
let osDetailFingerprint = '';

// Añade el sello al grupo de acciones del encabezado.
const osSealButton = document.createElement('button');
osSealButton.type = 'button';
osSealButton.id = 'os-seal';
osSealButton.className = 'btn btn-success d-none';
osSealButton.textContent = 'Aprobar y sellar';
document.getElementById('os-edit').before(osSealButton);

// Completa los encabezados de las acciones disponibles por equipo.
['Nuevo informe', 'Informe metrológico'].forEach((titulo) => {
    const header = document.createElement('th');
    header.scope = 'col';
    header.textContent = titulo;
    document.querySelector('#os-detail-equipment thead tr').append(header);
});
if (osIsAdmin) {
    const header = document.createElement('th');
    header.scope = 'col';
    header.textContent = 'Aprobación';
    document.querySelector('#os-detail-equipment thead tr').append(header);
}

// Construye el enlace para iniciar el informe desde el equipo de esta orden.
function osReportUrl(item) {
    const params = new URLSearchParams({ orden: osDetailId, equipo: item.id });
    return 'informe.php?' + params.toString();
}

// Añade una acción de informe a la fila del equipo.
function osReportAction(row, item, texto) {
    const cell = document.createElement('td');
    const link = document.createElement('a');
    link.className = 'btn btn-secondary btn-sm text-nowrap';
    link.href = osReportUrl(item);
    link.textContent = texto;
    if (item.informe_id) {
        const disabled = document.createElement('button');
        disabled.type = 'button';
        disabled.className = link.className;
        disabled.disabled = true;
        disabled.textContent = texto;
        cell.append(disabled);
    } else cell.append(link);
    row.append(cell);
}

// Presenta el folio y las acciones permitidas para el informe de este equipo.
function osReportStatus(row, item) {
    const cell = document.createElement('td');
    if (!item.informe_id) {
        cell.textContent = 'Sin informe';
        row.append(cell);
        return;
    }
    const aprobado = item.informe_estado === 'aprobado';
    const etiqueta = document.createElement('span');
    etiqueta.className = `badge ${aprobado ? 'text-bg-success' : 'text-bg-warning'}`;
    etiqueta.textContent = aprobado ? 'Sellado / aprobado' : item.informe_estado === 'pendiente_aprobacion' ? 'Pendiente de aprobación' : 'En edición';
    const folio = document.createElement('div');
    folio.textContent = `Folio ${item.informe_folio || '—'}`;
    cell.append(etiqueta, folio);
    const abrir = document.createElement('a');
    abrir.className = 'btn btn-secondary btn-sm mt-1 text-nowrap';
    abrir.href = `informe.php?id=${encodeURIComponent(item.informe_id)}&modo=consulta`;
    abrir.textContent = 'Ver informe';
    cell.append(abrir);
    row.append(cell);
}

// Muestra la acción de aprobación únicamente a administradores y el sello al concluirla.
function osReportApproval(row, item) {
    if (!osIsAdmin) return;
    const cell = document.createElement('td');
    if (item.informe_estado === 'aprobado') {
        const badge = document.createElement('span');
        badge.className = 'badge text-bg-success';
        badge.textContent = 'Aprobado';
        cell.append(badge);
    } else if (item.informe_estado === 'pendiente_aprobacion') {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-success btn-sm text-nowrap';
        button.dataset.aprobarInforme = item.informe_id;
        button.dataset.versionInforme = item.informe_version;
        button.textContent = 'Aprobar informe';
        cell.append(button);
    } else {
        cell.textContent = item.informe_id ? 'En edición' : '—';
    }
    row.append(cell);
}

// Crea una celda segura para la tabla de equipos del detalle.
function osDetailCell(row, value, className = '') {
    const cell = document.createElement('td');
    if (className) { cell.className = className; }
    cell.textContent = value || '—';
    row.appendChild(cell);
}

// Presenta los equipos fotografiados al guardar la orden.
function osRenderDetailEquipment(items) {
    const body = document.getElementById('os-detail-equipment-body');
    body.replaceChildren();
    document.getElementById('os-detail-equipment-empty').classList.toggle('d-none', items.length > 0);
    items.forEach(item => {
        const row = document.createElement('tr');
        osDetailCell(row, item.descripcion);
        osDetailCell(row, item.ubicacion);
        osDetailCell(row, item.marca);
        osDetailCell(row, item.modelo);
        osDetailCell(row, item.identificacion, 'table-nowrap');
        osDetailCell(row, item.numero_serie, 'table-nowrap');
        osDetailCell(row, Number(item.capacidad_maxima || 0) ? `${DigitAppMeasure.format(item.capacidad_maxima, true)} ${item.unidad || ''}` : '—', 'table-nowrap');
        osDetailCell(row, Number(item.division_real || 0) ? DigitAppMeasure.format(item.division_real, true) : '—', 'table-nowrap');
        osDetailCell(row, Number(item.division_verificacion || 0) ? DigitAppMeasure.format(item.division_verificacion, true) : '—', 'table-nowrap');
        osDetailCell(row, item.clase_exactitud, 'table-nowrap');
        osReportAction(row, item, 'Nuevo informe');
        osReportStatus(row, item);
        const pdfCell = document.createElement('td');
        if (item.informe_pdf_version) {
            const link = document.createElement('a');
            link.className = 'entity-link'; link.target = '_blank'; link.rel = 'noopener';
            link.classList.add('os-report-pdf-link');
            link.href = '../backend/documentos/version_pdf.php?tipo=informe&id=' + Number(item.informe_id);
            link.setAttribute('aria-label', 'Ver PDF del informe metrológico');
            link.title = 'Ver PDF del informe metrológico';
            link.innerHTML = '<i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>';
            pdfCell.append(link);
        } else pdfCell.textContent = '—';
        row.append(pdfCell);
        osReportApproval(row, item);
        body.appendChild(row);
    });
}

// Envía la aprobación con la sesión y versión del informe; el servidor valida el rol administrador.
async function osApproveReport(button) {
    button.disabled = true;
    try {
        const body = new URLSearchParams({
            action: 'approve',
            id: button.dataset.aprobarInforme,
            version: button.dataset.versionInforme,
            csrf: osDetailContainer.dataset.informeCsrf,
        });
        const response = await fetch('../backend/informes_metrologicos/api.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
            body,
        });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(result.error || 'No fue posible aprobar el informe.');
        if (result.advertencia) DigitAppFeedback.message(result.advertencia, 'warning');
        else OS.message('mensaje_servicio', 'Informe aprobado correctamente.', true);
        await osLoadDetail();
    } catch (error) {
        OS.message('mensaje_servicio', error.message);
        button.disabled = false;
    }
}

document.getElementById('os-detail-equipment-body').addEventListener('click', (event) => {
    const button = event.target.closest('[data-aprobar-informe]');
    if (button && osIsAdmin) osApproveReport(button);
});

// Ofrece equipos de la dirección de entrega; en SERVICOM admite todas las direcciones del cliente.
function osRenderAvailableEquipment(selectedItems, deliveryOption) {
    const deliveryId = String(deliveryOption || '');
    const selectedIds = new Set(selectedItems.map(item => String(item.empresa_equipo_id)));
    const select = document.getElementById('os-detail-equipment-select');
    select.replaceChildren(new Option('Selecciona un equipo', ''));
    osDetailAvailableEquipment.forEach(item => {
        const matchesDelivery = deliveryId === 'servicom'
            || (Number(deliveryId) > 0 && String(item.direccion_id) === deliveryId);
        if (matchesDelivery && !selectedIds.has(String(item.id))) {
            select.add(new Option([item.descripcion, item.marca, item.modelo, item.identificacion, item.numero_serie].filter(Boolean).join(' · '), item.id));
        }
    });
    document.getElementById('os-detail-add-equipment').disabled = select.options.length <= 1;
}

// Llena la vista completa de una orden de servicio.
function osRenderDetail(order) {
    osDetailVersion = order.version;
    document.getElementById('os-number').textContent = order.numero_servicio;
    const status = document.getElementById('os-status');
    status.textContent = order.sellada ? 'Aprobada y sellada' : (OS.statuses[order.estatus] || order.estatus);
    status.title = order.sellada && order.sellado_at ? 'Sellada el ' + OS.date(order.sellado_at, true) : '';
    status.className = `badge os-status ov-title-status os-status-${order.sellada ? 'completada' : order.estatus}`;
    document.getElementById('os-date').textContent = OS.date(order.fecha_generacion);
    document.getElementById('os-type').textContent = OS.types[order.tipo] || order.tipo;
    const sale = document.getElementById('os-sale');
    sale.textContent = order.numero_venta;
    sale.href = 'ver_orden_venta.php?id=' + Number(order.orden_venta_id);
    const company = document.getElementById('os-company');
    company.textContent = order.empresa_nombre;
    company.href = 'ver_empresa.php?id=' + Number(order.empresa_id);
    document.getElementById('os-fiscal').textContent = [order.fiscal_razon_social, order.fiscal_rfc, order.fiscal_regimen, order.fiscal_direccion].filter(Boolean).join('\n');
    const deliveryRole = [order.entrega_puesto_mostrado, order.entrega_departamento_mostrado].filter(Boolean).join(' · ');
    document.getElementById('os-delivery').textContent = [order.entrega_contacto, deliveryRole, order.entrega_telefono, order.entrega_correo, order.entrega_direccion_alias, order.entrega_direccion].filter(Boolean).join('\n');
    document.getElementById('os-instructions').textContent = order.trabajos_realizados || 'Sin trabajos registrados.';
    const workEditor = document.getElementById('os-work-editor');
    workEditor.classList.toggle('d-none', !!order.sellada);
    document.getElementById('os-instructions').classList.toggle('d-none', !order.sellada);
    const workInput = document.getElementById('os-work-input');
    if (!workInput.dataset.dirty) workInput.value = order.trabajos_realizados || '';
    osSavedWork = order.trabajos_realizados || '';
    osUpdateWorkState();
    osRenderDetailEquipment(order.equipos || []);
    osRenderAvailableEquipment(order.equipos || [], order.entrega_direccion_opcion);
    document.getElementById('os-detail-equipment-select').parentElement.parentElement.classList.toggle('d-none', order.sellada);
    osSealButton.classList.toggle('d-none', order.sellada);
    osSealButton.disabled = true;
    const edit = document.getElementById('os-edit');
    edit.href = 'form_orden_servicio.php?id=' + Number(order.id);
    edit.classList.toggle('d-none', order.sellada && !osIsAdmin);
    // Permite consultar el PDF de cualquier orden existente; el envío conserva el requisito de sello.
    for (const id of ['os-ver-pdf', 'os-enviar-documento']) {
        const button = document.getElementById(id);
        button.classList.remove('d-none');
        button.disabled = id === 'os-enviar-documento' && !order.sellada;
        button.title = button.disabled ? 'Disponible cuando la orden esté aprobada y sellada.' : '';
        button.dataset.documentoId = order.id;
    }
    osSignatureRender(order, osDetailFingerprint);
    const pdfButton = document.getElementById('os-ver-pdf');
    pdfButton.onclick = order.documentos_sellados?.includes('Ordenes de servicio') ? function (event) {
        event.stopPropagation();
        const tab = window.open('../backend/documentos/ordenes_servicio.php?' + new URLSearchParams({
            orden_id: order.id, accion: 'pdf_sellado'
        }), '_blank');
        if (tab) tab.opener = null;
    } : null;
    document.getElementById('os-detail').classList.remove('d-none');
}

// Sella únicamente después de recibir ambas firmas.
osSealButton.addEventListener('click', async (event) => {
    let pdfWindow = null;
    try {
        const signatures = osSignatureCapture();
        const automatic = event instanceof CustomEvent && event.detail === 1;
        if (!automatic && !await DigitAppFeedback.confirm('¿Deseas sellar esta orden con ambas firmas? Se guardará el PDF firmado en Gestión documental.')) return;
        if (!automatic) pdfWindow = window.open('about:blank', '_blank');
        osSealButton.disabled = true;
        const result = await OS.request('seal', {id: osDetailId, version: osDetailVersion, huella: osDetailFingerprint, ...signatures}, true);
        osDetailFingerprint = result.huella || '';
        osRenderDetail(result.order);
        if (pdfWindow && result.pdf_url) { pdfWindow.opener = null; pdfWindow.location.replace(result.pdf_url); }
        osSignatureKeep(signatures, 'original');
        document.dispatchEvent(new Event('digitapp:documentos-actualizados'));
        window.DigitAppMasterSync?.publish('orden_servicio', result.order.id);
        DigitAppFeedback.notify('Orden aprobada y PDF archivado.', 'success');
    } catch (error) {
        if (pdfWindow) pdfWindow.close();
        OS.message('mensaje_servicio', error.message);
        osSealButton.disabled = false;
    }
});

// Consulta la orden indicada en la dirección actual.
async function osLoadDetail() {
    if (!/^[1-9]\d*$/.test(osDetailId || '')) { throw new Error('Identificador de orden no válido.'); }
    const result = await OS.request('get', {id: osDetailId});
    osDetailFingerprint = result.huella || '';
    osDetailAvailableEquipment = result.available_equipment || [];
    osRenderDetail(result.order);
}

// Añade inmediatamente a la orden el equipo elegido desde la vista de detalle.
document.getElementById('os-detail-add-equipment').addEventListener('click', async function () {
    const select = document.getElementById('os-detail-equipment-select');
    if (!select.value) { select.focus(); return; }
    this.disabled = true;
    try {
        const result = await OS.request('equipment_add', {
            id: osDetailId, version: osDetailVersion, equipment_id: select.value
        }, true);
        osDetailFingerprint = result.huella || '';
        osDetailAvailableEquipment = result.available_equipment || osDetailAvailableEquipment;
        osRenderDetail(result.order);
        OS.message('mensaje_servicio', 'Equipo agregado correctamente.', true);
    } catch (error) {
        OS.message('mensaje_servicio', error.message);
        this.disabled = false;
    }
});

osLoadDetail().catch(error => OS.message('mensaje_servicio', error.message));
// El código compartido se carga con defer después de los scripts de esta página.
document.addEventListener('DOMContentLoaded', () => {
    window.DigitAppMasterSync?.subscribe(() => osLoadDetail().catch(error => OS.message('mensaje_servicio', error.message)));
});
// Consulta de nuevo al volver a la pestaña para incorporar cambios de otros usuarios.
window.addEventListener('focus', () => osLoadDetail().catch(error => OS.message('mensaje_servicio', error.message)));

// Distingue el texto guardado de los cambios pendientes y anula firmas obsoletas.
function osUpdateWorkState() {
    const input = document.getElementById('os-work-input');
    const state = document.getElementById('os-work-state');
    const dirty = input.value.trim() !== osSavedWork.trim();
    if (dirty) input.dataset.dirty = '1';
    else delete input.dataset.dirty;
    const saved = !!osSavedWork.trim() && !dirty;
    state.textContent = dirty ? 'Cambios sin guardar' : saved ? 'Trabajos guardados' : 'Sin trabajos guardados';
    state.className = 'badge ' + (dirty ? 'text-bg-warning' : saved ? 'text-bg-success' : 'text-bg-secondary');
    document.getElementById('os-work-save').disabled = !dirty || !input.value.trim();
    if (dirty) osInvalidateSignatures();
    osSignatureUpdate();
}

// Guarda los trabajos sin alterar las notas internas existentes.
let osSavedWork = '';
document.getElementById('os-work-input').addEventListener('input', osUpdateWorkState);
document.getElementById('os-work-save').addEventListener('click', async function () {
    const input = document.getElementById('os-work-input');
    const submitted = input.value;
    this.disabled = true;
    try {
        const result = await OS.request('work', {id: osDetailId, version: osDetailVersion, trabajos_realizados: submitted}, true);
        osSavedWork = result.order.trabajos_realizados || '';
        if (input.value === submitted) { input.value = osSavedWork; delete input.dataset.dirty; }
        osDetailFingerprint = result.huella;
        osRenderDetail(result.order);
        window.DigitAppMasterSync?.publish('orden_servicio', result.order.id);
        OS.message('mensaje_servicio', 'Trabajos guardados correctamente.', true);
    } catch (error) {
        OS.message('mensaje_servicio', error.message);
    } finally {
        osUpdateWorkState();
    }
});
