// Centraliza avisos, confirmaciones y esperas de DigitApp con SweetAlert2.

(function () {

    'use strict';

    const pending = new Set();

    let overlay, showTimer, navigationTimer;

    const titles = {success: 'Correcto', error: 'Error', warning: 'Atención', info: 'Información'};

    // Presenta una notificación breve sin interrumpir la captura.

    function notify(message, type = 'info') {

        if (!message) return;

        return Swal.fire({

            target: document.querySelector('dialog[open]') || document.body,
            toast: true, position: 'top-end', icon: type, titleText: String(message),

            showConfirmButton: false, timer: type === 'error' ? 7000 : 4000,

            timerProgressBar: true, customClass: {popup: 'digitapp-toast'},

            background: getComputedStyle(document.documentElement).getPropertyValue('--bg-deep').trim(),

            color: '#ffffff'

        });

    }

    // Espera la decisión antes de ejecutar una operación importante.

    async function confirmAction(message, options = {}) {

        const result = await Swal.fire({

            titleText: options.title || 'Confirmar operación', text: String(message),

            icon: 'warning', showCancelButton: true, focusCancel: true,

            confirmButtonText: options.confirmText || 'Continuar', cancelButtonText: 'Cancelar',

            background: getComputedStyle(document.documentElement).getPropertyValue('--bg-deep').trim(),

            color: '#ffffff', customClass: {popup: 'digitapp-dialog', confirmButton: 'digitapp-confirm'},

            allowOutsideClick: false

        });

        return result.isConfirmed;

    }

    // Presenta contenido construido por la aplicación en una confirmación.

    async function confirmContent(title, content, accept, cancel) {

        const result = await Swal.fire({

            target: document.querySelector('dialog[open]') || document.body,
            titleText: title, html: content, icon: 'warning', showCancelButton: true,

            confirmButtonText: accept, cancelButtonText: cancel, focusCancel: true, allowOutsideClick: false,

            background: getComputedStyle(document.documentElement).getPropertyValue('--bg-deep').trim(),

            color: '#ffffff', customClass: {popup: 'digitapp-dialog', confirmButton: 'digitapp-confirm'}

        });

        return result.isConfirmed;

    }

    // Confirma brevemente el guardado antes de volver a consulta.
    async function savedAction(message) {
        await Swal.fire({
            titleText: 'Guardado correctamente', text: String(message), icon: 'success',
            showConfirmButton: false, timer: 2000, timerProgressBar: true,
            background: getComputedStyle(document.documentElement).getPropertyValue('--bg-deep').trim(),
            color: '#ffffff', customClass: {popup: 'digitapp-dialog'}
        });
    }

    // Solicita texto de forma segura para confirmaciones escritas o contraseñas.

    async function promptAction(message, options = {}) {

        const result = await Swal.fire({

            titleText: options.title || 'Confirmación', text: String(message),

            input: options.password ? 'password' : 'text', inputValue: options.value || '',
            inputAttributes: {autocomplete: 'off', ...(options.maxLength ? {maxlength: String(options.maxLength)} : {})},

            showCancelButton: true, confirmButtonText: 'Aceptar', cancelButtonText: 'Cancelar',

            background: getComputedStyle(document.documentElement).getPropertyValue('--bg-deep').trim(),

            color: '#ffffff', customClass: {popup: 'digitapp-dialog', confirmButton: 'digitapp-confirm'},

            allowOutsideClick: false

        });

        return result.isConfirmed ? result.value : null;

    }

    // Solicita una opción de una lista usando el tema compartido.
    async function selectAction(title, options, message = '') {
        const result = await Swal.fire({
            titleText: title, text: message, input: 'select', inputOptions: options,
            showCancelButton: true, confirmButtonText: 'Aceptar', cancelButtonText: 'Cancelar',
            background: getComputedStyle(document.documentElement).getPropertyValue('--bg-deep').trim(),
            color: '#ffffff', customClass: {popup: 'digitapp-dialog', confirmButton: 'digitapp-confirm'},
            allowOutsideClick: false
        });
        return result.isConfirmed ? result.value : null;
    }

    // Bloquea la interacción durante una operación y libera solo su propio bloqueo.

    function start(message = 'Procesando solicitud…') {

        const token = {};

        pending.add(token);

        clearTimeout(showTimer);

        showTimer = setTimeout(() => {

            if (!pending.size) return;

            if (!overlay) {

                overlay = document.createElement('div');

                overlay.className = 'digitapp-wait';

                overlay.setAttribute('role', 'status');

                overlay.setAttribute('aria-live', 'polite');

                const panel = document.createElement('div');

                panel.className = 'digitapp-wait-panel';

                const spinner = document.createElement('div');

                spinner.className = 'swal2-loader digitapp-wait-spinner';

                spinner.setAttribute('aria-hidden', 'true');

                const label = document.createElement('strong');

                panel.append(spinner, label);

                overlay.append(panel);

                document.body.append(overlay);

            }

            overlay.querySelector('strong').textContent = message;

            overlay.hidden = false;

            document.body.classList.add('digitapp-waiting');

        }, 180);

        return () => {

            pending.delete(token);

            if (!pending.size) reset();

        };

    }

    // Retira el bloqueo al terminar o al volver a una página desde el historial.

    function reset() {

        clearTimeout(showTimer);

        if (overlay) overlay.hidden = true;

        document.body?.classList.remove('digitapp-waiting');

    }

    // Conserva mensajes de éxito al navegar a otra vista de la misma aplicación.

    function flash(message, type = 'success') {

        try { sessionStorage.setItem('digitapp:feedback', JSON.stringify({message, type})); } catch (_) {}

    }

    // Los mensajes del módulo se presentan en el componente compartido.

    function message(text, type = 'error') {

        if (text) notify(text, type === 'danger' ? 'error' : type);

    }

    window.DigitAppFeedback = {notify, confirm: confirmAction, prompt: promptAction, select: selectAction, saved: savedAction, confirmContent, start, flash, message};

    const originalFetch = window.fetch.bind(window);

    // Muestra espera para escrituras propias y la retira también cuando falla la red.

    window.fetch = async function (resource, options = {}) {

        const url = new URL(typeof resource === 'string' || resource instanceof URL ? resource : resource.url, location.href);

        const method = String(options.method || resource?.method || 'GET').toUpperCase();

        const write = url.origin === location.origin && url.pathname.includes('/backend/') && method !== 'GET' && method !== 'HEAD';

        const finish = write ? start('Guardando o procesando cambios…') : () => {};

        try { return await originalFetch(resource, options); } finally { finish(); }

    };

    // Señala navegaciones internas y generación de PDF sin bloquear clics modificados.

    document.addEventListener('click', event => {

        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

        const link = event.target.closest('a[href]');

        if (!link || link.hasAttribute('download') || link.target && link.target !== '_self') return;

        const url = new URL(link.href, location.href);

        if (url.origin !== location.origin || url.pathname === location.pathname && url.search === location.search || !/^https?:$/.test(url.protocol)) return;

        navigationTimer = setTimeout(() => {

            if (!event.defaultPrevented) start('Cargando página…');

        }, 120);

    });

    window.addEventListener('pagehide', () => { clearTimeout(navigationTimer); pending.clear(); reset(); });

    window.addEventListener('pageshow', () => { pending.clear(); reset(); });

    document.addEventListener('DOMContentLoaded', () => {

        try {

            const stored = sessionStorage.getItem('digitapp:feedback');

            if (stored) {

                sessionStorage.removeItem('digitapp:feedback');

                const {message, type} = JSON.parse(stored);

                notify(message, type);

            }

        } catch (_) {}

    });

    // Impide acciones de teclado mientras el bloqueo está visible.

    document.addEventListener('keydown', event => {

        if (document.body?.classList.contains('digitapp-waiting')) {

            event.preventDefault();

            event.stopImmediatePropagation();

        }

    }, true);

}());

