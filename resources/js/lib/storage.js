/**
 * Persistencia local (F18). Se conservan LAS MISMAS claves que la versión legada para que
 * los usuarios recuperen su última búsqueda y sus resúmenes tras la migración.
 */
export const KEYS = {
    search: 'codiceIA_searchState_v1',
    full: 'codiceIA_fullSummaries_v1',
    abstract: 'codiceIA_abstractSummaries_v1',
};

const MAX_ENTRIES = 60;

export function read(key, fallback) {
    try {
        return JSON.parse(localStorage.getItem(key)) ?? fallback;
    } catch {
        return fallback;
    }
}

export function write(key, value) {
    try {
        localStorage.setItem(key, JSON.stringify(value));
    } catch {
        // Cuota llena o modo privado: la persistencia es opcional.
    }
}

/** Guarda en un mapa limitando su tamaño (descarta las entradas más antiguas). */
export function remember(key, id, value) {
    if (!id) return;
    const map = read(key, {});
    map[id] = value;
    const ids = Object.keys(map);
    if (ids.length > MAX_ENTRIES) {
        ids.slice(0, ids.length - MAX_ENTRIES).forEach((old) => delete map[old]);
    }
    write(key, map);
}
