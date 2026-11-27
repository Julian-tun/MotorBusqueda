import { renderIcons } from './lib/ui.js';
import initChat from './pages/chat.js';
import initCompare from './pages/compare.js';
import initLibrary from './pages/library.js';
import initSearch from './pages/search.js';
import initUpload from './pages/upload.js';

const pages = {
    search: initSearch,
    library: initLibrary,
    upload: initUpload,
    chat: initChat,
    compare: initCompare,
};

/** F20 — "Regresar" usa el historial si se viene del mismo sitio; si no, una ruta segura. */
function initBackLink() {
    document.querySelector('[data-back-link]')?.addEventListener('click', () => {
        let sameOrigin = false;
        try {
            sameOrigin = document.referrer !== '' && new URL(document.referrer).origin === window.location.origin;
        } catch {
            sameOrigin = false;
        }
        if (sameOrigin && window.history.length > 1) window.history.back();
        else window.location.href = document.body.dataset.backFallback || '/';
    });
}

/** F19 — Botones "PRO": muestran el aviso de la versión Premium en un diálogo accesible. */
function initProLocks() {
    const dialog = document.getElementById('pro-dialog');
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-pro-feature]');
        if (!button || !dialog) return;
        dialog.querySelector('[data-pro-text]').textContent =
            `${button.dataset.proFeature} pertenece a Códice IA Premium. En una versión comercial se activaría con suscripción.`;
        dialog.showModal();
    });
}

/** Modo claro/oscuro: respeta el sistema hasta que el usuario elige; se guarda en localStorage. */
function initThemeToggle() {
    const button = document.querySelector('[data-theme-toggle]');
    if (!button) return;
    const sync = () => {
        const dark = document.documentElement.dataset.theme === 'dark';
        button.setAttribute('aria-label', dark ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro');
        button.querySelector('[data-theme-icon="dark"]').hidden = dark;
        button.querySelector('[data-theme-icon="light"]').hidden = !dark;
        document.querySelector('meta[name="theme-color"]')?.setAttribute('content', dark ? '#070f1d' : '#0b1b33');
    };
    button.addEventListener('click', () => {
        const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
        document.documentElement.dataset.theme = next;
        try { localStorage.setItem('codiceIA_tema', next); } catch { /* modo privado */ }
        sync();
    });
    sync();
}

document.addEventListener('DOMContentLoaded', () => {
    renderIcons();
    initThemeToggle();
    // App instalable: página sin conexión y carga más rápida (solo HTTPS o localhost).
    if ('serviceWorker' in navigator && window.isSecureContext) {
        navigator.serviceWorker.register('/sw.js').catch(() => { /* opcional: la web funciona igual */ });
    }
    initBackLink();
    initProLocks();
    pages[document.body.dataset.page]?.();
});
