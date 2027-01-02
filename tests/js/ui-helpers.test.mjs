import { describe, it, afterEach } from 'node:test';
import assert from 'node:assert/strict';

import { csrfHeaders, parseContentDispositionFilename, fetchJson } from '../../resources/js/ui/http.js';
import { formatFileSize, formatManilaDateTime, formatPhpCurrency } from '../../resources/js/ui/formatters.js';
import { readStorage, writeStorage } from '../../resources/js/ui/storage.js';

const originalDocument = globalThis.document;
const originalFetch = globalThis.fetch;

afterEach(() => {
    globalThis.document = originalDocument;
    globalThis.fetch = originalFetch;
});

describe('http.js', () => {
    describe('csrfHeaders', () => {
        it('returns Accept header without X-CSRF-TOKEN when document is undefined', () => {
            globalThis.document = undefined;
            assert.deepEqual(csrfHeaders(), { Accept: 'application/json' });
        });

        it('returns Accept header without X-CSRF-TOKEN when meta tag is missing', () => {
            globalThis.document = {
                querySelector: () => null,
            };
            assert.deepEqual(csrfHeaders({ 'Content-Type': 'application/json' }), {
                Accept: 'application/json',
                'Content-Type': 'application/json',
            });
        });

        it('includes X-CSRF-TOKEN when meta tag has content and merges extra headers', () => {
            globalThis.document = {
                querySelector: (selector) =>
                    selector === 'meta[name="csrf-token"]'
                        ? { getAttribute: (attr) => (attr === 'content' ? 'secret-token-123' : null) }
                        : null,
            };

            assert.deepEqual(csrfHeaders({ 'X-Custom': 'yes' }), {
                Accept: 'application/json',
                'X-CSRF-TOKEN': 'secret-token-123',
                'X-Custom': 'yes',
            });
        });
    });

    describe('parseContentDispositionFilename', () => {
        it('returns fallback when header is empty or missing', () => {
            assert.equal(parseContentDispositionFilename(null), 'download');
            assert.equal(parseContentDispositionFilename(undefined, 'report.pdf'), 'report.pdf');
            assert.equal(parseContentDispositionFilename('', 'fallback.csv'), 'fallback.csv');
            assert.equal(parseContentDispositionFilename('inline', 'fallback.csv'), 'fallback.csv');
        });

        it('parses standard quoted and unquoted filenames and strips path segments', () => {
            assert.equal(
                parseContentDispositionFilename('attachment; filename="permit-2026.pdf"'),
                'permit-2026.pdf',
            );
            assert.equal(
                parseContentDispositionFilename('attachment; filename=summary.xlsx'),
                'summary.xlsx',
            );
            assert.equal(
                parseContentDispositionFilename('attachment; filename="../../etc/passwd"'),
                'passwd',
            );
            assert.equal(
                parseContentDispositionFilename('attachment; filename="C:\\fakepath\\doc.pdf"'),
                'doc.pdf',
            );
        });

        it('parses and decodes RFC 5987 filename* UTF-8 values', () => {
            assert.equal(
                parseContentDispositionFilename(
                    "attachment; filename=\"fallback.pdf\"; filename*=UTF-8''LTO%20Renewal%20%231.pdf",
                ),
                'LTO Renewal #1.pdf',
            );
            assert.equal(
                parseContentDispositionFilename("attachment; filename*=utf-8''%E2%9C%93-report.csv"),
                '✓-report.csv',
            );
        });

        it('handles malformed percent-encoding gracefully without throwing', () => {
            assert.equal(
                parseContentDispositionFilename("attachment; filename*=UTF-8''%E0%A4%A"),
                '%E0%A4%A',
            );
        });
    });

    describe('fetchJson', () => {
        it('merges CSRF headers, uses same-origin credentials, and parses JSON', async () => {
            globalThis.document = {
                querySelector: () => ({ getAttribute: () => 'csrf-abc' }),
            };

            let capturedUrl = '';
            let capturedInit = null;
            const mockResponse = {
                ok: true,
                status: 200,
                text: async () => JSON.stringify({ saved: true }),
            };

            globalThis.fetch = async (url, init) => {
                capturedUrl = url;
                capturedInit = init;
                return mockResponse;
            };

            const result = await fetchJson('/api/items', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ name: 'test' }),
            });

            assert.equal(capturedUrl, '/api/items');
            assert.equal(capturedInit.credentials, 'same-origin');
            assert.equal(capturedInit.method, 'POST');
            assert.deepEqual(capturedInit.headers, {
                Accept: 'application/json',
                'X-CSRF-TOKEN': 'csrf-abc',
                'Content-Type': 'application/json',
            });
            assert.deepEqual(result, {
                ok: true,
                status: 200,
                data: { saved: true },
                response: mockResponse,
            });
        });

        it('falls back to empty object on empty or non-JSON response body', async () => {
            globalThis.document = undefined;

            globalThis.fetch = async () => ({
                ok: true,
                status: 204,
                text: async () => '',
            });
            const emptyRes = await fetchJson('/api/empty');
            assert.deepEqual(emptyRes.data, {});
            assert.equal(emptyRes.status, 204);

            globalThis.fetch = async () => ({
                ok: false,
                status: 500,
                text: async () => '<html>Server Error</html>',
            });
            const htmlRes = await fetchJson('/api/error');
            assert.equal(htmlRes.ok, false);
            assert.equal(htmlRes.status, 500);
            assert.deepEqual(htmlRes.data, {});
        });
    });
});

describe('formatters.js', () => {
    describe('formatFileSize', () => {
        it('returns emptyLabel for null, undefined, NaN, 0, or negative values', () => {
            assert.equal(formatFileSize(null), '0 B');
            assert.equal(formatFileSize(undefined), '0 B');
            assert.equal(formatFileSize(Number.NaN), '0 B');
            assert.equal(formatFileSize(0), '0 B');
            assert.equal(formatFileSize(-100), '0 B');
            assert.equal(formatFileSize(0, '—'), '—');
        });

        it('formats B, KB, MB, and GB with 1 decimal for KB+ unless exact integer', () => {
            assert.equal(formatFileSize(512), '512 B');
            assert.equal(formatFileSize(1024), '1 KB');
            assert.equal(formatFileSize(1536), '1.5 KB');
            assert.equal(formatFileSize(1024 * 1024), '1 MB');
            assert.equal(formatFileSize(2.25 * 1024 * 1024), '2.3 MB');
            assert.equal(formatFileSize(3 * 1024 * 1024 * 1024), '3 GB');
        });
    });

    describe('formatManilaDateTime', () => {
        it('returns empty string for empty or invalid dates', () => {
            assert.equal(formatManilaDateTime(null), '');
            assert.equal(formatManilaDateTime(undefined), '');
            assert.equal(formatManilaDateTime(''), '');
            assert.equal(formatManilaDateTime('not-a-date'), '');
        });

        it('formats valid ISO strings in Asia/Manila timezone', () => {
            // 2026-01-15T00:30:00Z is 2026-01-15 08:30 AM in Asia/Manila (UTC+8)
            const formatted = formatManilaDateTime('2026-01-15T00:30:00Z');
            assert.match(formatted, /Jan/);
            assert.match(formatted, /15/);
            assert.match(formatted, /2026/);
            assert.match(formatted, /8:30/);
            assert.match(formatted, /AM/i);
        });

        it('accepts custom Intl.DateTimeFormat options', () => {
            const formatted = formatManilaDateTime('2026-06-01T16:00:00Z', {
                hour: undefined,
                minute: undefined,
            });
            // 16:00 UTC + 8h = next day June 2, 2026 in Manila
            assert.match(formatted, /Jun/);
            assert.match(formatted, /2/);
            assert.match(formatted, /2026/);
        });
    });

    describe('formatPhpCurrency', () => {
        it('returns emptyLabel for null, undefined, empty string, or NaN', () => {
            assert.equal(formatPhpCurrency(null), '—');
            assert.equal(formatPhpCurrency(undefined), '—');
            assert.equal(formatPhpCurrency(''), '—');
            assert.equal(formatPhpCurrency(Number.NaN), '—');
            assert.equal(formatPhpCurrency('abc', { emptyLabel: 'N/A' }), 'N/A');
        });

        it('formats numbers and numeric strings as PHP currency', () => {
            const formatted = formatPhpCurrency(1234.5);
            assert.match(formatted, /1,234\.50/);
            assert.match(formatted, /₱|PHP/);

            const fromString = formatPhpCurrency('0');
            assert.match(fromString, /0\.00/);
        });
    });
});

describe('storage.js', () => {
    it('reads and writes JSON values with a working storage mock', () => {
        const store = new Map();
        const mockStorage = {
            getItem: (k) => (store.has(k) ? store.get(k) : null),
            setItem: (k, v) => store.set(k, v),
        };

        assert.equal(writeStorage('prefs', { collapsed: true, count: 3 }, mockStorage), true);
        assert.deepEqual(readStorage('prefs', null, mockStorage), { collapsed: true, count: 3 });
        assert.equal(readStorage('missing', 'default', mockStorage), 'default');
    });

    it('returns fallback on invalid JSON or throwing/unavailable storage', () => {
        const invalidJsonStorage = {
            getItem: () => '{bad json',
        };
        assert.deepEqual(readStorage('k', { ok: false }, invalidJsonStorage), { ok: false });

        const throwingStorage = {
            getItem: () => {
                throw new Error('SecurityError');
            },
            setItem: () => {
                throw new Error('QuotaExceededError');
            },
        };
        assert.equal(readStorage('k', 'fallback', throwingStorage), 'fallback');
        assert.equal(writeStorage('k', { a: 1 }, throwingStorage), false);
        assert.equal(readStorage('k', 'fallback', undefined), 'fallback');
        assert.equal(writeStorage('k', 1, undefined), false);
    });
});
