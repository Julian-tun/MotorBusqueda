import { request, routes } from '../lib/http.js';
import { KEYS, read, remember, write } from '../lib/storage.js';
import { renderFullSummary } from '../lib/summary.js';
import { cleanSummaryText, cloneTemplate, hasText, message, renderIcons, setBusy, slot } from '../lib/ui.js';

/**
 * F1–F5, F18 — Buscador: resultados, resumen del abstract, resumen del PDF completo y
 * restauración de la última búsqueda.
 */
export default function initSearch() {
    const form = document.getElementById('search-form');
    const input = document.getElementById('query');
    const button = document.getElementById('search-button');
    const results = document.getElementById('results');
    const count = document.getElementById('result-count');
    const r = routes();
    let controller;

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        runSearch();
    });

    document.querySelectorAll('[data-topic]').forEach((topic) => {
        topic.addEventListener('click', () => {
            input.value = topic.dataset.topic;
            runSearch();
        });
    });

    restoreState();

    async function runSearch() {
        const query = input.value.trim();
        if (!query) {
            input.focus();
            count.textContent = 'Escribe un tema de búsqueda.';
            return;
        }

        controller?.abort();
        controller = new AbortController();

        showSkeletons();
        count.textContent = 'Buscando artículos relevantes…';
        setBusy(button, true, 'Buscando…');

        try {
            const url = `${r.search}?${new URLSearchParams({ query, limit: '15' })}`;
            const data = await request(url, { signal: controller.signal });
            const papers = data.data ?? [];

            if (papers.length === 0) {
                count.textContent = 'Sin resultados suficientes.';
                results.replaceChildren(emptyState());
                write(KEYS.search, { query, papers: [], savedAt: Date.now() });
                return;
            }

            count.textContent = `${papers.length} artículos listos para revisar${data.fallback ? ` (fuente: ${data.source})` : ''}.`;
            renderPapers(papers);
            write(KEYS.search, { query, papers, savedAt: Date.now() });
        } catch (error) {
            if (error.name === 'AbortError') return;
            count.textContent = 'Ocurrió un problema.';
            results.replaceChildren(message('error', error.message));
        } finally {
            setBusy(button, false);
            results.setAttribute('aria-busy', 'false');
        }
    }

    function restoreState() {
        const state = read(KEYS.search, null);
        if (!state?.query || !Array.isArray(state.papers) || state.papers.length === 0) return;
        input.value = state.query;
        count.textContent = `${state.papers.length} artículos restaurados de tu última búsqueda.`;
        renderPapers(state.papers);
    }

    function renderPapers(papers) {
        results.replaceChildren(...papers.map((paper, index) => createCard(paper, index)));
        renderIcons(results);
    }

    function showSkeletons() {
        results.setAttribute('aria-busy', 'true');
        results.replaceChildren(...Array.from({ length: 4 }, () => cloneTemplate('skeleton-template')));
    }

    function emptyState() {
        const box = document.createElement('div');
        box.className = 'card text-center';
        const h = document.createElement('h3');
        h.className = 'text-xl font-extrabold';
        h.textContent = 'No encontré artículos útiles para mostrar.';
        const p = document.createElement('p');
        p.className = 'mt-2 text-ink-soft';
        p.textContent = 'Prueba con palabras clave en inglés o con un tema más específico.';
        box.append(h, p);
        return box;
    }

    function createCard(paper, index) {
        const fragment = cloneTemplate('paper-card-template');
        const card = fragment.firstElementChild;
        const pdfUrl = paper.openAccessPdf?.url ?? '';
        const articleUrl = paper.url ?? '';
        const doi = paper.externalIds?.DOI ?? '';
        const withAbstract = hasText(paper.abstract);
        const canTryPdf = Boolean(pdfUrl || articleUrl || doi);

        slot(card, 'index').textContent = String(index + 1).padStart(2, '0');
        slot(card, 'year').textContent = paper.year || 's. f.';
        slot(card, 'venue').textContent = paper.venue || 'Fuente académica';
        slot(card, 'citations').textContent = Number.isFinite(paper.citationCount) ? `${paper.citationCount} citas` : 'Citas no disponibles';
        slot(card, 'title').textContent = paper.title;
        slot(card, 'authors').textContent = (paper.authors ?? []).slice(0, 4).map((a) => a.name).join(', ') || 'Autores no disponibles';
        slot(card, 'abstract').textContent = withAbstract
            ? paper.abstract
            : 'Este resultado no trae abstract disponible, pero puedes intentar resumir el PDF o abrir el artículo original.';

        if (paper.source && paper.source !== 'Semantic Scholar') {
            const source = slot(card, 'source');
            source.textContent = paper.source;
            source.classList.remove('hidden');
        }

        const link = slot(card, 'link');
        const original = safeUrl(articleUrl || pdfUrl);
        if (original) link.href = original;
        else link.remove();

        const abstractButton = card.querySelector('[data-action="abstract"]');
        const abstractBox = slot(card, 'abstract-summary');
        abstractButton.textContent = withAbstract ? 'Generar resumen' : 'Sin abstract';
        abstractButton.disabled = !withAbstract;
        abstractBox.className = 'text-ink-soft';
        abstractBox.textContent = withAbstract
            ? 'Presiona «Generar resumen» para analizar el abstract con IA.'
            : 'No hay abstract legible para resumir; prueba con el PDF completo.';
        abstractButton.addEventListener('click', () => summarizeAbstract(paper, abstractButton, abstractBox));

        const fullButton = card.querySelector('[data-action="full"]');
        const fullBox = slot(card, 'full-summary');
        fullButton.textContent = pdfUrl ? 'Resumir PDF completo' : canTryPdf ? 'Buscar PDF y resumir' : 'PDF no disponible';
        fullButton.disabled = !canTryPdf;
        fullButton.addEventListener('click', () => summarizeFull(paper, fullButton, fullBox));

        restoreCardSummaries(paper, abstractBox, fullBox);
        return card;
    }

    async function summarizeAbstract(paper, button, box) {
        setBusy(button, true, 'Analizando…');
        box.replaceChildren(message('info', 'Analizando el abstract con IA…'));
        try {
            const data = await request(r.abstract, { method: 'POST', json: { abstract: paper.abstract } });
            showAbstractSummary(box, data.resumen);
            remember(KEYS.abstract, paper.paperId || paper.title, data.resumen);
        } catch (error) {
            box.replaceChildren(message('error', error.message));
        } finally {
            setBusy(button, false);
        }
    }

    async function summarizeFull(paper, button, box) {
        setBusy(button, true, 'Procesando…');
        box.hidden = false;
        box.replaceChildren(message('info', 'Buscando el PDF, descargando el contenido y generando el resumen completo… puede tardar hasta un par de minutos.'));
        try {
            const data = await request(r.full, {
                method: 'POST',
                json: {
                    paperId: paper.paperId ?? '',
                    title: paper.title ?? '',
                    abstract: paper.abstract ?? '',
                    pdfUrl: paper.openAccessPdf?.url ?? '',
                    articleUrl: paper.url ?? '',
                    doi: paper.externalIds?.DOI ?? '',
                },
            });
            renderFullSummary(box, data);
            if (data.paperId) remember(KEYS.full, data.paperId, { ...data, title: paper.title, sourcePaperId: paper.paperId, savedAt: Date.now() });
        } catch (error) {
            box.replaceChildren(message('error', error.message));
        } finally {
            setBusy(button, false);
        }
    }

    function showAbstractSummary(box, text) {
        box.className = 'summary-text';
        box.textContent = cleanSummaryText(text);
    }

    function restoreCardSummaries(paper, abstractBox, fullBox) {
        const abstracts = read(KEYS.abstract, {});
        const saved = abstracts[paper.paperId || paper.title];
        if (saved) showAbstractSummary(abstractBox, saved);

        const full = read(KEYS.full, {});
        const match = Object.entries(full).find(([id, entry]) =>
            id === paper.paperId || (paper.paperId && entry.sourcePaperId === paper.paperId) || entry.titulo === paper.title || entry.title === paper.title);
        if (match) renderFullSummary(fullBox, match[1]);
    }
}

/** Solo enlaces http(s): evita javascript: u otros esquemas en datos externos. */
function safeUrl(value) {
    try {
        const url = new URL(value);
        return ['http:', 'https:'].includes(url.protocol) ? url.href : '';
    } catch {
        return '';
    }
}
