/**
 * Cliente HTTP del frontend: mismo origen, token CSRF y errores legibles.
 * Todas las respuestas de la API siguen el contrato {error, details?}.
 */

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

export class ApiError extends Error {
    constructor(message, status = 0, data = {}) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.data = data;
    }
}

async function parse(response) {
    const text = await response.text();
    try {
        return text ? JSON.parse(text) : {};
    } catch {
        return { error: response.ok ? 'Respuesta del servidor no válida.' : `Error del servidor (HTTP ${response.status}).` };
    }
}

function toError(status, data) {
    if (status === 419) {
        return new ApiError('La sesión expiró. Recarga la página e inténtalo de nuevo.', status, data);
    }
    return new ApiError(data.error || `No se pudo completar la solicitud (HTTP ${status}).`, status, data);
}

/**
 * @param {string} url
 * @param {{method?: string, json?: unknown, body?: BodyInit, headers?: Record<string,string>, signal?: AbortSignal}} options
 */
export async function request(url, { method = 'GET', json, body, headers = {}, signal } = {}) {
    const init = {
        method,
        signal,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrfToken(),
            ...headers,
        },
    };

    if (json !== undefined) {
        init.headers['Content-Type'] = 'application/json';
        init.body = JSON.stringify(json);
    } else if (body !== undefined) {
        init.body = body;
    }

    let response;
    try {
        response = await fetch(url, init);
    } catch (error) {
        if (error.name === 'AbortError') throw error;
        throw new ApiError('No hay conexión con el servidor. Revisa tu red e inténtalo de nuevo.');
    }

    const data = await parse(response);
    if (!response.ok || data.error) throw toError(response.status, data);
    return data;
}

/**
 * POST JSON que devuelve un archivo (p. ej. el PDF de un artículo) y lo descarga en el navegador.
 *
 * @param {string} url
 * @param {unknown} json
 * @param {string} fallbackName
 */
export async function downloadFile(url, json, fallbackName) {
    let response;
    try {
        response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/pdf, application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken(),
            },
            body: JSON.stringify(json),
        });
    } catch {
        throw new ApiError('No hay conexión con el servidor. Revisa tu red e inténtalo de nuevo.');
    }

    if (!response.ok || !(response.headers.get('Content-Type') ?? '').includes('pdf')) {
        throw toError(response.status, await parse(response));
    }

    const disposition = response.headers.get('Content-Disposition') ?? '';
    const name = /filename="?([^"]+)"?/.exec(disposition)?.[1] ?? fallbackName;
    const blob = await response.blob();
    const href = URL.createObjectURL(blob);
    const a = Object.assign(document.createElement('a'), { href, download: name });
    document.body.append(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(href), 60_000);
    return { name, size: blob.size };
}

/**
 * Subida con progreso (fetch no expone el progreso de subida).
 *
 * @param {string} url
 * @param {FormData} formData
 * @param {(percent: number) => void} onProgress
 */
export function upload(url, formData, onProgress) {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', url);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.setRequestHeader('X-CSRF-TOKEN', csrfToken());
        xhr.upload.addEventListener('progress', (e) => {
            if (e.lengthComputable) onProgress(Math.round((e.loaded / e.total) * 100));
        });
        xhr.addEventListener('load', () => {
            let data;
            try {
                data = JSON.parse(xhr.responseText || '{}');
            } catch {
                data = { error: xhr.status === 413 ? 'El archivo es demasiado grande.' : `Error del servidor (HTTP ${xhr.status}).` };
            }
            if (xhr.status >= 200 && xhr.status < 300 && !data.error) resolve(data);
            else reject(toError(xhr.status, data));
        });
        xhr.addEventListener('error', () => reject(new ApiError('No hay conexión con el servidor. Revisa tu red e inténtalo de nuevo.')));
        xhr.send(formData);
    });
}

/** Lee las URLs que el servidor inyecta en <div data-routes …>. */
export function routes() {
    return document.querySelector('[data-routes]')?.dataset ?? {};
}

/** Sustituye los marcadores __ID__ / __FMT__ de una plantilla de ruta. */
export function fillRoute(template, id, format = '') {
    return template.replace('__ID__', encodeURIComponent(id)).replace('__FMT__', encodeURIComponent(format));
}
