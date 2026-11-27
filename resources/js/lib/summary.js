import { fillRoute, routes } from './http.js';
import { cleanSummaryText, cloneTemplate, renderIcons, slot } from './ui.js';

/**
 * Pinta un resumen completo (buscador y subida de PDF) en `target` usando la plantilla
 * #full-summary-template. Acepta respuestas nuevas y las guardadas por la versión legada
 * en localStorage (que no traían URLs de descarga).
 */
export function renderFullSummary(target, data) {
    const r = routes();
    const fragment = cloneTemplate('full-summary-template');
    const paperId = data.paperId ?? '';
    const stored = data.mongoGuardado !== false && paperId !== '';

    slot(fragment, 'source').textContent = data.fuente || 'IA';
    slot(fragment, 'text').textContent = cleanSummaryText(data.resumen);
    const title = slot(fragment, 'title');
    if (title) title.textContent = data.titulo ?? '';

    if (data.mongoGuardado === false) {
        const warning = slot(fragment, 'warning');
        warning.hidden = false;
        warning.textContent = 'El resumen se generó, pero no se pudo guardar en la biblioteca. Las descargas no están disponibles.';
    }

    const actions = slot(fragment, 'actions');
    if (stored) {
        fragment.querySelectorAll('[data-download]').forEach((a) => {
            a.href = data.descargas?.[a.dataset.download] ?? fillRoute(r.download, paperId, a.dataset.download);
        });
        slot(fragment, 'chat').href = data.chatUrl ?? fillRoute(r.chat, paperId);
    } else {
        actions.remove();
    }

    target.replaceChildren(fragment);
    target.hidden = false;
    renderIcons(target);
}
