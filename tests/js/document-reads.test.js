import assert from 'node:assert/strict';
import { test } from 'node:test';
import { initDocumentReads } from '../../resources/js/ui/document-reads.js';

test('only visible documents in an active tab acknowledge their notification and refresh the bell', async t => {
    const requests = [];
    const events = new EventTarget();
    const row = { isConnected: true, matches: selector => selector === '#file' };
    let intersect, changed, observed, refreshed = 0;
    const doc = Object.assign(events, {
        visibilityState: 'hidden',
        getElementById: () => ({}),
        querySelector: () => ({ content: 'csrf' }),
        querySelectorAll: selector => selector === '[data-document-read]'
            ? [{ dataset: { documentRead: '/notifications/1/read', readTarget: '#file', readVersion: 'v1' } }]
            : [row],
    });
    events.addEventListener('notifications:refresh', () => refreshed++);
    globalThis.document = doc;
    globalThis.IntersectionObserver = class {
        constructor(callback) { intersect = callback; }
        observe(el) { observed = el; }
        disconnect() { observed = null; }
    };
    globalThis.MutationObserver = class {
        constructor(callback) { changed = callback; }
        observe() {}
        disconnect() {}
    };
    t.after(() => {
        delete globalThis.document;
        delete globalThis.IntersectionObserver;
        delete globalThis.MutationObserver;
    });
    t.mock.method(globalThis, 'fetch', async (url, options) => {
        requests.push({ url, options });
        return { ok: true };
    });
    initDocumentReads();
    changed();
    assert.equal(observed, row);
    intersect([{ target: row, isIntersecting: true, intersectionRatio: 1 }]);
    assert.equal(requests.length, 0);
    intersect([{ target: row, isIntersecting: false, intersectionRatio: 0 }]);
    doc.visibilityState = 'visible';
    events.dispatchEvent(new Event('visibilitychange'));
    assert.equal(requests.length, 0);
    intersect([{ target: row, isIntersecting: true, intersectionRatio: 1 }]);
    events.dispatchEvent(new Event('visibilitychange'));
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(requests.length, 1);
    assert.equal(requests[0].url, '/notifications/1/read');
    assert.equal(requests[0].options.method, 'POST');
    assert.equal(requests[0].options.headers['X-CSRF-TOKEN'], 'csrf');
    assert.deepEqual(JSON.parse(requests[0].options.body), { document_version: 'v1' });
    assert.equal(refreshed, 1);
    assert.equal(observed, null);
});
