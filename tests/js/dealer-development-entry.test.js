import assert from 'node:assert/strict';
import test from 'node:test';
import { registerDealerDevelopmentEntry } from '../../resources/js/ui/dealer-development-entry.js';

function newEntry() {
    let createEntry;
    registerDealerDevelopmentEntry({
        data(_name, factory) {
            createEntry = factory;
        },
    });
    return createEntry({
        csrfToken: 'test',
        timezone: 'Asia/Manila',
        statusDates: {
            dealer_agreement: { status: 'status', date: 'date', empty: 'pending' },
            secretary_certificate: { status: 'notarization_status', date: 'date', empty: '' },
        },
    });
}

test('SOA rows total the paid and outstanding amounts including partial payments', () => {
    const entry = newEntry();
    entry.projectPlan.soas[0].amount = '500000';
    entry.projectPlan.soas[0].paid = '500000';
    for (const amount of ['600000', '700000', '800000', '900000']) {
        entry.addSoa();
        entry.projectPlan.soas.at(-1).amount = amount;
    }
    assert.deepEqual(entry.soaTotals, { paid: 500000, outstanding: 3000000 });
    entry.projectPlan.soas[1].paid = '1000.01';
    assert.equal(entry.soaOutstanding(entry.projectPlan.soas[1]), 598999.99);
    assert.deepEqual(entry.soaTotals, { paid: 501000.01, outstanding: 2998999.99 });
});

test('section navigation scrolls below the sticky stepper before opening the panel', async (context) => {
    const entry = newEntry();
    const previousWindow = globalThis.window;
    const previousFrame = globalThis.requestAnimationFrame;
    const frames = [];
    globalThis.requestAnimationFrame = callback => frames.push(callback);
    globalThis.window = {
        matchMedia: () => ({ matches: false }), scrollY: 10, innerHeight: 800,
        scrollTo: context.mock.fn(() => assert.equal(entry.openSections.documents, false)),
    };
    context.after(() => { globalThis.window = previousWindow; globalThis.requestAnimationFrame = previousFrame; });
    const transition = Promise.withResolvers();
    const panel = { getBoundingClientRect: () => ({ top: 400 }), querySelector: () => null };
    entry.$nextTick = () => Promise.resolve();
    entry.$root = {
        style: {}, getBoundingClientRect: () => ({ top: 0 }),
        querySelectorAll: () => [{ getAnimations: () => [{ finished: transition.promise }] }],
    };
    entry.$refs = { stickyStepperWrap: { getBoundingClientRect: () => ({ height: 184 }) } };
    entry.openSections = { documents: false };

    const alignment = entry.alignSectionBelowStepper(panel, 'documents');
    await Promise.resolve();
    assert.equal(frames.length, 0);
    transition.resolve();
    await new Promise(resolve => setImmediate(resolve));
    frames.shift()(performance.now() + 100);
    assert.equal(entry.openSections.documents, false);
    frames.shift()(performance.now() + 301);
    await alignment;
    assert.deepEqual(window.scrollTo.mock.calls.at(-1).arguments, [{ behavior: 'instant', top: 218 }]);
    assert.equal(entry.openSections.documents, true);
    assert.equal(entry.$root.style.minHeight, '');
});

test('Save and Continue confirms saved progress without closing or navigating away from the current panel', async (context) => {
    const entry = newEntry();
    entry.activeStepId = 'documents';
    entry.openSections = { documents: true };
    entry.documents.business_plan.status = 'submitted';
    entry.remarks = 'Follow up with the dealer.';
    entry.storeUrl = '/dealer/123';
    entry.isDirty = true;
    context.mock.method(entry, 'showToast', () => {});
    context.mock.method(entry, 'navigateToStep', () => {});
    context.mock.method(globalThis, 'fetch', async (url, options) => {
        assert.equal(url, '/dealer/123');
        const payload = JSON.parse(options.body.get('payload'));
        assert.equal(payload.section, 'documents');
        assert.equal(payload.documents.business_plan.status, 'submitted');
        assert.equal(payload.remarks, 'Follow up with the dealer.');
        return Response.json({
            ok: true,
            message: 'Documents saved.',
            saved_at: '10:00 AM',
            next_section: 'lease-details',
        });
    });

    await entry.submitSection('continue', 'documents');

    assert.deepEqual(entry.openSections, { documents: true });
    assert.equal(entry.activeStepId, 'documents');
    assert.equal(entry.navigateToStep.mock.callCount(), 0);
    assert.equal(entry.savedAt, '10:00 AM');
    assert.equal(entry.isDirty, false);
    assert.deepEqual(entry.showToast.mock.calls[0].arguments, ['Section Saved', 'Documents saved.', 'success']);
});

test('progress saves before the confirmation and completion uses the saved entry', async (context) => {
    const entry = newEntry();
    const dialog = {
        open: false,
        showModal() { this.open = true; },
        close() { this.open = false; },
    };
    entry.$refs = { completeEntryDialog: dialog };
    entry.activeStepId = 'documents';
    entry.documents.business_plan.status = 'approved';
    entry.steps = ['dealer-information', 'documents', 'lease-details', 'project-plan-billing'].map(id => ({ id }));
    context.mock.getter(entry, 'completedCount', () => 4);
    entry.isDirty = true;
    entry.storeUrl = '/dealer/123';
    const file = new File(['plan'], 'plan.pdf', { type: 'application/pdf' });
    entry.uploadedFileRegistry.bp_final_file_input = { file };
    const redirect = context.mock.fn();
    const previousWindow = globalThis.window;
    globalThis.window = { location: { assign: redirect } };
    context.after(() => { globalThis.window = previousWindow; });
    context.mock.method(entry, 'showToast', () => {});
    const fetch = context.mock.method(globalThis, 'fetch', async (url, options) => {
        if (url === '/dealer/123/complete') {
            assert.equal(options.body, undefined);
            return Response.json({ redirect_url: '/dealer/123/completed' });
        }

        assert.equal(url, '/dealer/123');
        const payload = JSON.parse(options.body.get('payload'));
        assert.equal(payload.section, 'documents');
        assert.equal(payload.documents.business_plan.status, 'approved');
        assert.equal(options.body.get('files[bp_final_file_input]').name, 'plan.pdf');
        return Response.json({
            ok: true,
            status: 'incomplete',
            ready_to_complete: true,
            completion_url: '/dealer/123/complete',
        });
    });

    assert.equal(entry.completionPercent, 99);
    await entry.submitSection('continue', entry.activeStepId);
    assert.equal(dialog.open, true);
    assert.equal(fetch.mock.callCount(), 1);
    assert.equal(entry.isDirty, false);
    assert.equal(entry.recordStatus, 'incomplete');

    dialog.close();
    await entry.confirmCompletion();
    assert.equal(fetch.mock.callCount(), 1);
    assert.equal(redirect.mock.callCount(), 0);
    assert.equal(entry.completionPercent, 99);

    await entry.submitSection('continue', entry.activeStepId);
    assert.equal(fetch.mock.callCount(), 1);
    await entry.confirmCompletion();
    assert.equal(fetch.mock.callCount(), 2);
    assert.equal(entry.completionPercent, 100);
    assert.deepEqual(redirect.mock.calls[0].arguments, ['/dealer/123/completed']);
});

test('Other Documents opens the shared modal and downloads from the attachment URL', (context) => {
    const entry = newEntry();
    const showModal = context.mock.fn();
    context.mock.method(entry, 'downloadFile', () => {});
    const previousDocument = globalThis.document;
    globalThis.document = {
        getElementById(id) {
            assert.equal(id, 'uploadedFilePreviewDialog');
            return { showModal };
        },
    };
    context.after(() => { globalThis.document = previousDocument; });

    entry.openCorporateDocPreview({
        title: 'Financial Statement',
        file_name: 'Financial Statement.pdf',
        preview_url: '/document/1/download?preview=1',
        download_url: '/document/1/download',
    });

    assert.equal(showModal.mock.callCount(), 1);
    assert.equal(entry.uploadedFilePreview.kind, 'pdf');
    assert.equal(entry.uploadedFilePreview.url, '/document/1/download?preview=1');
    entry.downloadUploadedFile();
    assert.deepEqual(entry.downloadFile.mock.calls[0].arguments, ['/document/1/download', 'Financial Statement.pdf']);
});

test('project plan uploads can be saved before Gateway acceptance is complete', (context) => {
    const entry = newEntry();
    entry.projectPlan.project_type = 'renovation';
    const previousDocument = globalThis.document;
    globalThis.document = { getElementById: () => null };
    context.after(() => {
        globalThis.document = previousDocument;
        Object.keys(entry.uploadedFileRegistry).forEach(id => entry.revokeUploadedFile(id));
    });

    const keys = Object.keys(entry.projectPlan.disciplines);
    for (const key of keys) {
        const file = new File(['engineering plan'], `${key}.pdf`, { type: 'application/pdf' });
        entry.onDisciplineFileSelected(key, { target: { id: `pp_discipline_${key}_file`, files: [file] } });
    }
    assert.deepEqual(entry.missingEngineeringPlans, []);
    assert.equal(entry.isGatewayAccepted, false);
    assert.equal(entry.validateProjectPlan(), true);

    entry.projectPlan.gateway_acceptance_status = 'accepted';
    entry.onGatewayAcceptanceChange('accepted');
    assert.equal(entry.isGatewayAccepted, true);
    assert.ok(entry.remainingProjectPlanMilestones.includes('Upload the Certificate of Completion.'));

    const certificate = new File(['certificate'], 'certificate.pdf', { type: 'application/pdf' });
    entry.onProjectPlanFileSelected('certificate_of_completion_file', {
        target: { id: 'pp_certificate_of_completion_input', files: [certificate] },
    });
    assert.equal(entry.isDirty, true);
    assert.ok(!entry.remainingProjectPlanMilestones.includes('Upload the Certificate of Completion.'));

    entry.clearDisciplineFile('mechanical', 'pp_discipline_mechanical_file');
    assert.deepEqual(entry.missingEngineeringPlans, ['mechanical']);
    entry.projectPlan.disciplines.mechanical.status = 'not_applicable';
    assert.deepEqual(entry.missingEngineeringPlans, []);

    entry.projectPlan.gateway_acceptance_status = 'pending';
    entry.onGatewayAcceptanceChange('pending');
    assert.equal(entry.isGatewayAccepted, false);
    assert.equal(entry.projectPlan.certificate_of_completion_file, '');
    assert.equal(entry.uploadedFileRegistry.pp_certificate_of_completion_input, undefined);
});

test('removing a bidder moves pending and saved file previews with the remaining bidder', () => {
    const entry = newEntry();
    entry.addContractor();
    entry.uploadedFileRegistry.pp_contractor_proposal_0 = { name: 'A.pdf' };
    const pending = new File(['bid B'], 'B.pdf', { type: 'application/pdf' });
    entry.uploadedFileRegistry.pp_contractor_proposal_1 = { file: pending };
    entry.uploadedFileRegistry.pp_contractor_inspection_1 = { url: '/inspection-B' };
    entry.removeContractor(0);
    assert.equal(entry.uploadedFileRegistry.pp_contractor_proposal_0.file, pending);
    assert.equal(entry.uploadedFileRegistry.pp_contractor_inspection_0.url, '/inspection-B');
    assert.equal(entry.uploadedFileRegistry.pp_contractor_proposal_1, undefined);
});

test('Documents progress requires the selected company’s four available files and dispatch', () => {
    const entry = newEntry();
    entry.companyId = '1';
    entry.documents.business_plan.status = 'approved';
    entry.documents.notice_of_award = { status: 'received', award_file: 'award.pdf' };
    entry.documents.secretary_certificate = { notarization_status: 'notarized', notarized_file: 'certificate.pdf' };
    entry.documents.dealer_agreement = { status: 'executed', executed_file: 'agreement.pdf' };
    entry.documents.other_documents.dispatched = 'yes';
    const files = entry.corporateDocumentsList.map(doc => ({ ...doc, available: true }));
    entry.companyDocumentsByCompany = { 1: files.slice(1), 2: files };
    assert.equal(entry.isDocumentsComplete, false);
    assert.ok(entry.remainingDocumentMilestones.some(message => message.includes('Financial Statement')));
    entry.companyDocumentsByCompany[1] = files;
    assert.equal(entry.isDocumentsComplete, true);
    entry.documents.other_documents.dispatched = 'not_yet';
    assert.equal(entry.isDocumentsComplete, false);
});

test('saving a signed status without a certificate opens Documents and flags the status', async () => {
    const entry = newEntry();
    entry.documents.secretary_certificate.notarization_status = 'notarized';
    entry.$nextTick = callback => callback();
    let focused;
    entry.$root = { querySelector: selector => ({ focus() { focused = selector; } }) };

    await entry.submitSection('continue', 'documents');
    assert.match(entry.secretaryCertificateError, /before saving/);
    assert.equal(entry.openSections.documents, true);
    assert.equal(focused, '#sc_status');
    assert.equal(entry.isSecretaryCertComplete, false);
});

test('attaching a Secretary Certificate selects Signed and Notarized without changing the status manually', () => {
    const entry = newEntry();
    const certificate = entry.documents.secretary_certificate;
    const input = { id: 'sc_notarized_file_input', files: [] };
    const selectFile = () => entry.onDocumentFileSelected('secretary_certificate', 'notarized_file', { target: input });

    selectFile();
    assert.equal(certificate.notarization_status, 'pending_notarization');

    input.files = [new File(['%PDF-1.4'], 'Signed_SecCert.pdf', { type: 'application/pdf' })];
    try {
        selectFile();
        assert.equal(certificate.notarized_file, 'Signed_SecCert.pdf');
        assert.equal(certificate.notarization_status, 'notarized');
        assert.ok(entry.statusChangedAt.secretary_certificate);
        assert.equal(entry.isSecretaryCertComplete, true);
    } finally {
        entry.revokeUploadedFile(input.id);
    }
});

test('attaching an executed Dealer Agreement selects Signed & notarized', () => {
    const entry = newEntry();
    const input = { id: 'da_executed_file_input', files: [] };
    const selectFile = () => entry.onDocumentFileSelected('dealer_agreement', 'executed_file', { target: input });
    selectFile();
    assert.equal(entry.documents.dealer_agreement.status, 'pending');

    input.files = [new File(['%PDF-1.4'], 'Agreement.pdf', { type: 'application/pdf' })];
    try {
        selectFile();
        assert.equal(entry.documents.dealer_agreement.status, 'executed');
        assert.equal(entry.isDealerAgreementExecuted, true);
        assert.equal(entry.documents.secretary_certificate.notarization_status, 'pending_notarization');
    } finally {
        entry.revokeUploadedFile(input.id);
    }
});
