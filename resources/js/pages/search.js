import { downloadFile, request, routes } from '../lib/http.js';
import { KEYS, read, remember, write } from '../lib/storage.js';
import { cite, copyCitation, exportFile, saveBlob, STYLES } from '../lib/cite.js';
import { renderFullSummary } from '../lib/summary.js';
import { cleanSummaryText, cloneTemplate, hasText, message, renderIcons, setBusy, slot, toast } from '../lib/ui.js';

const OPEN_ACCESS_KEY = 'codiceIA_soloAbiertos';
const CITE_STYLE_KEY = 'codiceIA_estiloCita';
const FILTERS_KEY = 'codiceIA_filtros';
/** Artículo de cada tarjeta, para citar y exportar. */
const paperOf = new WeakMap();

/**
 * F1–F5, F18 — Buscador: resultados, filtros, resumen del abstract, resumen del texto
 * completo y restauración de la última búsqueda.
 */
export default function initSearch() {
    const form = document.getElementById('search-form');
    const input = document.getElementById('query');
    const button = document.getElementById('search-button');
    const results = document.getElementById('results');
    const count = document.getElementById('result-count');
    const filterGroup = document.querySelector('[data-filter-group]');
    const accessRadios = [...document.querySelectorAll('input[name="access"]')];
    const onlyOpen = () => accessRadios.find((x) => x.checked)?.value !== 'all';
    const r = routes();
    let controller;
    let filter = 'all';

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

    const savedAccess = localStorage.getItem(OPEN_ACCESS_KEY) === '0' ? 'all' : 'open';
    accessRadios.forEach((radio) => {
        radio.checked = radio.value === savedAccess;
        radio.addEventListener('change', () => {
            localStorage.setItem(OPEN_ACCESS_KEY, onlyOpen() ? '1' : '0');
            if (input.value.trim()) runSearch();
        });
    });

    filterGroup.querySelectorAll('[data-filter]').forEach((b) => {
        b.addEventListener('click', () => {
            filter = b.dataset.filter;
            filterGroup.querySelectorAll('[data-filter]').forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
            applyFilter();
        });
    });

    initCitations();

    // Filtros avanzados (años, orden, traducción): se recuerdan y se aplican al buscar.
    const filtersBox = document.querySelector('[data-filters]');
    const filterFields = {
        desde: form.elements.desde,
        hasta: form.elements.hasta,
        orden: form.elements.orden,
        traducir: form.elements.traducir,
    };
    const savedFilters = read(FILTERS_KEY, {});
    filterFields.desde.value = savedFilters.desde ?? '';
    filterFields.hasta.value = savedFilters.hasta ?? '';
    filterFields.orden.value = ['relevance', 'recent', 'cited'].includes(savedFilters.orden) ? savedFilters.orden : 'relevance';
    filterFields.traducir.checked = savedFilters.traducir === true;
    updateFilterCount();
    filtersBox.addEventListener('change', () => {
        write(FILTERS_KEY, currentFilters());
        updateFilterCount();
        if (input.value.trim()) runSearch();
    });
    filtersBox.querySelector('[data-clear-filters]').addEventListener('click', () => {
        filterFields.desde.value = '';
        filterFields.hasta.value = '';
        filterFields.orden.value = 'relevance';
        filterFields.traducir.checked = false;
        write(FILTERS_KEY, currentFilters());
        updateFilterCount();
        if (input.value.trim()) runSearch();
    });

    function currentFilters() {
        const year = (field) => {
            const n = Number.parseInt(field.value, 10);
            return n >= 1900 && n <= 2100 ? n : null;
        };
        return { desde: year(filterFields.desde), hasta: year(filterFields.hasta), orden: filterFields.orden.value, traducir: filterFields.traducir.checked };
    }

    function updateFilterCount() {
        const f = currentFilters();
        const active = [f.desde, f.hasta, f.orden !== 'relevance' || null, f.traducir || null].filter(Boolean).length;
        const badge = filtersBox.querySelector('[data-filter-count]');
        badge.textContent = String(active);
        badge.classList.toggle('hidden', active === 0);
        if (active > 0) filtersBox.open = true;
    }

    filterGroup.querySelectorAll('[data-export]').forEach((b) => {
        b.addEventListener('click', () => {
            const papers = [...results.querySelectorAll('[data-paper]:not([hidden])')].map((c) => paperOf.get(c)).filter(Boolean);
            if (papers.length === 0) return;
            const format = b.dataset.export;
            saveBlob(exportFile(papers, format), `codice-ia-${slugify(input.value) || 'resultados'}.${format === 'bibtex' ? 'bib' : 'ris'}`);
            b.closest('details').open = false;
            toast(`${papers.length} referencias exportadas en ${STYLES[format]}.`);
        });
    });

    // Búsquedas compartibles: /?q=tema ejecuta la búsqueda al abrir la página.
    const shared = new URLSearchParams(window.location.search).get('q')?.trim();
    if (shared) {
        input.value = shared.slice(0, 300);
        runSearch();
    } else {
        restoreState();
    }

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
        results.scrollIntoView({ behavior: 'smooth', block: 'start' });

        try {
            const f = currentFilters();
            const params = { query, limit: '15', abierto: onlyOpen() ? '1' : '0', orden: f.orden, traducir: f.traducir ? '1' : '0' };
            if (f.desde) params.desde = String(f.desde);
            if (f.hasta) params.hasta = String(f.hasta);
            const url = `${r.search}?${new URLSearchParams(params)}`;
            const data = await request(url, { signal: controller.signal });
            const papers = data.data ?? [];

            if (papers.length === 0) {
                count.textContent = 'Sin resultados suficientes.';
                filterGroup.hidden = true;
                results.replaceChildren(emptyState());
                write(KEYS.search, { query, papers: [], savedAt: Date.now() });
                return;
            }

            const translated = data.searchedAs ? ` · buscado en inglés como «${data.searchedAs}»` : '';
            renderPapers(papers, `${papers.length} artículos encontrados${data.openAccess ? ' de acceso abierto' : ''}${data.fallback ? ` (fuente: ${data.source})` : ''}${translated}`);
            write(KEYS.search, { query, papers, savedAt: Date.now() });
            const shareUrl = new URL(window.location.href);
            shareUrl.searchParams.set('q', query);
            window.history.replaceState(null, '', shareUrl);
        } catch (error) {
            if (error.name === 'AbortError') return;
            count.textContent = 'Ocurrió un problema.';
            filterGroup.hidden = true;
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
        renderPapers(state.papers, `${state.papers.length} artículos de tu última búsqueda («${state.query}»)`);
    }

    function renderPapers(papers, label) {
        results.dataset.label = label;
        results.replaceChildren(...papers.map((paper, index) => createCard(paper, index)));
        renderIcons(results);
        filterGroup.hidden = false;
        applyFilter();
    }

    function applyFilter() {
        const cards = [...results.querySelectorAll('[data-paper]')];
        let visible = 0;
        cards.forEach((card) => {
            const show = filter === 'all'
                || (filter === 'pdf' && card.dataset.hasPdf === 'true')
                || (filter === 'abstract' && card.dataset.hasAbstract === 'true');
            card.hidden = !show;
            if (show) visible += 1;
        });
        const base = results.dataset.label ?? '';
        count.textContent = filter === 'all' ? `${base}.` : `${base} · mostrando ${visible}.`;
    }

    function showSkeletons() {
        results.setAttribute('aria-busy', 'true');
        results.replaceChildren(...Array.from({ length: 3 }, () => cloneTemplate('skeleton-template')));
    }

    function emptyState() {
        const box = document.createElement('div');
        box.className = 'card text-center py-10';
        const h = document.createElement('h3');
        h.className = 'text-lg font-bold';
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
        const ids = paper.externalIds ?? {};
        const withAbstract = hasText(paper.abstract);
        const canSummarize = Boolean(pdfUrl || paper.url || ids.DOI || ids.ArXiv || ids.PubMedCentral || withAbstract);

        card.dataset.paper = paper.paperId || String(index);
        paperOf.set(card, paper);
        card.querySelector('[data-action="cite"]').addEventListener('click', () => openCite(paper));
        card.dataset.hasPdf = String(paper.autoDownload ?? Boolean(pdfUrl || ids.ArXiv));
        card.dataset.hasAbstract = String(withAbstract);

        slot(card, 'index').textContent = String(index + 1).padStart(2, '0');
        slot(card, 'year').textContent = paper.year || 's. f.';
        slot(card, 'venue').textContent = paper.venue || 'Fuente académica';
        slot(card, 'citations').textContent = Number.isFinite(paper.citationCount) ? `${paper.citationCount.toLocaleString('es-MX')} citas` : 'Citas no disponibles';
        const original = safeUrl(paper.url || pdfUrl);
        const titleLink = slot(card, 'title');
        titleLink.textContent = paper.title;
        if (original) titleLink.href = original;
        else titleLink.removeAttribute('target');
        slot(card, 'authors').textContent = authorsLabel(paper.authors);

        const abstract = slot(card, 'abstract');
        abstract.textContent = withAbstract
            ? paper.abstract
            : 'Este resultado no trae abstract. Aun así puedes intentar resumir el texto completo o abrir el artículo original.';
        if (!withAbstract) abstract.classList.add('italic', 'text-ink-soft');

        const toggle = card.querySelector('[data-action="toggle-abstract"]');
        if (withAbstract && paper.abstract.length > 420) {
            toggle.hidden = false;
            toggle.addEventListener('click', () => {
                const expanded = abstract.classList.toggle('line-clamp-abstract') === false;
                toggle.textContent = expanded ? 'Mostrar menos' : 'Leer abstract completo';
                toggle.setAttribute('aria-expanded', String(expanded));
            });
        }

        // `autoDownload` lo calcula el servidor; las búsquedas guardadas antiguas no lo traen.
        const automatic = paper.autoDownload ?? Boolean(pdfUrl || ids.ArXiv);
        slot(card, automatic ? 'pdf-badge' : 'manual-badge').hidden = false;
        if (paper.source && paper.source !== 'Semantic Scholar') {
            const source = slot(card, 'source');
            source.textContent = paper.source;
            source.hidden = false;
        }

        const link = slot(card, 'link');
        if (original) link.href = original;
        else link.remove();

        const abstractButton = card.querySelector('[data-action="abstract"]');
        const abstractBox = slot(card, 'abstract-summary');
        if (withAbstract) {
            abstractButton.addEventListener('click', () => summarizeAbstract(paper, abstractButton, abstractBox));
        } else {
            abstractButton.remove();
        }

        const pdfButton = card.querySelector('[data-action="pdf"]');
        const pdfStatus = slot(card, 'pdf-status');
        if (pdfUrl || paper.url || ids.DOI || ids.ArXiv) {
            pdfButton.addEventListener('click', () => downloadPdf(paper, pdfButton, pdfStatus, original));
        } else {
            pdfButton.remove();
        }

        const fullButton = card.querySelector('[data-action="full"]');
        const fullBox = slot(card, 'full-summary');
        fullButton.replaceChildren(icon('file-text'), document.createTextNode(canSummarize ? ' Resumir artículo completo' : ' Sin texto disponible'));
        fullButton.disabled = !canSummarize;
        fullButton.addEventListener('click', () => summarizeFull(paper, fullButton, fullBox, original));

        restoreCardSummaries(paper, abstractBox, fullBox);
        return card;
    }

    async function summarizeAbstract(paper, button, box) {
        setBusy(button, true, 'Analizando…');
        box.hidden = false;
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

    async function summarizeFull(paper, button, box, original) {
        setBusy(button, true, 'Procesando…');
        box.hidden = false;
        box.replaceChildren(progressSteps());
        const ids = paper.externalIds ?? {};
        try {
            const data = await request(r.full, {
                method: 'POST',
                json: {
                    paperId: paper.paperId ?? '',
                    title: paper.title ?? '',
                    abstract: paper.abstract ?? '',
                    pdfUrl: paper.openAccessPdf?.url ?? '',
                    articleUrl: paper.url ?? '',
                    doi: ids.DOI ?? '',
                    arxivId: ids.ArXiv ?? '',
                    pmcid: ids.PubMedCentral ?? '',
                },
            });
            renderFullSummary(box, data);
            if (data.paperId) remember(KEYS.full, data.paperId, { ...data, title: paper.title, sourcePaperId: paper.paperId, savedAt: Date.now() });
        } catch (error) {
            box.replaceChildren(retrievalError(error.message, original));
            renderIcons(box);
        } finally {
            setBusy(button, false);
        }
    }

    async function downloadPdf(paper, button, status, original) {
        const ids = paper.externalIds ?? {};
        setBusy(button, true, 'Buscando PDF…');
        status.hidden = true;
        try {
            const file = await downloadFile(r.pdf, {
                title: paper.title ?? '',
                pdfUrl: paper.openAccessPdf?.url ?? '',
                articleUrl: paper.url ?? '',
                doi: ids.DOI ?? '',
                arxivId: ids.ArXiv ?? '',
            }, 'articulo.pdf');
            toast(`PDF descargado: ${file.name} (${(file.size / 1048576).toFixed(1)} MB).`);
        } catch (error) {
            status.replaceChildren(retrievalError(error.message, original));
            status.hidden = false;
            renderIcons(status);
        } finally {
            setBusy(button, false);
        }
    }

    function retrievalError(text, original) {
        const fragment = cloneTemplate('retrieval-error-template');
        slot(fragment, 'message').textContent = text;
        const link = slot(fragment, 'original');
        if (original) link.href = original;
        else link.remove();
        return fragment;
    }

    function progressSteps() {
        const box = message('info', 'Buscando el texto completo (PDF, repositorios abiertos y Europe PMC) y generando el resumen… puede tardar hasta dos minutos.');
        return box;
    }

    function showAbstractSummary(box, text) {
        const fragment = cloneTemplate('abstract-summary-template');
        slot(fragment, 'text').textContent = cleanSummaryText(text);
        box.replaceChildren(fragment);
        box.hidden = false;
        renderIcons(box);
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

let citeState = { paper: null, style: 'apa' };

/** Diálogo «Citar»: APA, MLA, IEEE, Vancouver, BibTeX y RIS; copia con formato y descarga. */
function initCitations() {
    const dialog = document.getElementById('cite-dialog');
    if (!dialog) return;
    try { citeState.style = localStorage.getItem(CITE_STYLE_KEY) || 'apa'; } catch { /* sin almacenamiento */ }
    if (!STYLES[citeState.style]) citeState.style = 'apa';

    dialog.querySelectorAll('[data-style]').forEach((tab) => tab.addEventListener('click', () => {
        citeState.style = tab.dataset.style;
        try { localStorage.setItem(CITE_STYLE_KEY, citeState.style); } catch { /* sin almacenamiento */ }
        renderCite();
    }));
    dialog.querySelector('[data-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
    dialog.querySelector('[data-copy]').addEventListener('click', async () => {
        try {
            await copyCitation(cite(citeState.paper, citeState.style));
            toast(`Cita ${STYLES[citeState.style]} copiada.`);
        } catch {
            toast('No se pudo copiar automáticamente: selecciona el texto y cópialo.', 'error');
        }
    });
    dialog.querySelector('[data-download-cite]').addEventListener('click', () => {
        const format = citeState.style === 'ris' ? 'ris' : 'bibtex';
        saveBlob(exportFile([citeState.paper], format), `${slugify(citeState.paper.title) || 'articulo'}.${format === 'bibtex' ? 'bib' : 'ris'}`);
    });
}

function openCite(paper) {
    const dialog = document.getElementById('cite-dialog');
    citeState.paper = paper;
    slot(dialog, 'cite-paper').textContent = paper.title ?? '';
    renderCite();
    dialog.showModal();
}

function renderCite() {
    const dialog = document.getElementById('cite-dialog');
    const { style, paper } = citeState;
    const code = style === 'bibtex' || style === 'ris';
    const out = slot(dialog, 'cite-output');
    out.classList.toggle('is-code', code);
    // El HTML lo genera cite.js escapando todos los metadatos externos.
    out.innerHTML = cite(paper, style).html;
    dialog.querySelectorAll('[data-style]').forEach((tab) => {
        const active = tab.dataset.style === style;
        tab.setAttribute('aria-selected', String(active));
        tab.setAttribute('aria-pressed', String(active));
    });
    dialog.querySelector('[data-download-cite] span').textContent = style === 'ris' ? 'Descargar .ris' : 'Descargar .bib';
}

function slugify(text) {
    return String(text ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
        .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 60);
}

function authorsLabel(authors = []) {
    const names = authors.map((a) => a.name).filter(Boolean);
    if (names.length === 0) return 'Autores no disponibles';
    return names.length > 4 ? `${names.slice(0, 4).join(', ')} y ${names.length - 4} más` : names.join(', ');
}

function icon(name) {
    const i = document.createElement('i');
    i.dataset.lucide = name;
    i.className = 'inline-block size-4 shrink-0';
    return i;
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
