'use strict';

const catalogAdmin = document.getElementById('catalog-admin');
const catalogSelect = document.getElementById('admin-catalog-select');
const catalogBody = document.getElementById('admin-catalog-body');
let catalogItems = [];
let catalogLoadId = 0;
// Usa los controles y filtros compartidos; las acciones no se buscan ni ordenan.
const catalogTable = $('#admin-catalog-table').DataTable(getDataTableOptions({
    orderCellsTop: true,
    columnDefs: [{targets: -1, searchable: false, orderable: false}]
}));
applyColumnFilters(catalogTable);
const catalogGroups = {producto: 'Producto', servicio: 'Servicio', bascula: 'Báscula', pesa: 'Pesa'};

// El nombre visible identifica el catálogo al que se añadirá la opción.
function nombreCatalogoActual() {
    return catalogSelect.selectedOptions[0]?.textContent.trim() || 'catálogo';
}
function actualizarBotonCatalogo() {
    const button = document.getElementById('admin-catalog-add');
    button.replaceChildren();
    const icon = document.createElement('i');
    icon.className = 'bi bi-plus-lg';
    icon.setAttribute('aria-hidden', 'true');
    button.append(icon, document.createTextNode(' Añadir a ' + nombreCatalogoActual()));
    button.title = 'Añadir opción a ' + nombreCatalogoActual();
    button.setAttribute('aria-label', button.title);
}

// Consulta el catálogo y envía cambios con la sesión actual.
async function catalogAdminRequest(values, write = false) {
    const condition = (values.catalog || '').startsWith('cond_');
    if (condition) {
        values = {...values, group: values.catalog.slice(5)};
        delete values.catalog;
    }
    const params = new URLSearchParams({...values, ...(write ? {csrf: catalogAdmin.dataset.csrf} : {})});
    const response = await fetch((condition ? '../backend/catalogo/condiciones_cotizacion.php' : '../backend/catalogo/administracion.php') + (write ? '' : '?' + params),
        write ? {method: 'POST', body: params} : {});
    const data = await response.json().catch(() => {
        throw new Error('No se pudo leer la respuesta. Recarga la página o inicia sesión nuevamente.');
    });
    if (!response.ok || data.error) throw new Error(data.error || 'No fue posible completar la operación.');
    return data;
}

// Carga las filas sin mostrar respuestas antiguas al cambiar rápidamente de catálogo.
async function loadAdminCatalog() {
    actualizarBotonCatalogo();
    const requestId = ++catalogLoadId;
    catalogItems = [];
    catalogTable.clear().draw();
    try {
        const data = await catalogAdminRequest({catalog: catalogSelect.value});
        if (requestId !== catalogLoadId) return;
        catalogItems = data.items;
        catalogTable.rows.add(catalogItems.map(renderAdminCatalogRow)).draw();
    } catch (error) {
        if (requestId === catalogLoadId) DigitAppFeedback.message(error.message);
    }
}

// Presenta las referencias y acciones disponibles para cada opción.
function renderAdminCatalogRow(item) {
    const row = document.createElement('tr');
    [item.abreviatura ? item.nombre + ' (' + item.abreviatura + ')' : item.nombre, catalogGroups[item.grupo] || '—', item.asociados].forEach(value => {
        const cell = row.insertCell(); cell.textContent = value;
        if (value === item.asociados) cell.className = 'catalog-admin-count';
    });
    const status = document.createElement('span');
    status.className = 'badge ' + (Number(item.activo) ? 'bg-success' : 'bg-secondary');
    status.textContent = Number(item.activo) ? 'Activo' : 'Inactivo';
    row.insertCell().append(status);
    const actions = row.insertCell();
    actions.className = 'catalog-admin-action-column';
    const actionGroup = document.createElement('div');
    actionGroup.className = 'catalog-admin-actions';
    actions.append(actionGroup);
    [['edit', 'Editar'], ['active', Number(item.activo) ? 'Desactivar' : 'Activar'],
        ['merge', 'Fusionar'], ['delete', 'Eliminar']].forEach(([action, label]) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-sm ' + (action === 'delete' ? 'btn-outline-danger' : 'btn-secondary');
        button.textContent = label;
        if (catalogSelect.value.startsWith('cond_') && ['delete','merge'].includes(action)) return;
        button.disabled = action === 'delete' && Number(item.asociados) > 0;
        button.addEventListener('click', () => changeAdminCatalog(action, item));
        actionGroup.append(button);
    });
    return row;
}

// Solicita los datos necesarios y confirma operaciones sobre referencias.
async function changeAdminCatalog(action, item = {}) {
    const catalog = catalogSelect.value;
    const values = {catalog, action, id: item.id || ''};
    try {
        if (action === 'add' || action === 'edit') {
            const name = await DigitAppFeedback.prompt('Escribe el nombre de la opción.', {
                title: (action === 'add' ? 'Añadir opción · ' : 'Editar opción · ') + nombreCatalogoActual(), value: item.nombre, maxLength: 100
            });
            if (!name?.trim()) return;
            values.name = name.trim();
            if (action === 'add' && ['categorias', 'equipos', 'solicitudes'].includes(catalog)) {
                const groups = catalog !== 'equipos' ? {producto: 'Producto', servicio: 'Servicio'} : {bascula: 'Báscula', pesa: 'Pesa'};
                const choice = await DigitAppFeedback.select('Selecciona el grupo', groups);
                if (choice === null) return;
                values.group = choice;
            }
            if (action === 'add' && catalog.startsWith('cond_')) {
                const group = catalog.slice(5);
                const behaviors = {
                    tiempo: {inmediato:'Inmediato', dias_habiles:'Cantidad de días hábiles', semanas:'Cantidad de semanas'},
                    entrega: {texto:'Texto'},
                    pago: {texto:'Texto', anticipo_saldo:'Anticipo y saldo', credito:'Días de crédito'},
                    garantia: {texto:'Sin vigencia', vigencia:'Con vigencia'},
                    envio: {texto:'Texto'}
                };
                const choice = await DigitAppFeedback.select('Tipo de condición', behaviors[group]);
                if (choice === null) return;
                values.behavior = choice;
            }
            if (catalog === 'solicitudes') {
                const abbreviation = await DigitAppFeedback.prompt('Escribe la abreviatura para la descripción corta.', {
                    title: 'Abreviatura', value: item.abreviatura, maxLength: 20
                });
                if (!abbreviation?.trim()) return;
                values.abbreviation = abbreviation.trim().toUpperCase();
            }
        } else if (action === 'active') {
            values.active = Number(item.activo) ? 0 : 1;
        } else if (action === 'merge') {
            const options = catalogItems.filter(other => String(other.id) !== String(item.id) &&
                Number(other.activo) && other.grupo === item.grupo);
            if (!options.length) { DigitAppFeedback.message('No hay otra opción activa del mismo grupo.'); return; }
            const choices = Object.fromEntries(options.map(other => [other.id, other.nombre]));
            const choice = await DigitAppFeedback.select('Fusionar con', choices, 'Selecciona la opción que conservará los registros asociados.');
            if (choice === null) return;
            values.target = choice;
            if (!await DigitAppFeedback.confirm('Se reasignarán los registros asociados y se desactivará la opción original.')) return;
        } else if (action === 'delete') {
            if (!await DigitAppFeedback.confirm('Se eliminará esta opción sin registros asociados.')) return;
        }
        await catalogAdminRequest(values, true);
        DigitAppFeedback.notify('Catálogo actualizado.', 'success');
        await loadAdminCatalog();
    } catch (error) {
        DigitAppFeedback.message(error.message);
    }
}

catalogSelect.addEventListener('change', loadAdminCatalog);
document.getElementById('admin-catalog-add').addEventListener('click', () => changeAdminCatalog('add'));
loadAdminCatalog();
