'use strict';
document.addEventListener('DOMContentLoaded', async () => {
    const root = document.getElementById('firmas-correo');
    if (!root) return;
    const form = root.querySelector('form');
    const select = form.elements.usuario_id;
    const fields = ['nombre','puesto','empresa','especialidad','ubicacion','telefono','correo','sitio','servicios'];
    let items = [];
    function populate() {
        const item = items.find(row => String(row.id) === select.value);
        if (!item) return;
        fields.forEach(key => { form.elements[key].value = item[key] ?? (key === 'nombre' ? item.nombre_completo : ''); });
        form.elements.activo.checked = item.activo === null || Number(item.activo) === 1;
    }
    async function load(selected) {
        const response = await fetch('../backend/auth/firmas_api.php', {cache:'no-store'});
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || 'No se pudieron cargar las firmas.');
        items = data.items;
        select.replaceChildren(...items.map(row => new Option(row.nombre_completo, row.id)));
        if (selected) select.value = selected;
        populate();
    }
    select.addEventListener('change', populate);
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const body = new FormData(form); body.append('csrf', root.dataset.csrf);
        const button = form.querySelector('[type=submit]'); button.disabled = true;
        try {
            const response = await fetch('../backend/auth/firmas_api.php', {method:'POST', body});
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || 'No se pudo guardar la firma.');
            await load(select.value);
            DigitAppFeedback.notify('Firma guardada correctamente.', 'success');
        } catch (error) { DigitAppFeedback.message(error.message); }
        finally { button.disabled = false; }
    });
    try { await load(); } catch (error) { DigitAppFeedback.message(error.message); }
});
