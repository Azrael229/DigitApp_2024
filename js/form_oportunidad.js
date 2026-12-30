'use strict';
// Inicializa el formulario, sus catálogos dependientes y el guardado de la oportunidad.
(async function () {
    const page = document.querySelector('.oportunidades-page');
    const form = document.getElementById('form-oportunidad');
    if (form.dataset.invalid) { return; }
    const fields = document.getElementById('op-fields');
    const company = document.getElementById('op-empresa');
    const contact = document.getElementById('op-contacto');
    const address = document.getElementById('op-direccion');
    const save = document.getElementById('op-guardar');
    let requestNumber = 0;
    let loading = false;
    let busy = false;
    let dirty = false;
    let initialized = false;
    const shortField = document.getElementById('op-corta');
    let catalog = [];
    let selected = new Set();
    let generatedShort = '';
    let manualShort = false;
    // Muestra las opciones seleccionables de cada grupo sin perder su estado.
    function renderRequests() {
        ['producto', 'servicio'].forEach(group => {
            const toggle = document.getElementById('op-' + group + 's');
            const container = document.getElementById('op-' + group + '-opciones');
            container.hidden = toggle.getAttribute('aria-checked') !== 'true';
            container.replaceChildren();
            if (container.hidden) return;
            catalog.filter(item => item.grupo === group).forEach(item => {
                const option = document.createElement('button');
                option.type = 'button';
                option.className = 'op-request-option op-request-category';
                option.setAttribute('role', 'checkbox');
                option.setAttribute('aria-checked', String(selected.has(String(item.id))));
                const indicator = document.createElement('span');
                indicator.className = 'op-request-indicator';
                indicator.setAttribute('aria-hidden', 'true');
                // Un único clic alterna el estado visual y la selección de la categoría.
                option.addEventListener('click', () => {
                    const checked = !selected.has(String(item.id));
                    if (checked) selected.add(String(item.id)); else selected.delete(String(item.id));
                    option.setAttribute('aria-checked', String(checked));
                    updateShort();
                    if (initialized) dirty = true;
                });
                option.append(indicator, document.createTextNode(item.nombre));
                container.append(option);
            });
        });
    }
    // Actualiza los códigos y conserva la edición manual cuando el usuario modifica la descripción.
    function updateShort() {
        const previous = generatedShort;
        generatedShort = ['producto', 'servicio'].map(group => {
            const names = catalog.filter(item => item.grupo === group && selected.has(String(item.id)))
                .map(item => item.abreviatura);
            return names.length ? (group === 'producto' ? 'PROD ' : 'SER ') + names.join(', ') : '';
        }).filter(Boolean).join(' / ');
        if (manualShort) {
            if (!previous) {
                shortField.value = [generatedShort, shortField.value.trim()].filter(Boolean).join(' / ').slice(0, 150);
            } else if (shortField.value.startsWith(previous)) {
                const suffix = shortField.value.slice(previous.length);
                shortField.value = [generatedShort, suffix.replace(/^\s*\/\s*/, '')].filter(Boolean).join(' / ').slice(0, 150);
            }
            return;
        }
        shortField.value = generatedShort.slice(0, 150);
    }
    ['producto', 'servicio'].forEach(group => {
        const toggle = document.getElementById('op-' + group + 's');
        // Alterna el grupo al primer clic y despliega sus categorías.
        toggle.addEventListener('click', () => {
            const checked = toggle.getAttribute('aria-checked') !== 'true';
            toggle.setAttribute('aria-checked', String(checked));
            if (!checked) catalog.filter(item => item.grupo === group).forEach(item => selected.delete(String(item.id)));
            renderRequests(); updateShort();
            if (initialized) dirty = true;
        });
    });
    // Permite editar directamente la descripción sugerida.
    shortField.addEventListener('input', () => { manualShort = true; });
    // Recarga contactos y direcciones de la empresa, descartando respuestas obsoletas.
    async function loadOptions(contactId = '', addressId = '') {
        const current = ++requestNumber;
        loading = true; save.disabled = true; contact.disabled = true; address.disabled = true;
        Op.select(contact, [], 'Seleccionar contacto');
        Op.select(address, [], 'Seleccionar dirección de entrega');
        try {
            const data = company.value ? await Op.request('options', {empresa_id: company.value}) : {contacts: [], addresses: []};
            if (current !== requestNumber) { return; }
            Op.select(contact, data.contacts.map(c => ({id: c.id, text: c.nombre})), 'Seleccionar contacto', contactId);
            Op.select(address, data.addresses.map(d => ({id: d.id, text: [d.tipo_direccion === 'servicom' ? 'Servicom' : d.tipo_direccion, d.alias, Op.address(d)].filter(Boolean).join(' · ')})), 'Seleccionar dirección de entrega', addressId);
            loading = false;
            save.disabled = false; contact.disabled = !company.value; address.disabled = !company.value;
            Op.message('mensaje_oportunidad', '');
        } catch (error) {
            if (current === requestNumber) { Op.message('mensaje_oportunidad', error.message + ' Vuelve a seleccionar la empresa para reintentar.'); }
        }
    }
    form.addEventListener('input', () => { if (initialized) { dirty = true; } });
    form.addEventListener('change', () => { if (initialized) { dirty = true; } });
    window.addEventListener('beforeunload', event => { if (dirty && !busy) { event.preventDefault(); event.returnValue = ''; } });
    try {
        const [companies, result] = await Promise.all([
            Op.request('companies'), page.dataset.id ? Op.request('get', {id: page.dataset.id}) : Promise.resolve(null)
        ]);
        const selectedCompany = result ? result.opportunity.empresa_id : page.dataset.empresaId;
        catalog = companies.solicitudes || [];
        selected = new Set((result?.solicitudes || []).map(item => String(item.id)));
        ['producto', 'servicio'].forEach(group => {
            document.getElementById('op-' + group + 's').setAttribute('aria-checked',
                String((result?.solicitudes || []).some(item => item.grupo === group)));
        });
        (result?.solicitudes || []).forEach(item => {
            if (!catalog.some(c => String(c.id) === String(item.id))) catalog.push(item);
        });
        renderRequests();
        Op.select(company, companies.companies.map(c => ({id: c.id, text: c.empresa})), 'Seleccionar empresa', selectedCompany || '');
        if (result) {
            const op = result.opportunity;
            ['fecha', 'estatus', 'descripcion_corta', 'descripcion_larga', 'importe', 'version'].forEach(name => { form.elements[name].value = op[name] == null ? '' : op[name]; });
            updateShort();
            const savedShort = op.descripcion_corta || '';
            manualShort = savedShort !== generatedShort;
            shortField.value = savedShort;
            document.getElementById('op-auditoria').textContent = Op.audit(op);
            await loadOptions(op.contacto_id, op.direccion_id);
        } else if (company.value) {
            await loadOptions();
        }
        fields.disabled = false;
        save.disabled = false;
        contact.disabled = !company.value; address.disabled = !company.value;
        if (jQuery.fn.select2) {
            jQuery(company).select2({width: '100%'}).on('change', () => { dirty = initialized; loadOptions(); });
            jQuery(contact).select2({width: '100%'}).on('change', () => { dirty = initialized; });
            jQuery(address).select2({width: '100%'}).on('change', () => { dirty = initialized; });
        } else {
            company.addEventListener('change', () => loadOptions());
        }
        initialized = true;
    } catch (error) { Op.message('mensaje_oportunidad', error.message); }
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy || loading || !initialized) return;
        const missing = [[company, 'empresa'], [contact, 'contacto'], [address, 'dirección de entrega']]
            .filter(([field]) => !field.value).map(([, label]) => label);
        if (missing.length && !await DigitAppFeedback.confirm(
            'Faltan los siguientes datos: ' + missing.join(', ') + '. ¿Deseas guardar la oportunidad así?',
            {title:'Datos pendientes', confirmText:'Aceptar'})) return;
        if (!form.reportValidity()) return;
        busy = true; save.disabled = true;
        const params = Object.fromEntries(new FormData(form));
        params.confirmar_incompleta = missing.length ? '1' : '0';
        params.solicitudes = JSON.stringify([...selected]);
        // Los selects deshabilitados por falta de empresa se representan como vacíos.
        params.contacto_id = contact.value; params.direccion_id = address.value;
        fields.disabled = true;
        try {
            const result = await Op.request('save', params, true);
            dirty = false;
            window.DigitAppMasterSync?.publish('oportunidad', result.opportunity.id);
            window.location.href = 'ver_oportunidad.php?id=' + encodeURIComponent(result.opportunity.id);
        } catch (error) { busy = false; fields.disabled = false; save.disabled = false; Op.message('mensaje_oportunidad', error.message); }
    });
})();
