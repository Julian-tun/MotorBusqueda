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

document.addEventListener('DOMContentLoaded', () => {
    renderIcons();
    initBackLink();
    initProLocks();
    pages[document.body.dataset.page]?.();
});
