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
