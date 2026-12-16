import assert from 'node:assert/strict';
import { test } from 'node:test';
import { initDndReads } from '../../resources/js/ui/dnd-reads.js';

test('DND reads require exact versions, continuous visibility and every file in a group', async t => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    const row = dataset => ({ dataset, matches: () => true, isConnected: true });
    const vat = row({ dndFile: '11' });
    const gis = row({ dndFile: '22' });
    const lease = row({ dndExpiry: '2028-05-31' });
    const calls = [];
    const doc = Object.assign(new EventTarget(), {
        visibilityState: 'visible',
        querySelector: () => ({ content: 'token' }),
        querySelectorAll: selector => selector.startsWith('[data-dnd-file]') ? [vat, gis, lease] : [],
    });
    let intersect, changed;
    globalThis.document = doc;
    globalThis.window = new EventTarget();
    globalThis.IntersectionObserver = class {
        constructor(callback) { intersect = (target, intersectionRatio = 1) => callback([{ target, intersectionRatio }]); }
        observe() {}
        unobserve() {}
    };
    globalThis.MutationObserver = class {
        constructor(callback) { changed = callback; }
        observe() {}
    };
    t.after(() => {
        for (const name of ['document', 'window', 'IntersectionObserver', 'MutationObserver']) delete globalThis[name];
    });
    t.mock.method(globalThis, 'fetch', async (url, request) => {
        calls.push([url, JSON.parse(request.body).document_version]);
        return { ok: true };
    });
    const poll = detail => doc.dispatchEvent(new CustomEvent('dnd:reads', { detail }));
    const group = { url: '/group', version: 'one', ids: [11, 22] };
    initDndReads();
    poll([group]);
    intersect(vat);
    intersect(gis);
    t.mock.timers.tick(999);
    intersect(gis, 0.49);
    t.mock.timers.tick(1);
    assert.deepEqual(calls, []);
    poll([group]);
    intersect(gis);
    doc.visibilityState = 'hidden';
    doc.dispatchEvent(new Event('visibilitychange'));
    t.mock.timers.tick(1100);
    assert.deepEqual(calls, []);
    doc.visibilityState = 'visible';
    doc.dispatchEvent(new Event('visibilitychange'));
    const click = new Event('click');
    Object.defineProperty(click, 'target', { value: { closest: () => ({ closest: () => gis }) } });
    doc.dispatchEvent(click);
    assert.deepEqual(calls, [['/group', 'one']]);

    poll([{ url: '/new', version: 'two', ids: [23] }, { url: '/lease', version: 'three', expiry: '2028-05-31' }]);
    intersect(gis);
    intersect(lease);
    t.mock.timers.tick(1000);
    assert.deepEqual(calls.at(-1), ['/lease', 'three']);
    assert.equal(calls.length, 2);
    gis.dataset.dndFile = '23';
    changed();
    intersect(gis);
    t.mock.timers.tick(1000);
    assert.deepEqual(calls.at(-1), ['/new', 'two']);
});
