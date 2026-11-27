import { routes, upload } from '../lib/http.js';
import { renderFullSummary } from '../lib/summary.js';
import { message, setBusy } from '../lib/ui.js';

/**
 * F10 — Subida de PDF con arrastrar y soltar, validación previa y barra de progreso.
 */
export default function initUpload() {
    const form = document.getElementById('upload-form');
    const input = document.getElementById('pdf-file');
    const dropzone = form.querySelector('[data-dropzone]');
    const fileName = form.querySelector('[data-slot="file-name"]');
    const button = document.getElementById('upload-button');
    const progress = form.querySelector('[data-slot="progress"]');
    const progressBar = progress.querySelector('.progress');
    const progressFill = progressBar.querySelector('span');
    const progressLabel = form.querySelector('[data-slot="progress-label"]');
    const progressValue = form.querySelector('[data-slot="progress-value"]');
    const result = document.getElementById('upload-result');
    const maxBytes = Number(input.dataset.maxBytes);
    const r = routes();

    const validate = (file) => {
        if (!file) return 'Selecciona un archivo PDF.';
        const isPdf = file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf');
        if (!isPdf) return 'El archivo debe ser un PDF.';
        if (file.size > maxBytes) return `El PDF supera el tamaño máximo de ${Math.round(maxBytes / 1048576)} MB.`;
        return null;
    };

    const select = (file) => {
        const error = validate(file);
        result.hidden = !error;
        if (error) {
            result.replaceChildren(message('error', error));
            button.disabled = true;
            fileName.hidden = true;
            return;
        }
        fileName.textContent = `${file.name} · ${(file.size / 1048576).toFixed(1)} MB`;
        fileName.hidden = false;
        button.disabled = false;
    };

    input.addEventListener('change', () => select(input.files[0]));

    ['dragenter', 'dragover'].forEach((type) => dropzone.addEventListener(type, (e) => {
        e.preventDefault();
        dropzone.classList.add('is-dragover');
    }));
    ['dragleave', 'drop'].forEach((type) => dropzone.addEventListener(type, (e) => {
        e.preventDefault();
        dropzone.classList.remove('is-dragover');
    }));
    dropzone.addEventListener('drop', (e) => {
        const file = e.dataTransfer?.files?.[0];
        if (!file) return;
        const transfer = new DataTransfer();
        transfer.items.add(file);
        input.files = transfer.files;
        select(file);
    });

    const setProgress = (percent, label) => {
        progressFill.style.width = `${percent}%`;
        progressBar.setAttribute('aria-valuenow', String(percent));
        progressValue.textContent = `${percent}%`;
        if (label) progressLabel.textContent = label;
    };

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const file = input.files[0];
        const error = validate(file);
        if (error) return select(file);

        const data = new FormData();
        data.append('pdfFile', file);

        setBusy(button, true, 'Procesando…');
        result.hidden = true;
        progress.hidden = false;
        setProgress(0, 'Subiendo el PDF…');

        try {
            const response = await upload(r.upload, data, (percent) => {
                setProgress(percent, percent < 100 ? 'Subiendo el PDF…' : 'Extrayendo texto y generando el resumen con IA…');
            });
            renderFullSummary(result, response);
        } catch (err) {
            result.replaceChildren(message('error', err.message));
            result.hidden = false;
        } finally {
            progress.hidden = true;
            setBusy(button, false);
        }
    });
}
