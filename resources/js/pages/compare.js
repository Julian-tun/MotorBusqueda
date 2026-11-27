import { request, routes } from '../lib/http.js';
import { message, setBusy } from '../lib/ui.js';

/**
 * F16 — Comparador de artículos.
 */
export default function initCompare() {
    const button = document.getElementById('compare-button');
    const result = document.getElementById('compare-result');
    if (!button || !result) return;

    const r = routes();
    const paperIds = [...document.querySelectorAll('[data-compare-id]')].map((el) => el.dataset.compareId);

    button.addEventListener('click', async () => {
        setBusy(button, true, 'Comparando…');
        result.hidden = false;
        result.replaceChildren(message('info', 'Comparando artículos con IA…'));

        try {
            const data = await request(r.compareApi, { method: 'POST', json: { paperIds } });
            result.innerHTML = data.comparacionHtml; // HTML sanitizado por el servidor
        } catch (error) {
            result.replaceChildren(message('error', error.message));
        } finally {
            setBusy(button, false);
        }
    });
}
