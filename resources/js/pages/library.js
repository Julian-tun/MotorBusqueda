import { ApiError, fillRoute, request, routes } from '../lib/http.js';
import { setBusy, toast } from '../lib/ui.js';

const TOKEN_KEY = 'codiceIA_adminToken';

/**
 * F11, F12, F16 — Biblioteca: selección para comparar y eliminación con confirmación.
 */
export default function initLibrary() {
    initCompareSelection();
    initDelete();
}

function initCompareSelection() {
    const form = document.getElementById('compare-form');
    if (!form) return;

    const button = document.getElementById('compare-button');
    const status = document.getElementById('compare-status');
    const update = () => {
        const selected = form.querySelectorAll('[data-compare-checkbox]:checked').length;
        button.disabled = selected < 2;
        status.textContent = selected === 0
            ? 'Selecciona 2 o más artículos para comparar.'
            : `${selected} seleccionado${selected === 1 ? '' : 's'}${selected < 2 ? ': elige al menos uno más.' : '.'}`;
    };

    form.addEventListener('change', update);
    form.addEventListener('submit', (event) => {
        if (form.querySelectorAll('[data-compare-checkbox]:checked').length < 2) {
            event.preventDefault();
            toast('Selecciona al menos 2 artículos para comparar.', 'error');
        }
    });
    update();
}

function initDelete() {
    const dialog = document.getElementById('delete-dialog');
    if (!dialog) return;

    const r = routes();
    const title = dialog.querySelector('[data-slot="title"]');
    const tokenField = dialog.querySelector('[data-slot="token-field"]');
    const tokenInput = document.getElementById('admin-token');
    const errorBox = dialog.querySelector('[data-slot="error"]');
    const confirm = dialog.querySelector('[data-slot="confirm"]');
    let current = null;

    document.querySelectorAll('[data-delete]').forEach((button) => {
        button.addEventListener('click', () => {
            current = button;
            title.textContent = button.dataset.title;
            errorBox.hidden = true;
            tokenField.hidden = !sessionStorage.getItem(TOKEN_KEY) && tokenField.dataset.required !== 'true';
            dialog.showModal();
        });
    });

    confirm.addEventListener('click', async (event) => {
        event.preventDefault();
        if (!current) return;

        const token = tokenInput.value.trim() || sessionStorage.getItem(TOKEN_KEY) || '';
        setBusy(confirm, true, 'Eliminando…');
        try {
            await request(fillRoute(r.delete, current.dataset.delete), {
                method: 'DELETE',
                headers: token ? { 'X-Admin-Token': token } : {},
            });
            if (token) sessionStorage.setItem(TOKEN_KEY, token);
            current.closest('[data-library-item]')?.remove();
            dialog.close();
            toast('Resumen eliminado de la biblioteca.');
        } catch (error) {
            if (error instanceof ApiError && error.status === 403) {
                sessionStorage.removeItem(TOKEN_KEY);
                tokenField.dataset.required = 'true';
                tokenField.hidden = false;
                tokenInput.focus();
            }
            errorBox.textContent = error.message;
            errorBox.hidden = false;
        } finally {
            setBusy(confirm, false);
        }
    });
}
