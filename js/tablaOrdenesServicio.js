'use strict';

// Inicializa el listado general de órdenes de servicio y sus filtros.
(async function () {
    const table = new DataTable('#tabla-ordenes-servicio', getDataTableOptions({
        data: [], order: [[9, 'desc']], orderCellsTop: true,
        columns: [
            {data: 'fecha_generacion', render: (value, type) => type === 'display' ? OS.date(value) : value},
            {data: 'numero_servicio', render: (value, type, row) => type === 'display' ? `<a class="entity-link fw-semibold" href="ver_orden_servicio.php?id=${Number(row.id)}">${OS.escape(value)}</a>` : value},
            {data: 'fecha_programacion', defaultContent: '', render: (value, type) => type === 'display' ? (value ? OS.date(value) : '—') : (value || '')},
            {data: 'descripcion_corta', className: 'order-short-description-column', defaultContent: '',
                render: (value, type) => type === 'display'
                    ? '<span class="table-text-wrap table-text-wrap-2-lines">' + DataTable.render.text().display(value || '') + '</span>'
                    : (value || '')},
            {data: 'empresa_nombre', className: 'table-razon-social-column', render: (value, type, row) => type === 'display' ? `<a class="entity-link" href="ver_empresa.php?id=${Number(row.empresa_id)}">${OS.escape(value)}</a>` : value},
            {data: 'entrega_contacto', className: 'table-contacto-column', defaultContent: '', render: DataTable.render.text()},
            {data: 'tipo', render: (value, type) => type === 'display' ? OS.escape(OS.types[value] || value) : (OS.types[value] || value)},
            {data: 'estatus', render: (value, type, row) => type === 'display'
                ? (Number(row.sellada) ? '<span class="badge text-bg-success">Aprobada y firmada</span>' : `<select class="form-select form-select-sm os-status-select" aria-label="Estatus de ${OS.escape(row.numero_servicio)}">${Object.entries(OS.statuses).map(([key, label]) => `<option value="${key}"${key === value ? ' selected' : ''}>${OS.escape(label)}</option>`).join('')}</select>`)
                : (Number(row.sellada) ? 'Aprobada y firmada' : (OS.statuses[value] || value))},
            {data: 'version_documental', defaultContent: '', render: (value, type, row) => type !== 'display' ? (value || '') : value
                ? `<a class="entity-link" target="_blank" rel="noopener" title="Consultar PDF oficial" href="../backend/documentos/version_pdf.php?tipo=orden_servicio&id=${Number(row.id)}"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> PDF</a>` : '—'},
            {data: 'updated_at', render: (value, type, row) => type === 'display' ? OS.date(value, true) : value + String(row.id).padStart(10, '0')}
        ]
    }));
    applyColumnFilters(table);
    document.querySelector('#tabla-ordenes-servicio tbody').addEventListener('change', async event => {
        const select = event.target.closest('.os-status-select');
        if (!select) { return; }
        const row = table.row(select.closest('tr'));
        const data = row.data();
        select.disabled = true;
        try {
            const result = await OS.request('status', {id: data.id, version: data.version, estatus: select.value}, true);
            window.DigitAppMasterSync?.publish('orden_servicio', data.id);
            row.data({...data, ...result.order}).draw(false);
            OS.message('mensaje_servicios', 'Estatus actualizado.', true);
        } catch (error) { OS.message('mensaje_servicios', error.message); row.data(data).draw(false); }
    });
    // Actualiza cliente y contacto desde los registros maestros sin recargar la página.
    async function refreshServiceOrders() {
        const result = await OS.request('list');
        table.clear().rows.add(result.data).draw();
    }
    document.addEventListener('DOMContentLoaded', () => {
        window.DigitAppMasterSync?.subscribe(() => refreshServiceOrders().catch(error => OS.message('mensaje_servicios', error.message)));
    });
    try { await refreshServiceOrders(); }
    catch (error) { OS.message('mensaje_servicios', error.message); }
})();
