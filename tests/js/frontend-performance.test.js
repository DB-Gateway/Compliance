import assert from 'node:assert/strict';
import test from 'node:test';
import { observeSection, prefetchOnIntent } from '../../resources/js/ui/frontend-performance.js';
import { directoryRange } from '../../resources/js/ui/page-filters.js';

test('shared date filter formats local dates and reopens with the committed range', () => {
    const filter = directoryRange('custom', '2026-06-01', '2026-06-30');
    let opened = false;
    filter.$refs = { range: { showModal() { opened = true; } } };
    filter.openRange();
    assert.equal(opened, true);
    assert.equal(filter.formatDealerDate(filter.start, 'short'), 'Jun 1, 2026');
    assert.equal(filter.formatDealerDate(filter.end), 'June 30, 2026');
    assert.equal(filter.formatDealerDate(''), '');
});

test('a deferred section mounts once on approach, or immediately without observers', () => {
    let callback;
    let mounts = 0;
    const section = {};
    class Observer {
        constructor(fn) { callback = fn; }
        observe(target) { assert.equal(target, section); }
        disconnect() {}
    }
    observeSection(section, () => mounts++, Observer);
    callback([{ isIntersecting: false }]);
    assert.equal(mounts, 0);
    callback([{ isIntersecting: true }]);
    callback([{ isIntersecting: true }]);
    assert.equal(mounts, 1);
    observeSection(section, () => mounts++, null);
    assert.equal(mounts, 2);
});

test('prefetch requires intent and respects data saver', () => {
    const handlers = {};
    const link = { addEventListener: (key, fn) => { handlers[key] = fn; } };
    let loads = 0;
    const load = async () => loads++;
    prefetchOnIntent(link, load, { saveData: true });
    assert.deepEqual(handlers, {});
    prefetchOnIntent(link, load, {});
    assert.equal(loads, 0);
    handlers.focus();
    handlers.focus();
    assert.equal(loads, 1);
});
