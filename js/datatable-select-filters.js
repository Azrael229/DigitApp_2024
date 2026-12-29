'use strict';

// Cierra los selectores al pulsar fuera de su resumen y sus opciones.
document.addEventListener('pointerdown', event => {
    document.querySelectorAll('.dt-select-filter[open]').forEach(select => {
        if (!select.contains(event.target)) select.open = false;
    });
});

// Crea filtros de selección múltiple a partir de los valores de cada columna.
window.DigitAppTableSelect = {
    create(api, index, search, onChange) {
        const values = [...new Set(api.column(index).nodes().toArray().map(cell => cell.textContent.trim()).filter(Boolean))]
            .sort((a,b) => a.localeCompare(b, 'es', {sensitivity:'base'}));
        const selected = new Set();
        // Recupera únicamente las opciones cuyo texto coincide con la búsqueda guardada.
        const escape = value => value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        if (search.startsWith('^(?:') && search.endsWith(')$')) {
            try {
                const match = new RegExp(search, 'i');
                values.forEach(value => { if (match.test(value)) selected.add(value); });
            } catch (_) {}
        }
        const details = document.createElement('details');
        details.className = 'dt-select-filter';
        details.dataset.columnIndex = String(index);
        const summary = document.createElement('summary');
        summary.className = 'dt-select-filter-summary';
        const options = document.createElement('div');
        options.className = 'dt-select-filter-options';
        // Sitúa las opciones sobre la tabla sin quedar recortadas por su desplazamiento.
        const position = () => {
            if (!details.open) return;
            const rect = summary.getBoundingClientRect();
            options.style.left = Math.max(8, Math.min(rect.left, window.innerWidth - 228)) + 'px';
            options.style.top = Math.min(rect.bottom + 4, window.innerHeight - Math.min(options.scrollHeight, 240) - 8) + 'px';
        };
        details.addEventListener('toggle', position);
        details.addEventListener('toggle', () => {
            if (details.open) {
                document.querySelectorAll('.dt-select-filter[open]').forEach(other => { if (other !== details) other.open = false; });
            }
        });
        // Actualiza el resumen visible sin cerrar el selector al marcar opciones.
        const update = () => { summary.textContent = selected.size ? selected.size + ' seleccionado(s)' : 'Todos'; };
        values.forEach(value => {
            const label = document.createElement('label');
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox'; checkbox.checked = selected.has(value);
            checkbox.addEventListener('change', () => {
                if (checkbox.checked) selected.add(value); else selected.delete(value);
                update();
                onChange(selected.size ? '^(?:' + [...selected].map(escape).join('|') + ')$' : '');
            });
            label.append(checkbox, document.createTextNode(value)); options.append(label);
        });
        details.addEventListener('click', event => event.stopPropagation());
        details.addEventListener('keydown', event => { event.stopPropagation(); if (event.key === 'Escape') details.open = false; });
        details.append(summary, options); update();
        return details;
    }
};
