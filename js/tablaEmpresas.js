const empresaDeleteColumn = document.querySelector('#example thead .admin-delete-column');
let table = new DataTable('#example', getDataTableOptions({
    order: [[0, 'desc']],
    // Las altas manuales recientes aparecen primero; las históricas quedan al final.
    orderFixed: {pre: [[8, 'asc']]},
    responsive: false,
    scrollX: true,
    columnDefs: empresaDeleteColumn ? [{targets: -1, orderable: false, searchable: false}] : []
}));

applyColumnFilters(table);

// Actualiza el rol comercial desde el listado sin abandonar la tabla.
document.querySelector('#example tbody').addEventListener('change', async function (event) {
    const select = event.target.closest('.empresa-role-select');
    if (!select) { return; }
    const previous = select.dataset.previous || select.value;
    select.disabled = true;
    try {
        const response = await fetch('../backend/empresas/actualizar_rol_empresa.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
            body: new URLSearchParams({
                id: select.dataset.id,
                version: select.dataset.version,
                rol: select.value,
                csrf: document.querySelector('[data-empresas-csrf]').dataset.empresasCsrf
            })
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok || data.error) { throw new Error(data.error || 'No fue posible actualizar el rol.'); }
        select.dataset.version = data.version;
        select.dataset.previous = data.rol;
        document.querySelectorAll('.empresa-commercial-select[data-id="' + select.dataset.id + '"]').forEach(commercial => { commercial.dataset.version = data.version; });
    } catch (error) {
        select.value = previous;
        DigitAppFeedback.message(error.message);
    } finally {
        select.disabled = false;
    }
});

document.querySelectorAll('.empresa-role-select').forEach(select => { select.dataset.previous = select.value; });

// Recarga las filas de empresas con sus nombres y contactos actuales desde los registros maestros.
async function actualizarTablaEmpresasMaestras() {
    const response = await fetch(location.href, {cache: 'no-store', credentials: 'same-origin'});
    if (!response.ok) { throw new Error('No se pudieron actualizar las empresas.'); }
    const documentUpdated = new DOMParser().parseFromString(await response.text(), 'text/html');
    table.clear().rows.add(Array.from(documentUpdated.querySelectorAll('#example tbody tr'))).draw();
}
window.DigitAppMasterSync?.subscribe(() => actualizarTablaEmpresasMaestras().catch(error => console.error(error)));


// Guarda el estado comercial elegido desde la tabla sin modificar el rol.
document.querySelector('#example tbody').addEventListener('change', async function (event) {
    const select = event.target.closest('.empresa-commercial-select');
    if (!select) { return; }
    const previous = select.dataset.previous || select.value;
    select.disabled = true;
    try {
        const response = await fetch('../backend/empresas/actualizar_estado_comercial.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
            body: new URLSearchParams({
                id: select.dataset.id, version: select.dataset.version, estado: select.value,
                csrf: document.querySelector('[data-empresas-csrf]').dataset.empresasCsrf
            })
        });
        const data = await response.json();
        if (!response.ok || data.error) { throw new Error(data.error || 'No fue posible actualizar el estado.'); }
        select.dataset.version = data.version;
        select.dataset.previous = data.estado;
        document.querySelectorAll('.empresa-role-select[data-id="' + select.dataset.id + '"]').forEach(role => { role.dataset.version = data.version; });
    } catch (error) {
        select.value = previous;
        DigitAppFeedback.message(error.message);
    } finally {
        select.disabled = false;
    }
});
document.querySelectorAll('.empresa-commercial-select').forEach(select => { select.dataset.previous = select.value; });
