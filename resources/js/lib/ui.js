import {
    createIcons,
    ArrowLeft, BookOpen, CircleAlert, CircleCheck, Database, Download, ExternalLink, FileQuestion, FileText, FileUp,
    GitCompare, Info, Languages, Library, LoaderCircle, MessageSquareText, Moon, Quote, Copy, Scale, Search, Share2,
    ShieldCheck, SlidersHorizontal, Sparkles, Sun, Trash2, TriangleAlert, X,
} from 'lucide';

const ICONS = {
    ArrowLeft, BookOpen, CircleAlert, CircleCheck, Database, Download, ExternalLink, FileQuestion, FileText, FileUp,
    GitCompare, Info, Languages, Library, LoaderCircle, MessageSquareText, Moon, Quote, Copy, Scale, Search, Share2,
    ShieldCheck, SlidersHorizontal, Sparkles, Sun, Trash2, TriangleAlert, X,
};

/** Reemplaza los <i data-lucide="…"> (también los insertados después) por SVG. */
export function renderIcons(root = document) {
    createIcons({ icons: ICONS, root, attrs: { 'aria-hidden': 'true' } });
}

/** Clona el contenido de un <template id="…">. */
export function cloneTemplate(id) {
    const template = document.getElementById(id);
    return template.content.cloneNode(true);
}

/** Primer elemento [data-slot="name"] dentro de root. */
export const slot = (root, name) => root.querySelector(`[data-slot="${name}"]`);

/** Muestra un estado de carga accesible dentro de un botón. */
export function setBusy(button, busy, label) {
    if (!button) return;
    if (busy) {
        button.dataset.originalHtml ??= button.innerHTML;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        button.replaceChildren(spinner(), document.createTextNode(` ${label ?? 'Procesando…'}`));
    } else {
        button.disabled = false;
        button.removeAttribute('aria-busy');
        if (button.dataset.originalHtml !== undefined) {
            button.innerHTML = button.dataset.originalHtml;
            delete button.dataset.originalHtml;
        }
    }
}

export function spinner() {
    const span = document.createElement('span');
    span.className = 'spinner';
    span.setAttribute('aria-hidden', 'true');
    return span;
}

/** Caja de mensaje (info / error / success / warn) con texto plano. */
export function message(type, text) {
    const p = document.createElement('p');
    p.className = `alert alert-${type}`;
    if (type === 'error') p.setAttribute('role', 'alert');
    if (type === 'info') p.prepend(spinner(), document.createTextNode(' '));
    p.append(document.createTextNode(text));
    return p;
}

let toastTimer;
/** Notificación breve no intrusiva (sustituye a los alert() del legado). */
export function toast(text, type = 'info') {
    const container = document.getElementById('toasts');
    if (!container) return;
    const item = document.createElement('div');
    item.className = 'toast';
    item.setAttribute('role', type === 'error' ? 'alert' : 'status');
    const icon = document.createElement('i');
    icon.dataset.lucide = type === 'error' ? 'circle-alert' : 'circle-check';
    icon.className = `mt-0.5 size-4 shrink-0 ${type === 'error' ? 'text-[#fda4af]' : 'text-sky'}`;
    const p = document.createElement('p');
    p.textContent = text;
    item.append(icon, p);
    container.append(item);
    renderIcons(item);
    clearTimeout(toastTimer);
    setTimeout(() => item.remove(), 5000);
}

/** Texto del resumen sin marcas Markdown (cleanSummaryText del legado). */
export function cleanSummaryText(value) {
    return String(value ?? '')
        .replace(/^#{1,6}\s*/gm, '')
        .replace(/\*\*(.*?)\*\*/g, '$1')
        .replace(/__(.*?)__/g, '$1')
        .replace(/^\s*[-*]\s+/gm, '• ')
        .replace(/`/g, '')
        .trim();
}

export const hasText = (value) => String(value ?? '').trim().length > 0;
