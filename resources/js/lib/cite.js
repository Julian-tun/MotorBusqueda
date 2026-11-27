/**
 * Citas bibliográficas a partir de los metadatos de un artículo (forma JSON de /api/search).
 * Cada estilo devuelve HTML (con cursivas) y su versión en texto plano.
 */

export const STYLES = {
    apa: 'APA 7',
    mla: 'MLA 9',
    ieee: 'IEEE',
    vancouver: 'Vancouver',
    bibtex: 'BibTeX',
    ris: 'RIS',
};

const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const strip = (html) => html.replace(/<[^>]+>/g, '').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&#39;/g, "'");
const endDot = (text) => (/[.?!]$/.test(text) ? text : `${text}.`);

/** «María José García López» → { family: 'García López'?…}: se toma la última palabra como apellido. */
export function parseName(raw) {
    const name = String(raw ?? '').replace(/\s+/g, ' ').trim();
    if (name.includes(',')) {
        const [family, given = ''] = name.split(',').map((s) => s.trim());
        return withInitials(family, given);
    }
    const parts = name.split(' ');
    const family = parts.pop() ?? '';
    return withInitials(family, parts.join(' '));
}

function withInitials(family, given) {
    const initials = given.split(/[\s-]+/).filter(Boolean).map((g) => `${g[0].toUpperCase()}.`);
    return { family, given, initials };
}

function meta(paper) {
    const ids = paper.externalIds ?? {};
    const doi = String(ids.DOI ?? '').replace(/^https?:\/\/(dx\.)?doi\.org\//i, '');
    return {
        title: String(paper.title ?? '').trim() || 'Sin título',
        authors: (paper.authors ?? []).map((a) => parseName(a.name)).filter((a) => a.family),
        year: paper.year ? String(paper.year) : '',
        venue: String(paper.venue ?? '').trim(),
        doi,
        url: doi ? `https://doi.org/${doi}` : String(paper.url || paper.openAccessPdf?.url || ''),
        abstract: String(paper.abstract ?? '').trim(),
    };
}

function apa(m) {
    const names = m.authors.map((a) => esc(`${a.family}, ${a.initials.join(' ')}`.trim().replace(/,$/, '')));
    let authors = '';
    if (names.length === 1) authors = names[0];
    else if (names.length > 1 && names.length <= 20) authors = `${names.slice(0, -1).join(', ')}, &amp; ${names.at(-1)}`;
    else if (names.length > 20) authors = `${names.slice(0, 19).join(', ')}, … ${names.at(-1)}`;
    const lead = authors ? `${authors} (${m.year || 's. f.'}).` : '';
    const title = esc(endDot(m.title));
    const body = lead ? `${lead} ${title}` : `${title} (${m.year || 's. f.'}).`;
    return `${body}${m.venue ? ` <i>${esc(m.venue)}</i>.` : ''}${m.url ? ` ${esc(m.url)}` : ''}`;
}

function mla(m) {
    const [first] = m.authors;
    let authors = '';
    if (first) {
        const lead = `${first.family}${first.given ? `, ${first.given}` : ''}`;
        if (m.authors.length === 1) authors = lead;
        else if (m.authors.length === 2) authors = `${lead}, and ${m.authors[1].given} ${m.authors[1].family}`.trim();
        else authors = `${lead}, et al`;
    }
    const parts = [
        authors ? esc(endDot(authors)) : '',
        `“${esc(endDot(m.title))}”`,
        m.venue ? `<i>${esc(m.venue)}</i>,` : '',
        m.year ? `${m.year},` : '',
        m.doi ? `https://doi.org/${esc(m.doi)}.` : (m.url ? `${esc(m.url)}.` : ''),
    ].filter(Boolean);
    return parts.join(' ').replace(/,$/, '.');
}

function ieee(m) {
    const names = m.authors.map((a) => `${a.initials.join(' ')} ${a.family}`.trim());
    let authors = '';
    if (names.length > 6) authors = `${names[0]} <i>et al.</i>`;
    else if (names.length > 1) authors = `${names.slice(0, -1).map(esc).join(', ')}, and ${esc(names.at(-1))}`;
    else authors = esc(names[0] ?? '');
    const parts = [
        authors ? `${authors},` : '',
        `“${esc(m.title)},”`,
        m.venue ? `<i>${esc(m.venue)}</i>,` : '',
        m.year ? `${m.year}${m.doi ? ',' : '.'}` : '',
        m.doi ? `doi: ${esc(m.doi)}.` : '',
    ].filter(Boolean);
    return parts.join(' ').replace(/,$/, '.');
}

function vancouver(m) {
    const names = m.authors.map((a) => `${a.family} ${a.initials.join('').replace(/\./g, '')}`.trim());
    const authors = names.length > 6 ? `${names.slice(0, 6).join(', ')}, et al.` : names.join(', ');
    return [
        authors ? esc(endDot(authors)) : '',
        esc(endDot(m.title)),
        m.venue ? esc(endDot(m.venue)) : '',
        m.year ? `${m.year}.` : '',
        m.doi ? `doi:${esc(m.doi)}` : (m.url ? `Disponible en: ${esc(m.url)}` : ''),
    ].filter(Boolean).join(' ');
}

/** Clave BibTeX: apellido + año + primera palabra significativa del título. */
export function bibKey(m) {
    const ascii = (s) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^A-Za-z0-9]/g, '');
    const word = m.title.split(/\s+/).map(ascii).find((w) => w.length > 3) ?? 'articulo';
    return `${ascii(m.authors[0]?.family ?? 'anon').toLowerCase()}${m.year}${word.toLowerCase()}`;
}

function bibtex(m) {
    const field = (k, v) => (v ? `  ${k.padEnd(7)} = {${String(v).replace(/[{}]/g, '')}},\n` : '');
    return `@article{${bibKey(m)},\n${
        field('author', m.authors.map((a) => `${a.family}, ${a.given}`.replace(/, $/, '')).join(' and '))
    }${field('title', m.title)}${field('journal', m.venue)}${field('year', m.year)}${field('doi', m.doi)}${field('url', m.url)}}`;
}

function ris(m) {
    const line = (tag, value) => (value ? `${tag}  - ${value}\r\n` : '');
    return `${line('TY', 'JOUR')}${m.authors.map((a) => line('AU', `${a.family}, ${a.given}`.replace(/, $/, ''))).join('')}${
        line('TI', m.title)}${line('JO', m.venue)}${line('PY', m.year)}${line('DO', m.doi)}${line('UR', m.url)}${
        line('AB', m.abstract.replace(/\s+/g, ' '))}ER  - \r\n`;
}

/**
 * @returns {{ html: string, text: string }}
 */
export function cite(paper, style) {
    const m = meta(paper);
    if (style === 'bibtex' || style === 'ris') {
        const text = style === 'bibtex' ? bibtex(m) : ris(m);
        return { html: esc(text), text };
    }
    const html = ({ apa, mla, ieee, vancouver })[style](m);
    return { html, text: strip(html) };
}

/** Archivo .bib o .ris con varios artículos. */
export function exportFile(papers, format) {
    const body = papers.map((p) => cite(p, format).text).join(format === 'bibtex' ? '\n\n' : '\r\n');
    const type = format === 'bibtex' ? 'application/x-bibtex' : 'application/x-research-info-systems';
    return new Blob([body], { type: `${type};charset=utf-8` });
}

/** Copia con formato (cursivas) cuando el navegador lo permite; si no, texto plano. */
export async function copyCitation({ html, text }) {
    if (window.ClipboardItem && navigator.clipboard?.write) {
        await navigator.clipboard.write([new ClipboardItem({
            'text/html': new Blob([html], { type: 'text/html' }),
            'text/plain': new Blob([text], { type: 'text/plain' }),
        })]);
        return;
    }
    await navigator.clipboard.writeText(text);
}

export function saveBlob(blob, name) {
    const url = URL.createObjectURL(blob);
    const a = Object.assign(document.createElement('a'), { href: url, download: name });
    document.body.append(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}
