import assert from 'node:assert/strict';
import test from 'node:test';
import { registerDealerDevelopmentEntry } from '../../resources/js/ui/dealer-development-entry.js';

import { registerDealerDevelopmentCompleted } from '../../resources/js/ui/dealer-development-completed.js';

test('lease escalation needs an ordered term and the end picker starts the next day', () => {
    const entry = newEntry();
    entry.lease.start_date = '2028-02-28';
    assert.equal(entry.earliestLeaseEndDate, '2028-02-29');
    assert.equal(entry.canChooseLeaseEscalationDate, false);
    entry.lease.end_date = entry.lease.start_date;
    assert.equal(entry.canChooseLeaseEscalationDate, false);
    entry.lease.end_date = '2028-02-29';
    assert.equal(entry.canChooseLeaseEscalationDate, true);
});

test('lease extension months and dates synchronize using calendar month anniversaries', () => {
    const entry = newEntry();
    entry.lease.end_date = '2028-01-31';
    entry.decisionDraft.duration = '1';
    entry.syncLeaseDecisionEndDate();
    assert.equal(entry.decisionDraft.endDate, '2028-02-29');
    entry.decisionDraft.endDate = '2028-03-31';
    entry.syncLeaseDecisionMonths();
    assert.equal(entry.decisionDraft.duration, '2');
    entry.decisionDraft.endDate = '2028-03-15';
    entry.syncLeaseDecisionMonths();
    assert.equal(entry.decisionDraft.duration, '');
    assert.equal(entry.decisionDraft.endDate, '2028-03-15');
});

test('a second bidder requires comparison before a new contractor can be awarded', () => {
    const entry = newEntry();
    const [first] = entry.projectPlan.contractors;
    Object.assign(first, { name: 'First', inspection_report_file: 'site.pdf', proposal_file: 'bid.pdf' });
    assert.equal(entry.canUploadBidComparison, false);
    entry.onContractorAwardChange(0);
    assert.equal(first.awarded, 'yes');
    entry.addContractor();
    assert.equal(first.awarded, 'yes');
    assert.equal(entry.canAwardContractor(first), false);
    assert.equal(entry.canUploadBidComparison, false);
    const second = entry.projectPlan.contractors[1];
    Object.assign(second, { name: 'Second', inspection_report_file: 'site-2.pdf', proposal_file: 'bid-2.pdf' });
    assert.equal(entry.canUploadBidComparison, true);
    assert.equal(entry.canAwardContractor(first), false);
    assert.match(entry.biddingPrerequisite('award', 1), /Upload the Bid Comparison Report/);
    entry.onContractorAwardChange(1);
    assert.equal(second.awarded, 'no');
    entry.projectPlan.bid_comparison_file = 'report.pdf';
    assert.equal(entry.canAwardContractor(first), true);
    entry.onContractorAwardChange(0);
    entry.requestContractorAwardChange(0, { target: { checked: false } });
    assert.equal(first.awarded, 'yes');
    entry.removeContractor(1);
    assert.equal(entry.canUploadBidComparison, false);
    assert.equal(entry.canAwardContractor(first), true);
});

test('retention follows award cost and percentage, rounding half cents up', () => {
    const entry = newEntry();
    const plan = entry.projectPlan;
    plan.retention_percentage = '10';
    assert.equal(entry.retentionAmount, null);
    plan.contractors[0].awarded = 'yes';
    plan.contractors[0].total_contract_cost = '1000.25';
    assert.equal(entry.retentionAmount, 100.03);
    plan.retention_percentage = '100';
    assert.equal(entry.retentionAmount, 1000.25);
    plan.contractors[0].total_contract_cost = '200';
    plan.retention_percentage = '12.50';
    assert.equal(entry.retentionAmount, 25);
    for (const invalid of ['', '0', '-1', '100.01', '1.001']) {
        plan.retention_percentage = invalid;
        assert.equal(entry.retentionAmount, null);
    }
});

test('lease statistics include residual days in editable and completed records', () => {
    let completed;
    registerDealerDevelopmentCompleted({ data: (_, factory) => { completed = factory; } });
    for (const record of [newEntry(), completed()]) {
        record.lease = { start_date: '2024-01-31', end_date: '2025-02-28' };
        record.todayDate = '2025-01-31';
        assert.equal(record.leaseAgreedTermLabel, '1 Year, 1 Month, 1 Day');
        assert.equal(record.leaseRemainingPeriodLabel, '1 Month, 1 Day');
        record.todayDate = '2025-02-28';
        assert.equal(record.leaseRemainingPeriodLabel, '1 Day');
        record.todayDate = '2025-03-01';
        assert.equal(record.leaseRemainingPeriodLabel, 'Expired');
        record.lease = { start_date: '2024-01-01', end_date: '2024-12-31' };
        record.todayDate = '2023-12-01';
        assert.equal(record.leaseRemainingPeriodLabel, '1 Year, 0 Days');
        record.todayDate = '2024-02-28';
        assert.equal(record.leaseRemainingPeriodLabel, '10 Months, 4 Days');
        record.lease.pretermination_date = '2024-03-31';
        assert.equal(record.leasePreterminationPeriod.total, '0 Years, 3 Months, 0 Days');
        assert.equal(record.leasePreterminationPeriod.remaining, '1 Month, 4 Days');
        assert.equal(record.leaseAgreedTermLabel, '1 Year, 0 Months, 0 Days');
        record.todayDate = '2024-04-01';
        assert.equal(record.leasePreterminationPeriod.remaining, 'Expired');
        record.lease.pretermination_date = '';
        assert.equal(record.leasePreterminationPeriod, null);
        record.todayDate = '2024-06-29';
        assert.equal(record.leaseRemainingPeriodTone, 'is-remaining');
        record.todayDate = '2024-06-30';
        assert.equal(record.leaseRemainingPeriodTone, 'is-warning');
    }
});

const identifiedDealer = { company_id: '1', company_name: 'Gateway Motors Corp.', dealer_name: 'Gateway Lipa Outlet' };

test('company directory searches addresses and edits independently of the dealer selection', () => {
    const companies = [{ id: '1', name: 'Alpha', address: 'Manila' }, { id: '2', name: 'Beta', address: 'Cebu' }];
    const entry = newEntry({}, { companies, companyUpdateUrl: '/companies/__company__' });
    entry.$refs = { editCompanyDialog: { showModal() {} } };
    entry.$nextTick = () => {};
    entry.openCompanyDirectory();
    assert.equal(entry.directoryCompanies.length, 2);
    entry.companyId = '1';
    entry.directoryQuery = ' CEBU ';
    assert.deepEqual(entry.directoryCompanies, [companies[1]]);
    entry.editDirectoryCompany(companies[1]);
    entry.companyEdit.name = 'Changed';
    entry.returnToDirectory();
    assert.equal(entry.companyId, '1');
    assert.equal(entry.directoryCompanies[0].name, 'Beta');
});

function newEntry(initial = {}, options = {}) {
    let createEntry;
    registerDealerDevelopmentEntry({
        data(_name, factory) {
            createEntry = factory;
        },
    });
    return createEntry({
        csrfToken: 'test',
        initial,
        ...options,
        timezone: 'Asia/Manila',
        statusDates: {
            business_plan: { status: 'status', date: 'date', empty: '' },
            notice_of_award: { status: 'status', date: 'date', empty: 'pending' },
            dealer_agreement: { status: 'status', date: 'date', empty: 'pending' },
            secretary_certificate: { status: 'notarization_status', date: 'date', empty: '' },
        },
    });
}

test('jumping to the project mounts prior controls and returning keeps them mounted', () => {
    const entry = newEntry();
    entry.mountSection('dealer-information');
    assert.deepEqual(entry.mountedSections, {});
    entry.mountSection('project-plan-billing');
    entry.mountSection('documents');
    assert.deepEqual(entry.mountedSections, { 'lease-details': true, 'project-plan-billing': true });
});

test('company lookup is local to a form and follows edits, additions and removals', () => {
    const entry = newEntry({}, { companies: [{ id: 7, name: 'North' }] });
    entry.companyQuery = 'NORTH';
    assert.equal(entry.companyByName('north').id, 7);
    assert.equal(entry.filteredCompanies.length, 1);
    entry.companies = [{ id: 7, name: 'West' }, { id: 8, name: 'South' }];
    assert.equal(entry.companyByName('north'), undefined);
    assert.equal(entry.companyByName('south').id, 8);
    entry.companies = [];
    assert.equal(entry.companyByName('south'), undefined);
    assert.equal(newEntry().companyByName('west'), undefined);
});

const confirmedAward = {
    ...identifiedDealer,
    documents: {
        business_plan: { status: 'approved', final_plan_file: 'plan.pdf' },
        notice_of_award: { status: 'signed_and_notarized', award_file: 'award.pdf' },
    },
};
const savedAwardFile = { bp_final_file_input: { available: true }, noa_award_file_input: { available: true } };

test('missing saved plan or award files keep Documents incomplete and remaining uploads locked', () => {
    const entry = newEntry(confirmedAward, {
        initialFiles: {
            bp_final_file_input: { name: 'plan.pdf', available: false },
            noa_award_file_input: { name: 'award.pdf', available: true },
        },
    });
    entry.documents.secretary_certificate = { notarization_status: 'notarized', notarized_file: 'certificate.pdf' };
    entry.documents.dealer_agreement = { status: 'executed', executed_file: 'agreement.pdf' };
    entry.documents.other_documents = { dispatched: 'yes', dispatched_date: '' };
    entry.companyId = '1';
    entry.companyDocumentsByCompany = {
        1: [
            { type: 'financial_statement', available: true },
            { type: 'vat_2303', available: true },
            { type: 'sec_registration', available: true },
            { type: 'gis', available: true },
        ],
    };

    assert.equal(entry.documents.business_plan.final_plan_file, 'plan.pdf');
    assert.equal(entry.isBusinessPlanApproved, false);
    assert.equal(entry.isNoticeOfAwardUnlocked, false);
    assert.equal(entry.areRemainingDocumentsUnlocked, false);
    assert.equal(entry.isDocumentsComplete, false);
    assert.equal(entry.getStepChecklist('documents').find(item => item.label === 'Business Plan')?.completed, false);

    entry.uploadedFileRegistry.bp_final_file_input.available = true;
    entry.uploadedFileRegistry.noa_award_file_input.available = false;
    assert.equal(entry.documents.notice_of_award.award_file, 'award.pdf');
    assert.equal(entry.isBusinessPlanApproved, true);
    assert.equal(entry.isNoticeOfAwardComplete, false);
    assert.equal(entry.areRemainingDocumentsUnlocked, false);
    assert.equal(entry.isDocumentsComplete, false);

    entry.uploadedFileRegistry.noa_award_file_input = {
        name: 'replacement-award.pdf',
        file: new File(['award'], 'replacement-award.pdf', { type: 'application/pdf' }),
    };
    entry.documents.notice_of_award.award_file = 'replacement-award.pdf';
    assert.equal(entry.isNoticeOfAwardComplete, true);
    assert.equal(entry.areRemainingDocumentsUnlocked, true);
});

test('lease and project editing require a real Notice of Award and its checkbox', () => {
    const entry = newEntry(identifiedDealer);
    const sections = ['lease-details', 'project-plan-billing'];
    const assertLocked = expected => sections.forEach(section => assert.equal(entry.isSectionLocked(section), expected));
    assertLocked(true);
    entry.documents.notice_of_award.award_file = 'award.pdf';
    entry.uploadedFileRegistry.noa_award_file_input = { available: true };
    assertLocked(true);
    entry.documents.notice_of_award.status = 'signed_and_notarized';
    assertLocked(true);
    entry.documents.business_plan = { status: 'approved', final_plan_file: 'plan.pdf' };
    entry.uploadedFileRegistry.bp_final_file_input = { available: false };
    assertLocked(true);
    entry.uploadedFileRegistry.bp_final_file_input.available = true;
    assertLocked(false);
    entry.documents.business_plan.status = '';
    assertLocked(true);
    entry.documents.business_plan.status = 'approved';
    assertLocked(false);
    entry.uploadedFileRegistry.noa_award_file_input.available = false;
    assertLocked(true);
});

test('completed dealer view locks every section while the edit page remains editable', () => {
    const view = newEntry(identifiedDealer, { readOnlyDnd: true, isCompletedEntry: true });
    const edit = newEntry(confirmedAward, { isCompletedEntry: true, initialFiles: savedAwardFile });
    for (const section of ['dealer-information', 'documents', 'lease-details', 'project-plan-billing']) {
        assert.equal(view.isSectionLocked(section), true);
        assert.equal(edit.isSectionLocked(section), false);
    }
});

test('closed dealer locks dealer work but allows lease edits', () => {
    const entry = newEntry(confirmedAward, { dealerClosed: true, isCompletedEntry: true, initialFiles: savedAwardFile });
    for (const section of ['dealer-information', 'documents', 'project-plan-billing']) {
        assert.equal(entry.isSectionLocked(section), true);
    }
    assert.equal(entry.isSectionLocked('lease-details'), false);
});

test('dealer date fields show the full month name without changing the ISO date', () => {
    const entry = newEntry();
    entry.lease.start_date = '2026-09-08';
    assert.equal(entry.formatDealerDate(entry.lease.start_date), 'September 8, 2026');
    assert.equal(entry.lease.start_date, '2026-09-08');
    assert.equal(entry.formatDealerDate(''), '');
});

test('lifecycle validity requires both dates and spells out the time remaining', () => {
    const entry = newEntry({}, { todayDate: '2026-12-12' });
    const undated = { date: null, label: '—', state: 'undated' };
    const describe = (start, end, allowSameDay) => entry.describeDateRangeValidity(start, end, allowSameDay);

    assert.deepEqual(describe('', ''), undated);
    assert.deepEqual(describe('', '2027-01-12'), undated);
    assert.deepEqual(describe('2026-01-01', ''), undated);
    assert.deepEqual(describe('2026-01-01', '2026-02-30'), undated);
    assert.deepEqual(describe('2026-12-14', '2026-12-13', true), undated);
    assert.deepEqual(describe('2026-12-12', '2026-12-12'), undated);
    assert.deepEqual(describe('2026-12-12', '2026-12-12', true), { date: '2026-12-12', label: 'Due today', state: 'expiring' });
    assert.deepEqual(describe('2026-01-01', '2026-12-11'), { date: '2026-12-11', label: 'Expired', state: 'expired' });
    assert.deepEqual(describe('2026-01-01', '2026-12-13'), { date: '2026-12-13', label: '1 day left', state: 'expiring' });
    assert.deepEqual(describe('2026-01-01', '2026-12-14'), { date: '2026-12-14', label: '2 days left', state: 'expiring' });
    assert.deepEqual(describe('2026-01-01', '2027-01-11'), { date: '2027-01-11', label: '1 month left', state: 'expiring' });
    assert.deepEqual(describe('2026-01-01', '2027-02-12'), { date: '2027-02-12', label: '2.1 months left', state: 'expiring' });
    assert.deepEqual(describe('2026-01-01', '2027-02-13'), { date: '2027-02-13', label: '2.1 months left', state: 'current' });
});

test('project timeline prompts follow bidding, type and valid start date without requiring retention', () => {
    const entry = newEntry();
    const plan = entry.projectPlan;
    assert.match(entry.timelinePrerequisite('project_type'), /contractor/i);
    Object.assign(plan.contractors[0], { name: 'Apex', inspection_report_file: 'site.pdf', proposal_file: 'bid.pdf' });
    assert.match(entry.timelinePrerequisite('start_date'), /award/i);
    entry.onContractorAwardChange(0);
    assert.match(entry.timelinePrerequisite('project_type'), /Total Project Cost/);
    plan.contractors[0].total_contract_cost = '500';
    assert.equal(entry.timelinePrerequisite('project_type'), '');
    assert.match(entry.timelinePrerequisite('start_date'), /Project Type/);
    plan.project_type = 'ground_up';
    assert.equal(entry.timelinePrerequisite('start_date'), '');
    plan.start_date = '2026-02-30';
    assert.match(entry.timelinePrerequisite('actual_end_date'), /Project Start Date/);
    plan.start_date = '2026-02-28';
    assert.equal(entry.timelinePrerequisite('actual_end_date'), '');
    plan.contractors.push({ ...plan.contractors[0], name: 'Other', awarded: 'no' });
    assert.match(entry.timelinePrerequisite('project_type'), /Bid Comparison Report/);
    plan.bid_comparison_file = 'comparison.pdf';
    assert.equal(entry.timelinePrerequisite('actual_end_date'), '');
});

test('bidding alerts identify only the missing prerequisites for the attempted field', () => {
    const entry = newEntry();
    const contractor = entry.projectPlan.contractors[0];
    assert.equal(entry.biddingPrerequisite('award', 0), 'Enter contractor name. Upload site report. Upload bid proposal.');
    Object.assign(contractor, { name: 'Apex', inspection_report_file: 'site.pdf' });
    assert.equal(entry.biddingPrerequisite('award', 0), 'Upload bid proposal.');
    contractor.proposal_file = 'bid.pdf';
    assert.equal(entry.biddingPrerequisite('award', 0), '');
    assert.match(entry.biddingPrerequisite('cost'), /award/i);
    entry.onContractorAwardChange(0);
    assert.equal(entry.biddingPrerequisite('cost'), '');
    assert.match(entry.biddingPrerequisite('percentage'), /Total Project Cost/);
    contractor.total_contract_cost = '1250.50';
    assert.equal(entry.biddingPrerequisite('percentage'), '');
    assert.match(entry.biddingPrerequisite('amount'), /Percentage/);
    entry.projectPlan.retention_percentage = '10';
    assert.equal(entry.biddingPrerequisite('amount'), '');
});

test('started bidding requires both files for every contractor and exactly one award', () => {
    const entry = newEntry(identifiedDealer);
    assert.deepEqual(entry.biddingIssues, {});

    const [first] = entry.projectPlan.contractors;
    Object.assign(first, { name: 'First contractor', inspection_report_file: 'first-report.pdf', proposal_file: 'first-proposal.pdf' });
    entry.addContractor();
    first.proposal_file = '';
    const second = entry.projectPlan.contractors[1];
    Object.assign(second, { name: 'Second contractor', proposal_file: 'second-proposal.pdf' });
    assert.deepEqual(Object.keys(entry.biddingIssues), [
        'pp_contractor_proposal_0', 'pp_contractor_inspection_1', 'pp_contractor_award_0',
    ]);
    assert.equal(entry.validateBidding(true), false);
    assert.deepEqual(entry.biddingFieldErrors, {});

    entry.onContractorAwardChange(0);
    assert.deepEqual([first.awarded, second.awarded], ['no', 'no']);
    first.proposal_file = 'first-proposal.pdf';
    entry.onContractorAwardChange(0);
    entry.onContractorAwardChange(1);
    assert.deepEqual([first.awarded, second.awarded], ['no', 'no']);
    second.inspection_report_file = 'second-report.pdf';
    entry.projectPlan.bid_comparison_file = 'report.pdf';
    entry.onContractorAwardChange(0);
    assert.deepEqual([first.awarded, second.awarded], ['yes', 'no']);
    entry.onContractorAwardChange(1);
    assert.deepEqual([first.awarded, second.awarded], ['no', 'yes']);
    assert.equal(entry.validateBidding(true), true);

    entry.onContractorNameChange(1, '   ');
    assert.equal(second.awarded, 'no');
    assert.equal(entry.canAwardContractor(second), false);
});

test('Lease Details completes with primary property documents and lease terms', () => {
    const entry = newEntry(identifiedDealer);
    Object.assign(entry.lease, {
        lease_contract_file: 'lease.pdf', tax_declaration_file: 'tax.pdf', rpt_file: 'rpt.pdf',
        site_address: 'Main Street', lot_area: '500', city: 'Lipa', region: 'South Luzon',
        start_date: '2026-12-01', end_date: '2027-11-30', monthly_rent: '12000',
    });

    assert.equal(entry.isLeaseDetailsComplete, true);
    assert.ok(entry.getStepChecklist('lease-details').every(item => item.completed));
});

test('owned properties require location and tax documents but not a lease contract or lease terms', () => {
    const entry = newEntry(identifiedDealer);
    entry.propertyTenure = 'owned';
    Object.assign(entry.lease, {
        tax_declaration_file: 'tax.pdf', rpt_file: 'rpt.pdf',
        site_address: 'Main Street', lot_area: '500', city: 'Lipa', region: 'South Luzon',
    });
    assert.equal(entry.isLeaseDetailsComplete, true);
    assert.equal(entry.validateLeaseDetails(), true);
    assert.equal(entry.getStepChecklist('lease-details').some(item => item.label.includes('Lease Contract') || item.label.includes('Lease Start')), false);
    entry.propertyTenure = 'leased';
    assert.equal(entry.isLeaseDetailsComplete, false);
});

test('the original dealer also selects the existing lease tab when sharing a saved lease', () => {
    const entry = newEntry(identifiedDealer);
    assert.equal(entry.existingLeaseTabSelected, false);
    entry.lease.is_shared = true;
    assert.equal(entry.existingLeaseTabSelected, true);
    assert.equal(entry.lease.lease_source, 'new');
    entry.lease.is_shared = false;
    entry.lease.uses_existing_lease = true;
    assert.equal(entry.existingLeaseTabSelected, true);
});

test('a new lease for a linked dealer stays unsaved and can be canceled', () => {
    const entry = newEntry(confirmedAward, { initialFiles: { ...savedAwardFile } });
    Object.assign(entry.lease, { is_shared: true, site_address: 'Shared address', lease_revision: 'shared-revision' });
    const attachment = { name: 'shared.pdf' };
    entry.uploadedFileRegistry.lease_contract_file_input = attachment;
    entry.beginSectionEdit('lease-details');
    let confirmationOpened = false;
    entry.$refs = { newLeaseConfirmDialog: { showModal: () => { confirmationOpened = true; } } };
    entry.requestNewLease();
    assert.equal(confirmationOpened, true);
    assert.equal(entry.lease.site_address, 'Shared address');

    entry.restoreNewLease();
    assert.equal(entry.lease.site_address, '');
    assert.equal(entry.lease.replace_shared_lease, true);
    assert.equal(entry.lease.lease_revision, 'shared-revision');
    assert.equal(entry.uploadedFileRegistry.lease_contract_file_input, undefined);

    entry.cancelSectionEdit();
    assert.equal(entry.lease.is_shared, true);
    assert.equal(entry.lease.site_address, 'Shared address');
    assert.equal(entry.uploadedFileRegistry.lease_contract_file_input, attachment);
});

test('a selected existing lease remains pending until saved and can be reverted after confirmation', () => {
    const entry = newEntry(confirmedAward, { initialFiles: { ...savedAwardFile } });
    entry.editingSection = 'lease-details';
    let opened = false;
    entry.$refs = { newLeaseConfirmDialog: { showModal: () => { opened = true; } } };
    entry.applyExistingLease({
        id: '42', revision: 'revision', linked_dealers: [{ id: 1 }],
        address: 'Main Street', lot_area: '500', city: 'Lipa', region: 'South Luzon',
        start_date: '2026-12-01', end_date: '2027-11-30', monthly_rent: '12000',
        lease_contract_file: 'lease.pdf', tax_declaration_file: 'tax.pdf', rpt_file: 'rpt.pdf',
    });
    assert.equal(entry.isLeaseDetailsComplete, true);
    assert.equal(entry.existingLeaseTabSelected, true);
    assert.equal(entry.isLeaseDetailsSavedComplete, false);
    assert.equal(entry.getStepStatus('lease-details'), 'incomplete');
    entry.requestNewLease();
    assert.equal(opened, true);
    entry.restoreNewLease();
    assert.equal(entry.existingLeaseTabSelected, false);
    assert.equal(entry.lease.lease_source, 'new');
    assert.equal(entry.lease.existing_lease_id, '');
    assert.equal(entry.lease.site_address, '');
});

test('the picker can uncheck a lease and never confirms a replacement without verification', () => {
    const entry = newEntry(identifiedDealer);
    entry.toggleLeasePickerSelection({ id: '1' });
    entry.leasePickerConfirmed = true;
    entry.toggleLeasePickerSelection({ id: '2' });
    assert.equal(entry.leasePickerSelection.id, '2');
    assert.equal(entry.leasePickerConfirmed, false);
    entry.toggleLeasePickerSelection({ id: '2' });
    assert.equal(entry.leasePickerSelection, null);
});

test('lease picker combines dealer, reference or address search with remaining validity', () => {
    const entry = newEntry(identifiedDealer, { todayDate: '2028-08-28' });
    entry.eligibleLeases = [
        { dealer: 'Alpha, Beta', reference: 'REF-1, REF-2', address: 'North Road', end_date: '2029-02-28' },
        { dealer: 'Gamma', address: 'South Road', end_date: '2029-03-01' },
    ];
    for (const term of ['beta', 'REF-2', ' north ']) {
        entry.leasePickerSearch = term;
        assert.deepEqual(entry.filteredLeaseOptions.map(row => row.dealer), ['Alpha, Beta']);
    }
    entry.leasePickerTerm = 'valid';
    assert.equal(entry.filteredLeaseOptions.length, 0);
    entry.leasePickerSearch = 'Road';
    assert.deepEqual(entry.filteredLeaseOptions.map(row => row.dealer), ['Gamma']);
    entry.leasePickerTerm = 'expiring';
    assert.deepEqual(entry.filteredLeaseOptions.map(row => row.dealer), ['Alpha, Beta']);
});

test('standalone, missing and unsaved hubs lock the existing lease option', () => {
    for (const hub of ['Standalone', '', ' Standalone ']) {
        const entry = newEntry({ ...identifiedDealer, facility_hub: hub }, { dealerApplicationId: 1 });
        entry.editingSection = 'lease-details';
        assert.equal(entry.isStandaloneFacility, hub.trim() === 'Standalone');
        assert.equal(entry.canUseExistingLease, false);
        entry.facilityHub = 'Otis hub';
        assert.equal(entry.canUseExistingLease, false);
        entry.openLeasePicker();
    }
});

test('an eligible dealer can open an existing lease with no replacement flag', async t => {
    const entry = newEntry({ ...confirmedAward, facility_hub: 'Otis hub' }, {
        dealerApplicationId: 1, eligibleLeasesUrl: '/leases/eligible', initialFiles: savedAwardFile,
    });
    t.mock.method(globalThis, 'fetch', async () => ({ ok: true, json: async () => ({ leases: [{ id: '12' }] }) }));
    let opened = false;
    entry.$refs = { leasePickerDialog: { showModal: () => { opened = true; } } };

    assert.equal(entry.lease.replace_shared_lease, undefined);
    assert.equal(entry.isLeasePickerDisabled, false);
    await entry.openLeasePicker();
    assert.equal(opened, true);
    entry.lease.replace_shared_lease = true;
    assert.equal(entry.isLeasePickerDisabled, true);
});

test('switching a populated new lease asks for confirmation before opening the picker', async t => {
    const entry = newEntry({ ...confirmedAward, facility_hub: 'Otis hub' }, {
        dealerApplicationId: 1, eligibleLeasesUrl: '/leases/eligible', initialFiles: savedAwardFile,
    });
    let leases = [{ id: '12', dealer: 'Active dealer' }];
    t.mock.method(globalThis, 'fetch', async url => {
        assert.equal(url, '/leases/eligible');
        return { ok: true, json: async () => ({ leases }) };
    });
    entry.editingSection = 'lease-details';
    entry.lease.lease_contract_file = 'pending.pdf';
    let confirmations = 0;
    let pickers = 0;
    entry.$refs = {
        leaseSourceConfirmDialog: { showModal: () => confirmations++, close: () => {} },
        leasePickerDialog: { showModal: () => pickers++ },
    };
    entry.openLeasePicker();
    assert.equal(confirmations, 1);
    assert.equal(pickers, 0);
    await entry.confirmLeaseSelection();
    assert.equal(pickers, 1);
    assert.equal(entry.eligibleLeases.length, 1);
    leases = [];
    await entry.showLeasePicker();
    assert.equal(entry.eligibleLeases.length, 0);
    assert.equal(entry.replacePendingLeaseConfirmed, true);
    assert.equal(entry.lease.lease_contract_file, 'pending.pdf');
});

test('canceling a section restores its saved values and file metadata', () => {
    const entry = newEntry(identifiedDealer);
    entry.dealerApplicationId = 7;
    entry.editingSection = null;
    entry.documents.dealer_agreement.executed_file = 'signed.pdf';
    entry.uploadedFileRegistry.da_executed_file_input = { name: 'signed.pdf', url: '/dealer/files/1' };
    entry.beginSectionEdit('documents');
    entry.documents.dealer_agreement.executed_file = '';
    delete entry.uploadedFileRegistry.da_executed_file_input;
    entry.isDirty = true;
    entry.beginSectionEdit('lease-details');
    assert.equal(entry.editingSection, 'documents');
    entry.cancelSectionEdit();
    assert.equal(entry.documents.dealer_agreement.executed_file, 'signed.pdf');
    assert.equal(entry.uploadedFileRegistry.da_executed_file_input.url, '/dealer/files/1');
    assert.equal(entry.editingSection, null);
    assert.equal(entry.isDirty, false);
});

test('other panels unlock only after entering a dealer name and selecting a company', async () => {
    const entry = newEntry(confirmedAward, { initialFiles: { ...savedAwardFile } });
    const otherSections = ['documents', 'lease-details', 'project-plan-billing'];
    entry.dealerName = '   ';
    assert.equal(entry.isSectionLocked('dealer-information'), false);
    for (const section of otherSections) {
        assert.equal(entry.isSectionLocked(section), true);
        await entry.requestSectionEdit(section);
        entry.beginSectionEdit(section);
        assert.equal(entry.editingSection, null);
    }

    entry.dealerName = 'Gateway Lipa';
    entry.companyId = '';
    entry.companyQuery = 'Unselected Company';
    assert.equal(entry.isSectionLocked('documents'), true);

    entry.selectCompany({ id: '1', name: 'Gateway Motors Corp.' });
    for (const section of otherSections) {
        assert.equal(entry.isSectionLocked(section), false);
    }
    await entry.requestSectionEdit('documents');
    assert.equal(entry.editingSection, 'documents');
});

test('the dealer identity alert appears after a blocked edit, without starting the panel', async () => {
    const entry = newEntry();
    entry.steps = [{ id: 'lease-details' }];
    assert.equal(entry.dealerIdentityAlertMessage, '');
    await entry.navigateToStep('lease-details');
    assert.equal(entry.dealerIdentityAlertMessage, '');

    const target = { closest: () => null, matches: () => true };
    await entry.activateUnfinishedSection('lease-details', { type: 'pointerdown', target });
    assert.match(entry.dealerIdentityAlertMessage, /to start the other sections/);
    assert.equal(entry.editingSection, null);
});

test('field edits stay in the active section until its Save button is used', async context => {
    const entry = newEntry(identifiedDealer, { dealerApplicationId: 123 });
    entry.steps = [{ id: 'dealer-information', label: 'Dealer Information' }, { id: 'documents', label: 'Dealer Documents' }];
    entry.beginSectionEdit('dealer-information');
    entry.dealerName = 'Gateway Manila';
    entry.remarks = 'Follow up on the site visit.';
    entry.isDirty = true;
    context.after(() => entry.destroy());
    const fetch = context.mock.method(globalThis, 'fetch', async (_url, { body }) => {
        const payload = JSON.parse(body.get('payload'));
        assert.equal(payload.section_scope, 'dealer-information');
        assert.equal(payload.dealer_name, 'Gateway Manila');
        assert.equal(payload.remarks, 'Follow up on the site visit.');
        assert.equal(payload.documents, undefined);
        return Response.json({ ok: true });
    });

    const field = { closest: () => null, matches: selector => selector.startsWith('input:not') };
    await entry.activateUnfinishedSection('dealer-information', {
        type: 'focusin', target: field, relatedTarget: { matches: () => true },
    });
    await entry.navigateToStep('documents');
    assert.equal(entry.toasts.length, 0);

    await entry.activateUnfinishedSection('documents', { type: 'pointerdown', target: field });
    assert.equal(entry.toasts.length, 1);
    assert.equal(entry.toasts[0].tone, 'info');
    assert.match(entry.toasts[0].message, /Save or discard your changes in Dealer Information/);
    await entry.requestSectionEdit('documents');
    assert.equal(entry.toasts.length, 1);
    assert.equal(fetch.mock.callCount(), 0);
    assert.equal(entry.editingSection, 'dealer-information');
    assert.equal(entry.isDirty, true);
    assert.equal(entry.remarks, 'Follow up on the site visit.');

    assert.equal(await entry.saveEditingSection('documents'), undefined);
    assert.equal(fetch.mock.callCount(), 0);
    assert.equal(await entry.saveEditingSection('dealer-information'), true);
    assert.equal(fetch.mock.callCount(), 1);
    assert.equal(entry.isDirty, false);
    await entry.requestSectionEdit('documents');
    assert.equal(entry.editingSection, 'documents');
});

test('adding a document row stages its fields until Dealer Documents is saved', async context => {
    const entry = newEntry(identifiedDealer, { dealerApplicationId: 123, additionalDocumentRemovalUrl: '/documents' });
    entry.$refs = { additionalDocumentDialog: { close() {} } };
    entry.beginSectionEdit('documents');
    entry.newAdditionalDocument = { name: 'Inspection clearance', has_validity: true, has_document_number: false };
    context.mock.method(entry, 'showToast', () => {});
    const fetch = context.mock.method(globalThis, 'fetch', async (_url, { body }) => {
        const payload = JSON.parse(body.get('payload'));
        assert.equal(payload.section_scope, 'documents');
        assert.equal(payload.documents.additional_documents[0].name, 'Inspection clearance');
        assert.equal(payload.documents.additional_documents[0].validity, '2027-01-01');
        return Response.json({ ok: true });
    });

    await entry.addAdditionalDocument();
    entry.documents.additional_documents[0].validity = '2027-01-01';
    await entry.openAdditionalDocumentRemovalDialog();
    assert.equal(fetch.mock.callCount(), 0);
    assert.equal(entry.isDirty, true);

    assert.equal(await entry.saveEditingSection('documents'), true);
    assert.equal(fetch.mock.callCount(), 1);
});

test('a failed section save leaves the edits available to retry', async context => {
    const entry = newEntry(identifiedDealer);
    entry.beginSectionEdit('dealer-information');
    entry.dealerName = 'Unsaved';
    entry.isDirty = true;
    context.mock.method(entry, 'showToast', () => {});
    const fetch = context.mock.method(globalThis, 'fetch', async () => Response.json({ ok: false }, { status: 500 }));
    await entry.saveEditingSection('dealer-information');
    assert.equal(fetch.mock.callCount(), 1);
    assert.equal(entry.editingSection, 'dealer-information');
    assert.equal(entry.dealerName, 'Unsaved');
    assert.equal(entry.isDirty, true);
});

test('leaving waits for a successful save and a failed save retains edits', async context => {
    const entry = newEntry(identifiedDealer);
    const actions = [];
    entry.isDirty = true;
    entry.$refs = { cancelEntryDialog: { open: false, showModal() { this.open = true; }, close() { this.open = false; } } };
    const save = context.mock.method(entry, 'saveChangesBeforeExit', async () => false);
    entry.requestPageExit(() => actions.push('left'));
    assert.equal(entry.$refs.cancelEntryDialog.open, true);

    await entry.confirmPageExit(true);
    assert.equal(save.mock.callCount(), 1);
    assert.deepEqual(actions, []);
    assert.equal(entry.isDirty, true);
    assert.ok(entry.exitError);

    save.mock.mockImplementation(async () => { entry.isDirty = false; return true; });
    await entry.confirmPageExit(true);
    assert.deepEqual(actions, ['left']);
    assert.equal(entry.allowPageExit, true);
});

test('clicking another page from a dirty completed entry opens the existing modal and can save before leaving', async context => {
    const entry = newEntry({ ...identifiedDealer, status: 'completed' }, { initialFiles: { ...savedAwardFile } });
    Object.assign(entry.documents, structuredClone(confirmedAward.documents));
    entry.isCompletedEntry = true;
    entry.isDirty = true;
    entry.storeUrl = '/dnd/dealer-development/7';
    entry.remarks = 'Updated completed dealer';
    const file = new File(['plan'], 'Replacement Plan.pdf');
    entry.registerUploadedFile('bp_final_file_input', file);
    context.after(() => entry.revokeUploadedFile('bp_final_file_input'));
    const dialog = { open: false, showModal() { this.open = true; }, close() { this.open = false; } };
    entry.$refs = { cancelEntryDialog: dialog };
    const location = new URL('http://localhost/dnd/dealer-development/7/edit');
    const assign = context.mock.fn();
    const previousWindow = globalThis.window;
    globalThis.window = { location: Object.assign(location, { assign }) };
    context.after(() => { globalThis.window = previousWindow; });
    const link = Object.assign(new URL('http://localhost/dashboard'), { hasAttribute: () => false });
    const preventDefault = context.mock.fn();
    const fetch = context.mock.method(globalThis, 'fetch', async (url, options) => {
        assert.equal(url, entry.storeUrl);
        const payload = JSON.parse(options.body.get('payload'));
        assert.equal(payload.submit_action, 'progress');
        assert.equal(payload.remarks, 'Updated completed dealer');
        assert.equal(options.body.get('files[bp_final_file_input]'), file);
        return Response.json({ ok: true, status: 'completed' });
    });

    entry.guardExitLink({ button: 0, target: { closest: () => link }, preventDefault });
    assert.equal(preventDefault.mock.callCount(), 1);
    assert.equal(dialog.open, true);
    assert.equal(fetch.mock.callCount(), 0);
    assert.equal(assign.mock.callCount(), 0);
    await entry.confirmPageExit(true);
    assert.equal(fetch.mock.callCount(), 1);
    assert.deepEqual(assign.mock.calls[0].arguments, [link.href]);
    assert.equal(dialog.open, false);
});

test('cancel stays on the dealer page and leaving without saving makes no save request', async context => {
    const entry = newEntry();
    const actions = [];
    entry.isDirty = true;
    entry.$refs = { cancelEntryDialog: { open: false, showModal() { this.open = true; }, close() { this.open = false; } } };
    const save = context.mock.method(entry, 'saveChangesBeforeExit', () => null);
    entry.requestPageExit(() => actions.push('left'));
    entry.cancelPageExit();
    assert.equal(entry.$refs.cancelEntryDialog.open, false);
    assert.deepEqual(actions, []);

    entry.requestPageExit(() => actions.push('left'));
    await entry.confirmPageExit(false);
    assert.deepEqual(actions, ['left']);
    assert.equal(save.mock.callCount(), 0);
});

test('a new dealer with missing identity uses an alert for save and a dialog for exit', async context => {
    const entry = newEntry({ remarks: 'Keep these notes' });
    entry.beginSectionEdit('dealer-information');
    entry.isDirty = true;
    const dialog = { open: false, showModal() { this.open = true; }, close() { this.open = false; } };
    const focus = context.mock.fn();
    entry.$nextTick = callback => callback();
    entry.$refs = { cancelEntryDialog: dialog, dealerIdentityAlert: { focus } };
    const fetch = context.mock.method(globalThis, 'fetch', async () => Response.json({ ok: true }));
    const leave = context.mock.fn();

    assert.equal(dialog.open, false);
    await entry.saveEditingSection('dealer-information');
    assert.equal(dialog.open, false);
    assert.equal(entry.pendingPageExit, null);
    assert.match(entry.dealerIdentityAlertMessage, /Enter a dealer name and select a company/);
    assert.equal(focus.mock.callCount(), 1);
    assert.equal(entry.remarks, 'Keep these notes');

    entry.dealerName = identifiedDealer.dealer_name;
    assert.match(entry.dealerIdentityAlertMessage, /^Select a company/);
    entry.requestPageExit(leave);
    assert.equal(dialog.open, true);
    assert.match(entry.missingDealerIdentityMessage, /^Select a company/);
    await entry.confirmPageExit(true);
    assert.equal(leave.mock.callCount(), 0);
    assert.equal(fetch.mock.callCount(), 0);
    await entry.confirmPageExit(false);
    assert.equal(leave.mock.callCount(), 1);

    entry.companyId = identifiedDealer.company_id;
    entry.dealerName = '   ';
    assert.match(entry.missingDealerIdentityMessage, /^Enter a dealer name/);
});

test('only saved complete panels require Edit when opening a dealer', () => {
    const entry = newEntry(confirmedAward, { initialFiles: { ...savedAwardFile } });
    entry.dealerApplicationId = 7;
    entry.savedCompleteSections = ['dealer-information'];
    entry.editingSection = null;
    assert.equal(entry.isSectionLocked('documents'), false);
    assert.equal(entry.isSectionLocked('lease-details'), false);
    assert.equal(entry.isSectionLocked('dealer-information'), true);
    entry.beginSectionEdit('dealer-information');
    assert.equal(entry.isSectionLocked('dealer-information'), false);
    entry.readOnlyDnd = true;
    assert.equal(entry.isSectionLocked('documents'), true);
});

test('dispatch stays pending when leaving the Dealer Documents panel', async context => {
    const entry = newEntry(identifiedDealer);
    entry.steps = [{ id: 'documents' }, { id: 'lease-details' }];
    entry.savedCompleteSections = ['documents'];
    const radio = { closest: () => null, matches: () => true };
    context.mock.method(entry, 'restoreEditingFocus', () => {});
    const fetch = context.mock.method(globalThis, 'fetch', async () => Response.json({ ok: true }));

    assert.equal(entry.isSectionLocked('documents'), true);
    entry.beginSectionEdit('documents');
    await entry.activateUnfinishedSection('documents', { type: 'pointerdown', target: radio });
    assert.equal(entry.editingSection, 'documents');
    assert.equal(entry.isSectionLocked('documents'), false);

    entry.documents.other_documents.dispatched = 'yes';
    entry.isDirty = true;
    await entry.navigateToStep('lease-details');
    assert.equal(fetch.mock.callCount(), 0);
    assert.equal(entry.editingSection, 'documents');
    assert.equal(entry.documents.other_documents.dispatched, 'yes');
    assert.equal(entry.isDirty, true);
});

test('a saved dealer with no statements starts with a blank SOA 1', () => {
    const entry = newEntry({ ...identifiedDealer, project_plan: { soas: [] } }, { dealerApplicationId: 123 });

    assert.equal(entry.projectPlan.soas.length, 1);
    assert.equal(entry.soaHasDetails(entry.projectPlan.soas[0]), false);
    assert.equal(entry.projectPlan.soas[0].source_index, null);
    assert.equal(entry.canStartSoa, false);
    assert.equal(entry.isDirty, false);
});

test('Remove keeps the first SOA and removes the last added row', () => {
    const entry = newEntry();
    Object.assign(entry.projectPlan.contractors[0], { awarded: 'yes', total_contract_cost: '500.00' });
    Object.assign(entry.projectPlan.soas[0], { date: '2026-12-17', statement: 'soa.pdf', voucher: 'cv.pdf', amount: '120', paid: '0' });
    entry.addSoa();
    assert.equal(entry.projectPlan.soas.length, 2);
    entry.removeLastSoa();
    entry.removeLastSoa();
    assert.equal(entry.projectPlan.soas.length, 1);
    assert.equal(entry.projectPlan.soas[0].amount, '120');
});

test('retention caps combined SOAs, allows corrections and releases only the retained balance', () => {
    const entry = newEntry();
    const plan = entry.projectPlan;
    Object.assign(plan.contractors[0], { awarded: 'yes', total_contract_cost: '1000.25' });
    plan.retention_percentage = '10';
    assert.equal(entry.soaLimitCents, 90022);
    const first = plan.soas[0];
    Object.assign(first, { date: '2026-12-17', statement: 'soa.pdf', voucher: 'cv.pdf', amount: '500', paid: '0' });
    entry.addSoa();
    const second = plan.soas[1];
    const input = { value: '400.23' };
    entry.onSoaMoneyInput(second, 'amount', { target: input });
    assert.equal(input.value, '');
    assert.match(entry.soaLimitAlert, /400.22/);
    input.value = '400.22';
    entry.onSoaMoneyInput(second, 'amount', { target: input });
    Object.assign(second, { date: '2026-12-18', statement: 'soa.pdf', voucher: 'cv.pdf', paid: '0' });
    assert.equal(entry.soaLimitAlert, '');
    assert.equal(entry.soaBillingError, '');
    assert.equal(entry.canAddSoa, false);
    entry.addSoa();
    assert.equal(plan.soas.length, 2);
    assert.match(entry.soaLimitAlert, /Project Plan requirements and upload the Certificate of Completion/);
    assert.equal(entry.soaRowMaxCents(first), 50000);
    assert.equal(entry.canEditSoa(first), true);
    plan.certificate_of_completion_file = 'certificate.pdf';
    assert.equal(entry.soaAvailableCents, 10003);
    assert.equal(entry.soaLimitAlert, '');
    entry.addSoa();
    assert.equal(plan.soas.length, 3);
    plan.soas[2].amount = '100.03';
    assert.equal(entry.canAddSoa, false);
    plan.certificate_of_completion_file = '';
    assert.match(entry.soaBillingError, /Certificate of Completion/);
    entry.removeLastSoa();
    first.amount = '499.99';
    assert.equal(entry.soaAvailableCents, 1);
    assert.equal(entry.canAddSoa, true);
});

test('full retention blocks billing until certificate upload', () => {
    const entry = newEntry();
    Object.assign(entry.projectPlan.contractors[0], { awarded: 'yes', total_contract_cost: '100' });
    entry.projectPlan.retention_percentage = '100';
    assert.equal(entry.canAddSoa, false);
    assert.equal(entry.soaAvailableCents, 0);
    assert.equal(entry.canEditSoa(entry.projectPlan.soas[0]), false);
    assert.equal(entry.soaLimitAlert, '');
    entry.addSoa();
    assert.match(entry.soaLimitAlert, /bill retention/);
    assert.equal(entry.isDirty, false);
    assert.equal(entry.projectPlan.soas.length, 1);
    entry.projectPlan.certificate_of_completion_file = 'done.pdf';
    assert.equal(entry.canAddSoa, true);
    assert.equal(entry.soaAvailableCents, 10000);
    assert.equal(entry.soaLimitAlert, '');
    entry.projectPlan.soas[0].amount = '100';
    entry.addSoa();
    assert.equal(entry.soaLimitAlert, '');
    assert.equal(entry.projectPlan.soas.length, 1);
});

test('adding an SOA requires a valid project cost for the awarded contractor', () => {
    const entry = newEntry();
    const bidder = entry.projectPlan.contractors[0];
    const initialCount = entry.projectPlan.soas.length;

    bidder.total_contract_cost = '100.00';
    entry.addSoa();
    assert.equal(entry.canStartSoa, false);
    assert.equal(entry.projectPlan.soas.length, initialCount);
    assert.equal(entry.isDirty, false);

    bidder.awarded = 'yes';
    bidder.total_contract_cost = '100.001';
    entry.addSoa();
    assert.equal(entry.canStartSoa, false);
    assert.equal(entry.projectPlan.soas.length, initialCount);

    bidder.total_contract_cost = '100.00';
    assert.equal(entry.canStartSoa, true);
    entry.addSoa();
    assert.equal(entry.projectPlan.soas.length, initialCount);
    assert.match(entry.projectPlanErrors.soas, /Complete all required fields for SOA 1/);
    Object.assign(entry.projectPlan.soas[0], { date: '2026-12-17', statement: 'soa.pdf', voucher: 'cv.pdf', amount: '10', paid: '0' });
    entry.addSoa();
    assert.equal(entry.projectPlan.soas.length, initialCount + 1);
    entry.addSoa();
    assert.equal(entry.projectPlan.soas.length, initialCount + 1);
    assert.match(entry.projectPlanErrors.soas, /SOA 2/);
});

test('the SOA voucher checklist requires a CV for every started SOA', () => {
    const entry = newEntry();
    const row = entry.projectPlan.soas[0];
    const voucherComplete = () => entry.getStepChecklist('project-plan-billing')
        .find(item => item.label === 'SOA Payment Vouchers').completed;

    assert.equal(voucherComplete(), true);
    row.amount = '100';
    row.paid = '0.00';
    assert.equal(voucherComplete(), false);
    row.voucher = 'payment.pdf';
    assert.equal(voucherComplete(), true);
});

test('SOA totals and contract balances account for a partial payment', () => {
    const entry = newEntry();
    Object.assign(entry.projectPlan.contractors[0], { awarded: 'yes', total_contract_cost: '1000' });
    entry.projectPlan.soas[0].amount = '100';
    entry.projectPlan.soas[0].paid = '50';
    Object.assign(entry.projectPlan.soas[0], { date: '2026-12-17', statement: 'soa.pdf', voucher: 'cv.pdf' });
    for (const [index, amount] of ['200', '300', '200'].entries()) {
        entry.addSoa();
        Object.assign(entry.projectPlan.soas.at(-1), { date: `2026-12-${18 + index}`, statement: 'soa.pdf', voucher: 'cv.pdf', amount, paid: '0' });
    }
    assert.deepEqual(entry.soaTotals, { billed: 800, paid: 50, outstanding: 750, unbilled: 200, remaining: 950 });
    entry.projectPlan.contractors[0].total_contract_cost = '';
    assert.deepEqual(entry.soaTotals, { billed: 800, paid: 50, outstanding: 750, unbilled: null, remaining: null });
    entry.projectPlan.contractors[0].total_contract_cost = '1000';
    entry.projectPlan.soas[1].paid = '0.01';
    assert.equal(entry.soaOutstanding(entry.projectPlan.soas[1]), 199.99);
    assert.deepEqual(entry.soaTotals, { billed: 800, paid: 50.01, outstanding: 749.99, unbilled: 200, remaining: 949.99 });
});

test('a project exceeding the server upload count stays editable and never sends a partial request', async t => {
    const entry = newEntry(identifiedDealer, { dealerApplicationId: 123, initialFiles: { ...savedAwardFile }, maxFileUploads: 20 });
    Object.assign(entry.documents, structuredClone(confirmedAward.documents));
    entry.beginSectionEdit('project-plan-billing');
    entry.isDirty = true;
    for (let index = 0; index < 21; index++) {
        entry.uploadedFileRegistry['pp_soa_statement_' + index] = { file: new File(['pdf'], 'statement.pdf') };
    }
    const toast = t.mock.method(entry, 'showToast', () => {});
    const network = t.mock.method(globalThis, 'fetch', async () => Response.json({ ok: true }));
    assert.equal(await entry.saveEditingSection('project-plan-billing'), false);
    assert.equal(network.mock.callCount(), 0);
    assert.match(toast.mock.calls[0].arguments[1], /21.*20/);
    assert.equal(entry.isDirty, true);
    assert.equal(entry.isSubmitting, false);
    delete entry.uploadedFileRegistry.pp_soa_statement_20;
    assert.equal(await entry.saveEditingSection('project-plan-billing'), true);
    assert.equal(network.mock.calls[0].arguments[1].headers['X-Upload-Count'], '20');
});

test('Project Plan saves the selected bytes even if the original file changes before saving', async t => {
    const entry = newEntry(identifiedDealer, { dealerApplicationId: 123, initialFiles: { ...savedAwardFile } });
    Object.assign(entry.documents, structuredClone(confirmedAward.documents));
    entry.beginSectionEdit('project-plan-billing');
    const id = 'pp_discipline_mechanical_file';
    const file = new File(['original'], 'plan.pdf', { type: 'application/pdf', lastModified: 123 });
    const fetchObjectUrl = globalThis.fetch;
    const read = t.mock.method(file, 'arrayBuffer', async () => new TextEncoder().encode('original').buffer);
    entry.onDisciplineFileSelected('mechanical', { target: { id, files: [file] } });
    t.after(() => entry.revokeUploadedFile(id));
    assert.equal(read.mock.callCount(), 1);
    read.mock.mockImplementation(async () => { throw new Error('Source changed'); });
    t.mock.method(entry, 'showToast', () => {});
    const network = t.mock.method(globalThis, 'fetch', async () => Response.json({ ok: true }));
    assert.equal(await entry.saveEditingSection('project-plan-billing'), true);
    const submitted = network.mock.calls[0].arguments[1].body.get('files[' + id + ']');
    assert.notEqual(submitted, file);
    assert.equal(submitted.name, file.name);
    assert.equal(submitted.type, file.type);
    assert.equal(submitted.lastModified, file.lastModified);
    assert.equal(await submitted.text(), 'original');
    assert.equal(await (await fetchObjectUrl(entry.uploadedFileRegistry[id].url)).text(), 'original');
});

test('unreadable project files prevent a partial save and allow replacement without losing edits', async t => {
    const entry = newEntry(identifiedDealer, { dealerApplicationId: 123, initialFiles: { ...savedAwardFile } });
    Object.assign(entry.documents, structuredClone(confirmedAward.documents));
    entry.beginSectionEdit('project-plan-billing');
    const id = 'pp_discipline_mechanical_file';
    const file = new File(['plan'], 'unavailable.pdf');
    t.mock.method(file, 'arrayBuffer', async () => { throw new Error('Not readable'); });
    entry.onDisciplineFileSelected('mechanical', { target: { id, files: [file] } });
    t.after(() => entry.revokeUploadedFile(id));
    const toast = t.mock.method(entry, 'showToast', () => {});
    const network = t.mock.method(globalThis, 'fetch', async () => Response.json({ ok: true }));
    assert.equal(await entry.saveEditingSection('project-plan-billing'), false);
    assert.equal(network.mock.callCount(), 0);
    assert.match(toast.mock.calls[0].arguments[1], /unavailable\.pdf/);
    assert.equal(entry.isDirty, true);
    assert.equal(entry.isSubmitting, false);
    entry.onDisciplineFileSelected('mechanical', { target: { id, files: [new File(['new'], 'replacement.pdf')] } });
    assert.equal(await entry.saveEditingSection('project-plan-billing'), true);
    assert.equal(network.mock.callCount(), 1);
    assert.equal(network.mock.calls[0].arguments[1].body.get('files[' + id + ']').name, 'replacement.pdf');
});

test('an interrupted save shows one warning and the next response clears it', async t => {
    const entry = newEntry(identifiedDealer, { dealerApplicationId: 123 });
    entry.beginSectionEdit('dealer-information');
    entry.isDirty = true;
    const message = {};
    const box = { hidden: true, querySelector: () => message, classList: { toggle() {} } };
    const note = { querySelector: () => ({}), classList: { remove() {} }, remove() {} };
    const previous = globalThis.document;
    globalThis.document = {
        querySelector: selector => selector === '.gw-connection' ? box : {},
        getElementById: () => ({ content: { firstElementChild: { cloneNode: () => note } } }),
        body: { append() {} },
    };
    t.after(() => { globalThis.document = previous; });
    const toast = t.mock.method(entry, 'showToast', () => {});
    const network = t.mock.method(globalThis, 'fetch', async () => { throw new TypeError('Interrupted'); });
    assert.equal(await entry.saveEditingSection('dealer-information'), false);
    assert.equal(network.mock.callCount(), 1);
    assert.equal(box.hidden, false);
    assert.match(message.textContent, /Save not confirmed/);
    assert.equal(toast.mock.callCount(), 0);
    network.mock.mockImplementation(async () => Response.json({ ok: true }));
    assert.equal(await entry.saveEditingSection('dealer-information'), true);
    assert.equal(box.hidden, true);
    assert.equal(toast.mock.calls[0].arguments[0], 'Section Saved');
});

test('Gateway Paid cannot exceed its SOA amount or be included in payment totals', async (context) => {
    const entry = newEntry(identifiedDealer, { dealerApplicationId: 123, initialFiles: { ...savedAwardFile } });
    Object.assign(entry.documents, structuredClone(confirmedAward.documents));
    entry.$nextTick = () => {};
    const row = entry.projectPlan.soas[0];
    row.amount = '100.25';
    row.paid = '100.25';
    assert.equal(entry.soaPaymentExceedsAmount(row), false);
    assert.equal(entry.soaOutstanding(row), 0);

    row.amount = '100.24';
    assert.equal(entry.soaPaymentExceedsAmount(row), true);
    assert.equal(entry.soaOutstanding(row), null);
    assert.equal(entry.soaTotals.billed, 100.24);
    assert.equal(entry.soaTotals.paid, null);
    assert.equal(entry.soaTotals.outstanding, null);

    const fetch = context.mock.method(globalThis, 'fetch', async () => Response.json({ ok: true }));
    assert.equal(await entry.submitSection('continue', 'project-plan-billing'), false);
    assert.equal(fetch.mock.callCount(), 0);
    assert.equal(row.paid, '100.25');
});

test('only building permits require a validity date', async (context) => {
    const entry = newEntry(identifiedDealer, { dealerApplicationId: 123, initialFiles: { ...savedAwardFile } });
    Object.assign(entry.documents, structuredClone(confirmedAward.documents));
    entry.$nextTick = () => {};
    const fetch = context.mock.method(globalThis, 'fetch', async () => Response.json({ ok: true }));
    assert.equal(entry.validateProjectPermits(true), true);

    entry.projectPlan.occupancy_permit_number = 'OP-42';
    assert.deepEqual(Object.keys(entry.projectPermitErrors()), ['occupancy_permit_file']);
    assert.equal(await entry.submitSection('continue', 'project-plan-billing'), false);
    assert.equal(fetch.mock.callCount(), 0);

    entry.projectPlan.occupancy_permit_file = 'occupancy.pdf';
    assert.equal(entry.validateProjectPermits(true), true);

    entry.projectPlan.building_permit_number = 'BP-42';
    assert.deepEqual(Object.keys(entry.projectPermitErrors()), ['building_permit_date', 'building_permit_file']);
});

test('SOA saves require complete rows and a total within the awarded cost', async (context) => {
    const entry = newEntry(identifiedDealer, { dealerApplicationId: 123, initialFiles: { ...savedAwardFile } });
    Object.assign(entry.documents, structuredClone(confirmedAward.documents));
    entry.$nextTick = () => {};
    const first = entry.projectPlan.soas[0];
    const fetch = context.mock.method(globalThis, 'fetch', async () => Response.json({ ok: true }));
    assert.equal(entry.validateSoas(true), true);
    first.amount = '50.01';

    assert.deepEqual(entry.soaRowIssues.map(issue => issue.field), ['date', 'statement', 'voucher', 'paid']);
    assert.match(entry.soaBillingError, /Enter the awarded Total Project Cost/);
    assert.equal(await entry.submitSection('continue', 'project-plan-billing'), false);
    assert.equal(fetch.mock.callCount(), 0);

    Object.assign(first, { date: '2026-12-10', paid: '0.00', statement: 'soa1.pdf', voucher: 'cv1.pdf' });
    Object.assign(entry.projectPlan.contractors[0], { awarded: 'yes', total_contract_cost: '100.00' });
    entry.addSoa();
    const second = entry.projectPlan.soas[1];
    Object.assign(second, { date: '2026-12-11', amount: '50.00', paid: '0.00', statement: 'soa2.pdf', voucher: 'cv2.pdf' });
    assert.match(entry.soaBillingError, /cannot exceed/);
    assert.equal(entry.soaTotals.unbilled, null);
    assert.equal(await entry.submitSection('continue', 'project-plan-billing'), false);
    assert.equal(fetch.mock.callCount(), 0);

    second.amount = '49.99';
    assert.equal(entry.soaBillingError, '');
    assert.equal(entry.validateSoas(true), true);
});

test('SOA dates must follow the preceding date', () => {
    const entry = newEntry();
    Object.assign(entry.projectPlan.contractors[0], { awarded: 'yes', total_contract_cost: '1000' });
    Object.assign(entry.projectPlan.soas[0], { date: '2026-12-31', statement: 's.pdf', voucher: 'v.pdf', amount: '10', paid: '0' });
    entry.addSoa();
    const second = entry.projectPlan.soas[1];
    Object.assign(second, { date: '2026-12-31', statement: 's.pdf', voucher: 'v.pdf', amount: '10', paid: '0' });
    assert.equal(entry.soaMinDate(1), '2027-01-01');
    assert.equal(entry.soaRowIssues.some(issue => issue.index === 1 && issue.field === 'date'), true);
    second.date = '2026-12-30';
    assert.equal(entry.validateSoas(true), false);
    second.date = '2027-01-01';
    assert.equal(entry.validateSoas(true), true);
    entry.projectPlan.soas[0].date = '2027-01-01';
    assert.equal(entry.validateSoas(true), false);
});

test('final retention SOA appears after the certificate and non-retention billing, and balance gates completion', () => {
    const entry = newEntry();
    Object.assign(entry.projectPlan.contractors[0], { awarded: 'yes', total_contract_cost: '1000' });
    entry.projectPlan.retention_percentage = '20';
    Object.assign(entry.projectPlan.soas[0], { date: '2026-12-17', amount: '800', paid: '800', statement: 's.pdf', voucher: 'v.pdf' });
    entry.ensureFinalRetentionSoa();
    assert.equal(entry.projectPlan.soas.length, 1);
    entry.projectPlan.certificate_of_completion_file = 'coc.pdf';
    entry.ensureFinalRetentionSoa();
    const final = entry.projectPlan.soas[1];
    assert.equal(final.is_retention, true);
    assert.equal(final.amount, '200.00');
    assert.ok(entry.remainingProjectPlanMilestones.includes('Pay the remaining project balance.'));
    Object.assign(final, { date: '2026-12-18', paid: '200', statement: 'final.pdf', voucher: 'final-cv.pdf' });
    entry.ensureFinalRetentionSoa();
    assert.equal(entry.projectPlan.soas.length, 2);
    assert.equal(entry.soaTotals.remaining, 0);
    assert.equal(entry.remainingProjectPlanMilestones.includes('Pay the remaining project balance.'), false);
});

test('uploading the completion certificate clears an obsolete retention limit and creates the final SOA', (context) => {
    const entry = newEntry();
    Object.assign(entry.projectPlan.contractors[0], { awarded: 'yes', total_contract_cost: '1000' });
    entry.projectPlan.retention_percentage = '10';
    Object.assign(entry.projectPlan.soas[0], { date: '2026-12-17', amount: '900', paid: '900', statement: 's.pdf', voucher: 'v.pdf' });
    entry.projectPlanErrors.soas = 'Total SOA Amount cannot exceed ₱900.00 until the Certificate of Completion is uploaded.';
    entry.soaLimitAttempt = { add: true };
    Object.defineProperty(entry, 'canUploadCompletionCertificate', { value: true });
    context.mock.method(entry, 'registerUploadedFile', () => {});
    entry.onProjectPlanFileSelected('certificate_of_completion_file', { target: { id: 'pp_certificate_of_completion_input', files: [{ name: 'coc.pdf' }] } });
    assert.equal(entry.projectPlanErrors.soas, '');
    assert.equal(entry.soaLimitAlert, '');
    const final = entry.projectPlan.soas[1];
    assert.equal(final.amount, '100.00');
    Object.assign(final, { date: '2026-12-18', paid: '100', statement: 'final.pdf', voucher: 'final-cv.pdf' });
    assert.equal(entry.soaBillingError, '');
    assert.equal(entry.soaTotals.remaining, 0);
});

test('Gateway Paid restores the last valid value and clears its limit feedback', (context) => {
    const entry = newEntry(identifiedDealer);
    const row = entry.projectPlan.soas[0];
    row.amount = '100.25';
    row.paid = '80.00';
    const schedule = context.mock.method(globalThis, 'setTimeout', () => 1);
    const input = { value: '100.26' };
    const event = { target: input };

    entry.onSoaMoneyInput(row, 'paid', event);

    assert.equal(input.value, '80.00');
    assert.equal(row.paid, '80.00');
    assert.equal(entry.soaTotals.paid, 80);
    assert.equal(entry.isDirty, false);
    assert.equal(entry.soaFieldFeedback[row.rowKey].paid.visible, true);
    schedule.mock.calls[0].arguments[0]();
    assert.equal(entry.soaFieldFeedback[row.rowKey].paid.visible, false);

    input.value = '100.25';
    entry.onSoaMoneyInput(row, 'paid', event);
    assert.equal(row.paid, '100.25');
    assert.equal(entry.soaOutstanding(row), 0);
    assert.equal(schedule.mock.callCount(), 1);
});

test('SOA Amount keeps its saved value when an edit falls below Gateway Paid', (context) => {
    const entry = newEntry(identifiedDealer);
    const row = entry.projectPlan.soas[0];
    row.amount = '100.25';
    row.paid = '80.00';
    const schedule = context.mock.method(globalThis, 'setTimeout', () => 1);
    const input = { value: '79.99' };

    entry.onSoaMoneyInput(row, 'amount', { target: input });

    assert.equal(input.value, '100.25');
    assert.equal(row.amount, '100.25');
    assert.equal(entry.isDirty, false);
    assert.equal(entry.soaFieldFeedback[row.rowKey].amount.message, 'Below paid');
    schedule.mock.calls[0].arguments[0]();
    assert.equal(entry.soaFieldFeedback[row.rowKey].amount.visible, false);
    input.value = '80.00';
    entry.onSoaMoneyInput(row, 'amount', { target: input });
    assert.equal(row.amount, '80.00');
    assert.equal(entry.soaOutstanding(row), 0);
});

test('SOA uploads reject invalid replacements before overwriting the existing file', (context) => {
    const entry = newEntry(identifiedDealer);
    const row = entry.projectPlan.soas[0];
    row.statement = 'saved.pdf';
    const previous = { name: 'saved.pdf', url: '/files/statement' };
    entry.uploadedFileRegistry.pp_soa_statement_0 = previous;
    context.mock.method(globalThis, 'setTimeout', () => 1);
    const register = context.mock.method(entry, 'registerUploadedFile', () => {});
    assert.equal(entry.soaUploadFeedback(row, 'statement'), '');
    assert.equal(entry.soaUploadFeedback(row, 'voucher'), 'CV required');
    row.paid = '5.00';
    assert.equal(entry.soaUploadFeedback(row, 'voucher'), 'CV required');
    const input = { id: 'pp_soa_statement_0', value: 'upload.txt', files: [{ name: 'upload.txt', size: 100, type: 'text/plain' }] };

    entry.onSoaUpload(row, 'statement', { target: input });
    assert.equal(input.value, '');
    assert.equal(entry.soaFieldFeedback[row.rowKey].statement.message, 'PDF, PNG or JPG');
    assert.equal(entry.uploadedFileRegistry.pp_soa_statement_0, previous);
    assert.equal(row.statement, 'saved.pdf');
    assert.equal(entry.isDirty, false);
    assert.equal(register.mock.callCount(), 0);

    const voucher = { id: 'pp_soa_voucher_0', value: 'voucher.pdf', files: [{ name: 'voucher.pdf', size: 10 * 1024 * 1024 + 1, type: 'application/pdf' }] };
    entry.onSoaUpload(row, 'voucher', { target: voucher });
    assert.equal(entry.soaFieldFeedback[row.rowKey].voucher.message, 'Max 10 MB');
    assert.equal(entry.soaFieldFeedback[row.rowKey].voucher.timer, null);
    assert.equal(entry.soaUploadFeedback(row, 'voucher'), 'Max 10 MB');
    assert.equal(row.voucher, '');
    assert.equal(register.mock.callCount(), 0);

    voucher.files[0].size = 1024;
    entry.onSoaUpload(row, 'voucher', { target: voucher });
    assert.equal(row.voucher, 'voucher.pdf');
    assert.equal(entry.soaUploadFeedback(row, 'voucher'), '');
    assert.equal(register.mock.callCount(), 1);
    assert.equal(entry.isDirty, true);
});

test('Save and Continue confirms saved progress without closing or navigating away from the current panel', async (context) => {
    const entry = newEntry(identifiedDealer);
    entry.activeStepId = 'documents';
    entry.openSections = { documents: true };
    entry.remarks = 'Follow up with the dealer.';
    entry.storeUrl = '/dealer/123';
    entry.isDirty = true;
    context.mock.method(entry, 'showToast', () => {});
    context.mock.method(entry, 'navigateToStep', () => {});
    context.mock.method(globalThis, 'fetch', async (url, options) => {
        assert.equal(url, '/dealer/123');
        const payload = JSON.parse(options.body.get('payload'));
        assert.equal(payload.submit_action, 'progress');
        assert.equal(payload.section, 'documents');
        assert.equal(payload.documents.business_plan.status, '');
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

test('clicking another field keeps the selected file staged until Save Changes', async (context) => {
    const entry = newEntry(identifiedDealer, { dealerApplicationId: 123 });
    entry.beginSectionEdit('documents');
    const input = { id: 'bp_final_file_input', files: [new File(['plan'], 'Business Plan.pdf')] };
    entry.onDocumentFileSelected('business_plan', 'final_plan_file', { target: input });
    context.after(() => entry.revokeUploadedFile(input.id));
    context.mock.method(entry, 'restoreEditingFocus', () => {});
    context.mock.method(entry, 'showToast', () => {});
    const fetch = context.mock.method(globalThis, 'fetch', async (_url, { body }) => {
        assert.equal(body.get('files[bp_final_file_input]').name, 'Business Plan.pdf');
        return Response.json({ ok: true, files: { bp_final_file_input: { name: 'Business Plan.pdf' } } });
    });

    const field = { closest: () => null, matches: selector => selector.startsWith('input:not') };
    await entry.activateUnfinishedSection('documents', {
        type: 'focusin', target: field, relatedTarget: { matches: () => true },
    });
    await entry.requestSectionEdit('dealer-information');
    assert.equal(fetch.mock.callCount(), 0);
    assert.equal(entry.editingSection, 'documents');
    assert.equal(entry.isDirty, true);
    assert.equal(entry.uploadedFileRegistry[input.id].file, input.files[0]);

    assert.equal(await entry.saveEditingSection('documents'), true);
    assert.equal(fetch.mock.callCount(), 1);
    assert.equal(entry.uploadedFileRegistry[input.id].name, 'Business Plan.pdf');
    assert.equal(entry.uploadedFileRegistry[input.id].file, undefined);
});

test('saving lease details submits only lease changes and advances only the lease revision', async (context) => {
    const entry = newEntry(identifiedDealer, { initialFiles: { ...savedAwardFile } });
    Object.assign(entry.documents, structuredClone(confirmedAward.documents));
    context.mock.method(entry, 'showToast', () => {});
    entry.dealerApplicationId = 123;
    entry.sectionRevisions = { 'dealer-information': 'old-identity', 'lease-details': 'old-lease' };
    entry.lease.site_address = 'Saved lease address';
    entry.isDirty = true;
    entry.uploadedFileRegistry.bp_final_file_input = { file: new File(['plan'], 'plan.pdf') };
    entry.uploadedFileRegistry.lease_contract_file_input = { file: new File(['lease'], 'lease.pdf') };
    entry.projectPlan.contractors = [];
    context.mock.method(globalThis, 'fetch', async (_url, { body }) => {
        const payload = JSON.parse(body.get('payload'));
        assert.equal(payload.section_revision, 'old-lease');
        assert.equal(payload.lease.site_address, 'Saved lease address');
        assert.equal(payload.remarks, undefined);
        assert.equal(payload.documents, undefined);
        assert.equal(payload.project_plan, undefined);
        assert.equal(body.get('files[bp_final_file_input]'), null);
        assert.equal(body.get('files[lease_contract_file_input]').name, 'lease.pdf');
        return Response.json({
            ok: true,
            section_revisions: { 'dealer-information': 'newer-identity', 'lease-details': 'new-lease' },
            contractor_ids: [777],
        });
    });

    assert.equal(await entry.submitSection('continue', 'lease-details'), true);
    assert.deepEqual(entry.sectionRevisions, { 'dealer-information': 'old-identity', 'lease-details': 'new-lease' });
    assert.equal(entry.uploadedFileRegistry.bp_final_file_input.file.name, 'plan.pdf');
    assert.deepEqual(entry.projectPlan.contractors, []);
});

test('completed dealer saves keep remarks and lease edits while an expired lease locks the project', async context => {
    const entry = newEntry(identifiedDealer, {
        dealerApplicationId: 123, isCompletedEntry: true, todayDate: '2026-12-23', initialFiles: { ...savedAwardFile },
    });
    Object.assign(entry.documents, structuredClone(confirmedAward.documents));
    Object.assign(entry.lease, { start_date: '2025-01-01', end_date: '2026-12-22', site_address: 'Updated site' });
    entry.remarks = 'Review lease';
    entry.isDirty = true;
    let submitted;
    context.mock.method(globalThis, 'fetch', async (_url, { body }) => {
        submitted = JSON.parse(body.get('payload'));
        return Response.json({ ok: true, status: 'completed' });
    });
    await entry.saveCompletedEntryChanges();
    assert.equal(submitted.section_scope, 'all');
    assert.equal(submitted.project_plan, undefined);
    assert.equal(submitted.lease.site_address, 'Updated site');
    assert.equal(submitted.remarks, 'Review lease');
});

test('a completed dealer lease decision submits only the decision and the record revision', async (context) => {
    const entry = newEntry(identifiedDealer, { readOnlyDnd: true, isCompletedEntry: true, initialFiles: { ...savedAwardFile } });
    Object.assign(entry.documents, structuredClone(confirmedAward.documents));
    entry.dealerApplicationId = 123;
    entry.sectionRevisions = { all: 'record-revision' };
    entry.lease.site_address = 'Existing site';
    entry.uploadedFileRegistry.lease_contract_file_input = { file: new File(['lease'], 'lease.pdf') };
    context.mock.method(globalThis, 'fetch', async (_url, { body }) => {
        const payload = JSON.parse(body.get('payload'));
        assert.equal(payload.section_revision, 'record-revision');
        assert.deepEqual(payload.lease, { renewal_intent: 'extend', renewal_duration_months: '18' });
        assert.equal(payload.documents, undefined);
        assert.equal(payload.project_plan, undefined);
        assert.equal(payload.company_id, undefined);
        assert.equal(body.get('files[lease_contract_file_input]'), null);
        return Response.json({ ok: true, status: 'completed', lease_renewal_decision: payload.lease });
    });

    assert.equal(await entry.submitSection('progress', 'lease-details', {
        renewal_intent: 'extend', renewal_duration_months: '18',
    }), true);
    assert.equal(entry.lease.renewal_intent, 'extend');
    assert.equal(entry.isSectionLocked('lease-details'), true);
});

test('a draft conflict leaves local edits and the original section revision available for review', async (context) => {
    const entry = newEntry(identifiedDealer);
    entry.dealerApplicationId = 123;
    entry.sectionRevisions = { 'dealer-information': 'original-revision' };
    entry.editingSection = 'dealer-information';
    entry.remarks = 'Keep my unsaved remarks.';
    entry.isDirty = true;
    context.mock.method(entry, 'showToast', () => {});
    context.mock.method(globalThis, 'fetch', async () => Response.json({ message: 'This entry changed.' }, { status: 409 }));

    entry.$nextTick = () => {};
    assert.equal(await entry.saveEditingSection('dealer-information'), false);
    assert.equal(entry.remarks, 'Keep my unsaved remarks.');
    assert.equal(entry.sectionRevisions['dealer-information'], 'original-revision');
    assert.equal(entry.editingSection, 'dealer-information');
    assert.equal(entry.saveConflict, 'This entry changed.');
    assert.equal(entry.isDirty, true);
});

test('saving completed dealer information returns it to view mode in place', async (context) => {
    const entry = newEntry();
    entry.steps = [
        { id: 'dealer-information', anchor: 'section-dealer-information' },
        { id: 'documents', anchor: 'section-documents' },
    ];
    entry.activeStepId = 'dealer-information';
    entry.openSections = { 'dealer-information': true };
    entry.companyId = '1';
    entry.companyName = 'Gateway Motors Corp.';
    entry.dealerName = 'Gateway Quezon Ave';
    entry.facilityClassification = '3S (Sales, Service, Spare Parts)';
    entry.facilityType = 'Main Branch';
    entry.remarks = 'Follow up.';
    assert.equal(entry.isDealerInfoComplete, false);
    assert.equal(entry.getStepChecklist('dealer-information').find(item => item.label === 'Facility Hub').completed, false);
    entry.facilityHub = 'Bacoor hub';
    entry.remarks = '';
    assert.equal(entry.isDealerInfoComplete, true);
    entry.storeUrl = '/dealer/123';
    entry.isDirty = true;

    context.mock.method(entry, 'navigateToStep', () => {});
    context.mock.method(entry, 'showToast', () => {});
    context.mock.method(globalThis, 'fetch', async (url, options) => {
        const payload = JSON.parse(options.body.get('payload'));
        assert.equal(payload.facility_hub, 'Bacoor hub');
        assert.equal(payload.remarks, '');
        return Response.json({
            ok: true,
            message: 'Dealer Information saved.',
            saved_at: '10:05 AM',
            dealer_information_completed: true,
            next_section: 'documents',
        });
    });

    await entry.submitSection('continue', 'dealer-information');
    assert.equal(entry.openSections['dealer-information'], true);
    assert.equal(entry.navigateToStep.mock.callCount(), 0);
    assert.equal(entry.editingSection, null);
    assert.equal(entry.isSubmitting, false);
    assert.deepEqual(entry.showToast.mock.calls[0].arguments, ['Section Saved', 'Dealer Information saved.', 'success']);
});

test('missing Facility Hub preserves legacy completion only when the completed record never had a hub', () => {
    const completedDealer = {
        ...identifiedDealer,
        facility_classification: '3S',
        facility_type: 'Main Branch',
        status: 'completed',
    };

    assert.equal(newEntry(completedDealer).isDealerInfoComplete, true);
    const entry = newEntry({ ...completedDealer, facility_hub: 'Standalone' });
    entry.facilityHub = '';
    assert.equal(entry.isDealerInfoComplete, false);
    assert.equal(entry.getStepChecklist('dealer-information').find(item => item.label === 'Facility Hub').completed, false);
});

test('progress saves before the confirmation and completion uses the saved entry', async (context) => {
    const entry = newEntry(identifiedDealer);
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

test('certificate upload unlocks after the required Project Plan fields are complete', (context) => {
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
    assert.equal(entry.canUploadCompletionCertificate, false);
    assert.equal(entry.validateProjectPlan(), true);

    assert.equal(entry.canSetProjectTurnoverDate, false);
    entry.confirmOcularInspection(true, 'completed');
    assert.equal(entry.isOcularInspectionCompleted, false);
    Object.assign(entry.projectPlan, { start_date: '2026-11-01', actual_end_date: '2026-11-20', turnover_date: '2026-11-24' });
    assert.equal(entry.canUploadCompletionCertificate, false);
    entry.setPunchListResolved(true);
    assert.equal(entry.canUploadCompletionCertificate, false);
    Object.assign(entry.projectPlan, {
        ocular_inspection_status: 'completed',
        ocular_inspection_report_file: 'ocular.pdf',
        architectural_approval_status: 'approved_gateway',
        final_architectural_plan_file: 'architecture.pdf',
        building_permit_number: 'BP-01',
        building_permit_date: '2026-10-01',
        building_permit_file: 'building.pdf',
        occupancy_permit_number: 'OP-01',
        occupancy_permit_date: '2026-11-22',
        occupancy_permit_file: 'occupancy.pdf',
    });
    const [bidder] = entry.projectPlan.contractors;
    Object.assign(bidder, {
        name: 'Alpha Builders',
        awarded: 'yes',
        total_contract_cost: '1000.00',
        inspection_report_file: 'bid-ocular.pdf',
        proposal_file: 'bid.pdf',
    });
    assert.equal(entry.canSetProjectTurnoverDate, true);
    assert.equal(entry.canResolvePunchList, false);
    assert.equal(entry.projectPlan.punch_list_resolved, false);
    Object.assign(entry.projectPlan.soas[0], {
        date: '2026-11-20', amount: '1000', paid: '0', statement: 'soa.pdf', voucher: 'cv.pdf',
    });
    assert.equal(entry.canResolvePunchList, true);
    entry.setPunchListResolved(true);
    assert.equal(entry.canUploadCompletionCertificate, true);
    for (const field of ['building_permit_file', 'occupancy_permit_file', 'ocular_inspection_report_file', 'final_architectural_plan_file']) {
        const saved = entry.projectPlan[field];
        entry.projectPlan[field] = '';
        assert.equal(entry.canUploadCompletionCertificate, false, field);
        entry.projectPlan[field] = saved;
    }
    bidder.inspection_report_file = '';
    assert.equal(entry.canUploadCompletionCertificate, false);
    bidder.inspection_report_file = 'bid-ocular.pdf';
    assert.ok(entry.remainingProjectPlanMilestones.includes('Upload the Certificate of Completion.'));

    const certificate = new File(['certificate'], 'certificate.pdf', { type: 'application/pdf' });
    entry.onProjectPlanFileSelected('certificate_of_completion_file', {
        target: { id: 'pp_certificate_of_completion_input', files: [certificate] },
    });
    assert.equal(entry.isDirty, true);
    assert.ok(!entry.remainingProjectPlanMilestones.includes('Upload the Certificate of Completion.'));

    entry.clearDisciplineFile('mechanical', 'pp_discipline_mechanical_file');
    assert.deepEqual(entry.missingEngineeringPlans, ['mechanical']);
    assert.equal(entry.canUploadCompletionCertificate, false);
    assert.equal(entry.projectPlan.certificate_of_completion_file, '');
    assert.equal(entry.uploadedFileRegistry.pp_certificate_of_completion_input, undefined);
    entry.projectPlan.disciplines.mechanical.status = 'not_applicable';
    assert.deepEqual(entry.missingEngineeringPlans, []);
    assert.equal(entry.canUploadCompletionCertificate, true);

    entry.setPunchListResolved(false);
    assert.equal(entry.canUploadCompletionCertificate, false);
    assert.equal(entry.projectPlan.certificate_of_completion_file, '');
    assert.equal(entry.uploadedFileRegistry.pp_certificate_of_completion_input, undefined);
});

test('removing a bidder moves pending and saved file previews with the remaining bidder', () => {
    const entry = newEntry();
    Object.assign(entry.projectPlan.contractors[0], { name: 'A', proposal_file: 'A.pdf', inspection_report_file: 'inspection-A.pdf' });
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

test('selecting a dealer lifecycle card leaves untouched sections pending', () => {
    const entry = newEntry();
    entry.activeStepId = 'dealer-information';
    assert.equal(entry.getStepStatus('dealer-information'), 'pending');
    entry.dealerName = 'Gateway Manila';
    assert.equal(entry.getStepStatus('dealer-information'), 'incomplete');
    entry.activeStepId = 'documents';
    entry.documentsVisited = true;
    assert.equal(entry.getStepStatus('documents'), 'pending');
});

test('Documents progress requires the selected company’s four available files and dispatch', () => {
    const entry = newEntry();
    entry.companyId = '1';
    entry.documents.business_plan.status = 'approved';
    entry.documents.business_plan.final_plan_file = 'plan.pdf';
    entry.documents.notice_of_award = { status: 'signed_and_notarized', award_file: 'award.pdf' };
    entry.documents.secretary_certificate = { notarization_status: 'notarized', notarized_file: 'certificate.pdf' };
    entry.documents.dealer_agreement = { status: 'executed', executed_file: 'agreement.pdf' };
    entry.documents.other_documents.dispatched = 'yes';
    assert.deepEqual(entry.corporateDocumentsList.map(doc => [doc.type, doc.owner]), [
        ['financial_statement', 'BIR'],
        ['vat_2303', 'Permits & Licenses'],
        ['sec_registration', 'Permits & Licenses'],
        ['gis', 'Permits & Licenses'],
    ]);
    const files = entry.corporateDocumentsList.map(doc => ({ ...doc, available: true }));
    entry.steps = [{ id: 'documents' }];
    entry.companyDocumentsByCompany = { 1: files.slice(1), 2: files };
    assert.equal(entry.isDealerAgreementUnlocked, false);
    assert.equal(entry.getStepStatus('documents'), 'incomplete');
    assert.equal(entry.isDocumentsComplete, false);
    assert.ok(entry.remainingDocumentMilestones.some(message => message.includes('Financial Statement')));
    entry.companyDocumentsByCompany[1] = files;
    assert.equal(entry.isDealerAgreementUnlocked, true);
    entry.uploadedFileRegistry.sc_notarized_file_input = { available: false };
    assert.equal(entry.isDealerAgreementUnlocked, false);
    delete entry.uploadedFileRegistry.sc_notarized_file_input;
    assert.equal(entry.getStepStatus('documents'), 'completed');
    assert.equal(entry.isDocumentsComplete, true);
    entry.documents.other_documents.dispatched = 'not_yet';
    assert.equal(entry.isDealerAgreementUnlocked, false);
    assert.equal(entry.getStepStatus('documents'), 'incomplete');
    assert.deepEqual(entry.getStepChecklist('documents').map(item => item.label), [
        'Business Plan',
        'Notice of Award',
        'Secretary Certificate or Board Resolution',
        'Financial Statement',
        'VAT Registration (2303)',
        'SEC Registration',
        'General Information Sheet',
        'Requirement Submission to Distributor',
        'Dealer Agreement',
    ]);
    const dispatch = () => entry.getStepChecklist('documents').find(item => item.label === 'Requirement Submission to Distributor');
    assert.equal(dispatch()?.completed, false);
    assert.equal(entry.isDocumentsComplete, false);
    entry.documents.other_documents.dispatched = 'yes';
    assert.equal(entry.getStepStatus('documents'), 'completed');
    assert.equal(dispatch()?.completed, true);
});

test('a saved signed status without a certificate focuses the upload error in Dealer Documents', async () => {
    const entry = newEntry(identifiedDealer);
    entry.documents.secretary_certificate.notarization_status = 'notarized';
    entry.$nextTick = callback => callback();
    let focused;
    entry.$root = { querySelector: selector => ({ setAttribute() {}, focus() { focused = selector; } }) };

    await entry.submitSection('continue', 'documents');
    assert.match(entry.documentFileErrors.sc_notarized_file_input, /before saving/);
    assert.equal(entry.openSections.documents, true);
    assert.equal(focused, '#sc_notarized_file_input-error');
    assert.equal(entry.isSecretaryCertComplete, false);
});

test('the Business Plan must be uploaded and explicitly approved to unlock the Notice of Award', (context) => {
    const entry = newEntry(identifiedDealer);
    context.mock.method(entry, 'showToast', () => {});
    const plan = entry.documents.business_plan;
    plan.status = 'revise';
    const input = { id: 'bp_final_file_input', files: [] };
    const selectFile = () => entry.onDocumentFileSelected('business_plan', 'final_plan_file', { target: input });

    selectFile();
    assert.equal(plan.status, 'revise');

    input.files = [new File(['%PDF-1.4'], 'Final_Plan.pdf', { type: 'application/pdf' })];
    try {
        selectFile();
        assert.equal(plan.final_plan_file, 'Final_Plan.pdf');
        assert.equal(plan.status, '');
        assert.equal(entry.isNoticeOfAwardUnlocked, false);
        entry.confirmDocument('business_plan', true);
        assert.equal(plan.status, 'approved');
        assert.ok(entry.statusChangedAt.business_plan);
        assert.equal(entry.isNoticeOfAwardUnlocked, true);
        assert.equal(entry.showToast.mock.calls[0].arguments[0], 'Notice of Award ready to upload');
        selectFile();
        assert.equal(entry.isNoticeOfAwardUnlocked, false);
    } finally {
        entry.revokeUploadedFile(input.id);
    }
});

test('removing either document confirmation waits for explicit approval', () => {
    for (const group of ['business_plan', 'notice_of_award']) {
        const entry = newEntry(identifiedDealer);
        Object.assign(entry.documents.business_plan, { status: 'approved', final_plan_file: 'Plan.pdf', date: '2026-12-15' });
        Object.assign(entry.documents.notice_of_award, { status: 'signed_and_notarized', award_file: 'Award.pdf', date: '2026-12-15' });
        const dialog = { open: false, showModal() { this.open = true; }, close() { this.open = false; } };
        entry.$refs = { documentConfirmationDialog: dialog };
        const checkbox = { checked: false };
        entry.requestDocumentConfirmationChange(group, { target: checkbox });
        assert.equal(checkbox.checked, true);
        assert.equal(dialog.open, true);
        assert.equal(entry.areRemainingDocumentsUnlocked, true);
        assert.equal(entry.isDirty, false);
        entry.cancelDocumentConfirmationRemoval();
        assert.equal(entry.areRemainingDocumentsUnlocked, true);
        assert.equal(entry.pendingDocumentUnconfirmation, null);
        checkbox.checked = false;
        entry.requestDocumentConfirmationChange(group, { target: checkbox });
        entry.acceptDocumentConfirmationRemoval();
        assert.equal(dialog.open, false);
        assert.equal(entry.areRemainingDocumentsUnlocked, false);
        assert.equal(entry.documents[group].status, group === 'business_plan' ? '' : 'pending');
        assert.equal(entry.isDirty, true);
    }
});

test('file removal and changes to an awarded contractor wait for confirmation', () => {
    const entry = newEntry(identifiedDealer);
    const dialog = { open: false, showModal() { this.open = true; }, close() { this.open = false; } };
    entry.$refs = { dealerActionDialog: dialog };
    entry.$nextTick = callback => callback();
    let removed = false;
    entry.requestDealerFileRemoval('Notice of Award', () => { removed = true; });
    assert.equal(dialog.open, true);
    entry.cancelDealerAction();
    assert.equal(removed, false);
    entry.requestDealerFileRemoval('Notice of Award', () => { removed = true; });
    entry.acceptDealerAction();
    assert.equal(removed, true);

    const contractors = entry.projectPlan.contractors;
    Object.assign(contractors[0], { name: 'First', inspection_report_file: 'first.pdf', proposal_file: 'first-bid.pdf', awarded: 'yes' });
    entry.projectPlan.soas[0].amount = '1000';
    entry.requestAddContractor();
    assert.match(entry.pendingDealerAction.message, /already has SOA entries/);
    entry.cancelDealerAction();
    assert.equal(contractors.length, 1);
    assert.equal(contractors[0].awarded, 'yes');
    entry.requestAddContractor();
    entry.acceptDealerAction();
    Object.assign(contractors[1], { name: 'Second', inspection_report_file: 'second.pdf', proposal_file: 'second-bid.pdf' });
    entry.projectPlan.bid_comparison_file = 'comparison.pdf';
    entry.onContractorAwardChange(0);
    const previous = { checked: false };
    const selected = { checked: true, form: null, ownerDocument: { getElementById: () => previous } };
    entry.requestContractorAwardChange(1, { target: selected });
    assert.equal(contractors[0].awarded, 'yes');
    assert.equal(contractors[1].awarded, 'no');
    assert.equal(previous.checked, true);
    assert.equal(selected.checked, false);
    entry.cancelDealerAction();
    assert.equal(contractors[0].awarded, 'yes');
    entry.requestContractorAwardChange(1, { target: selected });
    entry.acceptDealerAction();
    assert.equal(contractors[0].awarded, 'no');
    assert.equal(contractors[1].awarded, 'yes');
    selected.checked = false;
    entry.requestContractorAwardChange(1, { target: selected });
    assert.equal(selected.checked, true);
    assert.equal(entry.pendingDealerAction.confirmLabel, 'Clear award');
    entry.cancelDealerAction();
    assert.equal(contractors[1].awarded, 'yes');
    entry.requestContractorAwardChange(1, { target: selected });
    entry.acceptDealerAction();
    assert.equal(entry.awardedContractor, undefined);
    assert.equal(entry.validateBidding(true), false);
    entry.requestContractorRemoval(1);
    assert.equal(contractors.length, 2);
    entry.cancelDealerAction();
    assert.equal(contractors.length, 2);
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

test('confirming an uploaded Notice of Award unlocks the remaining documents until it is removed', (context) => {
    const entry = newEntry();
    context.mock.method(entry, 'showToast', () => {});
    Object.assign(entry.documents.business_plan, { status: 'approved', final_plan_file: 'Business Plan.pdf' });
    const input = { id: 'noa_award_file_input', files: [new File(['award'], 'Award.pdf')] };
    entry.onDocumentFileSelected('notice_of_award', 'award_file', { target: input });
    assert.equal(entry.documents.notice_of_award.status, 'pending');
    assert.equal(entry.areRemainingDocumentsUnlocked, false);
    entry.confirmDocument('notice_of_award', true);
    assert.equal(entry.documents.notice_of_award.status, 'signed_and_notarized');
    assert.equal(entry.areRemainingDocumentsUnlocked, true);
    assert.ok(entry.documents.notice_of_award.date);
    const previousDocument = globalThis.document;
    try {
        globalThis.document = { getElementById: () => null };
        entry.clearDocumentFile('notice_of_award', 'award_file', input.id);
        assert.equal(entry.documents.notice_of_award.status, 'pending');
        assert.equal(entry.areRemainingDocumentsUnlocked, false);
        assert.equal(entry.documents.notice_of_award.date, '');
    } finally {
        globalThis.document = previousDocument;
    }
});

test('document unlock and saved request toasts stack and can be dismissed independently', async (context) => {
    const entry = newEntry(identifiedDealer);
    entry.storeUrl = '/dealer/123';
    entry.beginSectionEdit('documents');
    entry.documents.business_plan.final_plan_file = 'Business Plan.pdf';
    context.mock.method(globalThis, 'fetch', async () => Response.json({
        ok: true,
        document_request_departments: ['BIR', 'Permits & Licenses'],
    }));

    try {
        entry.confirmDocument('business_plan', true);
        assert.deepEqual(entry.toasts.map(toast => toast.title), ['Notice of Award ready to upload']);
        assert.equal(globalThis.fetch.mock.callCount(), 0);
        entry.dismissToast(entry.toasts[0].id);

        const input = { id: 'noa_award_file_input', files: [new File(['award'], 'Notice of Award.pdf')] };
        entry.onDocumentFileSelected('notice_of_award', 'award_file', { target: input });
        context.after(() => entry.revokeUploadedFile(input.id));
        entry.confirmDocument('notice_of_award', true);
        assert.deepEqual(entry.toasts.map(toast => toast.title), ['Remaining uploads unlocked']);
        assert.equal(globalThis.fetch.mock.callCount(), 0);
        assert.equal(await entry.saveEditingSection('documents'), true);
        assert.deepEqual(entry.toasts.map(toast => toast.title), ['Remaining uploads unlocked', 'Document requests sent', 'Section Saved']);
        assert.match(entry.toasts[1].message, /BIR and Permits & Licenses/);

        entry.dismissToast(entry.toasts[0].id);
        assert.deepEqual(entry.toasts.map(toast => toast.title), ['Document requests sent', 'Section Saved']);
    } finally {
        entry.toasts?.forEach(toast => clearTimeout(toast.timer));
    }
});

test('a paused toast remains visible while the other toasts expire on their own timers', (context) => {
    context.mock.timers.enable({ apis: ['setTimeout'] });
    const entry = newEntry();
    entry.showToast('Document requests sent', 'BIR and Permits & Licenses were notified.');
    entry.showToast('Changes could not be saved', 'Review the highlighted fields.', 'warning');
    entry.showToast('Section saved', '');

    const requestToast = entry.toasts[0];
    entry.pauseToast(requestToast);
    context.mock.timers.tick(7000);
    assert.deepEqual(entry.toasts.map(toast => toast.title), ['Document requests sent', 'Changes could not be saved']);

    entry.scheduleToast(requestToast);
    context.mock.timers.tick(3000);
    assert.deepEqual(entry.toasts.map(toast => toast.title), ['Document requests sent']);
    context.mock.timers.tick(4000);
    assert.deepEqual(entry.toasts, []);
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

test('filteredCompanies matches company names without matching addresses', () => {
    const entry = newEntry();
    entry.companies = [
        {
            id: '1',
            name: 'Gateway Fairview Motors Corp.',
            address: 'Neopolitan Business Center Blk 4 Lot 4, Regalado Avenue, Lagro, Novaliches, Quezon City',
        },
        {
            id: '2',
            name: 'Autowelt Inc.',
            address: '',
        },
    ];

    entry.companyQuery = 'Fairview';
    assert.deepEqual(entry.filteredCompanies.map(company => company.id), ['1']);

    entry.companyQuery = 'Neopolitan';
    assert.deepEqual(entry.filteredCompanies, []);
});

test('company address follows the selected company and clears with the selection', () => {
    const companies = [
        { id: '1', name: 'Fairview', address: 'Regalado Avenue' },
        { id: '2', name: 'Autowelt', address: 'Mandaue City' },
    ];
    const entry = newEntry({ company_id: '1', company_name: 'Fairview' }, { companies });
    assert.equal(entry.selectedCompanyAddress, 'Regalado Avenue');
    entry.selectCompany(companies[1]);
    assert.equal(entry.selectedCompanyAddress, 'Mandaue City');
    entry.companyQuery = '';
    entry.onCompanyQueryInput();
    assert.equal(entry.selectedCompanyAddress, '');
});

test('planned duration includes the end date and elapsed duration starts at zero', () => {
    const entry = newEntry();
    entry.todayDate = '2026-12-01';
    Object.assign(entry.projectPlan, { start_date: '2026-12-02', actual_end_date: '2026-12-02' });
    assert.equal(entry.projectDuration.total, '0 Months, 1 Day');
    assert.equal(entry.projectDuration.elapsed, '0 Days');
    entry.todayDate = '2026-12-02';
    assert.equal(entry.projectDuration.elapsed, '0 Days');
    assert.notEqual(entry.projectDuration.tone, 'is-expired');
    entry.todayDate = '2026-12-03';
    assert.equal(entry.projectDuration.elapsed, '0 Days');
    assert.equal(entry.projectDuration.tone, 'is-expired');
});

test('project cards omit zero years independently', () => {
    const entry = newEntry();
    entry.todayDate = '2026-12-17';
    Object.assign(entry.projectPlan, { start_date: '2026-12-01', actual_end_date: '2027-05-31' });
    assert.equal(entry.projectDuration.total, '6 Months, 0 Days');
    assert.equal(entry.projectDuration.elapsed, '0 Months, 16 Days');
    entry.projectPlan.start_date = '2026-06-01';
    assert.equal(entry.projectDuration.total, '1 Year, 0 Months, 0 Days');
    assert.equal(entry.projectDuration.elapsed, '6 Months, 16 Days');
});

test('elapsed duration freezes in red after the deadline and switches to actual completion', () => {
    const entry = newEntry();
    entry.todayDate = '2027-01-08';
    Object.assign(entry.projectPlan, { start_date: '2026-12-01', actual_end_date: '2027-01-08' });
    assert.equal(entry.projectDuration.label, 'Actual Project Duration');
    assert.equal(entry.projectDuration.elapsed, '1 Month, 7 Days');
    assert.notEqual(entry.projectDuration.tone, 'is-expired');
    entry.todayDate = '2027-01-10';
    assert.equal(entry.projectDuration.elapsed, '1 Month, 7 Days');
    assert.equal(entry.projectDuration.tone, 'is-expired');
    entry.projectPlan.certificate_of_completion_file = 'coc.pdf';
    entry.uploadedFileRegistry.pp_certificate_of_completion_input = { name: 'coc.pdf', uploaded_at_datetime: '2027-01-10T04:00:00Z' };
    Object.defineProperty(entry, 'isProjectPlanComplete', { value: true });
    assert.equal(entry.projectDuration.label, 'Actual Project Completion');
    assert.equal(entry.projectDuration.elapsed, '1 Month, 10 Days');
    assert.equal(entry.projectDuration.tone, 'is-remaining');
    entry.uploadedFileRegistry.pp_certificate_of_completion_input.uploaded_at_datetime = '2026-12-20T04:00:00Z';
    assert.equal(entry.projectDuration.elapsed, '0 Months, 20 Days');
    entry.uploadedFileRegistry.pp_certificate_of_completion_input.isObjectUrl = true;
    assert.equal(entry.projectDuration.elapsed, '—');
});

test('elapsed duration uses the revised target when the project end date is missing', () => {
    const entry = newEntry();
    entry.todayDate = '2027-01-10';
    assert.equal(entry.projectDuration, null);
    Object.assign(entry.projectPlan, {
        start_date: '2027-01-01', target_completion_date: '2027-01-05', revised_target_date: '2027-01-10',
    });
    assert.equal(entry.projectDuration.total, '—');
    assert.equal(entry.projectDuration.elapsed, '0 Months, 9 Days');
    assert.notEqual(entry.projectDuration.tone, 'is-expired');
    entry.todayDate = '2027-01-11';
    assert.equal(entry.projectDuration.elapsed, '0 Months, 9 Days');
    assert.equal(entry.projectDuration.tone, 'is-expired');
});

test('locked project amounts use grouping and omit whole percentage decimals', () => {
    const entry = newEntry();
    Object.assign(entry.projectPlan.contractors[0], { awarded: 'yes', total_contract_cost: '1000000.00' });
    entry.projectPlan.retention_percentage = '10.00';
    assert.equal(entry.projectCostDisplay, '1,000,000.00');
    assert.equal(entry.retentionPercentageDisplay, '10');
    entry.projectPlan.retention_percentage = '10.25';
    assert.equal(entry.retentionPercentageDisplay, '10.25');
    assert.equal(entry.awardedContractor.total_contract_cost, '1000000.00');
});

test('lease and final SOA display keeps numeric values intact', () => {
    const entry = newEntry();
    Object.assign(entry.lease, { monthly_rent: '10000', annual_escalation: '5.00' });
    assert.equal(entry.leaseRentDisplay, '₱10,000.00');
    assert.equal(entry.leaseRateDisplay, '5%');
    entry.lease.annual_escalation = '0';
    assert.equal(entry.leaseRateDisplay, '0%');
    entry.lease.annual_escalation = '';
    assert.equal(entry.leaseRateDisplay, '');
    assert.equal(entry.finalSoaDisplay('100000.00'), '100000');
    assert.equal(entry.finalSoaDisplay('100000.50'), '100000.50');
});

test('discarding dirty panel edits requires confirmation and supports cancellation', () => {
    const entry = newEntry();
    entry.$refs = { dealerActionDialog: { showModal() {}, close() {} } };
    entry.isDirty = true;
    let discarded = false;
    entry.cancelSectionEdit = () => { discarded = true; };
    entry.requestDiscardSection();
    entry.cancelDealerAction();
    assert.equal(discarded, false);
    entry.requestDiscardSection();
    entry.acceptDealerAction();
    assert.equal(discarded, true);
});
