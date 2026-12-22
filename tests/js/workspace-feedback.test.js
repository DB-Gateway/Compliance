import test from 'node:test';
import assert from 'node:assert/strict';
import { uploadBody, transferState, sendSave } from '../../resources/js/ui/workspace-feedback.js';

function documents() {
    const form = new FormData();
    form.append('payload', JSON.stringify({ name: 'Cebu & Niño', section: 'documents' }));
    form.append('files[first]', new File(['abcdef'], 'award.pdf', { type: 'application/pdf' }));
    form.append('files[second]', new File(['1234'], 'second file.png', { type: 'image/png' }));
    return form;
}

test('a single multipart save preserves fields, filenames and byte offsets for each document', async () => {
    const { body, files } = uploadBody(documents());
    const parsed = await new Response(body).formData();
    assert.deepEqual(JSON.parse(parsed.get('payload')), { name: 'Cebu & Niño', section: 'documents' });
    assert.equal(parsed.get('files[first]').name, 'award.pdf');
    assert.equal(parsed.get('files[second]').type, 'image/png');
    assert.equal(await parsed.get('files[second]').text(), '1234');
    const [first, second] = files;
    assert.equal(await body.slice(first.start, first.end).text(), 'abcdef');
    assert.equal(await body.slice(second.start, second.end).text(), '1234');
    assert.deepEqual(transferState(first, first.start + 3), ['Uploading', 50]);
    assert.deepEqual(transferState(second, first.end), ['Queued', 0]);
    assert.deepEqual(transferState(first, body.size), ['Confirming', 100]);
});

test('empty file fields and repeated form values survive multipart encoding', async () => {
    const form = documents();
    form.append('empty', new File([], ''));
    form.append('keys[]', 'one');
    form.append('keys[]', 'two');
    const { body, files } = uploadBody(form);
    const parsed = await new Response(body).formData();
    assert.deepEqual(parsed.getAll('keys[]'), ['one', 'two']);
    assert.equal(files.length, 2);
});

test('offline saves never submit or retry a write', async t => {
    const network = t.mock.method(globalThis, 'fetch', async () => new Response());
    const original = Object.getOwnPropertyDescriptor(globalThis.navigator, 'onLine');
    Object.defineProperty(globalThis.navigator, 'onLine', { value: false, configurable: true });
    t.after(() => {
        if (original) Object.defineProperty(globalThis.navigator, 'onLine', original);
        else delete globalThis.navigator.onLine;
    });
    await assert.rejects(sendSave('/save', { method: 'POST', body: documents() }), /offline/i);
    assert.equal(network.mock.callCount(), 0);
});
