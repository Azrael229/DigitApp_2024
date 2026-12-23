// Propaga cambios confirmados en datos maestros entre pestañas del mismo navegador.
window.DigitAppMasterSync = {
    key: 'digitapp:master-data-update',
    // Publica el registro guardado para que las demás pestañas consulten de nuevo sus datos.
    publish(entity, id) {
        const detail = {entity, id: Number(id) || null, updatedAt: Date.now()};
        try { localStorage.setItem(this.key, JSON.stringify(detail)); } catch (_) {}
        window.dispatchEvent(new CustomEvent('digitapp:master-data-updated', {detail}));
    },
    // Registra una actualización local de datos maestros, oportunidades o documentos.
    subscribe(callback) {
        window.addEventListener('digitapp:master-data-updated', event => callback(event.detail));
    }
};

window.addEventListener('storage', event => {
    if (event.key !== window.DigitAppMasterSync.key || !event.newValue) { return; }
    try {
        const detail = JSON.parse(event.newValue);
        window.dispatchEvent(new CustomEvent('digitapp:master-data-updated', {detail}));
    } catch (_) {}
});

document.addEventListener('DOMContentLoaded', () => {
    const body = document.body;
    const version = body.dataset.appVersion;
    const userId = body.dataset.userId;
    const versionKey = 'digitapp:version';
    const themeKey = 'digitapp:theme';
    const themeSwitch = document.getElementById('digitapp-theme-switch');
    // Cámbialo a false para volver al diseño móvil anterior sin alterar el escritorio.
    const mobileNavigationEnabled = true;

    const masterUpdate = new URLSearchParams(location.search);
    const masterEntity = masterUpdate.get('master_sync');
    const masterId = masterUpdate.get('master_id');
    if (masterEntity && masterId) {
        window.DigitAppMasterSync.publish(masterEntity, masterId);
        masterUpdate.delete('master_sync');
        masterUpdate.delete('master_id');
        const query = masterUpdate.toString();
        history.replaceState(null, '', location.pathname + (query ? '?' + query : '') + location.hash);
    }

    // Maneja los submenús laterales solo por clic y conserva abierta la sección actual al iniciar.
    function initializeSidebarDropdownPersistence() {
        const groups = Array.from(document.querySelectorAll('#navbarDigitApp .navbar-nav > .nav-item.dropdown'));
        if (!groups.length) return;

        groups.forEach((group) => {
            const toggle = group.querySelector('[data-bs-toggle="dropdown"]');
            if (!toggle) return;
            toggle.setAttribute('data-bs-auto-close', 'false');
            toggle.addEventListener('click', (event) => {
                event.preventDefault();
                event.stopPropagation();
                const open = !group.classList.contains('show');
                group.classList.toggle('show', open);
                group.querySelector(':scope > .dropdown-menu')?.classList.toggle('show', open);
                toggle.setAttribute('aria-expanded', String(open));
            });
        });

        const currentGroup = groups.find((group) => group.classList.contains('active'));
        if (currentGroup) {
            const currentToggle = currentGroup.querySelector('[data-bs-toggle="dropdown"]');
            currentGroup.classList.add('show');
            currentGroup.querySelector(':scope > .dropdown-menu')?.classList.add('show');
            currentToggle?.setAttribute('aria-expanded', 'true');
        }
    }

    // Contrae la navegación móvil al pulsar fuera de la barra cuando el menú está abierto.
    function initializeResponsiveNavbarDismiss() {
        const navbar = document.querySelector('.navbar');
        const menu = document.getElementById('navbarDigitApp');
        const toggler = document.querySelector('.app-page-header .navbar-toggler') || navbar?.querySelector('.navbar-toggler');
        const navbarToggler = navbar?.querySelector('.navbar-toggler');
        if (!navbar || !menu || !toggler) return;

        const mobileViewport = window.matchMedia('(max-width: 767.98px)');
        const backdrop = document.createElement('div');
        backdrop.className = 'app-mobile-nav-backdrop';
        backdrop.setAttribute('aria-hidden', 'true');
        document.body.appendChild(backdrop);

        const setDrawerOpen = (open) => {
            document.body.classList.toggle('app-mobile-nav-open', open);
            toggler.setAttribute('aria-expanded', String(open));
        };

        const syncNavigationMode = () => {
            const useDrawer = mobileNavigationEnabled && mobileViewport.matches;
            document.body.classList.toggle('app-mobile-crm-layout', useDrawer);
            // Cada control conserva su ubicación y el menú intermedio usa el botón de la barra.
            setDrawerOpen(false);
        };

        toggler.addEventListener('click', (event) => {
            if (!mobileNavigationEnabled || !mobileViewport.matches) return;
            event.preventDefault();
            event.stopPropagation();
            setDrawerOpen(!document.body.classList.contains('app-mobile-nav-open'));
        });

        document.addEventListener('click', (event) => {
            if (mobileNavigationEnabled && mobileViewport.matches) {
                if (!document.body.classList.contains('app-mobile-nav-open')) return;
                if (!navbar.contains(event.target) && !toggler.contains(event.target)) setDrawerOpen(false);
                if (event.target.closest('#navbarDigitApp .dropdown-item, #navbarDigitApp .nav-item:not(.dropdown) > .nav-link')) {
                    setDrawerOpen(false);
                }
                return;
            }
            if (!menu.classList.contains('show') || navbar.contains(event.target)
                || !navbarToggler || window.getComputedStyle(navbarToggler).display === 'none') return;
            bootstrap.Collapse.getOrCreateInstance(menu, { toggle: false }).hide();
        }, true);

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && mobileNavigationEnabled && mobileViewport.matches
                && document.body.classList.contains('app-mobile-nav-open')) {
                setDrawerOpen(false);
                toggler.focus();
            }
        });
        mobileViewport.addEventListener('change', syncNavigationMode);
        syncNavigationMode();
    }

    // Gestiona el menú del usuario con el toque en móvil, sin depender del cierre global de Bootstrap.
    function initializeMobileUserMenu() {
        const dropdown = document.querySelector('.app-sidebar-user');
        const toggle = dropdown?.querySelector('[data-bs-toggle="dropdown"]');
        const menu = dropdown?.querySelector('.dropdown-menu');
        if (!mobileNavigationEnabled || !dropdown || !toggle || !menu) return;

        const mobileViewport = window.matchMedia('(max-width: 767.98px)');
        const closeMenu = () => {
            dropdown.classList.remove('show');
            menu.classList.remove('show');
            toggle.setAttribute('aria-expanded', 'false');
        };

        toggle.addEventListener('click', (event) => {
            if (!mobileViewport.matches) return;
            event.preventDefault();
            event.stopPropagation();
            const open = !menu.classList.contains('show');
            dropdown.classList.toggle('show', open);
            menu.classList.toggle('show', open);
            toggle.setAttribute('aria-expanded', String(open));
        });

        document.addEventListener('click', (event) => {
            if (!mobileViewport.matches || !menu.classList.contains('show')) return;
            if (!dropdown.contains(event.target)
                || (menu.contains(event.target) && event.target.closest('a, button, input, select'))) closeMenu();
        }, true);
        mobileViewport.addEventListener('change', closeMenu);
    }

    // Abre el panel móvil sin trasladar controles ni alterar sus formularios.
    function initializePageHeaderActions() {
        const header = document.querySelector('.app-page-header');
        const tools = header?.querySelector('.app-page-header-tools');
        const toggle = header?.querySelector('.app-page-header-more-toggle');
        if (!tools || !toggle) return;

        const viewport = window.matchMedia('(max-width: 767.98px)');
        const close = () => {
            header.classList.remove('app-page-tools-open');
            toggle.setAttribute('aria-expanded', 'false');
        };
        const syncVisibility = () => {
            const visible = Array.from(tools.querySelectorAll('a.btn, button.btn, input.btn')).some(action =>
                !action.hidden && !action.classList.contains('d-none') && !action.closest('[hidden], .d-none'));
            header.classList.toggle('app-page-has-actions', visible);
            if (!visible) close();
        };
        toggle.addEventListener('click', () => {
            const open = !header.classList.contains('app-page-tools-open');
            close();
            if (open) {
                header.classList.add('app-page-tools-open');
                toggle.setAttribute('aria-expanded', 'true');
            }
        });
        document.addEventListener('click', event => {
            if (!header.contains(event.target) || event.target.closest('.navbar-toggler, .app-page-header-tools a, .app-page-header-tools button')) close();
        });
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && header.classList.contains('app-page-tools-open')) {
                close();
                toggle.focus();
            }
        });
        const observer = new MutationObserver(syncVisibility);
        observer.observe(tools, {subtree: true, attributes: true, attributeFilter: ['class', 'hidden']});
        viewport.addEventListener('change', close);
        syncVisibility();
    }

    // Aplica y conserva la preferencia visual en este navegador y dispositivo.
    function applyTheme(theme) {
        const nextTheme = theme === 'dark' ? 'dark' : 'original';
        document.documentElement.dataset.theme = nextTheme;
        if (themeSwitch) themeSwitch.checked = nextTheme === 'dark';
        localStorage.setItem(themeKey, nextTheme);
    }

    applyTheme(localStorage.getItem(themeKey));
    themeSwitch?.addEventListener('change', () => applyTheme(themeSwitch.checked ? 'dark' : 'original'));

    // Descarta formularios anteriores cuando la aplicación cambia de versión.
    function applyVersion(nextVersion) {
        const previous = localStorage.getItem(versionKey);
        if (previous && previous !== nextVersion) {
            localStorage.setItem(versionKey, nextVersion);
            window.alert('DigitApp 2024 fue actualizado. La página se recargará y los datos no guardados serán descartados.');
            window.location.reload();
            return false;
        }
        localStorage.setItem(versionKey, nextVersion);
        return true;
    }

    // Ajusta la franja cuando se abre el menú horizontal en pantallas intermedias.
    const navigation = document.getElementById('navbarDigitApp');
    const intermediate = window.matchMedia('(min-width: 768px) and (max-width: 1199.98px)');
    const syncExpandedNavigation = () => {
        const root = document.documentElement;
        root.style.removeProperty('--app-navbar-offset');
        if (intermediate.matches && navigation?.classList.contains('show')) {
            const navbar = navigation.closest('.navbar');
            if (navbar) root.style.setProperty('--app-navbar-offset', (Math.ceil(navbar.getBoundingClientRect().height) + 4) + 'px');
        }
    };
    navigation?.addEventListener('shown.bs.collapse', syncExpandedNavigation);
    navigation?.addEventListener('hidden.bs.collapse', syncExpandedNavigation);
    intermediate.addEventListener('change', syncExpandedNavigation);
    initializeSidebarDropdownPersistence();
    initializePageHeaderActions();
    initializeMobileUserMenu();
    initializeResponsiveNavbarDismiss();

    if (!version || !userId || !applyVersion(version)) return;

    // Consulta periódicamente la versión para priorizar una publicación nueva.
    window.setInterval(async () => {
        try {
            const prefix = window.location.pathname.includes('/paginas/') ? '../' : '';
            const response = await fetch(`${prefix}backend/auth/version.php`, { cache: 'no-store', headers: { 'Accept': 'application/json' } });
            if (response.ok) applyVersion((await response.json()).version);
        } catch (error) {
            // Una interrupción temporal de red no modifica el formulario abierto.
        }
    }, 300000);
});
