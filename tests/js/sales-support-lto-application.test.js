import assert from 'node:assert/strict';
import test from 'node:test';
import { registerSalesSupportLtoApplication } from '../../resources/js/ui/sales-support-lto-application.js';

const components = {};
registerSalesSupportLtoApplication({ data: (name, factory) => { components[name] = factory; } });
const file = name => ({ name, url: '/files/' + name + '?version=1' });

test('a partially saved panel stays editable, including after its last attachment is removed', () => {
    const state = components.salesSupportLtoApplication({ permits: ['ctc', 'receipt'] }, {
        ctc: { files: [file('ctc.pdf')] }, receipt: { files: [] },
    });
    assert.equal(state.panelEditing('permits'), true);
    assert.equal(state.status('permits'), 'In progress');
    assert.equal(state.ready, 0);
    state.saved.ctc.files = [];
    assert.equal(state.status('permits'), 'Not started');
    state.saved.ctc.files = [file('ctc.pdf')];
    state.saved.receipt.files = [file('receipt.pdf')];
    assert.equal(state.panelEditing('permits'), false);
    assert.equal(state.ready, 1);
});

test('switching panels waits for the dirty panel, and a failed save keeps it active', async () => {
    const state = components.salesSupportLtoApplication({ invoice: ['invoice'], photos: ['showroom'] }, {});
    state.dirty.invoice = true;
    const calls = [];
    state.savePanel = async (id, announce) => { calls.push([id, announce]); return false; };
    await state.activateSection('photos');
    assert.deepEqual(calls, [['invoice', false]]);
    assert.equal(state.activeSection, 'invoice');
    state.savePanel = async () => { state.dirty.invoice = false; return true; };
    await state.activateSection('photos');
    assert.equal(state.activeSection, 'photos');
});

test('leaving a completed panel without changes restores its read-only state', async () => {
    const state = components.salesSupportLtoApplication({ invoice: ['invoice'], photos: ['showroom'] }, {
        invoice: { files: [file('invoice.pdf')] },
    });
    await state.beginPanelEdit('invoice');
    assert.equal(state.panelEditing('invoice'), true);
    await state.activateSection('photos');
    assert.equal(state.panelEditing('invoice'), false);
});

test('staged showroom removals retain original private indexes and staged choices replace the saved set', () => {
    const initial = { version: 2, files: [file('first.jpg'), file('second.jpg'), file('third.jpg')] };
    const item = components.ltoItem('showroom', initial, {});
    item.saved = { showroom: initial };
    item.dirty = {};
    item.removeAttachment(item.attachmentRows[1]);
    assert.deepEqual(item.attachmentRows.map(row => row.name), ['first.jpg', 'third.jpg']);
    assert.deepEqual(item.removedIndices, [1]);
    assert.equal(item.dirty.showroom, true);
    item.selectAttachment({ files: [new File(['a'], 'new.jpg')] });
    assert.deepEqual(item.attachmentRows.map(row => row.name), ['new.jpg']);
    assert.deepEqual(item.removedIndices, []);
    assert.equal(initial.files.length, 3);
});

test('a rejected replacement stays staged and a retry uses the original version and file', async t => {
    const initial = { version: 7, files: [file('saved.pdf')] };
    const item = components.ltoItem('invoice', initial, {});
    Object.assign(item, { saved: { invoice: initial }, dirty: {} });
    item.selectAttachment({ files: [new File(['a'], 'replacement.pdf')] });
    const NativeFormData = globalThis.FormData;
    t.mock.method(globalThis, 'FormData', class extends NativeFormData {
        constructor() { super(); }
    });
    const requests = [];
    t.mock.method(globalThis, 'fetch', async (_url, { body }) => {
        requests.push(body);
        return requests.length === 1
            ? Response.json({ errors: { attachments: ['Invalid document.'] } }, { status: 422 })
            : Response.json({ version: 8, fields: [], files: [file('replacement.pdf')] });
    });
    const form = { reportValidity: () => true, querySelector: () => null, action: '/save' };
    await item.save(form, false);
    assert.equal(item.error, 'Invalid document.');
    assert.equal(item.attachmentName, 'replacement.pdf');
    assert.equal(item.dirty.invoice, true);
    assert.equal(item.saved.invoice.version, 7);
    assert.equal(await item.save(form, false), true);
    for (const request of requests) {
        assert.equal(request.get('version'), '7');
        assert.equal(request.get('attachments[]').name, 'replacement.pdf');
    }
    assert.equal(item.dirty.invoice, false);
    assert.equal(item.saved.invoice.version, 8);
    assert.equal(item.attachmentName, 'replacement.pdf');
});

test('concurrent navigation and manual saves share a single pending panel request', async () => {
    const state = components.salesSupportLtoApplication({ invoice: ['invoice'] }, {});
    state.dirty.invoice = true;
    let calls = 0, finish;
    state.persistPanel = () => {
        calls++;
        return new Promise(resolve => { finish = resolve; });
    };
    const manual = state.savePanel('invoice');
    const exit = state.autosaveChanges();
    assert.equal(calls, 1);
    assert.equal(state.isSubmitting, true);
    finish(true);
    await Promise.all([manual, exit]);
    assert.equal(state.isSubmitting, false);
});
