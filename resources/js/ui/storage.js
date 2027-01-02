/**
 * Safely read and JSON-parse a value from Web Storage.
 *
 * @template T
 * @param {string} key
 * @param {T} [fallback=null]
 * @param {Storage | undefined} [storage=globalThis.localStorage]
 * @returns {T}
 */
export function readStorage(key, fallback = null, storage = globalThis.localStorage) {
    try {
        if (!storage || typeof storage.getItem !== 'function') {
            return fallback;
        }

        const raw = storage.getItem(key);
        if (raw === null || raw === undefined) {
            return fallback;
        }

        return JSON.parse(raw);
    } catch {
        return fallback;
    }
}

/**
 * Safely JSON-stringify and write a value to Web Storage.
 *
 * @param {string} key
 * @param {unknown} value
 * @param {Storage | undefined} [storage=globalThis.localStorage]
 * @returns {boolean}
 */
export function writeStorage(key, value, storage = globalThis.localStorage) {
    try {
        if (!storage || typeof storage.setItem !== 'function') {
            return false;
        }

        storage.setItem(key, JSON.stringify(value));
        return true;
    } catch {
        return false;
    }
}
