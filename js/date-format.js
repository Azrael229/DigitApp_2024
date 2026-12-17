'use strict';

// Normaliza todas las fechas visibles de DigitApp 2024 al orden AAAA-MM-DD.
window.DigitAppDate = {
    date(value) {
        if (!value) { return '—'; }
        const match = String(value).trim().match(/^(\d{4})-(\d{2})-(\d{2})/);
        return match ? `${match[1]}-${match[2]}-${match[3]}` : String(value);
    },
    dateTime(value) {
        if (!value) { return '—'; }
        const text = String(value).trim();
        const date = this.date(text);
        const time = text.match(/[ T](\d{2}:\d{2})(?::\d{2})?/);
        return time ? `${date} ${time[1]}` : date;
    }
};

// Presenta magnitudes de básculas con punto decimal y espacios cada tres enteros.
window.DigitAppMeasure = {
    format(value, trimZeros = false) {
        if (value === null || value === undefined || String(value).trim() === '') return '';
        const texto = String(value).replace(/\s/g, '');
        const partes = texto.match(/^([+-]?)(\d+)(\.\d+)?$/);
        if (!partes) return texto;
        if (trimZeros && partes[3]) partes[3] = partes[3].replace(/0+$/, '').replace(/^\.$/, '');
        return partes[1] + partes[2].replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + (partes[3] || '');
    },
    compact(value) {
        return String(value ?? '').replace(/\s/g, '');
    }
};

// Formatea solo controles de magnitudes; al editar conserva el valor sin agrupadores.
document.addEventListener('focusin', (event) => {
    if (event.target.matches('[data-medida-bascula], .equipo-numero'))
        event.target.value = window.DigitAppMeasure.compact(event.target.value);
});
document.addEventListener('focusout', (event) => {
    if (event.target.matches('[data-medida-bascula], .equipo-numero'))
        event.target.value = window.DigitAppMeasure.format(event.target.value);
});
