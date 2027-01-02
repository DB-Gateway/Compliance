/**
 * Build default JSON/CSRF headers for same-origin requests.
 *
 * @param {Record<string, string>} [extra={}]
 * @returns {Record<string, string>}
 */
export function csrfHeaders(extra = {}) {
    const token =
        typeof document !== 'undefined'
            ? document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
            : '';

    return {
        Accept: 'application/json',
        ...(token ? { 'X-CSRF-TOKEN': token } : {}),
        ...extra,
    };
}

/**
 * Parse a filename from a Content-Disposition header (supports RFC 5987 and standard syntax).
 *
 * @param {string | null | undefined} header
 * @param {string} [fallback='download']
 * @returns {string}
 */
export function parseContentDispositionFilename(header, fallback = 'download') {
    if (typeof header !== 'string' || header.trim() === '') {
        return fallback;
    }

    const rfc5987Match = header.match(/filename\*\s*=\s*(?:UTF-8''|utf-8'')([^;\r\n]+)/i);
    let rawFilename = '';

    if (rfc5987Match && rfc5987Match[1]) {
        const encoded = rfc5987Match[1].trim().replace(/^["']|["']$/g, '');
        try {
            rawFilename = decodeURIComponent(encoded);
        } catch {
            rawFilename = encoded;
        }
    } else {
        const standardMatch = header.match(/filename\s*=\s*(?:"([^"]*)"|'([^']*)'|([^;\r\n]+))/i);
        if (standardMatch) {
            rawFilename = (standardMatch[1] ?? standardMatch[2] ?? standardMatch[3] ?? '').trim();
        }
    }

    if (!rawFilename) {
        return fallback;
    }

    const sanitized = rawFilename
        .replace(/^["']|["']$/g, '')
        .split(/[\\/]/)
        .pop()
        ?.trim();

    return sanitized || fallback;
}

/**
 * Perform a same-origin fetch with CSRF headers and safe JSON body parsing.
 *
 * @param {string | URL | Request} url
 * @param {RequestInit} [options={}]
 * @returns {Promise<{ ok: boolean, status: number, data: any, response: Response }>}
 */
export async function fetchJson(url, options = {}) {
    const headers = csrfHeaders(options.headers || {});
    const response = await fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers,
    });

    let data = {};
    try {
        const text = await response.text();
        if (text && text.trim() !== '') {
            data = JSON.parse(text);
        }
    } catch {
        data = {};
    }

    return {
        ok: response.ok,
        status: response.status,
        data,
        response,
    };
}
