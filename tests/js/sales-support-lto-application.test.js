import assert from 'node:assert/strict';
import test from 'node:test';
import { registerSalesSupportLtoApplication } from '../../resources/js/ui/sales-support-lto-application.js';

const components = {};
registerSalesSupportLtoApplication({ data: (name, factory) => { components[name] = factory; } });
const file = name => ({ name, url: '/files/' + name + '?version=1' });

test('representative preset fills the application details and uploaded files show their date', () => {
    const item = components.ltoItem('signed-form', null, { representative: '', designation: '', 'residential-address': '' });
    item.selectRepresentative('Corazon G. Ortega');
    assert.equal(item.values.representative, 'Corazon G. Ortega');
    assert.equal(item.values.designation, 'VP SALES SUPPORT');
    assert.equal(item.values['residential-address'], '2280 CHINO ROCES AVENUE EXTENSION MAGALLANES MAKATI CITY');
    item.selectRepresentative('');
    assert.equal(item.values.representative, '');
    assert.equal(item.values.designation, '');
    assert.equal(item.values['residential-address'], '');
    assert.match(item.uploadTime({ uploaded_at: '2026-12-16T02:00:00Z' }), /^Uploaded on December 16, 2026/);
    assert.equal(item.uploadTime({ file: {} }), 'Ready to upload');
});

test('uploaded signed form locks preset selection and confirmed removal clears contact through residential address', async t => {
    const defaults = {
        date: '2026-12-28',
        'business-name': 'GATEWAY MOTORS (CEBU) INC.',
        'business-address': '123 SUCAT ROAD, PARANAQUE',
        'contact-number': '',
        email: '',
        representative: '',
        designation: '',
        'residential-address': '',
    };
    const savedRecord = {
        version: 1,
        files: [file('signed-form.pdf')],
        fields: {
            date: '2026-12-28',
            'business-name': 'GATEWAY MOTORS (CEBU) INC.',
            'business-address': '123 SUCAT ROAD, PARANAQUE',
            'contact-number': '098967856',
            email: 'fdgfd@mhgj.vb',
            representative: 'CORAZON G. ORTEGA',
            designation: 'VP SALES SUPPORT',
            'residential-address': '2280 CHINO ROCES AVENUE EXTENSION MAGALLANES MAKATI CITY',
        },
    };
    const item = components.ltoItem('signed-form', savedRecord, defaults);
    Object.assign(item, { saved: { 'signed-form': savedRecord }, dirty: {}, showToast() {} });

    // While a signed form is uploaded, preset selection is blocked even in edit mode
    item.editing = true;
    item.selectRepresentative('');
    assert.equal(item.values.representative, 'CORAZON G. ORTEGA');
    assert.equal(item.values.designation, 'VP SALES SUPPORT');

    // Confirming removal clears fields from contact-number through residential-address while keeping DND fields
    t.mock.method(globalThis, 'fetch', async () => Response.json({ version: 2, files: [], fields: {} }));
    const mockForm = { action: '/save/signed-form', elements: { _token: { value: 'tok' } } };
    const closed = [];
    item.$refs = { removeSignedFormDialog: { showModal() {}, close() { closed.push(true); } } };

    item.requestRemoveSignedForm(mockForm);
    await item.confirmRemoveSignedForm();

    assert.equal(closed.length, 1);
    assert.equal(item.hasSignedFile, false);
    assert.equal(item.editing, true);
    assert.equal(item.values['business-name'], 'GATEWAY MOTORS (CEBU) INC.');
    assert.equal(item.values['business-address'], '123 SUCAT ROAD, PARANAQUE');
    assert.equal(item.values['contact-number'], '');
    assert.equal(item.values.email, '');
    assert.equal(item.values.representative, '');
    assert.equal(item.values.designation, '');
    assert.equal(item.values['residential-address'], '');
});

test('signed form drag-and-drop validates file type/size and formats selected file meta', () => {
    const item = components.ltoItem('signed-form', null, {});
    Object.assign(item, { saved: {}, dirty: {}, signedUploadToast: null });

    item.handleSignedDrop({ dataTransfer: { files: [new File(['bad'], 'script.exe', { type: 'application/octet-stream' })] } });
    assert.equal(item.error, 'Upload a PDF, JPG, or PNG file.');
    assert.equal(item.picked, '');

    item.handleSignedDrop({ dataTransfer: { files: [new File([new Uint8Array(2048)], 'signed-copy.pdf', { type: 'application/pdf' })] } });
    assert.equal(item.error, '');
    assert.equal(item.picked, 'signed-copy.pdf');
    assert.equal(item.selectedFileMeta, 'Ready to upload · 2 KB');
});

test('representative preset modal manages directory presets with multi-id validation', () => {
    const dirPreset = {
        id: 'dir-1',
        preset_id: 1,
        is_directory: true,
        is_default: true,
        representative: 'Corazon G. Ortega',
        designation: 'VP Sales Support',
        residential_address: '2280 Chino Roces Ave',
        id_documents: [{ id: 'doc-1', name: 'id.pdf', is_pdf: true, is_image: false }],
        update_url: '/sales-support/documents/presets/authorized-representatives/1',
        delete_url: '/sales-support/documents/presets/authorized-representatives/1',
    };
    const item = components.ltoItem('signed-form', null, { representative: '', designation: '', 'residential-address': '' }, '/presets', [dirPreset]);
    item.editing = true;
    item.$nextTick = fn => fn();

    item.openEditRepresentativePreset(dirPreset);
    assert.equal(item.repModalView, 'edit');
    assert.equal(item.repFormName, 'Corazon G. Ortega');
    assert.equal(item.repFormTotalIdCount(), 1);

    // Rejects invalid file type in multi-ID picker
    item.handleRepIdPick({ target: { files: [new File(['x'], 'bad.html', { type: 'text/html' })] } });
    assert.equal(item.presetError, 'Only PDF, JPG, and PNG files are accepted.');
    assert.equal(item.repFormStagedIds.length, 0);

    // Accepts valid PDF and updates total count
    item.handleRepIdPick({ target: { files: [new File(['%PDF'], 'second.pdf', { type: 'application/pdf' })] } });
    assert.equal(item.presetError, '');
    assert.equal(item.repFormTotalIdCount(), 2);

    // Toggle removing existing ID keeps staged ID
    item.toggleRemoveRepExistingId('doc-1');
    assert.equal(item.repFormTotalIdCount(), 1);

    item.returnToRepresentativePresetList();
    assert.equal(item.repModalView, 'list');
    assert.equal(item.repFormStagedIds.length, 0);
});

test('signed renewal scans without form data and includes manual edits on approval', async t => {
    const key = 'renewal-signed-form';
    const item = components.ltoItem(key, null, { email: '' });
    Object.assign(item, { saved: {}, dirty: {}, showToast() {} });
    const NativeFormData = globalThis.FormData;
    t.mock.method(globalThis, 'FormData', class extends NativeFormData {
        constructor() { super(); }
    });
    const requests = [];
    t.mock.method(globalThis, 'fetch', async (_url, { body }) => {
        requests.push(body);
        return Response.json({ message: 'Validation failed' }, { status: 422 });
    });
    const uploadForm = { action: '/renewal/upload', reportValidity: () => true };
    item.selectAttachment({ files: [new File(['sample'], 'renewal.pdf')] });
    await item.save(uploadForm);
    assert.equal(requests[0].has('fields'), false);

    item.values.email = 'qa@example.test';
    item.trackFieldInput({ target: { type: 'email', dataset: {} } });
    await item.save(uploadForm);
    assert.equal(requests[1].has('fields'), false);
    assert.equal(requests[1].has('manual_override'), false);

    item.manualOverride = true;
    await item.save(uploadForm);
    assert.deepEqual(JSON.parse(requests[2].get('fields')), { email: 'qa@example.test' });
    assert.equal(requests[2].get('manual_override'), '1');
});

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

test('new applications stay at 98 percent until the final accreditation file is saved', () => {
    const state = components.salesSupportLtoApplication({ invoice: ['invoice'], photos: ['showroom'] }, {
        invoice: { files: [file('invoice.pdf')] },
    });

    assert.equal(state.accreditationLocked, true);
    assert.equal(state.percent, 50);

    state.saved.showroom = { files: [file('showroom.jpg')] };
    assert.equal(state.accreditationLocked, false);
    assert.equal(state.percent, 98);

    state.dirty.lto_accreditation = true;
    assert.equal(state.accreditationStatus, 'pending');
    assert.equal(state.percent, 98);

    state.saved.lto_accreditation = { files: [file('accreditation.pdf')] };
    state.dirty.lto_accreditation = false;
    assert.equal(state.accreditationStatus, 'issued');
    assert.equal(state.percent, 100);
});

test('an issued renewal retains its status without live permit files', () => {
    const sections = { 'business-permit': ['business_permit_ctc', 'business_permit_receipt'] };
    const issued = components.salesSupportLtoApplication(sections, {}, true, true);
    const open = components.salesSupportLtoApplication(sections, {}, true);

    assert.equal(issued.status('business-permit'), 'Completed');
    assert.equal(issued.accreditationStatus, 'issued');
    assert.equal(issued.percent, 100);
    assert.equal(open.accreditationStatus, 'locked');
});

test('renewal accreditation unlocks after the checklist and counts as its own step', () => {
    const state = components.salesSupportLtoApplication({
        'renewal-form': ['renewal-signed-form'],
        'secretary-certificate': ['secretary_certificate'],
        'business-permit': ['business_permit_receipt'],
        'unsold-units': ['unsold_units'],
    }, {
        'renewal-signed-form': { files: [file('signed.pdf')] },
        secretary_certificate: { files: [file('secretary.pdf')] },
        unsold_units: { files: [file('inventory.pdf')] },
    }, true);
    assert.equal(state.accreditationStatus, 'locked');
    assert.equal(state.percent, 60);
    state.saved.business_permit_receipt = { files: [file('receipt.pdf')] };
    assert.equal(state.accreditationStatus, 'not-started');
    assert.equal(state.percent, 80);
    state.saved.lto_accreditation = { files: [file('renewed.pdf')] };
    assert.equal(state.accreditationStatus, 'issued');
    assert.equal(state.percent, 100);
    delete state.saved.business_permit_receipt;
    assert.equal(state.accreditationStatus, 'locked');
});

test('accreditation validity follows the successful certificate save', async t => {
    const state = components.salesSupportLtoApplication({}, {}, true);
    const key = 'lto_accreditation';
    const item = components.ltoItem(key, null, { 'validity-date': '' });
    Object.assign(item, { saved: state.saved, dirty: state.dirty });
    const NativeFormData = globalThis.FormData;
    t.mock.method(globalThis, 'FormData', class extends NativeFormData {
        constructor() { super(); }
    });
    const validity = { date: '2027-12-31', state: 'current', label: '12.9 mos. left' };
    let response = Response.json({ errors: { attachments: ['Invalid document.'] } }, { status: 422 });
    t.mock.method(globalThis, 'fetch', async () => response);
    const form = { reportValidity: () => true, querySelector: () => null, action: '/save' };

    item.values['validity-date'] = validity.date;
    item.selectAttachment({ files: [new File(['sample'], 'certificate.pdf')] });
    assert.equal(state.accreditationValidity, undefined);
    await item.save(form, false);
    assert.equal(state.accreditationValidity, undefined);

    response = Response.json({ version: 1, fields: item.values, files: [file('certificate.pdf')], validity });
    assert.equal(await item.save(form, false), true);
    assert.deepEqual(state.accreditationValidity, validity);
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

test('removing a showroom attachment keeps its stored index when an earlier file is unavailable', () => {
    const initial = { version: 2, files: [{ ...file('available.jpg'), index: 1 }] };
    const item = components.ltoItem('showroom', initial, {});
    item.saved = { showroom: initial };
    item.dirty = {};
    item.removeAttachment();
    assert.deepEqual(item.removedIndices, [1]);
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

test('requestRemoveAttachment opens confirmation dialog before removing and cancel keeps the file', () => {
    const state = components.salesSupportLtoApplication({ invoice: ['invoice'] }, {
        invoice: { version: 3, files: [file('invoice.pdf')] },
    });
    const item = components.ltoItem('invoice', state.saved.invoice, {});
    Object.assign(item, {
        saved: state.saved,
        dirty: state.dirty,
        openDocumentRemovalDialog: state.openDocumentRemovalDialog.bind(state),
    });

    const opened = [];
    const closed = [];
    const prevDocument = globalThis.document;
    globalThis.document = {
        getElementById: id => id === 'ltoRemoveDocumentDialog'
            ? { showModal() { opened.push(true); }, close() { closed.push(true); } }
            : null,
    };

    try {
        item.requestRemoveAttachment(item.attachmentRows[0], 'Sales Invoice');
        assert.equal(opened.length, 1);
        assert.equal(state.pendingDocumentRemoval.fileName, 'invoice.pdf');
        assert.equal(state.pendingDocumentRemoval.label, 'Sales Invoice');
        assert.deepEqual(item.removedIndices, []);
        assert.equal(Boolean(item.dirty.invoice), false);

        state.cancelDocumentRemoval();
        assert.equal(closed.length, 1);
        assert.equal(state.pendingDocumentRemoval, null);
        assert.deepEqual(item.removedIndices, []);
        assert.equal(item.attachmentRows.length, 1);

        item.requestRemoveAttachment(item.attachmentRows[0], 'Sales Invoice');
        state.confirmDocumentRemoval();
        assert.equal(closed.length, 2);
        assert.equal(state.pendingDocumentRemoval, null);
        assert.deepEqual(item.removedIndices, [0]);
        assert.equal(item.dirty.invoice, true);
    } finally {
        globalThis.document = prevDocument;
    }
});

test('regular upload save uses workspace-feedback progress uploader when #gw-feedback is present', async t => {
    const item = components.ltoItem('invoice', null, {});
    Object.assign(item, { saved: {}, dirty: {}, showToast() {} });
    const NativeFormData = globalThis.FormData;
    t.mock.method(globalThis, 'FormData', class extends NativeFormData {
        constructor() { super(); }
    });

    const prevDocument = globalThis.document;
    const prevXhr = globalThis.XMLHttpRequest;
    const prevCss = globalThis.CSS;
    globalThis.CSS = { escape: v => v };
    const appendedNotes = [];
    const saveNote = {
        classList: { add() {}, remove() {} },
        querySelector: () => ({ textContent: '' }),
        remove() {},
    };
    const transferRow = {
        classList: { toggle() {} },
        querySelector: selector => selector === 'progress'
            ? { setAttribute() {}, value: 0 }
            : { textContent: '', title: '' },
        remove() {},
    };
    const saveButton = {
        setAttribute() {},
        removeAttribute() {},
        closest: selector => selector.includes('pl-permit-actions')
            ? { prepend: el => appendedNotes.push(el) }
            : null,
    };
    let xhrUsed = false;
    globalThis.XMLHttpRequest = class {
        constructor() {
            xhrUsed = true;
            this.upload = {};
            this.headers = {};
        }
        open() {}
        setRequestHeader(k, v) { this.headers[k] = v; }
        getResponseHeader() { return 'application/json'; }
        send() {
            this.upload.onprogress?.({ loaded: 50, total: 100 });
            this.upload.onload?.();
            this.status = 200;
            this.responseText = JSON.stringify({ version: 1, fields: {}, files: [file('invoice.pdf')] });
            this.onload?.();
        }
    };
    globalThis.document = {
        getElementById: id => {
            if (id === 'gw-save-template') return { content: { firstElementChild: { cloneNode: () => saveNote } } };
            if (id === 'gw-transfer-template') return { content: { firstElementChild: { cloneNode: () => transferRow } } };
            return null;
        },
        querySelector: selector => {
            if (selector === '#gw-feedback') return {};
            if (selector === '.gw-connection') return { hidden: true, querySelector: () => ({ textContent: '' }) };
            return null;
        },
        body: { append() {} },
    };

    try {
        item.selectAttachment({ files: [new File(['%PDF'], 'invoice.pdf', { type: 'application/pdf' })] });
        const form = {
            action: '/save/invoice',
            reportValidity: () => true,
            querySelector: () => null,
            closest: selector => selector === '.ui-panel'
                ? { querySelector: () => saveButton }
                : null,
        };
        const ok = await item.save(form, false);
        assert.equal(ok, true);
        assert.equal(xhrUsed, true);
        assert.equal(appendedNotes.length, 1);
    } finally {
        globalThis.document = prevDocument;
        globalThis.XMLHttpRequest = prevXhr;
        globalThis.CSS = prevCss;
    }
});

test('showroom photos modal stages, cancels, computes counter, and uploads with append_attachments', async t => {
    const initial = { version: 2, files: [file('left.jpg'), file('right.jpg')] };
    const item = components.ltoItem('showroom', initial, {});
    Object.assign(item, { saved: { showroom: initial }, dirty: {}, showToast() {} });
    const NativeFormData = globalThis.FormData;
    t.mock.method(globalThis, 'FormData', class extends NativeFormData {
        constructor() { super(); }
    });

    const opened = [];
    const closed = [];
    const prevDocument = globalThis.document;
    globalThis.document = {
        getElementById: id => id === 'ltoShowroomPhotosDialog'
            ? { showModal() { opened.push(true); }, close() { closed.push(true); } }
            : null,
        querySelector: () => null,
    };

    try {
        assert.equal(item.showroomCounterLabel, '2/2');

        item.openShowroomModal();
        assert.equal(opened.length, 1);

        // Staging rejects PDFs and adds valid images without mutating saved files
        item.stageShowroomFiles([
            new File(['bad'], 'doc.pdf', { type: 'application/pdf' }),
            new File(['img'], 'angle3.jpg', { type: 'image/jpeg' }),
        ]);
        assert.equal(item.showroomModalStaged.length, 1);
        assert.equal(item.showroomSavedCount, 2);
        assert.match(item.showroomModalError, /JPG or PNG/i);

        // Cancelling clears staged files and pending removals without saving
        item.toggleShowroomSavedRemoval(0);
        assert.deepEqual(item.showroomModalRemovedIndices, [0]);
        item.cancelShowroomModal();
        assert.equal(closed.length, 1);
        assert.equal(item.showroomModalStaged.length, 0);
        assert.deepEqual(item.showroomModalRemovedIndices, []);
        assert.equal(item.showroomSavedCount, 2);

        // Uploading sends append_attachments=1 with staged file and updates saved state
        const requests = [];
        t.mock.method(globalThis, 'fetch', async (_url, { body }) => {
            requests.push(body);
            return Response.json({
                version: 3,
                fields: {},
                files: [file('left.jpg'), file('right.jpg'), file('angle3.jpg')],
            });
        });

        item.openShowroomModal();
        item.stageShowroomFiles([new File(['img'], 'angle3.jpg', { type: 'image/jpeg' })]);
        const form = { action: '/save/showroom' };
        const ok = await item.uploadShowroomPhotos(form);
        assert.equal(ok, true);
        assert.equal(requests[0].get('append_attachments'), '1');
        assert.equal(requests[0].get('version'), '2');
        assert.equal(requests[0].get('attachments[]').name, 'angle3.jpg');
        assert.equal(item.showroomSavedCount, 3);
        assert.equal(item.showroomCounterLabel, '3/3');
        assert.equal(closed.length, 2);
    } finally {
        globalThis.document = prevDocument;
    }
});

test('showroom built-in lightbox navigates across saved and staged photos', () => {
    const initial = { version: 1, files: [file('one.jpg'), file('two.jpg')] };
    const item = components.ltoItem('showroom', initial, {});
    item.saved = { showroom: initial };
    item.stageShowroomFiles([new File(['img'], 'three.png', { type: 'image/png' })]);

    assert.equal(item.showroomLightboxItems.length, 3);
    item.openShowroomLightbox(0);
    assert.equal(item.activeShowroomLightboxItem.name, 'one.jpg');
    item.nextShowroomLightbox();
    assert.equal(item.activeShowroomLightboxItem.name, 'two.jpg');
    item.nextShowroomLightbox();
    assert.equal(item.activeShowroomLightboxItem.name, 'three.png');
    item.nextShowroomLightbox();
    assert.equal(item.activeShowroomLightboxItem.name, 'one.jpg');
    item.prevShowroomLightbox();
    assert.equal(item.activeShowroomLightboxItem.name, 'three.png');
    item.closeShowroomLightbox();
    assert.equal(item.showroomLightboxIndex, null);
});

test('clearRepresentativeSelection clears auto-populated fields and authorized IDs', () => {
    const events = [];
    const prevWindow = globalThis.window;
    globalThis.window = {
        addEventListener(name, fn) { events.push({ name, fn }); },
        dispatchEvent(ev) { events.filter(e => e.name === ev.type).forEach(e => e.fn(ev)); },
    };

    try {
        const signed = components.ltoItem('signed-form', null, {
            representative: '', designation: '', 'residential-address': '',
        });
        signed.values.representative = 'Corazon G. Ortega';
        signed.values.designation = 'VP SALES SUPPORT';
        signed.values['residential-address'] = '2280 CHINO ROCES';

        const authIds = components.ltoItem('authorized_signatory_ids', {
            version: 1, files: [file('rep-id.jpg')],
        }, {});
        authIds.saved = { authorized_signatory_ids: { version: 1, files: [file('rep-id.jpg')] } };
        authIds.dirty = {};
        authIds.init();
        authIds.stagedPresetId = 1;
        authIds.stagedPresetFiles = [{ id: 'doc-1', name: 'preset-id.jpg' }];

        signed.clearRepresentativeSelection();

        assert.equal(signed.values.representative, '');
        assert.equal(signed.values.designation, '');
        assert.equal(signed.values['residential-address'], '');
        assert.deepEqual(authIds.stagedPresetFiles, []);
        assert.equal(authIds.stagedPresetId, null);
        assert.deepEqual(authIds.removedIndices, [0]);
        assert.equal(authIds.dirty.authorized_signatory_ids, true);
    } finally {
        globalThis.window = prevWindow;
    }
});

test('secretary preset picker lists replacement IDs across presets and applies replaced ID', () => {
    const singlePreset = [{
        id: 1, name: 'Sec A', secretary_certificate: null,
        id_documents: [{ id: 'id-1', name: 'sec-a.pdf', preview_url: '/p/1', download_url: '/d/1' }],
    }];
    const soloPicker = components.ltoSecretaryPresetPicker(singlePreset);
    assert.deepEqual(soloPicker.otherSecretaryIds(singlePreset[0], singlePreset[0].id_documents[0]), []);

    const multiPresets = [
        {
            id: 1, name: 'Sec A', secretary_certificate: null,
            id_documents: [{ id: 'id-1', name: 'sec-a.pdf', preview_url: '/p/1', download_url: '/d/1' }],
        },
        {
            id: 2, name: 'Sec B', secretary_certificate: null,
            id_documents: [{ id: 'id-2', name: 'sec-b.pdf', preview_url: '/p/2', download_url: '/d/2' }],
        },
    ];
    const picker = components.ltoSecretaryPresetPicker(multiPresets);
    const alts = picker.otherSecretaryIds(multiPresets[0], multiPresets[0].id_documents[0]);
    assert.equal(alts.length, 1);
    assert.equal(alts[0].id, 'id-2');
    assert.equal(alts[0].sourcePresetName, 'Sec B');

    const dispatched = [];
    const opened = [];
    const closed = [];
    const prevWindow = globalThis.window;
    const prevDocument = globalThis.document;
    globalThis.window = { dispatchEvent: ev => dispatched.push(ev) };
    globalThis.document = {
        getElementById: id => ({
            showModal() { opened.push(id); },
            close() { closed.push(id); },
        }),
    };
    try {
        picker.openReplaceIdModal(multiPresets[0], multiPresets[0].id_documents[0]);
        assert.deepEqual(opened, ['ltoSecretaryReplaceIdDialog']);
        assert.equal(picker.replacementCandidates.length, 1);
        assert.equal(picker.replacementCandidates[0].id, 'id-2');

        picker.selectReplacementId(1, 'id-1', alts[0]);
        assert.equal(picker.replacingTarget, null);
        assert.deepEqual(closed, ['ltoSecretaryReplaceIdDialog']);

        picker.applyPreset(multiPresets[0]);
        assert.equal(dispatched.length, 1);
        assert.equal(dispatched[0].detail.preset.id_documents[0].id, 'id-2');
    } finally {
        globalThis.window = prevWindow;
        globalThis.document = prevDocument;
    }
});
