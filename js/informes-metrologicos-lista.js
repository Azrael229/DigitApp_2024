// Carga el listado persistente de informes y aplica los controles compartidos.
(async function cargarInformesMetrologicos() {
    const mensaje = document.getElementById('informes-mensaje');
    const tabla = document.getElementById('informes-tabla');
    try {
        const respuesta = await fetch('../backend/informes_metrologicos/api.php?action=list');
        const datos = await respuesta.json();
        if (!respuesta.ok) throw new Error(datos.error || 'No fue posible consultar los informes.');
        const estados = { borrador: 'En edición', pendiente_aprobacion: 'Pendiente de aprobación', aprobado: 'Aprobado' };
        datos.reports.forEach((informe) => {
            const fila = tabla.tBodies[0].insertRow();
            const fecha = fila.insertCell();
            fecha.className = 'table-nowrap';
            fecha.dataset.order = informe.created_at || '';
            fecha.textContent = DigitAppDate.date(informe.created_at);
            const folio = fila.insertCell();
            folio.className = 'table-nowrap';
            const enlace = document.createElement('a');
            enlace.className = 'entity-link';
            enlace.href = `informe.php?id=${encodeURIComponent(informe.id)}&modo=consulta`;
            enlace.textContent = informe.folio || '—';
            folio.append(enlace);
            const capacidad = [DigitAppMeasure.format(informe.capacidad_maxima, true), informe.unidad].filter(Boolean).join(' ');
            [[informe.empresa, 'table-razon-social-column'], [informe.contacto, 'table-contacto-column'],
                [informe.descripcion, ''], [capacidad, 'table-nowrap informe-max-column']]
                .forEach(([valor, clase]) => {
                    const celda = fila.insertCell();
                    celda.className = clase;
                    celda.textContent = valor || '—';
                });
            const estado = fila.insertCell();
            estado.className = 'table-nowrap';
            const etiqueta = document.createElement('span');
            const colores = {borrador: 'cot-status', pendiente_aprobacion: 'text-bg-warning', aprobado: 'text-bg-success'};
            etiqueta.className = 'badge ' + (colores[informe.estado] || 'text-bg-secondary');
            etiqueta.textContent = estados[informe.estado] || informe.estado || '—';
            estado.append(etiqueta);
        });
        mensaje.hidden = datos.reports.length > 0;
        if (!mensaje.hidden) mensaje.textContent = 'No hay informes registrados.';
        if (window.jQuery?.fn.DataTable) {
            const listado = jQuery(tabla).DataTable(getDataTableOptions({ order: [[0, 'desc']], orderCellsTop: true }));
            applyColumnFilters(listado);
        }
    } catch (error) { mensaje.hidden = true; DigitAppFeedback.message(error.message); }
})();
