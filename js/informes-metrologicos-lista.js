// Carga el listado persistente de informes y enlaza cada registro con su formulario.
(async function cargarInformesMetrologicos() {
    const mensaje = document.getElementById('informes-mensaje');
    const tabla = document.getElementById('informes-tabla');
    try {
        const respuesta = await fetch('../backend/informes_metrologicos/api.php?action=list');
        const datos = await respuesta.json();
        if (!respuesta.ok) throw new Error(datos.error || 'No fue posible consultar los informes.');
        const estados = { borrador: 'Borrador', pendiente_aprobacion: 'Pendiente de aprobación', aprobado: 'Aprobado' };
        datos.reports.forEach((informe) => {
            const fila = tabla.tBodies[0].insertRow();
            [informe.folio, informe.fecha_informe, informe.numero_servicio, informe.empresa,
                [informe.descripcion, informe.identificacion].filter(Boolean).join(' · '), estados[informe.estado]].forEach((valor) => {
                fila.insertCell().textContent = valor || '—';
            });
            const enlace = document.createElement('a');
            enlace.className = 'btn btn-secondary btn-sm';
            enlace.href = `informe.php?id=${encodeURIComponent(informe.id)}`;
            enlace.target = '_blank';
            enlace.rel = 'noopener noreferrer';
            enlace.textContent = informe.estado === 'aprobado' ? 'Consultar' : 'Abrir';
            fila.insertCell().append(enlace);
        });
        mensaje.hidden = datos.reports.length > 0;
        if (!mensaje.hidden) mensaje.textContent = 'No hay informes registrados.';
        if (window.jQuery?.fn.DataTable) jQuery(tabla).DataTable();
    } catch (error) { mensaje.textContent = error.message; }
})();
