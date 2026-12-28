import {
    addMonthsUtc,
    applicableLeaseEnd,
    leaseRemainingPeriod,
    preterminationPeriod,
    computeLeaseEscalationForecast,
    formatLeaseDuration,
    computeRenewalNotice,
    formatPhpCurrency,
    formatDisplayDateUtc,
    parseIsoDate,
} from './lease-escalation.js';
import { draftExit } from './draft-exit.js';
import { printUploadedFile } from './print-uploaded-file.js';
import { observeSection } from './frontend-performance.js';
import { SaveConnectionError, sendSave } from './workspace-feedback.js';

// Company mutations replace the list so the old index can be garbage collected.
const companyIndexes = new WeakMap();
function companyIndex(companies) {
    if (!companyIndexes.has(companies)) {
        const names = new Map();
        const ids = new Map();
        const rows = companies.map(company => {
            const name = company.name.toLowerCase();
            if (!names.has(name)) names.set(name, company);
            ids.set(String(company.id), company);
            return { name, company };
        });
        companyIndexes.set(companies, { names, ids, rows });
    }
    return companyIndexes.get(companies);
}

function emptySoa(rowKey = 0) {
    return { rowKey, source_index: null, date: '', amount: '', paid: '', voucher: '', statement: '' };
}

function soaCents(value) {
    return Math.round(Number(value || 0) * 100);
}

function soaHasDetails(row) {
    return ['date', 'amount', 'paid', 'voucher', 'statement'].some(field => String(row[field] ?? '').trim() !== '');
}

const projectPermitLabels = { building: 'Building Permit', occupancy: 'Occupancy Permit' };
const documentFileInputs = ['bp_final_file_input', 'noa_award_file_input', 'sc_notarized_file_input', 'da_executed_file_input'];
const additionalDocumentFilePrefix = 'dd_additional_document_';
const projectFileLimit = 10 * 1024 * 1024;
const leaseFileInputs = ['lease_contract_file_input', 'tax_declaration_file_input', 'rpt_file_input', 'lease_site_plan_input', 'lease_pretermination_file_input'];
const biddingFields = {
    name: ['name', 'Enter contractor name.'],
    inspection_report_file: ['inspection', 'Upload site report.'],
    proposal_file: ['proposal', 'Upload bid proposal.'],
};

function fileBelongsToSection(inputId, section) {
    return section === 'all'
        || (section === 'documents' && (documentFileInputs.includes(inputId) || inputId.startsWith(additionalDocumentFilePrefix)))
        || (section === 'lease-details' && leaseFileInputs.includes(inputId))
        || (section === 'project-plan-billing' && inputId.startsWith('pp_'));
}

export function registerDealerDevelopmentEntry(Alpine) {
    Alpine.data('dealerDevelopmentEntry', (config) => ({
        steps: config.steps || [],
        dealerClosed: Boolean(config.dealerClosed),
        companies: config.companies || [],
        selectedInactiveCompany: config.selectedInactiveCompany || null,
        companyDocumentsByCompany: config.companyDocumentsByCompany || {},
        companyDocumentsLoading: false,
        companyDocumentsError: '',
        pendingLeaseRenewal: config.pendingLeaseRenewal || false,
        leaseHistoryHidden: false,
        currentSignedTerm: config.currentSignedTerm || null,
        leaseOverview: config.leaseOverview || {},
        dealerReference: config.dealerReference || '',
        dealerApplicationId: config.dealerApplicationId || null,
        editUrl: config.editUrl || '',
        additionalDocumentRemovalUrl: config.additionalDocumentRemovalUrl || null,
        sectionRevisions: config.sectionRevisions || {},
        saveConflict: '',
        storeUrl: config.storeUrl || '',
        companyStoreUrl: config.companyStoreUrl || '',
        companyUpdateUrl: config.companyUpdateUrl || '',
        facilityOptionStoreUrl: config.facilityOptionStoreUrl || '',
        facilityOptionUpdateUrl: config.facilityOptionUpdateUrl || '',
        facilityOptionDeleteUrl: config.facilityOptionDeleteUrl || '',
        canRemoveFacilityOptions: Boolean(config.canRemoveFacilityOptions),
        cancelUrl: config.cancelUrl || '/dnd/dealer-development',
        csrfToken: config.csrfToken || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',

        // Section 1: Dealer Information values
        companyId: config.initial?.company_id || '',
        companyName: config.initial?.company_name || '',
        companyQuery: config.initial?.company_name || '',
        dealerName: config.initial?.dealer_name || '',
        facilityClassification: config.initial?.facility_classification || '',
        propertyTenure: config.initial?.property_tenure || 'leased',
        pendingPropertyTenure: null,
        confirmTenureReset: false,
        facilityType: config.initial?.facility_type || '',
        facilityHub: config.initial?.facility_hub || '',
        savedFacilityHub: config.savedFacilityHub ?? config.initial?.facility_hub ?? '',
        addedFacilityOptions: { facility_classification: [], facility_type: [], facility_hub: [] },
        customFacilityOptions: { facility_classification: [], facility_type: [], facility_hub: [], ...config.customFacilityOptions },
        defaultFacilityOptions: config.defaultFacilityOptions || {},
        facilityOptionsInUse: config.facilityOptionsInUse || {},
        selectedFacilityOptions: [],
        facilityOptionField: '',
        facilityOptionModel: '',
        facilityOptionLabel: '',
        facilityOptionTitle: '',
        facilityOptionSearch: '',
        facilityOptionFeedback: '',
        renamingFacilityOption: '',
        renameFacilityOptionValue: '',
        confirmingDeleteFacilityOption: '',
        newFacilityOption: '',
        facilityOptionError: '',
        isSavingFacilityOption: false,
        remarks: config.initial?.remarks || '',
        recordStatus: config.initial?.status || 'incomplete',
        savedAt: config.initial?.saved_at || null,
        completionUrl: config.completionUrl || '',
        readyToComplete: Boolean(config.readyToComplete),
        completionError: '',

        // Section 2: Documents (Parts A–E)
        documents: {
            additional_documents: [],
            ...(config.initial?.documents || {
                business_plan: { status: '', date: '', final_plan_file: '' },
                notice_of_award: { status: 'pending', date: '', award_file: '' },
                secretary_certificate: { notarization_status: 'pending_notarization', date: '', notarized_file: '' },
                other_documents: { dispatched: 'not_yet', dispatched_date: '' },
                dealer_agreement: { status: 'pending', date: '', executed_file: '' },
            }),
        },
        newAdditionalDocument: { name: '', has_validity: false, has_document_number: false },
        additionalDocumentNameError: '',
        pendingDocumentUnconfirmation: null,
        pendingDealerAction: null,
        soaPrerequisiteAttempted: false,
        selectedAdditionalDocumentIds: [],
        additionalDocumentRemovalError: '',
        additionalDocumentSearch: '',
        additionalDocumentFeedback: '',
        renamingAdditionalDocId: '',
        renameAdditionalDocValue: '',
        confirmingDeleteAdditionalDocId: '',
        documentFileErrors: {},
        statusChangedAt: {},
        savedStatuses: {},

        // Section 3: Lease Details
        todayDate: config.todayDate || new Intl.DateTimeFormat('en-CA', {
            timeZone: config.timezone || 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit',
        }).format(new Date()),
        lease: {
            lease_source: 'new', existing_lease_id: '', address_verified: false,
            shared_lease_confirmed: false, lease_revision: '', linked_dealers: [], shared_lease_dealers: [],
            primary_documents_available: true,
            lease_contract_file: '',
            tax_declaration_file: '',
            rpt_file: '',
            site_address: '',
            lot_area: '',
            city: '',
            region: '',
            start_date: '',
            end_date: '',
            monthly_rent: '',
            annual_escalation: '',
            escalation_start_date: '',
            pretermination_date: '',
            pretermination_file: '',
            renewal_intent: '',
            renewal_duration_months: '',
            renewal_end_date: '',
            ...(config.initial?.lease || {}),
        },
        eligibleLeasesUrl: config.eligibleLeasesUrl || '',
        cityPresets: Array.isArray(config.cityPresets) ? config.cityPresets : [],
        cityPresetStoreUrl: config.cityPresetStoreUrl || '',
        cityPresetUpdateUrl: config.cityPresetUpdateUrl || '',
        cityPresetDeleteUrl: config.cityPresetDeleteUrl || '',
        newCityPresetName: '',
        newCityPresetRegion: '',
        cityPresetSearch: '',
        cityPresetCityError: '',
        cityPresetRegionError: '',
        cityPresetError: '',
        cityPresetFeedback: '',
        editingCityPresetId: '',
        editCityPresetName: '',
        editCityPresetRegion: '',
        confirmingDeleteCityPresetId: '',
        selectedCityPresetIds: [],
        isSavingCityPreset: false,
        cityQuery: '',
        cityDropdownOpen: false,
        cityHighlightedIndex: 0,
        cityManualMode: false,
        eligibleLeases: [],
        leasePickerLoading: false,
        leasePickerSearch: '',
        leasePickerSelection: null,
        leasePickerConfirmed: false,
        sharedLeaseEditing: false,
        leasePickerTerm: '',
        leasePickerPage: 1,
        leasePickerSort: 'dealer',
        leasePickerDirection: 'asc',
        pendingLeaseSelection: null,
        replacePendingLeaseConfirmed: false,
        leaseBeforeSelection: null,
        leaseFilesBeforeSelection: null,
        leaseErrors: {
            site_address: '',
            lot_area: '',
            city: '',
            region: '',
            start_date: '',
            end_date: '',
            monthly_rent: '',
            annual_escalation: '',
            escalation_start_date: '',
            pretermination_date: '',
            renewal_intent: '',
            renewal_duration_months: '',
            renewal_end_date: '',
        },
        leaseValidationSummary: '',
        leaseEscalationTableOpen: true,
        decisionDraft: { intent: '', duration: '', startDate: '', endDate: '', contract: null, error: '', confirmed: false },
        lastEscalationToastSignature: '',
        escalationToastTimer: null,

        // Section 4: Project Plan (SPEC-001 Construction / Project Plan)
        nextSoaKey: config.initial?.project_plan?.soas?.length || 1,
        soaFieldFeedback: {},
        soaLimitAttempt: null,
        nextContractorKey: config.initial?.project_plan?.contractors?.length || 1,
        projectPlan: (() => {
            const initial = config.initial?.project_plan || {};
            const defaultDisciplines = {
                mechanical: { status: 'pending', plan_file: '' },
                electrical: { status: 'pending', plan_file: '' },
                structural: { status: 'pending', plan_file: '' },
                plumbing: { status: 'pending', plan_file: '' },
                electronics: { status: 'pending', plan_file: '' },
            };
            const mergedDisciplines = {};
            for (const [key, def] of Object.entries(defaultDisciplines)) {
                mergedDisciplines[key] = { ...def, ...(initial.disciplines?.[key] || {}) };
            }
            const contractors = Array.isArray(initial.contractors) && initial.contractors.length
                ? initial.contractors.map((c, index) => ({
                    id: c.id || null,
                    rowKey: index,
                    name: c.name || '',
                    awarded: c.awarded === 'yes' ? 'yes' : 'no',
                    bid_comparison: c.bid_comparison ?? '',
                    bid_comparison_file: c.bid_comparison_file || '',
                    award_reason: c.award_reason || '',
                    total_contract_cost: c.total_contract_cost ?? '',
                    proposal_file: c.proposal_file || '',
                    inspection_report_file: c.inspection_report_file || '',
                }))
                : [{ id: null, rowKey: 0, name: '', awarded: 'no', bid_comparison: '', bid_comparison_file: '', award_reason: '', total_contract_cost: '', proposal_file: '', inspection_report_file: '' }];

            return {
                project_type: '',
                retention_percentage: '',
                project_status: '',
                start_date: '',
                target_completion_date: '',
                revised_target_date: '',
                target_revision_reason: '',
                actual_end_date: '',
                punch_list_resolved: false,
                turnover_date: '',
                ocular_inspection_status: '',
                ocular_inspection_report_file: '',
                architectural_approval_status: '',
                final_architectural_plan_file: '',
                bid_comparison_file: '',
                building_permit_number: '',
                building_permit_date: '',
                building_permit_file: '',
                occupancy_permit_number: '',
                occupancy_permit_date: '',
                occupancy_permit_file: '',
                gateway_acceptance_status: 'pending',
                certificate_of_completion_file: '',
                ...initial,
                soas: initial.soas?.length || (config.readOnlyDnd && config.dealerApplicationId)
                    ? (initial.soas || []).map((row, index) => ({ ...row, rowKey: index, source_index: index }))
                    : [emptySoa()],
                punch_list_resolved: Boolean(initial.punch_list_resolved),
                contractors,
                disciplines: mergedDisciplines,
            };
        })(),
        projectPlanErrors: {
            retention_percentage: '',
            project_type: '',
            project_status: '',
            target_completion_date: '',
            target_revision_reason: '',
            actual_end_date: '',
            turnover_date: '',
            punch_list_resolved: '',
            ocular_inspection_report_file: '',
            final_architectural_plan_file: '',
            contractors: '',
            soas: '',
            bid_comparison_file: '',
            building_permit_number: '',
            building_permit_date: '',
            building_permit_file: '',
            occupancy_permit_number: '',
            occupancy_permit_date: '',
            occupancy_permit_file: '',
            certificate_of_completion_file: '',
            engineering_plans: '',
        },
        projectPlanValidationSummary: '',
        biddingFieldErrors: {},

        // UI & Stepper state
        readOnlyDnd: Boolean(config.readOnlyDnd),
        activeStepId: config.initialActiveId || 'dealer-information',
        openSections: config.initialOpenSections
            ? { ...config.initialOpenSections }
            : (config.isNewEntry ? { 'dealer-information': true } : {}),
        dealerInfoVisited: Boolean(config.hasServerErrors),
        documentsVisited: false,
        leaseVisited: false,
        projectPlanVisited: false,
        isStepperStuck: false,
        hoveredIncompleteStepId: null,
        incompletePopoverStyle: '',
        incompletePopoverHideTimer: null,
        jumpHighlightEl: null,
        jumpHighlightTimer: null,
        isProgrammaticScroll: false,
        scrollTimer: null,
        savedCompleteSections: config.savedCompleteSections || [],
        isCompletedEntry: Boolean(config.isCompletedEntry),
        leaseDirectoryView: Boolean(config.leaseDirectoryView),
        completedUrl: config.completedUrl || null,
        editingSection: null,
        dealerIdentityAlertAction: null,
        editSnapshot: null,
        isSubmitting: false,
        dealerActivity: config.dealerActivity || [],
        isDirty: false,
        ...draftExit,

        // Combobox state
        companyDropdownOpen: false,
        highlightedIndex: 0,

        // Inline validation errors (Dealer Information)
        errors: {
            company_name: config.serverErrors?.company_name || '',
            dealer_name: config.serverErrors?.dealer_name || '',
            facility_classification: config.serverErrors?.facility_classification || '',
            facility_type: config.serverErrors?.facility_type || '',
            facility_hub: config.serverErrors?.facility_hub || '',
            remarks: config.serverErrors?.remarks || '',
        },
        validationSummary: config.hasServerErrors
            ? 'Please complete the required fields in Dealer Information before continuing.'
            : '',

        // Register New Company modal state
        newCompanyName: '',
        newCompanyAddress: '',
        newCompanyError: '',
        newCompanyAddressError: '',
        isSavingCompany: false,
        companyEdit: { id: '', name: '', address: '', errors: {} },

        // Uploaded file preview modal state (in-session blob URLs or server download URLs keyed by inputId)
        uploadedFileRegistry: config.initialFiles || {},
        savedCompletionCertificate: config.initialFiles?.pp_certificate_of_completion_input || null,
        uploadedFilePreview: {
            inputId: '',
            title: '',
            name: '',
            type: '',
            sizeLabel: '',
            url: '',
            downloadUrl: '',
            kind: 'other',
        },

        toasts: [],
        nextToastId: 0,

        mountedSections: {},
        previewMounted: false,
        sectionObservers: [],

        deferSection(template, id) {
            if (this.mountedSections[id]) return;
            const dispose = observeSection(template.closest('[data-dd-section]'), () => this.mountSection(id));
            if (dispose) this.sectionObservers.push(dispose);
        },

        mountSection(id) {
            if (id !== 'lease-details' && id !== 'project-plan-billing') return;
            // Stabilize the preceding section's height before jumping to a project field.
            if (id === 'project-plan-billing') this.mountedSections['lease-details'] = true;
            this.mountedSections[id] = true;
        },

        init() {
            const params = new URLSearchParams(window.location.search);
            if (window.location.hash || params.has('document')) {
                this.mountSection('project-plan-billing');
            } else {
                this.mountSection(params.get('section') || this.activeStepId);
            }
            this.$watch('hasDealerIdentity', (ready) => {
                if (ready) this.dealerIdentityAlertAction = null;
            });
            this.$watch('canUploadCompletionCertificate', ready => {
                if (!ready) this.discardLockedCompletionCertificate();
            });
            this.$watch(() => JSON.stringify([this.projectPlan.certificate_of_completion_file, this.retentionCents,
                this.contractCostCents, this.projectPlan.soas]), () => this.ensureFinalRetentionSoa());
            this.ensureFinalRetentionSoa();
            this.syncCityPresetState();
            this.$watch('lease.city', () => {
                if (!this.cityDropdownOpen && !this.cityManualMode) {
                    this.syncCityPresetState();
                }
            });

            if (config.flashStatus) {
                this.showToast('Saved', config.flashStatus, 'success');
            }

            for (const [group, fields] of Object.entries(config.statusDates)) {
                this.savedStatuses[group] = {
                    value: this.documents[group][fields.status] || '',
                    date: this.documents[group][fields.date] || '',
                };
            }
            this.lastEscalationToastSignature = this.leaseEscalationForecast.signature;
            this.$nextTick(async () => {
                const highlightParam = params.get('highlight') || '';
                const highlightTypes = highlightParam.split(',').map((t) => t.trim()).filter(Boolean);
                const isCorporateDocTarget = !this.readOnlyDnd && (params.get('section') === 'corporate-documents'
                    || window.location.hash === '#part-d-other-documents'
                    || window.location.hash === '#section-corporate-documents'
                    || highlightTypes.length > 0);

                this.setupScrollTracking();
                if (isCorporateDocTarget) {
                    this.activeStepId = 'documents';
                    this.$nextTick(() => {
                        const panel = document.getElementById('section-corporate-documents');
                        const docRows = highlightTypes
                            .map((type) => document.querySelector(`#part-d-other-documents [data-corporate-doc="${CSS.escape(type)}"]`))
                            .filter(Boolean);
                        const targets = docRows.length ? docRows : [panel].filter(Boolean);
                        const focusTarget = docRows[0] || panel;
                        if (focusTarget) {
                            this.isProgrammaticScroll = true;
                            clearTimeout(this.scrollTimer);
                            const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                            focusTarget.scrollIntoView({
                                behavior: prefersReducedMotion ? 'auto' : 'smooth',
                                block: 'center',
                            });
                            if (!focusTarget.hasAttribute('tabindex')) {
                                focusTarget.setAttribute('tabindex', '-1');
                            }
                            focusTarget.focus({ preventScroll: true });
                            this.scrollTimer = setTimeout(() => {
                                this.isProgrammaticScroll = false;
                            }, 500);
                        }
                        if (targets.length > 0) {
                            targets.forEach((el) => {
                                const type = el.dataset.corporateDoc;
                                const isCompleted = type
                                    ? this.corporateDocumentsList.some(doc => doc.type === type && doc.available)
                                    : this.corporateDocumentsList.every(doc => doc.available);
                                const toneClass = isCompleted ? 'dd-jump-highlight-completed' : 'dd-jump-highlight-incomplete';
                                el.classList.remove('dd-jump-highlight', 'dd-jump-highlight-incomplete', 'dd-jump-highlight-completed');
                                void el.offsetWidth;
                                el.classList.add('dd-jump-highlight', toneClass);
                            });
                            setTimeout(() => {
                                targets.forEach((el) => {
                                    el.classList.remove('dd-jump-highlight', 'dd-jump-highlight-incomplete', 'dd-jump-highlight-completed');
                                });
                            }, 3000);
                        }
                    });
                }
                if (window.location.hash === '#lease-renewal-decision') {
                    this.focusChecklistTarget('lease-details', {
                        highlightSelector: '#lease-renewal-decision > .dd-part-box',
                        completed: false,
                    });
                }
                const requestedDocument = params.get('document');
                const documentTargets = {
                    lease_contract: { stepId: 'lease-details', focusSelector: '#lease_contract_file_input', completed: Boolean(this.lease.lease_contract_file) },
                    tax_declaration: { stepId: 'lease-details', focusSelector: '#tax_declaration_file_input', completed: Boolean(this.lease.tax_declaration_file) },
                    rpt_document: { stepId: 'lease-details', focusSelector: '#rpt_file_input', completed: Boolean(this.lease.rpt_file) },
                    building_permit: { stepId: 'project-plan-billing', focusSelector: '#pp_building_permit_file_input', preferPartBox: true, completed: Boolean(this.projectPlan.building_permit_file) },
                    occupancy_permit: { stepId: 'project-plan-billing', focusSelector: '#pp_occupancy_permit_file_input', preferPartBox: true, completed: Boolean(this.projectPlan.occupancy_permit_file) },
                };
                if (requestedDocument && documentTargets[requestedDocument]) {
                    const target = documentTargets[requestedDocument];
                    this.focusChecklistTarget(target.stepId, target);
                }
            });
        },

        documentUploadDateRules: {
            business_plan: { fileField: 'final_plan_file', uploadStatuses: ['approved'], statusOnRemove: '' },
            notice_of_award: { fileField: 'award_file', uploadStatuses: ['signed_and_notarized'], statusOnRemove: 'pending' },
            secretary_certificate: {
                fileField: 'notarized_file',
                uploadStatuses: ['pending_notarization', 'notarized'],
                statusOnUpload: 'notarized',
                statusOnRemove: 'pending_notarization',
            },
            dealer_agreement: { fileField: 'executed_file', uploadStatuses: ['executed'], statusOnUpload: 'executed', statusOnRemove: 'pending' },
        },

        stampDocumentDateNow(group) {
            const fields = config.statusDates[group];
            if (!fields) return;
            const changedAt = new Date();
            this.statusChangedAt[group] = changedAt.toISOString();
            this.documents[group][fields.date] = new Intl.DateTimeFormat('en-CA', {
                timeZone: config.timezone, year: 'numeric', month: '2-digit', day: '2-digit',
            }).format(changedAt);
        },

        clearDocumentDate(group) {
            const fields = config.statusDates[group];
            if (!fields) return;
            delete this.statusChangedAt[group];
            this.documents[group][fields.date] = '';
        },

        updateStatusDate(group, value) {
            const fields = config.statusDates[group];
            const previous = this.savedStatuses[group];
            const uploadRule = this.documentUploadDateRules[group];
            this.isDirty = true;
            delete this.statusChangedAt[group];

            if (value === fields.empty) {
                this.documents[group][fields.date] = '';
                return;
            }

            if (uploadRule && uploadRule.uploadStatuses.includes(value)) {
                const hasFile = Boolean(String(this.documents[group]?.[uploadRule.fileField] || '').trim());
                if (!hasFile) {
                    this.documents[group][fields.date] = '';
                    return;
                }
                if (value === previous.value && previous.date) {
                    this.documents[group][fields.date] = previous.date;
                    return;
                }
                this.stampDocumentDateNow(group);
                return;
            }

            if (value === previous.value) {
                this.documents[group][fields.date] = previous.date;
                return;
            }

            this.stampDocumentDateNow(group);
        },

        async openAdditionalDocumentDialog() {
            await this.requestSectionEdit('documents');
            const dialog = this.$refs.additionalDocumentDialog;
            if (this.editingSection !== 'documents' || this.isSectionLocked('documents') || dialog.open) return;

            this.newAdditionalDocument = { name: '', has_validity: false, has_document_number: false };
            this.additionalDocumentNameError = '';
            this.additionalDocumentSearch = '';
            this.additionalDocumentFeedback = '';
            this.additionalDocumentRemovalError = '';
            this.renamingAdditionalDocId = '';
            this.renameAdditionalDocValue = '';
            this.confirmingDeleteAdditionalDocId = '';
            this.selectedAdditionalDocumentIds = [];
            dialog.showModal();
        },

        get filteredAdditionalDocuments() {
            const q = this.additionalDocumentSearch.trim().toLowerCase();
            return (this.documents.additional_documents || []).filter((item) =>
                !q || (item.name || '').toLowerCase().includes(q) || (item.file_name || '').toLowerCase().includes(q)
            );
        },

        addAdditionalDocument() {
            if (this.editingSection !== 'documents' || this.isSectionLocked('documents')) return;
            const name = this.newAdditionalDocument.name.trim();
            if (!name) {
                this.additionalDocumentNameError = 'Enter a document name.';
                this.$refs.additionalDocumentName.focus();
                return;
            }

            const bytes = crypto.getRandomValues(new Uint8Array(16));
            const id = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
            this.documents.additional_documents.push({
                ...this.newAdditionalDocument, id, name, validity: '', document_number: '', file_name: '', _localOnly: true,
            });
            this.newAdditionalDocument = { name: '', has_validity: false, has_document_number: false };
            this.additionalDocumentNameError = '';
            this.additionalDocumentFeedback = `Added "${name}". Click Save Changes on the Documents section to save.`;
            this.isDirty = true;
        },

        startRenameAdditionalDocument(item) {
            this.confirmingDeleteAdditionalDocId = '';
            this.additionalDocumentRemovalError = '';
            this.renamingAdditionalDocId = item.id;
            this.renameAdditionalDocValue = item.name;
        },

        cancelRenameAdditionalDocument() {
            this.renamingAdditionalDocId = '';
            this.renameAdditionalDocValue = '';
        },

        saveRenameAdditionalDocument(item) {
            const next = this.renameAdditionalDocValue.trim();
            if (!next) return;
            const previous = item.name;
            item.name = next;
            this.isDirty = true;
            this.renamingAdditionalDocId = '';
            this.renameAdditionalDocValue = '';
            this.additionalDocumentFeedback = `Renamed "${previous}" to "${next}". Click Save Changes to persist.`;
        },

        openAdditionalDocumentRemovalDialog() {
            this.openAdditionalDocumentDialog();
        },

        async removeAdditionalDocuments() {
            await this.removeAdditionalDocumentIds([...this.selectedAdditionalDocumentIds]);
        },

        async removeAdditionalDocumentIds(rawIds) {
            const ids = [...new Set(rawIds.filter(Boolean))];
            if (this.isSubmitting || !ids.length) return;

            const byId = new Map((this.documents.additional_documents || []).map((doc) => [doc.id, doc]));
            const localIds = ids.filter((id) => byId.get(id)?._localOnly || !this.additionalDocumentRemovalUrl);
            const persistedIds = ids.filter((id) => !localIds.includes(id));

            this.additionalDocumentRemovalError = '';
            this.additionalDocumentFeedback = '';

            if (persistedIds.length && this.isDirty) {
                this.additionalDocumentRemovalError = 'Save or discard your unsaved changes before removing saved documents.';
                return;
            }

            if (localIds.length) {
                for (const id of localIds) {
                    const inputId = additionalDocumentFilePrefix + id;
                    this.revokeUploadedFile(inputId);
                    delete this.documentFileErrors[inputId];
                }
                this.documents.additional_documents = this.documents.additional_documents.filter((doc) => !localIds.includes(doc.id));
                this.selectedAdditionalDocumentIds = this.selectedAdditionalDocumentIds.filter((id) => !localIds.includes(id));
                this.confirmingDeleteAdditionalDocId = '';
                if (!persistedIds.length) {
                    this.additionalDocumentFeedback = localIds.length === 1 ? 'Removed 1 unsaved document.' : `Removed ${localIds.length} unsaved documents.`;
                    return;
                }
            }

            if (!persistedIds.length) return;

            const scope = this.isCompletedEntry ? 'all' : 'documents';
            this.isSubmitting = true;
            try {
                const response = await fetch(this.additionalDocumentRemovalUrl, {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: JSON.stringify({ ids: persistedIds, section_scope: scope, section_revision: this.sectionRevisions[scope] }),
                });
                const result = await response.json().catch(() => ({}));
                if (!response.ok || !Array.isArray(result.additional_documents)) {
                    this.additionalDocumentRemovalError = result.errors?.ids?.[0] || result.message || 'Unable to remove the selected documents. Try again.';
                    return;
                }

                for (const id of persistedIds) {
                    const inputId = additionalDocumentFilePrefix + id;
                    this.revokeUploadedFile(inputId);
                    delete this.documentFileErrors[inputId];
                }
                this.documents.additional_documents = result.additional_documents;
                this.selectedAdditionalDocumentIds = this.selectedAdditionalDocumentIds.filter((id) => !persistedIds.includes(id));
                this.confirmingDeleteAdditionalDocId = '';
                if (result.dealer_activity) this.dealerActivity = result.dealer_activity;
                this.sectionRevisions.documents = result.section_revisions.documents;
                if (scope === 'all') this.sectionRevisions.all = result.section_revisions.all;
                if (this.editSnapshot) this.editSnapshot = this.captureSectionSnapshot();
                this.additionalDocumentFeedback = persistedIds.length === 1
                    ? 'Removed 1 document.'
                    : `Removed ${persistedIds.length} documents.`;
            } catch {
                this.additionalDocumentRemovalError = 'Unable to remove the selected documents. Try again.';
            } finally {
                this.isSubmitting = false;
            }
        },

        onAdditionalDocumentFileSelected(item, event) {
            const input = event.target;
            if (!input.files.length) return;
            delete this.documentFileErrors[input.id];
            item.file_name = input.files[0].name;
            this.isDirty = true;
        },

        requireDealerInfoForBusinessPlan() {
            const input = document.getElementById('bp_final_file_input');
            if (input) input.value = '';
            this.documentFileErrors.bp_final_file_input = 'Please complete the required fields in Dealer Information before uploading the Business Plan.';
            this.openSections['dealer-information'] = true;
            this.validateDealerInformation();
            this.validationSummary = 'Please complete the required fields in Dealer Information before uploading the Business Plan.';
        },

        onDocumentFileSelected(group, fileField, event) {
            const files = event?.target?.files;
            if (!files || !files.length) return;
            if (group === 'business_plan' && !this.isDealerInfoComplete) {
                this.requireDealerInfoForBusinessPlan();
                return;
            }
            delete this.documentFileErrors[event.target.id];
            this.registerUploadedFile(event.target?.id, files[0]);
            this.documents[group][fileField] = files[0].name;
            this.isDirty = true;

            const fields = config.statusDates[group];
            const uploadRule = this.documentUploadDateRules[group];
            if (['business_plan', 'notice_of_award'].includes(group)) {
                this.documents[group][fields.status] = uploadRule.statusOnRemove;
                this.clearDocumentDate(group);
                return;
            }
            if (uploadRule?.statusOnUpload && uploadRule.fileField === fileField) {
                this.documents[group][fields.status] = uploadRule.statusOnUpload;
            }
            const currentStatus = String(this.documents[group]?.[fields?.status] || '');
            if (uploadRule && uploadRule.uploadStatuses.includes(currentStatus)) {
                this.stampDocumentDateNow(group);
            }
        },

        clearDocumentFile(group, fileField, inputId) {
            if (['business_plan', 'notice_of_award'].includes(group) && this.hasAnyPermitsDocumentUploaded) {
                return;
            }
            delete this.documentFileErrors[inputId];
            this.revokeUploadedFile(inputId);
            this.documents[group][fileField] = '';
            this.isDirty = true;

            const input = document.getElementById(inputId);
            if (input) {
                input.value = '';
                input.focus();
            }

            const fields = config.statusDates[group];
            const uploadRule = this.documentUploadDateRules[group];
            if (fields && uploadRule?.fileField === fileField) {
                this.documents[group][fields.status] = uploadRule.statusOnRemove;
                this.clearDocumentDate(group);
            }
        },

        formatDealerDate(value, month = 'long') {
            const date = parseIsoDate(value);
            return date ? formatDisplayDateUtc(date, month) : '';
        },

        describeDateRangeValidity(startDate, endDate, allowSameDay = false, noticeMonths = 2) {
            const start = parseIsoDate(startDate);
            const end = parseIsoDate(endDate);
            const today = parseIsoDate(this.todayDate);
            if (!start || !end || !today || end.utc < start.utc || (!allowSameDay && end.utc === start.utc)) {
                return { date: null, label: '—', state: 'undated' };
            }

            const date = String(endDate).trim();
            const days = (end.utc - today.utc) / 86400000;
            if (days < 0) return { date, label: 'Expired', state: 'expired' };

            let label = `${days} days left`;
            if (days === 0) label = 'Due today';
            else if (days === 1) label = '1 day left';
            else if (days >= 30) {
                const months = Number((days / 30).toFixed(1));
                label = `${months} ${months === 1 ? 'month' : 'months'} left`;
            }

            const withinWindow = noticeMonths === 2
                ? end.utc <= addMonthsUtc(today, noticeMonths).utc
                : today.utc >= addMonthsUtc(end, -noticeMonths).utc;
            const state = withinWindow ? 'expiring' : 'current';
            return { date, label, state };
        },

        statusDateDisplay(group) {
            const fields = config.statusDates[group];
            if (!fields) return '';

            const changedAtIso = this.statusChangedAt[group];
            if (changedAtIso) {
                const parsed = new Date(changedAtIso);
                if (!Number.isNaN(parsed.getTime())) {
                    return new Intl.DateTimeFormat('en-US', {
                        timeZone: config.timezone,
                        month: 'long',
                        day: 'numeric',
                        year: 'numeric',
                        hour: 'numeric',
                        minute: '2-digit',
                        hour12: true,
                    }).format(parsed);
                }
            }

            const rawDate = String(this.documents?.[group]?.[fields.date] || '').trim();
            if (!rawDate) return '';

            const dateOnly = parseIsoDate(rawDate);
            if (dateOnly) return formatDisplayDateUtc(dateOnly);

            const parsed = new Date(rawDate);
            if (!Number.isNaN(parsed.getTime())) {
                return new Intl.DateTimeFormat('en-US', {
                    timeZone: config.timezone,
                    month: 'long',
                    day: 'numeric',
                    year: 'numeric',
                    hour: 'numeric',
                    minute: '2-digit',
                    hour12: true,
                }).format(parsed);
            }

            return rawDate;
        },

        // ---- Completion & Stepper Status ----
        get hasDealerInfoActivity() {
            return [this.companyId, this.dealerName, this.facilityClassification, this.facilityType, this.facilityHub, this.remarks]
                .some(value => String(value).trim() !== '');
        },

        get hasDealerIdentity() {
            return Boolean(this.companyId) && this.dealerName.trim() !== '';
        },

        get isNewDealerMissingIdentity() {
            return !this.dealerApplicationId && !this.hasDealerIdentity;
        },

        get dealerIdentityAlertMessage() {
            if (!this.dealerIdentityAlertAction) return '';
            return this.dealerIdentityAlertAction === 'save'
                ? this.missingDealerIdentityMessage
                : 'Enter the dealer name and select a company in Dealer Information to start the other sections.';
        },

        get missingDealerIdentityMessage() {
            if (!this.companyId && !this.dealerName.trim()) {
                return 'Enter a dealer name and select a company in Dealer Information before saving this dealer.';
            }
            if (!this.companyId) {
                return 'Select a company in Dealer Information before saving this dealer.';
            }
            return 'Enter a dealer name in Dealer Information before saving this dealer.';
        },

        get hasCompleteFacilityHub() {
            return this.facilityHub.trim() !== '' || (this.recordStatus === 'completed' && this.savedFacilityHub.trim() === '');
        },

        get isDealerInfoComplete() {
            return (
                this.hasDealerIdentity &&
                this.facilityClassification.trim() !== '' &&
                this.facilityType.trim() !== '' &&
                this.hasCompleteFacilityHub
            );
        },

        savedFilePresent(fileName, inputId) {
            if (!String(fileName || '').trim()) return false;
            const file = this.uploadedFileRegistry[inputId];
            return file?.file instanceof File || file?.available !== false;
        },

        get hasBusinessPlanFile() {
            return this.savedFilePresent(this.documents.business_plan.final_plan_file, 'bp_final_file_input');
        },

        get hasNoticeOfAwardFile() {
            return this.savedFilePresent(this.documents.notice_of_award.award_file, 'noa_award_file_input');
        },

        get isBusinessPlanApproved() {
            return this.documents.business_plan.status === 'approved' && this.hasBusinessPlanFile;
        },

        get isNoticeOfAwardUnlocked() {
            return this.isBusinessPlanApproved;
        },

        get isNoticeOfAwardComplete() {
            const award = this.documents.notice_of_award;
            return award.status === 'signed_and_notarized' && this.hasNoticeOfAwardFile;
        },

        requiresNoticeOfAward(section) {
            if (section !== 'lease-details' && section !== 'project-plan-billing') return false;
            return !this.areRemainingDocumentsUnlocked || ['bp_final_file_input', 'noa_award_file_input'].some(id => {
                const file = this.uploadedFileRegistry[id];
                return file?.available !== true && !(file?.file instanceof File);
            });
        },

        get areRemainingDocumentsUnlocked() {
            return this.isNoticeOfAwardUnlocked && this.isNoticeOfAwardComplete;
        },

        requestDocumentConfirmationChange(group, event) {
            if (event.target.checked) {
                this.confirmDocument(group, true);
                return;
            }

            // Keep the saved confirmation in place until the warning is accepted.
            event.target.checked = true;
            if (!['business_plan', 'notice_of_award'].includes(group)) return;
            const dialog = this.$refs.documentConfirmationDialog;
            if (!dialog || dialog.open) return;
            this.pendingDocumentUnconfirmation = group;
            dialog.showModal();
        },

        cancelDocumentConfirmationRemoval() {
            this.pendingDocumentUnconfirmation = null;
            this.$refs.documentConfirmationDialog?.close();
        },

        acceptDocumentConfirmationRemoval() {
            const group = this.pendingDocumentUnconfirmation;
            if (!group) return;
            this.confirmDocument(group, false);
            this.pendingDocumentUnconfirmation = null;
            this.$refs.documentConfirmationDialog?.close();
        },

        confirmDocument(group, confirmed) {
            const rule = this.documentUploadDateRules[group];
            const inputId = group === 'business_plan' ? 'bp_final_file_input' : 'noa_award_file_input';
            if (!this.savedFilePresent(this.documents[group][rule.fileField], inputId) || (group === 'notice_of_award' && !this.isNoticeOfAwardUnlocked)) return;

            const noticeWasUnlocked = this.isNoticeOfAwardUnlocked;
            const remainingWereUnlocked = this.areRemainingDocumentsUnlocked;
            this.documents[group].status = confirmed ? rule.uploadStatuses[0] : rule.statusOnRemove;
            this.isDirty = true;
            if (confirmed) {
                this.stampDocumentDateNow(group);
                if (!remainingWereUnlocked && this.areRemainingDocumentsUnlocked) {
                    this.showToast('Remaining uploads unlocked', 'You can now upload the Secretary Certificate or Board Resolution.');
                } else if (!noticeWasUnlocked && this.isNoticeOfAwardUnlocked) {
                    this.showToast('Notice of Award ready to upload', 'Upload the signed Notice of Award.');
                }
            } else {
                this.clearDocumentDate(group);
            }
        },

        get hasSecretaryCertFile() {
            return String(this.documents?.secretary_certificate?.notarized_file || '').trim() !== '';
        },

        get isSecretaryCertComplete() {
            const sc = this.documents.secretary_certificate;
            return sc.notarization_status === 'notarized' && this.hasSecretaryCertFile
                && this.uploadedFileRegistry.sc_notarized_file_input?.available !== false;
        },

        get isOtherDocsDispatched() {
            return this.documents?.other_documents?.dispatched === 'yes';
        },

        get isDealerAgreementUnlocked() {
            return this.areRemainingDocumentsUnlocked && this.isSecretaryCertComplete
                && this.corporateDocumentsList.every(doc => doc.available) && this.isOtherDocsDispatched;
        },

        get isDealerAgreementExecuted() {
            const da = this.documents?.dealer_agreement || {};
            return da.status === 'executed' && String(da.executed_file || '').trim() !== '';
        },

        get hasDocumentsActivity() {
            const bp = this.documents?.business_plan || {};
            const award = this.documents.notice_of_award;
            const sc = this.documents?.secretary_certificate || {};
            const da = this.documents?.dealer_agreement || {};
            return (
                Boolean(bp.status) ||
                Boolean(bp.final_plan_file) ||
                Boolean(award.award_file) ||
                sc.notarization_status !== 'pending_notarization' ||
                Boolean(sc.notarized_file) ||
                this.isOtherDocsDispatched ||
                da.status !== 'pending' ||
                Boolean(da.executed_file) ||
                Boolean(this.documents.additional_documents?.length) ||
                this.corporateDocumentsList.some(doc => doc.available)
            );
        },

        get remainingDocumentMilestones() {
            const remaining = [];
            if (!this.isBusinessPlanApproved) remaining.push('Upload the Business Plan and confirm it is final and approved.');
            if (!this.isNoticeOfAwardComplete) remaining.push('Upload the Notice of Award and confirm it is signed and notarized.');
            if (!this.isSecretaryCertComplete) remaining.push('Upload the signed and notarized Secretary Certificate or Board Resolution.');
            const missing = this.corporateDocumentsList.filter(doc => !doc.available);
            if (missing.length) remaining.push('Waiting for ' + missing.map(doc => doc.title).join(', ') + '.');
            if (!this.isOtherDocsDispatched) remaining.push('Confirm submission of the requirements to the distributor.');
            if (!this.isDealerAgreementExecuted) remaining.push('Upload the executed Dealer Agreement.');
            return remaining;
        },

        get isDocumentsComplete() {
            return this.remainingDocumentMilestones.length === 0;
        },

        // ---- Section 3: Lease Details helpers & auto-calculations ----
        parseIsoDate(value) {
            const text = String(value || '').trim();
            const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(text);
            if (!match) {
                return null;
            }
            const year = Number(match[1]);
            const month = Number(match[2]);
            const day = Number(match[3]);
            const utc = Date.UTC(year, month - 1, day);
            const date = new Date(utc);
            if (
                date.getUTCFullYear() !== year
                || date.getUTCMonth() + 1 !== month
                || date.getUTCDate() !== day
            ) {
                return null;
            }
            return { year, month, day, utc };
        },

        get earliestLeaseEndDate() {
            const start = this.parseIsoDate(this.lease.start_date);
            if (!start) return null;
            const next = new Date(start.utc);
            next.setUTCDate(next.getUTCDate() + 1);
            return next.toISOString().slice(0, 10);
        },

        get canChooseLeaseEscalationDate() {
            const end = this.parseIsoDate(this.lease.end_date);
            return Boolean(end && this.earliestLeaseEndDate && this.lease.end_date >= this.earliestLeaseEndDate);
        },

        get projectDuration() {
            const start = this.parseIsoDate(this.projectPlan.start_date);
            const end = this.parseIsoDate(this.projectPlan.actual_end_date);
            const today = this.parseIsoDate(this.todayDate);
            if (!start || !today) return null;
            const plannedEnd = end && end.utc >= start.utc ? end : null;
            const deadlineDate = plannedEnd ? this.projectPlan.actual_end_date : this.effectiveProjectTargetDate;
            const deadline = plannedEnd ?? this.parseIsoDate(deadlineDate);
            const completed = Boolean(this.projectPlan.certificate_of_completion_file && this.isProjectPlanComplete);
            const certificate = this.uploadedFileRegistry.pp_certificate_of_completion_input;
            const uploadedAt = certificate?.uploaded_at_datetime && !certificate.isObjectUrl ? new Date(certificate.uploaded_at_datetime) : null;
            let completionDate = null;
            if (uploadedAt && !Number.isNaN(uploadedAt.getTime())) {
                const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', {
                    timeZone: config.timezone || 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit',
                }).formatToParts(uploadedAt).map(part => [part.type, part.value]));
                completionDate = this.parseIsoDate(`${parts.year}-${parts.month}-${parts.day}`);
            }
            const actualDuration = completionDate && completionDate.utc >= start.utc
                ? formatLeaseDuration(start, completionDate, { omitZeroYears: true }) : '—';
            const elapsedEnd = deadline && today.utc > deadline.utc ? deadline : today;
            const elapsed = elapsedEnd.utc <= start.utc ? '0 Days'
                : formatLeaseDuration(start, elapsedEnd, { omitZeroYears: true, inclusiveEnd: false });
            return {
                total: plannedEnd ? formatLeaseDuration(start, plannedEnd, { omitZeroYears: true }) : '—',
                elapsed: completed ? actualDuration : elapsed,
                label: completed ? 'Actual Project Completion' : 'Actual Project Duration',
                tone: completed ? 'is-remaining' : this.deadlineTone(deadlineDate),
            };
        },

        deadlineTone(value, warningMonths = 2) {
            const end = this.parseIsoDate(value);
            const today = this.parseIsoDate(this.todayDate);
            if (!end || !today) return 'is-pending';
            if (end.utc < today.utc) return 'is-expired';
            return end.utc < addMonthsUtc(today, warningMonths).utc ? 'is-warning' : 'is-remaining';
        },

        get leaseAgreedTermLabel() {
            const start = this.parseIsoDate(this.lease?.start_date);
            const end = this.parseIsoDate(this.lease?.end_date);
            if (!start || !end) {
                return 'Enter start & end dates';
            }
            if (end.utc <= start.utc) {
                return 'End date must follow start';
            }
            return formatLeaseDuration(start, end);
        },

        get leaseRemainingPeriodMeta() {
            return leaseRemainingPeriod(parseIsoDate(this.lease?.start_date), parseIsoDate(this.lease?.end_date), this.todayDate, 'Pending valid dates');
        },

        get leaseRemainingPeriodLabel() {
            return this.leaseRemainingPeriodMeta.label;
        },

        get leaseRemainingPeriodTone() {
            return this.leaseRemainingPeriodMeta.tone;
        },

        get leasePreterminationPeriod() {
            return preterminationPeriod(this.lease, this.todayDate);
        },

        get applicableLeaseEndDate() {
            return applicableLeaseEnd(this.pendingLeaseRenewal ? this.currentSignedTerm : this.lease);
        },

        get leaseEscalationForecast() {
            return computeLeaseEscalationForecast(this.lease, this.todayDate);
        },

        get leaseRenewalNoticeMeta() {
            const term = this.pendingLeaseRenewal ? this.currentSignedTerm : this.lease;
            return computeRenewalNotice(term?.start_date, this.applicableLeaseEndDate);
        },

        get leaseDecisionReviewMeta() {
            const term = this.pendingLeaseRenewal ? this.currentSignedTerm : this.lease;
            return computeRenewalNotice(term?.start_date, this.applicableLeaseEndDate, 12);
        },

        get leaseRentDisplay() {
            const rent = this.lease.monthly_rent;
            return rent == null || rent === '' ? '' : formatPhpCurrency(rent, '₱');
        },

        get leaseRateDisplay() {
            const rate = this.lease.annual_escalation;
            return rate == null || rate === '' ? '' : Number(rate) + '%';
        },

        formatLeasePhp(amount) {
            return formatPhpCurrency(amount, '₱');
        },

        scheduleEscalationForecastToast(fieldName) {
            clearTimeout(this.escalationToastTimer);
            const current = this.leaseEscalationForecast;
            if (!current.ready) {
                this.lastEscalationToastSignature = '';
                return;
            }
            const delay = ['monthly_rent', 'annual_escalation'].includes(fieldName) ? 450 : 120;
            this.escalationToastTimer = setTimeout(() => {
                const forecast = this.leaseEscalationForecast;
                if (!forecast.ready || forecast.signature === this.lastEscalationToastSignature) {
                    return;
                }
                this.lastEscalationToastSignature = forecast.signature;
                const yearCount = forecast.yearCount;
                const notice = this.leaseRenewalNoticeMeta;
                const summary = notice
                    ? `${yearCount}-year schedule calculated (${forecast.rateLabel} yearly). First lease reminder ${notice.dueMonthYear}.`
                    : `${yearCount}-year schedule calculated (${forecast.rateLabel} yearly).`;
                    this.showToast('Rent escalation forecast ready', summary, 'info');
            }, delay);
        },

        get leaseDecisionSummary() {
            const expiry = this.leaseRenewalNoticeMeta?.endDisplayDate;
            const months = this.lease.renewal_duration_months;
            const endDate = this.formatDealerDate(this.lease.renewal_end_date);
            switch (this.lease.renewal_intent) {
                case 'renew': return endDate ? `Renew until ${endDate}.` : `Renew for ${months} months.`;
                case 'extend': return endDate ? `Extend until ${endDate}.` : `Extend by ${months} months.`;
                case 'end': return `End at expiry on ${expiry}.`;
                default: return `Expiry: ${expiry}. Choose whether to renew, extend or end the lease.`;
            }
        },

        get leaseDecisionRemaining() {
            const term = this.pendingLeaseRenewal ? this.currentSignedTerm : this.lease;
            const start = this.parseIsoDate(term?.start_date);
            const end = this.parseIsoDate(this.applicableLeaseEndDate);
            const today = this.parseIsoDate(this.todayDate);
            if (!start || !end || !today || end.utc <= start.utc) return 'Unavailable';
            if (today.utc > end.utc) return 'Expired';
            return formatLeaseDuration(today.utc < start.utc ? start : today, end, { omitZeroYears: true, omitZeroMonths: true });
        },

        get leaseDecisionDealerNames() {
            const names = (this.lease.linked_dealers || []).map(dealer => dealer.name).filter(Boolean);
            return names.length ? names : [this.dealerName?.trim() || 'this dealer'];
        },

        get leaseDecisionDealers() {
            return this.leaseDecisionDealerNames.join(', ');
        },

        openLeaseDecision() {
            if (this.requiresNoticeOfAward('lease-details')) return;
            if (this.isDirty) {
                this.showToast('Unsaved changes', 'Save or discard your changes before recording a lease decision.', 'warning');
                return;
            }
            this.decisionDraft = {
                intent: this.lease.renewal_intent || '',
                duration: this.lease.renewal_duration_months || '',
                startDate: '',
                endDate: this.lease.renewal_end_date || '',
                contract: null,
                error: '',
                confirmed: false,
            };
            const contractInput = document.getElementById('lease_renewal_contract');
            if (contractInput) contractInput.value = '';
            if (!this.decisionDraft.endDate && this.decisionDraft.duration) this.syncLeaseDecisionEndDate();
            document.getElementById('leaseDecisionDialog')?.showModal();
        },

        syncLeaseDecisionEndDate() {
            this.decisionDraft.confirmed = false;
            const expiry = this.parseIsoDate(this.applicableLeaseEndDate);
            const months = Number(this.decisionDraft.duration);
            const end = expiry && Number.isInteger(months) && months > 0 && months <= 95700
                ? addMonthsUtc(expiry, months) : null;
            this.decisionDraft.endDate = end && end.year <= 9999
                ? new Date(end.utc).toISOString().slice(0, 10) : '';
            this.decisionDraft.error = '';
        },

        syncLeaseDecisionMonths() {
            this.decisionDraft.confirmed = false;
            const expiry = this.parseIsoDate(this.applicableLeaseEndDate);
            const end = this.parseIsoDate(this.decisionDraft.endDate);
            const months = expiry && end ? (end.year - expiry.year) * 12 + end.month - expiry.month : 0;
            this.decisionDraft.duration = months > 0 && addMonthsUtc(expiry, months).utc === end.utc ? String(months) : '';
            this.decisionDraft.error = '';
        },

        async saveLeaseDecision() {
            const { intent, duration, startDate, endDate, contract } = this.decisionDraft;
            if (!intent || !this.decisionDraft.confirmed || this.isSubmitting || this.isDirty) return;
            const expiry = this.parseIsoDate(this.applicableLeaseEndDate);
            const proposedEnd = this.parseIsoDate(endDate);
            if (intent !== 'end' && (!expiry || !proposedEnd || proposedEnd.utc <= expiry.utc)) {
                this.decisionDraft.error = 'Choose an end date after the current lease expiry.';
                document.getElementById('lease_renewal_end_date').focus();
                return;
            }
            if (intent === 'renew') {
                const proposedStart = this.parseIsoDate(startDate);
                if (!proposedStart || proposedStart.utc >= proposedEnd.utc || !(contract instanceof File)) {
                    this.decisionDraft.error = 'Upload a new lease contract and enter a start date before the new end date.';
                    return;
                }
            }
            this.decisionDraft.error = '';
            const decision = { renewal_intent: intent, renewal_duration_months: intent === 'extend' ? duration : '', renewal_end_date: intent === 'end' ? '' : endDate,
                lease_revision: this.lease.lease_revision, shared_lease_confirmed: true,
                ...(intent === 'renew' ? { start_date: startDate, end_date: endDate, lease_contract_file: contract.name } : {}) };
            if (await this.submitSection('progress', 'lease-details', decision, intent === 'renew' ? contract : null)) {
                document.getElementById('leaseDecisionDialog')?.close();
                this.showToast('Lease decision saved', this.leaseDecisionSummary, 'success');
            } else {
                this.decisionDraft.error = this.leaseErrors.renewal_intent || this.leaseErrors.renewal_duration_months || this.leaseErrors.renewal_end_date
                    || 'Could not save. Check the form for errors and try again.';
            }
        },

        openLeaseTermsDialog() {
            const dialog = document.getElementById('leaseTermsSummaryDialog');
            if (dialog && typeof dialog.showModal === 'function' && !dialog.open) {
                dialog.showModal();
            }
        },

        get hasLeaseActivity() {
            const lease = this.lease || {};
            return Object.values(lease).some((val) => String(val || '').trim() !== '');
        },

        get remainingLeaseMilestones() {
            const lease = this.lease || {};
            const remaining = [];
            if (this.propertyTenure !== 'owned' && !String(lease.lease_contract_file || '').trim()) {
                remaining.push('Attach the Lease Contract PDF.');
            }
            if (!String(lease.tax_declaration_file || '').trim()) {
                remaining.push('Attach the Tax Declaration PDF.');
            }
            if (!String(lease.rpt_file || '').trim()) {
                remaining.push('Attach the Real Property Tax receipt.');
            }
            const lotArea = Number(lease.lot_area);
            if (
                !String(lease.site_address || '').trim()
                || !String(lease.city || '').trim()
                || !String(lease.region || '').trim()
                || !Number.isFinite(lotArea)
                || lotArea <= 0
            ) {
                remaining.push('Complete site address, lot area, city and region.');
            }
            const start = this.parseIsoDate(lease.start_date);
            const end = this.parseIsoDate(lease.end_date);
            const rent = Number(lease.monthly_rent);
            if (this.propertyTenure !== 'owned' && (!start || !end || end.utc <= start.utc || !Number.isFinite(rent) || rent <= 0)) {
                remaining.push('Enter valid lease start/end dates and starting monthly rent.');
            }
            return remaining;
        },

        get isLeaseDetailsComplete() {
            return this.remainingLeaseMilestones.length === 0;
        },

        get isLeaseDetailsSavedComplete() {
            return this.isLeaseDetailsComplete && (this.readOnlyDnd || (this.savedCompleteSections.includes('lease-details') && !this.leaseBeforeSelection));
        },

        // ---- Section 4: Project Plan helpers & completion ----
        get effectiveProjectTargetDate() {
            const revised = String(this.projectPlan?.revised_target_date || '').trim();
            if (revised) return revised;
            return String(this.projectPlan?.target_completion_date || '').trim();
        },

        get isProjectPlanOverdue() {
            const status = this.projectPlan?.project_status || '';
            if (status === 'completed' || status === 'turned_over' || String(this.projectPlan?.actual_end_date || '').trim() !== '') {
                return false;
            }
            const target = this.parseIsoDate(this.effectiveProjectTargetDate);
            const today = this.parseIsoDate(this.todayDate);
            return Boolean(target && today && today.utc > target.utc);
        },

        get hasProjectPlanActivity() {
            const pp = this.projectPlan || {};
            if (pp.soas?.some(soaHasDetails)) return true;
            const scalarKeys = [
                'project_type', 'retention_percentage', 'project_status', 'start_date', 'target_completion_date',
                'revised_target_date', 'target_revision_reason', 'actual_end_date', 'turnover_date',
                'ocular_inspection_status', 'ocular_inspection_report_file',
                'architectural_approval_status', 'final_architectural_plan_file',
                'bid_comparison_file', 'building_permit_number', 'building_permit_date',
                'building_permit_file', 'occupancy_permit_number', 'occupancy_permit_date',
                'occupancy_permit_file', 'certificate_of_completion_file',
            ];
            if (scalarKeys.some((k) => String(pp[k] || '').trim() !== '')) {
                return true;
            }
            if (pp.punch_list_resolved) {
                return true;
            }
            if ((pp.contractors || []).some((c) => c.name || c.bid_comparison_file || String(c.bid_comparison ?? '') || c.awarded === 'yes' || c.award_reason || String(c.total_contract_cost ?? '') || c.proposal_file || c.inspection_report_file)) {
                return true;
            }
            return Object.values(pp.disciplines || {}).some((d) => d.status !== 'pending' || Boolean(d.plan_file));
        },

        get isOcularInspectionCompleted() {
            return Boolean(this.projectPlan.ocular_inspection_report_file)
                && ['completed', 'completed_gateway', 'completed_architect'].includes(this.projectPlan.ocular_inspection_status);
        },

        confirmOcularInspection(checked, completedStatus) {
            const status = checked && this.projectPlan.ocular_inspection_report_file ? completedStatus : 'pending';
            this.projectPlan.ocular_inspection_status = status;
            this.onProjectPlanFieldChange('ocular_inspection_status', status);
        },

        get isArchitecturalDesignApproved() {
            return Boolean(this.projectPlan.final_architectural_plan_file)
                && ['approved', 'approved_gateway', 'approved_distributor', 'approved_both'].includes(this.projectPlan.architectural_approval_status);
        },

        get remainingProjectPlanMilestones() {
            const pp = this.projectPlan || {};
            const isRenovation = pp.project_type === 'renovation';
            const remaining = [];
            if (!pp.project_type) remaining.push('Select Project Type.');
            if (pp.revised_target_date && !pp.target_revision_reason?.trim()) remaining.push('Enter the target revision reason.');
            if (!this.parseIsoDate(pp.turnover_date) || !this.parseIsoDate(pp.actual_end_date)
                || pp.turnover_date < pp.actual_end_date || !pp.punch_list_resolved) {
                remaining.push('Record Project End Date, resolve the punch list, and enter Project Turnover Date.');
            }
            if (!isRenovation && (!this.isOcularInspectionCompleted || !pp.ocular_inspection_report_file)) {
                remaining.push('Record completed initial ocular inspection and upload the inspection report.');
            }
            if (!isRenovation && (!this.isArchitecturalDesignApproved || !pp.final_architectural_plan_file)) {
                remaining.push('Record architectural design approval and upload final plans.');
            }
            if (!this.hasCompleteBidAward) {
                remaining.push('Complete each contractor’s bidding details, select one award, and enter the Total Project Cost. Upload the Bid Comparison Report for multiple bidders.');
            }
            if (!isRenovation) {
                remaining.push(...Object.values(this.projectPermitErrors(['building'])));
                if (this.missingEngineeringPlans.length) {
                    remaining.push('Upload the remaining engineering plans.');
                }
                if (!pp.certificate_of_completion_file) {
                    remaining.push('Upload the Certificate of Completion.');
                }
            }
            if (this.soaRowIssues.length) {
                remaining.push('Complete the required fields and payment details for each SOA.');
            }
            if (this.soaBillingError) {
                remaining.push(this.soaBillingError);
            }
            if (this.contractCostCents !== null && this.soaTotals.remaining !== 0) {
                remaining.push('Pay the remaining project balance.');
            }
            if (this.retentionCents > 0 && !pp.soas.some(row => row.is_retention)) {
                remaining.push('Complete the Final SOA.');
            }
            return remaining;
        },

        get isProjectPlanComplete() {
            return this.remainingProjectPlanMilestones.length === 0;
        },

        get completedCount() {
            let count = 0;
            if (this.isDealerInfoComplete) count += 1;
            if (this.isDocumentsComplete) count += 1;
            if (this.isLeaseDetailsSavedComplete) count += 1;
            if (this.isProjectPlanComplete) count += 1;
            return count;
        },

        get completionPercent() {
            if (!this.steps.length) {
                return 0;
            }
            const progress = Math.round((this.completedCount / this.steps.length) * 100);
            return Math.min(progress, this.recordStatus === 'completed' ? 100 : 99);
        },

        get activeStepIndex() {
            const idx = this.steps.findIndex((step) => step.id === this.activeStepId);
            return idx >= 0 ? idx : 0;
        },

        get activeStepLabel() {
            return this.steps[this.activeStepIndex]?.label || 'Dealer Information';
        },

        companyByName(name) {
            return companyIndex(this.companies).names.get(name.trim().toLowerCase());
        },

        get selectedCompany() {
            return companyIndex(this.companies).ids.get(String(this.companyId))
                ?? (this.selectedInactiveCompany?.id === this.companyId ? this.selectedInactiveCompany : null);
        },

        get selectedCompanyAddress() {
            return this.selectedCompany?.address || '';
        },

        get filteredCompanies() {
            const term = this.companyQuery.trim().toLowerCase();
            if (!term) {
                return this.companies;
            }
            return companyIndex(this.companies).rows.filter(row => row.name.includes(term)).map(row => row.company);
        },

        get hasExactCompanyMatch() {
            const term = this.companyQuery.trim().toLowerCase();
            if (!term) {
                return true;
            }
            return Boolean(this.companyByName(term));
        },

        get hasAnyPermitsDocumentUploaded() {
            return this.corporateDocumentsList
                .filter((doc) => doc.owner === 'Permits & Licenses')
                .some((doc) => doc.available);
        },

        get hasAllPermitsDocumentsUploaded() {
            const permitsDocs = this.corporateDocumentsList.filter((doc) => doc.owner === 'Permits & Licenses');
            return permitsDocs.length > 0 && permitsDocs.every((doc) => doc.available);
        },

        get corporateDocumentsList() {
            const required = [
                { type: 'financial_statement', title: 'Financial Statement', owner: 'BIR' },
                { type: 'vat_2303', title: this.readOnlyDnd ? 'VAT Registration (Form 2303)' : 'VAT Registration (2303)', owner: 'Permits & Licenses' },
                { type: 'sec_registration', title: 'SEC Registration', owner: 'Permits & Licenses' },
                { type: 'gis', title: this.readOnlyDnd ? 'General Information Sheet (GIS)' : 'General Information Sheet', owner: 'Permits & Licenses' },
            ];
            const uploaded = this.companyDocumentsByCompany[this.companyId] || [];

            return required.map((req) => {
                const match = uploaded.find(
                    (doc) => doc.type === req.type || doc.title === req.title
                );

                if (match && match.available) {
                    return {
                        ...match,
                        type: match.type || req.type,
                        title: this.readOnlyDnd ? match.title : req.title,
                        owner: match.owner || req.owner,
                    };
                }

                return {
                    id: `pending-${req.type}`,
                    type: req.type,
                    title: req.title,
                    subtitle: `Maintained by ${req.owner} · Waiting for upload`,
                    file_name: '',
                    owner: req.owner,
                    updated_at: null,
                    available: false,
                    download_url: null,
                };
            });
        },

        getStepStatus(stepId) {
            if (!this.readOnlyDnd) {
                // Selection controls the highlight. Progress reflects the same evidence as the panel badge.
                const sections = {
                    'dealer-information': ['isDealerInfoComplete', 'hasDealerInfoActivity'],
                    documents: ['isDocumentsComplete', 'hasDocumentsActivity'],
                    'lease-details': ['isLeaseDetailsSavedComplete', 'hasLeaseActivity'],
                    'project-plan-billing': ['isProjectPlanComplete', 'hasProjectPlanActivity'],
                };
                const [complete, started] = sections[stepId] || [];
                return this[complete] ? 'completed' : (this[started] ? 'incomplete' : 'pending');
            }

            if (stepId === 'dealer-information') {
                if (this.isDealerInfoComplete) return 'completed';
                if (this.dealerInfoVisited) return 'incomplete';
                return this.activeStepId === stepId ? 'active' : 'pending';
            }

            if (stepId === 'documents') {
                if (this.isDocumentsComplete) return 'completed';
                if (this.documentsVisited || this.hasDocumentsActivity || this.activeStepId === stepId) {
                    return 'incomplete';
                }
                return this.activeStepId === stepId ? 'active' : 'pending';
            }

            if (stepId === 'lease-details') {
                if (this.isLeaseDetailsComplete) return 'completed';
                if (this.leaseVisited || this.hasLeaseActivity) {
                    return 'incomplete';
                }
                return this.activeStepId === stepId ? 'active' : 'pending';
            }

            if (stepId === 'project-plan-billing') {
                if (this.isProjectPlanComplete) return 'completed';
                if (this.projectPlanVisited || this.hasProjectPlanActivity) {
                    return 'incomplete';
                }
                return this.activeStepId === stepId ? 'active' : 'pending';
            }

            return this.activeStepId === stepId ? 'active' : 'pending';
        },

        stepButtonClasses(stepId) {
            const status = this.getStepStatus(stepId);
            const isActive = this.activeStepId === stepId;

            return {
                'is-completed': status === 'completed',
                'is-incomplete': status === 'incomplete',
                'is-active': status === 'active',
                'is-pending': status === 'pending',
                'is-current-ring': isActive && (status === 'completed' || status === 'incomplete'),
            };
        },

        stepConnectorClasses(stepId) {
            const status = this.getStepStatus(stepId);
            return {
                'is-completed': status === 'completed',
                'is-active': status === 'active',
                'is-incomplete': status === 'incomplete',
            };
        },

        sectionPanelClasses(stepId) {
            const status = this.getStepStatus(stepId);
            const isActive = this.activeStepId === stepId;
            const tracked = this.steps.some(step => step.id === stepId);

            return {
                'is-active-section': this.readOnlyDnd && isActive,
                'is-selected': !this.readOnlyDnd && isActive,
                'is-completed-section': tracked && status === 'completed',
                'is-incomplete-section': tracked && status === 'incomplete',
            };
        },

        getStepChecklist(stepId) {
            if (stepId === 'dealer-information') {
                return [
                    { label: 'Company Name', completed: this.companyName.trim() !== '', focusSelector: '#company_name_search', focusField: true },
                    { label: 'Dealer Name', completed: this.dealerName.trim() !== '', focusSelector: '#dealer_name', focusField: true },
                    { label: 'Facility Classification', completed: this.facilityClassification.trim() !== '', focusSelector: '#facility_classification', focusField: true },
                    { label: 'Facility Type', completed: this.facilityType.trim() !== '', focusSelector: '#facility_type', focusField: true },
                    { label: 'Facility Hub', completed: this.hasCompleteFacilityHub, focusSelector: this.readOnlyDnd ? '#bir_ro_facility_hub' : '#facility_hub', focusField: true },
                ];
            }

            if (stepId === 'documents') {
                return [
                    {
                        label: 'Business Plan',
                        completed: this.isBusinessPlanApproved,
                        highlightSelector: 'section[aria-labelledby="part-a-business-plan"] .dd-part-box',
                    },
                    {
                        label: 'Notice of Award',
                        completed: this.isNoticeOfAwardComplete,
                        highlightSelector: 'section[aria-labelledby="part-b-notice-of-award"] .dd-part-box',
                    },
                    {
                        label: this.readOnlyDnd ? 'Secretary Certificate' : 'Secretary Certificate or Board Resolution',
                        completed: this.isSecretaryCertComplete,
                        highlightSelector: 'section[aria-labelledby="part-c-secretary-certificate"] .dd-part-box',
                    },
                    ...this.corporateDocumentsList.map(doc => ({
                        label: doc.title,
                        completed: doc.available,
                        highlightSelector: this.readOnlyDnd
                            ? 'section[aria-labelledby="part-d-other-documents"]'
                            : `#part-d-other-documents [data-corporate-doc="${doc.type}"]`,
                    })),
                    {
                        label: this.readOnlyDnd ? 'Corporate Documents Dispatched' : 'Requirement Submission to Distributor',
                        completed: this.isOtherDocsDispatched,
                        highlightSelector: this.readOnlyDnd
                            ? 'section[aria-labelledby="part-d-other-documents"] .dd-dispatch-bar'
                            : '#part-e-dispatch .dd-dispatch-bar',
                    },
                    {
                        label: 'Dealer Agreement',
                        completed: this.isDealerAgreementExecuted,
                        highlightSelector: 'section[aria-labelledby="part-e-dealer-agreement"] .dd-part-box',
                    },
                ];
            }

            if (stepId === 'lease-details') {
                const lease = this.lease || {};
                const lotArea = Number(lease.lot_area);
                const siteLocationDone = Boolean(
                    String(lease.site_address || '').trim()
                    && String(lease.city || '').trim()
                    && String(lease.region || '').trim()
                    && Number.isFinite(lotArea)
                    && lotArea > 0
                );
                const start = this.parseIsoDate(lease.start_date);
                const end = this.parseIsoDate(lease.end_date);
                const rent = Number(lease.monthly_rent);
                const leaseTermsDone = Boolean(start && end && end.utc > start.utc && Number.isFinite(rent) && rent > 0);

                return [
                    ...(this.propertyTenure === 'owned' ? [] : [{
                        label: 'Lease Contract PDF',
                        completed: Boolean(String(lease.lease_contract_file || '').trim()),
                        focusSelector: '#lease_contract_file_input',
                    }]),
                    {
                        label: 'Tax Declaration PDF',
                        completed: Boolean(String(lease.tax_declaration_file || '').trim()),
                        focusSelector: '#tax_declaration_file_input',
                    },
                    {
                        label: 'Real Property Tax Receipt',
                        completed: Boolean(String(lease.rpt_file || '').trim()),
                        focusSelector: '#rpt_file_input',
                    },
                    {
                        label: 'Site Address, Lot Area, City & Region',
                        completed: siteLocationDone,
                        highlightSelector: 'section[aria-labelledby="lease-site-details-heading"] .dd-form-grid',
                        focusSelector: '#lease_site_address',
                        focusField: true,
                    },
                    ...(this.propertyTenure === 'owned' ? [] : [{
                        label: 'Lease Start/End Dates & Monthly Rent',
                        completed: leaseTermsDone,
                        highlightSelector: 'section[aria-labelledby="lease-commercial-terms-heading"] .dd-part-box',
                    }]),
                ];
            }

            if (stepId === 'project-plan-billing') {
                const pp = this.projectPlan || {};
                const contractors = pp.contractors || [];
                return [
                    {
                        label: 'Project Type',
                        completed: Boolean(pp.project_type),
                        focusSelector: '#pp_project_type',
                        focusField: true,
                    },
                    {
                        label: 'End Date, Punch List & Turnover Date',
                        completed: Boolean(
                            this.parseIsoDate(pp.turnover_date)
                            && this.parseIsoDate(pp.actual_end_date)
                            && pp.turnover_date >= pp.actual_end_date
                            && pp.punch_list_resolved
                        ),
                        highlightSelector: pp.actual_end_date ? '#pp-turnover' : '#pp-timeline',
                    },
                    {
                        label: 'Initial Ocular Inspection & Report',
                        completed: Boolean(this.isOcularInspectionCompleted && pp.ocular_inspection_report_file),
                        focusSelector: '#pp_ocular_inspection_report_input',
                        preferPartBox: true,
                    },
                    {
                        label: 'Architectural Approval & Final Plans',
                        completed: Boolean(this.isArchitecturalDesignApproved && pp.final_architectural_plan_file),
                        focusSelector: '#pp_final_architectural_plan_input',
                        preferPartBox: true,
                    },
                    {
                        label: 'Awarded Contractor & Bid Documents',
                        completed: this.hasCompleteBidAward,
                        highlightSelector: '#pp-contractors .dd-escalation-card',
                    },
                    {
                        label: 'Building Permit & File',
                        completed: Boolean(pp.building_permit_number && this.parseIsoDate(pp.building_permit_date) && pp.building_permit_file),
                        highlightSelector: '#pp-permits-disciplines .dd-part-box',
                    },
                    {
                        label: 'Engineering Disciplines & Plans',
                        completed: this.missingEngineeringPlans.length === 0,
                        focusSelector: `#pp_discipline_${this.missingEngineeringPlans[0] || 'mechanical'}_file`,
                        preferPartBox: true,
                    },
                    {
                        label: 'Certificate of Completion',
                        completed: Boolean(pp.certificate_of_completion_file),
                        focusSelector: this.canUploadCompletionCertificate
                            ? '#pp_certificate_of_completion_input'
                            : '#pp_punch_list_resolved',
                        preferPartBox: true,
                    },
                    {
                        label: 'SOA Payment Vouchers',
                        completed: !this.soaRowIssues.some(issue => issue.field === 'voucher'),
                        highlightSelector: 'section[aria-labelledby="pp-soas-heading"]',
                    },
                ];
            }

            return [];
        },

        get hoveredIncompleteChecklist() {
            if (!this.hoveredIncompleteStepId || this.getStepStatus(this.hoveredIncompleteStepId) !== 'incomplete') {
                return [];
            }
            return this.getStepChecklist(this.hoveredIncompleteStepId);
        },

        get hoveredIncompleteStepLabel() {
            const step = this.steps.find((item) => item.id === this.hoveredIncompleteStepId);
            return step?.label || '';
        },

        get hoveredIncompleteLackingCount() {
            return this.hoveredIncompleteChecklist.filter((item) => !item.completed).length;
        },

        showIncompleteChecklist(stepId, triggerEl) {
            if (this.incompletePopoverHideTimer) {
                clearTimeout(this.incompletePopoverHideTimer);
                this.incompletePopoverHideTimer = null;
            }

            if (this.getStepStatus(stepId) !== 'incomplete') {
                this.hoveredIncompleteStepId = null;
                return;
            }

            const items = this.getStepChecklist(stepId);
            if (!items.length) {
                this.hoveredIncompleteStepId = null;
                return;
            }

            this.hoveredIncompleteStepId = stepId;

            const navEl = this.$refs.stickyStepperNav;
            if (navEl && triggerEl) {
                const navRect = navEl.getBoundingClientRect();
                const btnRect = triggerEl.getBoundingClientRect();
                const popoverWidth = Math.min(320, Math.max(220, navRect.width - 24));
                const rawLeft = (btnRect.left - navRect.left) + (btnRect.width / 2) - (popoverWidth / 2);
                const maxLeft = Math.max(12, navRect.width - popoverWidth - 12);
                const clampedLeft = Math.min(Math.max(12, rawLeft), maxLeft);
                const top = Math.round(btnRect.bottom - navRect.top + 6);
                this.incompletePopoverStyle = `left: ${Math.round(clampedLeft)}px; top: ${top}px; width: ${Math.round(popoverWidth)}px;`;
            }
        },

        keepIncompleteChecklistOpen() {
            if (this.incompletePopoverHideTimer) {
                clearTimeout(this.incompletePopoverHideTimer);
                this.incompletePopoverHideTimer = null;
            }
        },

        scheduleHideIncompleteChecklist() {
            if (this.incompletePopoverHideTimer) {
                clearTimeout(this.incompletePopoverHideTimer);
            }
            this.incompletePopoverHideTimer = setTimeout(() => {
                this.hoveredIncompleteStepId = null;
                this.incompletePopoverHideTimer = null;
            }, 120);
        },

        hideIncompleteChecklist() {
            if (this.incompletePopoverHideTimer) {
                clearTimeout(this.incompletePopoverHideTimer);
                this.incompletePopoverHideTimer = null;
            }
            this.hoveredIncompleteStepId = null;
        },

        focusChecklistTarget(stepId, item) {
            this.hideIncompleteChecklist();
            if (!stepId || !item) {
                return;
            }

            if (this.activeStepId === 'dealer-information' && stepId !== 'dealer-information' && !this.isDealerInfoComplete) {
                this.dealerInfoVisited = true;
            }
            if (this.activeStepId === 'documents' && stepId !== 'documents' && !this.isDocumentsComplete) {
                this.documentsVisited = true;
            }
            if (this.activeStepId === 'lease-details' && stepId !== 'lease-details' && !this.isLeaseDetailsComplete) {
                this.leaseVisited = true;
            }
            if (this.activeStepId === 'project-plan-billing' && stepId !== 'project-plan-billing' && !this.isProjectPlanComplete) {
                this.projectPlanVisited = true;
            }

            this.activeStepId = stepId;
            this.mountSection(stepId);
            this.openSections[stepId] = true;

            this.$nextTick(() => {
                const focusEl = item.focusSelector ? document.querySelector(item.focusSelector) : null;
                const highlightEl = (item.highlightSelector ? document.querySelector(item.highlightSelector) : null)
                    || (item.preferPartBox ? focusEl?.closest('.dd-part-box') : null)
                    || focusEl?.closest('.dd-dropzone, .dd-part-box, .ui-field, .dd-part')
                    || focusEl;

                if (!highlightEl) {
                    return;
                }

                this.isProgrammaticScroll = true;
                clearTimeout(this.scrollTimer);

                const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                highlightEl.scrollIntoView({
                    behavior: prefersReducedMotion ? 'auto' : 'smooth',
                    block: 'center',
                });

                if (item.focusField && focusEl && !focusEl.disabled && typeof focusEl.focus === 'function') {
                    focusEl.focus({ preventScroll: true });
                } else {
                    if (!highlightEl.hasAttribute('tabindex')) {
                        highlightEl.setAttribute('tabindex', '-1');
                    }
                    highlightEl.focus({ preventScroll: true });
                }

                if (this.jumpHighlightEl) {
                    this.jumpHighlightEl.classList.remove('dd-jump-highlight', 'dd-jump-highlight-incomplete', 'dd-jump-highlight-completed');
                }
                if (this.jumpHighlightTimer) {
                    clearTimeout(this.jumpHighlightTimer);
                }

                void highlightEl.offsetWidth;
                const toneClass = item.completed ? 'dd-jump-highlight-completed' : 'dd-jump-highlight-incomplete';
                highlightEl.classList.add('dd-jump-highlight', toneClass);
                this.jumpHighlightEl = highlightEl;

                this.jumpHighlightTimer = setTimeout(() => {
                    highlightEl.classList.remove('dd-jump-highlight', 'dd-jump-highlight-incomplete', 'dd-jump-highlight-completed');
                    if (this.jumpHighlightEl === highlightEl) {
                        this.jumpHighlightEl = null;
                    }
                    this.jumpHighlightTimer = null;
                }, 3050);

                this.scrollTimer = setTimeout(() => {
                    this.isProgrammaticScroll = false;
                }, 650);
            });
        },

        async navigateToStep(stepId, expand = true) {
            this.hideIncompleteChecklist();
            const step = this.steps.find((item) => item.id === stepId);
            if (!step) {
                return;
            }

            if (this.activeStepId === 'dealer-information' && stepId !== 'dealer-information' && !this.isDealerInfoComplete) {
                this.dealerInfoVisited = true;
            }
            if (this.activeStepId === 'documents' && stepId !== 'documents' && !this.isDocumentsComplete) {
                this.documentsVisited = true;
            }
            if (this.activeStepId === 'lease-details' && stepId !== 'lease-details' && !this.isLeaseDetailsComplete) {
                this.leaseVisited = true;
            }
            if (this.activeStepId === 'project-plan-billing' && stepId !== 'project-plan-billing' && !this.isProjectPlanComplete) {
                this.projectPlanVisited = true;
            }

            this.activeStepId = stepId;
            this.mountSection(stepId);
            const panel = typeof document !== 'undefined' ? document.getElementById(step.anchor) : null;
            if (this.readOnlyDnd && expand) this.openSections[stepId] = true;
            if (!panel) return;
            await this.$nextTick();
            const clearance = Math.ceil(this.$refs.stickyStepperWrap.getBoundingClientRect().height) + 8;
            panel.style.scrollMarginTop = `${clearance}px`;
            this.isProgrammaticScroll = true;
            clearTimeout(this.scrollTimer);
            const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            panel.scrollIntoView({ block: 'start', behavior: reduceMotion ? 'instant' : 'smooth' });
            this.scrollTimer = setTimeout(() => { this.isProgrammaticScroll = false; }, 650);
        },

        setupScrollTracking() {
            const updateStickyState = () => {
                const wrap = this.$refs.stickyStepperWrap;
                if (wrap) {
                    this.isStepperStuck = wrap.getBoundingClientRect().top <= 14;
                }

                if (this.isProgrammaticScroll) {
                    return;
                }

                const sections = Array.from(this.$root.querySelectorAll('[data-dd-section]'));
                if (!sections.length) {
                    return;
                }

                const stepperHeight = wrap ? wrap.getBoundingClientRect().height : 92;
                const threshold = stepperHeight + 38;
                let currentId = sections[0].dataset.ddSection;

                for (const section of sections) {
                    const rect = section.getBoundingClientRect();
                    if (rect.top <= threshold) {
                        currentId = section.dataset.ddSection;
                    }
                }

                const nearBottom = window.scrollY > 0 && window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 24;
                if (nearBottom) {
                    currentId = sections[sections.length - 1].dataset.ddSection;
                }

                if (currentId && currentId !== this.activeStepId) {
                    if (this.activeStepId === 'dealer-information' && !this.isDealerInfoComplete) {
                        this.dealerInfoVisited = true;
                    }
                    if (this.activeStepId === 'documents' && !this.isDocumentsComplete) {
                        this.documentsVisited = true;
                    }
                    if (this.activeStepId === 'lease-details' && !this.isLeaseDetailsComplete) {
                        this.leaseVisited = true;
                    }
                    if (this.activeStepId === 'project-plan-billing' && !this.isProjectPlanComplete) {
                        this.projectPlanVisited = true;
                    }
                    this.activeStepId = currentId;
                }
            };

            window.addEventListener('scroll', updateStickyState, { passive: true });
            window.addEventListener('resize', updateStickyState, { passive: true });
            updateStickyState();
        },

        // ---- Dealer Information handlers ----
        onFieldChange(fieldName, value) {
            this.isDirty = true;
            if (String(value || '').trim() !== '' || fieldName === 'remarks') {
                this.errors[fieldName] = '';
                this.refreshValidationSummary();
            }
        },

        openFacilityOptionDialog(field, label, model) {
            this.facilityOptionField = field;
            this.facilityOptionModel = model;
            this.facilityOptionLabel = label;
            this.facilityOptionTitle = `Manage ${label}`;
            this.facilityOptionSearch = '';
            this.facilityOptionFeedback = '';
            this.renamingFacilityOption = '';
            this.renameFacilityOptionValue = '';
            this.confirmingDeleteFacilityOption = '';
            this.selectedFacilityOptions = [];
            this.newFacilityOption = '';
            this.facilityOptionError = '';
            this.$refs.facilityOptionDialog.showModal();
        },

        get unifiedFacilityOptions() {
            const field = this.facilityOptionField;
            const inUse = this.facilityOptionsInUse[field] || [];
            const currentVal = this.facilityOptionModel ? String(this[this.facilityOptionModel] || '') : '';
            const defaults = Object.entries(this.defaultFacilityOptions[field] || {}).map(([value, label]) => ({
                key: `default:${value}`,
                name: value,
                label,
                isDefault: true,
                inUse: false,
                selected: currentVal === value,
            }));
            const custom = (this.customFacilityOptions[field] || []).map((name) => ({
                key: `custom:${name}`,
                name,
                label: name,
                isDefault: false,
                inUse: inUse.includes(name),
                selected: currentVal === name,
            }));
            return [...defaults, ...custom];
        },

        async saveAndCloseFacilityOptionDialog() {
            if (this.renamingFacilityOption) {
                await this.saveRenameFacilityOption();
                if (this.facilityOptionError) return;
            }
            if (this.newFacilityOption.trim() !== '') {
                await this.saveFacilityOption();
                if (this.facilityOptionError) return;
            }
            this.$refs.facilityOptionDialog?.close();
        },

        get filteredCustomFacilityOptions() {
            const field = this.facilityOptionField;
            const query = this.facilityOptionSearch.trim().toLowerCase();
            const inUse = this.facilityOptionsInUse[field] || [];
            const currentVal = this.facilityOptionModel ? String(this[this.facilityOptionModel] || '') : '';
            return (this.customFacilityOptions[field] || [])
                .filter((name) => !query || name.toLowerCase().includes(query))
                .map((name) => ({
                    name,
                    inUse: inUse.includes(name),
                    selected: currentVal === name,
                }));
        },

        get filteredDefaultFacilityOptions() {
            const field = this.facilityOptionField;
            const query = this.facilityOptionSearch.trim().toLowerCase();
            return Object.entries(this.defaultFacilityOptions[field] || {})
                .filter(([value, label]) => !query || label.toLowerCase().includes(query) || value.toLowerCase().includes(query))
                .map(([value, label]) => ({ value, label }));
        },

        async saveFacilityOption() {
            if (this.isSavingFacilityOption) return;

            const field = this.facilityOptionField;
            const candidate = this.newFacilityOption.trim();
            if (!candidate) return;

            this.isSavingFacilityOption = true;
            this.facilityOptionError = '';
            this.facilityOptionFeedback = '';

            try {
                const response = await fetch(this.facilityOptionStoreUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: JSON.stringify({ field, name: candidate }),
                });
                const result = await response.json();
                if (!response.ok || typeof result.option !== 'string') {
                    this.facilityOptionError = result.errors?.name?.[0] || 'Unable to add the option. Try again.';
                    return;
                }

                this.addedFacilityOptions[field].push(result.option);
                this.customFacilityOptions[field] = [...(this.customFacilityOptions[field] || []), result.option]
                    .sort((a, b) => a.localeCompare(b, undefined, { sensitivity: 'base' }));
                this.newFacilityOption = '';
                await this.$nextTick();
                this[this.facilityOptionModel] = result.option;
                this.onFieldChange(field, result.option);
                this.facilityOptionFeedback = `Added "${result.option}" and selected it on the form.`;
            } catch {
                this.facilityOptionError = 'Unable to add the option. Try again.';
            } finally {
                this.isSavingFacilityOption = false;
            }
        },

        startRenameFacilityOption(name) {
            this.confirmingDeleteFacilityOption = '';
            this.facilityOptionError = '';
            this.facilityOptionFeedback = '';
            this.renamingFacilityOption = name;
            this.renameFacilityOptionValue = name;
        },

        cancelRenameFacilityOption() {
            this.renamingFacilityOption = '';
            this.renameFacilityOptionValue = '';
            this.facilityOptionError = '';
        },

        async saveRenameFacilityOption() {
            if (this.isSavingFacilityOption || !this.renamingFacilityOption) return;

            const field = this.facilityOptionField;
            const currentName = this.renamingFacilityOption;
            const nextName = this.renameFacilityOptionValue.trim();
            if (!nextName) {
                this.facilityOptionError = 'Enter a new name.';
                return;
            }
            if (nextName === currentName) {
                this.cancelRenameFacilityOption();
                return;
            }

            this.isSavingFacilityOption = true;
            this.facilityOptionError = '';
            this.facilityOptionFeedback = '';

            try {
                const response = await fetch(this.facilityOptionUpdateUrl, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: JSON.stringify({ field, current_name: currentName, name: nextName }),
                });
                const result = await response.json();
                if (!response.ok || typeof result.option !== 'string') {
                    this.facilityOptionError = result.errors?.name?.[0] || result.message || 'Unable to rename the option. Try again.';
                    return;
                }

                const renamed = result.option;
                const select = document.getElementById(field);
                for (const opt of Array.from(select?.options || [])) {
                    if (opt.value === currentName) {
                        opt.value = renamed;
                        opt.textContent = renamed;
                    }
                }
                this.addedFacilityOptions[field] = (this.addedFacilityOptions[field] || [])
                    .map((item) => (item === currentName ? renamed : item));
                this.customFacilityOptions[field] = (this.customFacilityOptions[field] || [])
                    .map((item) => (item === currentName ? renamed : item))
                    .sort((a, b) => a.localeCompare(b, undefined, { sensitivity: 'base' }));
                this.facilityOptionsInUse[field] = (this.facilityOptionsInUse[field] || [])
                    .map((item) => (item === currentName ? renamed : item));
                this.selectedFacilityOptions = this.selectedFacilityOptions
                    .map((item) => (item === currentName ? renamed : item));

                const model = this.facilityOptionModel;
                if (this[model] === currentName) {
                    this[model] = renamed;
                    if (field === 'facility_hub' && this.savedFacilityHub === currentName) {
                        this.savedFacilityHub = renamed;
                    }
                }
                if (this.editSnapshot) {
                    const snapshot = JSON.parse(this.editSnapshot.values);
                    if (snapshot[model] === currentName) {
                        snapshot[model] = renamed;
                        this.editSnapshot.values = JSON.stringify(snapshot);
                    }
                }

                this.renamingFacilityOption = '';
                this.renameFacilityOptionValue = '';
                const updatedCount = Number(result.updated_sites || 0);
                this.facilityOptionFeedback = updatedCount > 0
                    ? `Renamed "${currentName}" to "${renamed}" (${updatedCount} ${updatedCount === 1 ? 'dealer' : 'dealers'} updated).`
                    : `Renamed "${currentName}" to "${renamed}".`;
            } catch {
                this.facilityOptionError = 'Unable to rename the option. Try again.';
            } finally {
                this.isSavingFacilityOption = false;
            }
        },

        requestSingleFacilityOptionDelete(name) {
            this.renamingFacilityOption = '';
            this.facilityOptionError = '';
            this.facilityOptionFeedback = '';
            this.confirmingDeleteFacilityOption = name;
        },

        cancelSingleFacilityOptionDelete() {
            this.confirmingDeleteFacilityOption = '';
        },

        async confirmSingleFacilityOptionDelete(name) {
            await this.deleteFacilityOptionNames([name]);
        },

        openFacilityOptionRemoval(field, label, model) {
            this.openFacilityOptionDialog(field, label, model);
        },

        get facilityRemovalOptions() {
            const field = this.facilityOptionField;
            const inUse = this.facilityOptionsInUse[field] || [];
            return [
                ...(this.customFacilityOptions[field] || []).map(name => ({
                    name, label: name, reason: inUse.includes(name) ? 'In use' : '',
                })),
                ...Object.entries(this.defaultFacilityOptions[field] || {}).map(([name, label]) => ({ name, label, reason: 'Default' })),
            ];
        },

        async removeFacilityOption() {
            await this.deleteFacilityOptionNames([...this.selectedFacilityOptions]);
        },

        async deleteFacilityOptionNames(list) {
            const field = this.facilityOptionField;
            const names = new Set(list.filter(Boolean));
            if (this.isSavingFacilityOption || !names.size || !this.facilityOptionDeleteUrl) return;

            this.isSavingFacilityOption = true;
            this.facilityOptionError = '';
            this.facilityOptionFeedback = '';
            try {
                const response = await fetch(this.facilityOptionDeleteUrl, {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: JSON.stringify({ field, names: [...names] }),
                });
                if (!response.ok) {
                    const result = await response.json();
                    this.facilityOptionError = result.errors?.names?.[0] || result.errors?.name?.[0] || 'Unable to remove the selected options. Refresh the list and try again.';
                    return;
                }

                const select = document.getElementById(field);
                for (const option of Array.from(select?.options || [])) {
                    if (names.has(option.value) && !this.addedFacilityOptions[field].includes(option.value)) option.remove();
                }
                this.addedFacilityOptions[field] = this.addedFacilityOptions[field].filter(option => !names.has(option));
                this.customFacilityOptions[field] = this.customFacilityOptions[field].filter(option => !names.has(option));
                this.selectedFacilityOptions = this.selectedFacilityOptions.filter(option => !names.has(option));
                this.confirmingDeleteFacilityOption = '';

                const model = this.facilityOptionModel;
                if (names.has(this[model])) {
                    this[model] = '';
                    this.onFieldChange(field, '');
                }
                if (this.editSnapshot) {
                    const snapshot = JSON.parse(this.editSnapshot.values);
                    if (names.has(snapshot[model])) {
                        snapshot[model] = '';
                        this.editSnapshot.values = JSON.stringify(snapshot);
                    }
                }
                this.facilityOptionFeedback = names.size === 1
                    ? `Removed "${[...names][0]}" from the list.`
                    : `Removed ${names.size} options from the list.`;
            } catch {
                this.facilityOptionError = 'Unable to remove the selected options. Try again.';
            } finally {
                this.isSavingFacilityOption = false;
            }
        },

        openCompanyDropdown() {
            this.companyDropdownOpen = true;
            this.highlightedIndex = 0;
        },

        closeCompanyDropdown(commitReset = true) {
            this.companyDropdownOpen = false;
            if (commitReset && this.companyQuery.trim() !== this.companyName.trim()) {
                const exact = this.companyByName(this.companyQuery);
                if (exact) {
                    this.selectCompany(exact);
                } else {
                    this.companyQuery = this.companyName;
                }
            }
        },

        onCompanyQueryInput() {
            this.isDirty = true;
            this.companyDropdownOpen = true;
            this.highlightedIndex = 0;

            if (this.companyQuery.trim() === '') {
                this.companyId = '';
                this.companyName = '';
                this.loadSelectedCompanyDocuments();
                return;
            }

            const exact = this.companyByName(this.companyQuery);

            if (exact) {
                const changed = this.companyId !== exact.id;
                this.companyId = exact.id;
                this.companyName = exact.name;
                this.errors.company_name = '';
                this.refreshValidationSummary();
                if (changed) this.loadSelectedCompanyDocuments();
            } else if (this.companyId) {
                this.companyId = '';
                this.companyName = '';
                this.loadSelectedCompanyDocuments();
            }
        },

        selectCompany(company) {
            const changed = this.companyId !== company.id;
            this.companyId = company.id;
            this.companyName = company.name;
            this.companyQuery = company.name;
            this.companyDropdownOpen = false;
            this.isDirty = true;
            this.errors.company_name = '';
            this.refreshValidationSummary();
            if (changed) this.loadSelectedCompanyDocuments();
        },

        clearCompany() {
            this.companyId = '';
            this.companyName = '';
            this.companyQuery = '';
            this.isDirty = true;
            this.companyDropdownOpen = true;
            this.highlightedIndex = 0;
            this.loadSelectedCompanyDocuments();
            this.$nextTick(() => {
                this.$refs.companySearchInput?.focus();
            });
        },

        async loadSelectedCompanyDocuments(refresh = false) {
            if (refresh && this.companyDocumentsLoading) return;
            this.companyDocumentsError = '';
            this.companyDocumentsLoading = false;
            const id = this.companyId;
            if (!id || !config.companyDocumentsEndpoint || (!refresh && Object.hasOwn(this.companyDocumentsByCompany, id))) return;

            this.companyDocumentsLoading = true;
            const endpoint = config.companyDocumentsEndpoint.replace('__company__', encodeURIComponent(id));
            const url = this.dealerApplicationId ? `${endpoint}/${this.dealerApplicationId}` : endpoint;
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                if (this.companyId !== id) return;
                if (!response.ok) throw new Error('Unable to load company documents');
                const result = await response.json();
                if (this.companyId === id && (refresh || !Object.hasOwn(this.companyDocumentsByCompany, id))) {
                    this.companyDocumentsByCompany[id] = result.documents;
                }
            } catch {
                if (this.companyId === id && !Object.hasOwn(this.companyDocumentsByCompany, id)) {
                    this.companyDocumentsError = 'Company documents could not be loaded.';
                }
            } finally {
                if (this.companyId === id) this.companyDocumentsLoading = false;
            }
        },

        onCompanyKeydown(event) {
            const options = this.filteredCompanies;

            if (event.key === 'ArrowDown') {
                event.preventDefault();
                if (!this.companyDropdownOpen) {
                    this.openCompanyDropdown();
                    return;
                }
                if (options.length) {
                    this.highlightedIndex = (this.highlightedIndex + 1) % options.length;
                }
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                if (!this.companyDropdownOpen) {
                    this.openCompanyDropdown();
                    return;
                }
                if (options.length) {
                    this.highlightedIndex = (this.highlightedIndex - 1 + options.length) % options.length;
                }
            } else if (event.key === 'Enter') {
                if (this.companyDropdownOpen) {
                    event.preventDefault();
                    if (options[this.highlightedIndex]) {
                        this.selectCompany(options[this.highlightedIndex]);
                    } else if (this.companyQuery.trim() !== '') {
                        this.openAddCompanyModal(this.companyQuery.trim());
                    }
                }
            } else if (event.key === 'Escape') {
                if (this.companyDropdownOpen) {
                    event.preventDefault();
                    this.closeCompanyDropdown(true);
                }
            }
        },

        // ---- Register New Company Modal ----
        openAddCompanyModal(prefillName = '') {
            this.companyDropdownOpen = false;
            this.newCompanyName = prefillName || (this.hasExactCompanyMatch ? '' : this.companyQuery.trim());
            this.newCompanyAddress = '';
            this.newCompanyError = '';
            this.newCompanyAddressError = '';

            const dialog = document.getElementById('addNewCompanyDialog');
            if (dialog && typeof dialog.showModal === 'function') {
                if (!dialog.open) {
                    dialog.showModal();
                }
                this.$nextTick(() => {
                    document.getElementById('new_company_name')?.focus();
                });
            }
        },

        closeAddCompanyModal() {
            const dialog = document.getElementById('addNewCompanyDialog');
            if (dialog && dialog.open) {
                dialog.close();
            }
        },

        async saveNewCompany() {
            const trimmedName = this.newCompanyName.trim();
            const trimmedAddress = this.newCompanyAddress.trim();

            if (!trimmedName) {
                this.newCompanyError = 'Company Name is required.';
                document.getElementById('new_company_name')?.focus();
                return;
            }

            if (!trimmedAddress) {
                this.newCompanyAddressError = 'Registered Corporate Address is required.';
                document.getElementById('new_company_address')?.focus();
                return;
            }

            const duplicate = this.companyByName(trimmedName);

            if (duplicate) {
                this.newCompanyError = 'This company already exists in the list.';
                document.getElementById('new_company_name')?.focus();
                return;
            }

            this.isSavingCompany = true;
            this.newCompanyError = '';
            this.newCompanyAddressError = '';

            try {
                const response = await fetch(this.companyStoreUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: JSON.stringify({
                        name: trimmedName,
                        address: trimmedAddress,
                    }),
                });

                const payload = await response.json().catch(() => ({}));

                if (!response.ok) {
                    if (payload?.errors?.address?.[0]) {
                        this.newCompanyAddressError = payload.errors.address[0];
                        document.getElementById('new_company_address')?.focus();
                        return;
                    }
                    this.newCompanyError =
                        payload?.errors?.name?.[0] ||
                        payload?.message ||
                        'Unable to register company. Please check the details and try again.';
                    return;
                }

                const created = payload.company || {
                    id: `cmp-custom-${Date.now()}`,
                    name: trimmedName,
                    address: trimmedAddress,
                };

                this.companies = [...this.companies, created];
                this.selectCompany(created);
                this.closeAddCompanyModal();
                this.showToast('Company Registered', `"${created.name}" has been registered and selected.`, 'success');
            } catch (error) {
                this.newCompanyError = 'Network error while registering company. Please try again.';
            } finally {
                this.isSavingCompany = false;
            }
        },

        companyRemovalIds: [],
        companyRemovalError: '',
        confirmingDeleteCompanyId: '',
        companyDirectoryAdding: false,

        openCompanyRemoval() {
            this.openCompanyDirectory();
        },

        startDirectoryAddCompany() {
            this.companyDirectoryAdding = true;
            this.confirmingDeleteCompanyId = '';
            this.newCompanyName = '';
            this.newCompanyAddress = '';
            this.newCompanyError = '';
            this.newCompanyAddressError = '';
            this.directoryNotice = '';
            this.$nextTick(() => this.$refs.dirNewCompanyName?.focus());
        },

        cancelDirectoryAddCompany() {
            this.companyDirectoryAdding = false;
            this.newCompanyError = '';
            this.newCompanyAddressError = '';
        },

        async saveDirectoryNewCompany() {
            const trimmedName = this.newCompanyName.trim();
            const trimmedAddress = this.newCompanyAddress.trim();
            this.newCompanyError = '';
            this.newCompanyAddressError = '';
            if (!trimmedName) {
                this.newCompanyError = 'Enter a company name.';
                this.$refs.dirNewCompanyName?.focus();
                return;
            }
            if (!trimmedAddress) {
                this.newCompanyAddressError = 'Enter the registered corporate address.';
                return;
            }
            if (this.companyByName(trimmedName)) {
                this.newCompanyError = 'This company already exists in the list.';
                this.$refs.dirNewCompanyName?.focus();
                return;
            }

            this.isSavingCompany = true;
            try {
                const response = await fetch(this.companyStoreUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: JSON.stringify({ name: trimmedName, address: trimmedAddress }),
                });
                const payload = await response.json().catch(() => ({}));
                if (!response.ok) {
                    if (payload?.errors?.address?.[0]) {
                        this.newCompanyAddressError = payload.errors.address[0];
                        return;
                    }
                    this.newCompanyError = payload?.errors?.name?.[0] || payload?.message || 'Unable to register company.';
                    return;
                }
                const created = payload.company || { id: `cmp-custom-${Date.now()}`, name: trimmedName, address: trimmedAddress, inUse: false };
                this.companies = [...this.companies, created];
                this.selectCompany(created);
                this.companyDirectoryAdding = false;
                this.newCompanyName = '';
                this.newCompanyAddress = '';
                this.directoryNotice = `Registered "${created.name}" and selected it on the form.`;
            } catch {
                this.newCompanyError = 'Network error while registering company. Please try again.';
            } finally {
                this.isSavingCompany = false;
            }
        },

        async removeCompanies() {
            await this.removeCompanyIds(this.companyRemovalIds);
        },

        async removeCompanyIds(rawIds) {
            const ids = [...new Set(rawIds.map(String).filter(Boolean))];
            if (!config.companyRemoveUrl || !ids.length || this.isSavingCompany || ids.includes(String(this.companyId))) return;
            this.isSavingCompany = true;
            this.companyRemovalError = '';
            this.directoryNotice = '';
            try {
                const response = await fetch(config.companyRemoveUrl, {
                    method: 'DELETE',
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.csrfToken },
                    body: JSON.stringify({ ids }),
                });
                const result = await response.json();
                if (!response.ok || !result.ok) {
                    this.companyRemovalError = result.errors?.ids?.[0] || 'Could not remove the selected companies.';
                    return;
                }
                this.companies = this.companies.filter(item => !ids.includes(String(item.id)));
                this.companyRemovalIds = this.companyRemovalIds.filter(id => !ids.includes(String(id)));
                this.confirmingDeleteCompanyId = '';
                this.directoryNotice = ids.length === 1
                    ? 'Company deactivated and removed from active list.'
                    : `${ids.length} companies deactivated and removed from active list.`;
            } catch {
                this.companyRemovalError = 'Could not remove the selected companies. Please try again.';
            } finally {
                this.isSavingCompany = false;
            }
        },

        directoryQuery: '',
        directoryNotice: '',

        get directoryCompanies() {
            const term = this.directoryQuery.trim().toLowerCase();
            const list = [...this.companies];
            if (this.selectedInactiveCompany) list.push(this.selectedInactiveCompany);
            return list.filter(company => [company.name, company.address].some(value =>
                (value || '').toLowerCase().includes(term)
            )).sort((a, b) => a.name.localeCompare(b.name));
        },

        async saveAndCloseCompanyDirectory() {
            if (this.newCompanyName.trim() !== '' || this.newCompanyAddress.trim() !== '') {
                await this.saveDirectoryNewCompany();
                if (this.newCompanyError || this.newCompanyAddressError) return;
            }
            this.$refs.editCompanyDialog?.close();
        },

        async saveAndCloseAdditionalDocumentDialog() {
            if (this.renamingAdditionalDocId) {
                const target = (this.documents.additional_documents || []).find((doc) => doc.id === this.renamingAdditionalDocId);
                if (target) this.saveRenameAdditionalDocument(target);
            }
            if ((this.newAdditionalDocument.name || '').trim() !== '') {
                this.addAdditionalDocument();
                if (this.additionalDocumentNameError) return;
            }
            this.$refs.additionalDocumentDialog?.close();
        },

        openCompanyDirectory() {
            if (!this.companyUpdateUrl || this.isSavingCompany) return;
            this.companyDropdownOpen = false;
            this.directoryQuery = '';
            this.companyDirectoryAdding = false;
            this.confirmingDeleteCompanyId = '';
            this.companyRemovalIds = [];
            this.companyRemovalError = '';
            this.returnToDirectory();
            this.$refs.editCompanyDialog.showModal();
        },

        returnToDirectory(notice = '') {
            this.companyEdit = { id: '', name: '', address: '', errors: {} };
            this.directoryNotice = notice;
            this.$nextTick(() => this.$refs.directorySearch.focus());
        },

        editDirectoryCompany(company) {
            this.companyEdit = { id: company.id, name: company.name, address: company.address || '', errors: {} };
            this.$nextTick(() => this.$refs.companyEditName.focus());
        },

        async saveEditedCompany() {
            if (!this.companyEdit.id || !this.companyUpdateUrl || this.isSavingCompany) return;

            const { id, name, address } = this.companyEdit;
            this.isSavingCompany = true;
            this.companyEdit.errors = {};
            try {
                const response = await fetch(this.companyUpdateUrl.replace('__company__', encodeURIComponent(id)), {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: JSON.stringify({ name: name.trim(), address: address.trim() }),
                });
                const result = await response.json().catch(() => ({}));
                if (!response.ok || !result.company) {
                    const nameError = result.errors?.name?.[0];
                    const addressError = result.errors?.address?.[0];
                    this.companyEdit.errors = {
                        name: nameError,
                        address: addressError,
                        general: nameError || addressError ? '' : 'Company details could not be saved. Try again.',
                    };
                    if (nameError || addressError) {
                        document.getElementById(nameError ? 'edit_company_name' : 'edit_company_address')?.focus();
                    }
                    return;
                }

                const company = result.company;
                this.companies = this.companies.map(item => String(item.id) === String(id) ? company : item);
                if (this.selectedInactiveCompany?.id === id) this.selectedInactiveCompany = company;
                if (String(this.companyId) === String(id)) {
                    this.companyName = company.name;
                    this.companyQuery = company.name;
                }
                if (this.editSnapshot) {
                    const snapshot = JSON.parse(this.editSnapshot.values);
                    if (String(snapshot.companyId) === String(id)) {
                        snapshot.companyName = company.name;
                        snapshot.companyQuery = company.name;
                        this.editSnapshot.values = JSON.stringify(snapshot);
                    }
                }
                this.returnToDirectory(company.name + ' updated.');
            } catch {
                this.companyEdit.errors = { general: 'Company details could not be saved. Try again.' };
            } finally {
                this.isSavingCompany = false;
            }
        },

        // ---- Section 2: Documents handlers ----
        openCorporateDocPreview(doc) {
            this.showUploadedFilePreview({
                title: doc.title,
                name: doc.file_name,
                type: doc.mime_type,
                url: doc.preview_url,
                downloadUrl: doc.download_url,
            });
        },

        // ---- Uploaded File Preview Modal (Browser native PDF viewer + Print/Download/Cancel) ----
        get canPrintUploadedFile() {
            return Boolean(
                this.uploadedFilePreview.url &&
                (this.uploadedFilePreview.kind === 'pdf' || this.uploadedFilePreview.kind === 'image')
            );
        },

        formatFileSize(bytes) {
            if (!Number.isFinite(bytes) || bytes < 0) return '';
            if (bytes < 1024) return `${bytes} B`;
            if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
            return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
        },

        detectPreviewKind(fileName, mimeType) {
            const lowerName = String(fileName || '').toLowerCase();
            const lowerMime = String(mimeType || '').toLowerCase();
            if (lowerMime === 'application/pdf' || lowerName.endsWith('.pdf')) {
                return 'pdf';
            }
            if (
                lowerMime.startsWith('image/') ||
                /\.(png|jpe?g|gif|webp|bmp|svg)$/.test(lowerName)
            ) {
                return 'image';
            }
            return 'other';
        },

        uploadedFileDate(inputId) {
            const entry = this.uploadedFileRegistry[inputId];
            return this.formatFileDate(entry?.uploaded_at_datetime, entry?.isObjectUrl);
        },

        formatFileDate(value, selected = false) {
            if (!value) return 'Upload date unavailable';
            const date = new Date(value);
            if (Number.isNaN(date.getTime())) return 'Upload date unavailable';
            return `${selected ? 'Selected' : 'Uploaded'} ${new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Manila' }).format(date)}`;
        },

        registerUploadedFile(inputId, file) {
            if (!inputId || !file) return;
            const existing = this.uploadedFileRegistry[inputId];
            if (existing?.url && existing.isObjectUrl) {
                URL.revokeObjectURL(existing.url);
            }
            this.uploadedFileRegistry[inputId] = {
                name: file.name,
                uploaded_at_datetime: new Date().toISOString(),
                type: file.type || '',
                size: file.size,
                url: URL.createObjectURL(file),
                isObjectUrl: true,
                file,
            };
            if (inputId.startsWith('pp_') && file.size <= projectFileLimit) {
                const entry = this.uploadedFileRegistry[inputId];
                entry.preparing = this.prepareProjectFile(entry);
            }
        },

        // A disk-backed File can become unreadable during a long edit. Keep the
        // selected bytes for both preview and upload, even if the source changes.
        async prepareProjectFile(entry) {
            const { file } = entry;
            try {
                const bytes = await file.arrayBuffer();
                // The user may have replaced, removed or reordered a bidder meanwhile.
                if (!Object.values(this.uploadedFileRegistry).includes(entry)) return false;
                const copy = new File([bytes], file.name, { type: file.type, lastModified: file.lastModified });
                const url = URL.createObjectURL(copy);
                if (this.uploadedFilePreview.url === entry.url) this.uploadedFilePreview.url = url;
                if (this.uploadedFilePreview.downloadUrl === entry.url) this.uploadedFilePreview.downloadUrl = url;
                URL.revokeObjectURL(entry.url);
                entry.url = url;
                entry.file = copy;
                return true;
            } catch {
                return false;
            }
        },

        revokeUploadedFile(inputId) {
            if (!inputId) return;
            const existing = this.uploadedFileRegistry[inputId];
            if (existing?.url && existing.isObjectUrl) {
                URL.revokeObjectURL(existing.url);
            }
            delete this.uploadedFileRegistry[inputId];
            if (this.uploadedFilePreview.inputId === inputId) {
                this.closeUploadedFileModal();
            }
        },

        openUploadedFileModal(inputId, fallbackName, title = '') {
            const entry = this.uploadedFileRegistry[inputId];
            this.showUploadedFilePreview({
                ...entry,
                inputId,
                title,
                name: entry?.name || String(fallbackName || '').trim(),
            });
        },

        showUploadedFilePreview({ inputId = '', title, name, type = '', size, url = '', downloadUrl = url }) {
            if (!name) return;

            this.uploadedFilePreview = {
                inputId,
                title: title || 'Uploaded File',
                name,
                type,
                sizeLabel: this.formatFileSize(size),
                url,
                downloadUrl,
                kind: this.detectPreviewKind(name, type),
            };

            this.previewMounted = true;
            const show = () => {
                const dialog = document.getElementById('uploadedFilePreviewDialog');
                if (!dialog || dialog.open) return;
                dialog.addEventListener?.('close', () => {
                    if (!dialog.open) this.previewMounted = false;
                }, { once: true });
                dialog.showModal();
            };
            if (this.$nextTick) this.$nextTick(show);
            else show();
        },

        closeUploadedFileModal() {
            const dialog = document.getElementById('uploadedFilePreviewDialog');
            if (dialog && dialog.open && typeof dialog.close === 'function') {
                dialog.close();
            }
        },

        downloadUploadedFile() {
            const { downloadUrl, name } = this.uploadedFilePreview;
            if (!downloadUrl) return;
            this.downloadFile(downloadUrl, name || 'document');
        },

        downloadFile(url, name) {
            const link = document.createElement('a');
            link.href = url;
            link.download = name;
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        },

        printUploadedFile,

        // ---- Section 3: Lease Details handlers ----
        onLeaseFileSelected(fieldKey, event) {
            const files = event?.target?.files;
            if (files && files.length) {
                this.registerUploadedFile(event.target?.id, files[0]);
                this.lease[fieldKey] = files[0].name;
                this.isDirty = true;
            }
        },

        get usesExistingLease() {
            return this.lease.lease_source === 'existing' || Boolean(this.lease.uses_existing_lease);
        },

        get existingLeaseTabSelected() {
            return this.usesExistingLease || Boolean(this.lease.is_shared);
        },

        get isStandaloneFacility() {
            return this.savedFacilityHub.trim().toLowerCase() === 'standalone';
        },

        get canUseExistingLease() {
            const hub = this.savedFacilityHub.trim();
            return Boolean(this.dealerApplicationId && !this.dealerClosed && this.propertyTenure !== 'owned'
                && hub && !this.isStandaloneFacility && this.facilityHub.trim() === hub);
        },

        get isLeasePickerDisabled() {
            return this.isSectionLocked('lease-details') || !this.canUseExistingLease
                || this.leasePickerLoading || this.lease.replace_shared_lease === true;
        },

        toggleLeasePickerSelection(option) {
            this.leasePickerSelection = this.leasePickerSelection?.id === option.id ? null : option;
            this.leasePickerConfirmed = false;
        },

        hasOwnershipData() {
            const lease = this.lease || {};
            const keys = [
                'lease_contract_file', 'tax_declaration_file', 'rpt_file',
                'site_address', 'lot_area', 'city', 'region',
                'start_date', 'end_date', 'monthly_rent', 'annual_escalation',
                'escalation_start_date', 'pretermination_date', 'pretermination_file',
                'renewal_intent', 'renewal_duration_months', 'renewal_end_date',
                'existing_lease_id',
            ];
            return keys.some((key) => String(lease[key] ?? '').trim() !== '');
        },

        requestPropertyTenureChange(event) {
            const next = event?.target?.value;
            if (!next || next === this.propertyTenure) return;

            if (!this.hasOwnershipData()) {
                this.propertyTenure = next;
                this.onFieldChange('property_tenure', next);
                return;
            }

            if (event?.target) event.target.value = this.propertyTenure;
            this.pendingPropertyTenure = next;
            this.$refs.ownershipChangeDialog?.showModal();
        },

        cancelPropertyTenureChange() {
            this.pendingPropertyTenure = null;
            const select = document.getElementById('property_tenure');
            if (select) select.value = this.propertyTenure;
            this.$refs.ownershipChangeDialog?.close();
        },

        confirmPropertyTenureChange() {
            const next = this.pendingPropertyTenure;
            this.pendingPropertyTenure = null;
            this.$refs.ownershipChangeDialog?.close();
            if (!next || next === this.propertyTenure) return;

            this.propertyTenure = next;
            this.confirmTenureReset = true;
            ['lease_contract_file_input', 'tax_declaration_file_input', 'rpt_file_input', 'pretermination_file_input'].forEach((id) => {
                this.revokeUploadedFile(id);
                const el = document.getElementById(id);
                if (el) el.value = '';
            });
            Object.assign(this.lease, {
                lease_source: 'new',
                existing_lease_id: '',
                address_verified: false,
                shared_lease_confirmed: false,
                lease_revision: '',
                linked_dealers: [],
                shared_lease_dealers: [],
                primary_documents_available: true,
                lease_contract_file: '',
                tax_declaration_file: '',
                rpt_file: '',
                site_address: '',
                lot_area: '',
                city: '',
                region: '',
                start_date: '',
                end_date: '',
                monthly_rent: '',
                annual_escalation: '',
                escalation_start_date: '',
                pretermination_date: '',
                pretermination_file: '',
                renewal_intent: '',
                renewal_duration_months: '',
                renewal_end_date: '',
            });
            Object.keys(this.leaseErrors || {}).forEach((key) => {
                this.leaseErrors[key] = '';
            });
            this.leaseValidationSummary = '';
            this.onFieldChange('property_tenure', next);
            this.isDirty = true;
            this.showToast(
                'Facility Ownership updated',
                'Existing ownership documents and fields were cleared. Click Save Changes to apply permanently.',
                'warning'
            );
        },

        get matchedCityPreset() {
            const needle = String(this.lease?.city || '').trim().toLowerCase();
            if (!needle) return null;
            return this.cityPresets.find((item) => item.city.toLowerCase() === needle) || null;
        },

        get isRegionLockedByPreset() {
            return !this.cityManualMode && Boolean(this.matchedCityPreset);
        },

        get filteredCityPresets() {
            const q = this.cityQuery.trim().toLowerCase();
            if (!q || q === 'other (specify manually)') return this.cityPresets;
            return this.cityPresets.filter((item) =>
                item.city.toLowerCase().includes(q) || item.region.toLowerCase().includes(q)
            );
        },

        syncCityPresetState() {
            const current = String(this.lease?.city || '').trim();
            if (!current) {
                this.cityManualMode = false;
                this.cityQuery = '';
                return;
            }
            const match = this.cityPresets.find((item) => item.city.toLowerCase() === current.toLowerCase());
            if (match) {
                this.cityManualMode = false;
                this.cityQuery = match.city;
                this.lease.city = match.city;
                this.lease.region = match.region;
            } else {
                this.cityManualMode = true;
                this.cityQuery = 'Other (specify manually)';
            }
        },

        openCityDropdown() {
            if (this.leaseFieldsLocked) return;
            this.cityDropdownOpen = true;
            if (this.cityManualMode) {
                this.cityQuery = '';
            }
            this.cityHighlightedIndex = 0;
        },

        closeCityDropdown() {
            this.cityDropdownOpen = false;
            if (this.cityManualMode) {
                this.cityQuery = 'Other (specify manually)';
            } else if (this.matchedCityPreset) {
                this.cityQuery = this.matchedCityPreset.city;
            } else if (!String(this.lease?.city || '').trim()) {
                this.cityQuery = '';
            }
        },

        onCityQueryInput(value) {
            this.cityQuery = value;
            this.cityDropdownOpen = true;
            this.cityHighlightedIndex = 0;
            if (String(value || '').trim() === '') {
                this.cityManualMode = false;
                this.lease.city = '';
                this.onLeaseFieldChange('city', '');
            }
        },

        moveCityHighlight(delta) {
            if (!this.cityDropdownOpen) {
                this.openCityDropdown();
                return;
            }
            const total = this.filteredCityPresets.length + 1;
            this.cityHighlightedIndex = (this.cityHighlightedIndex + delta + total) % total;
        },

        selectHighlightedCity() {
            if (!this.cityDropdownOpen) return;
            const list = this.filteredCityPresets;
            if (this.cityHighlightedIndex < list.length) {
                this.selectCityPreset(list[this.cityHighlightedIndex]);
            } else {
                this.selectCityOther();
            }
        },

        selectCityPreset(preset) {
            this.cityManualMode = false;
            this.cityQuery = preset.city;
            this.lease.city = preset.city;
            this.lease.region = preset.region;
            this.cityDropdownOpen = false;
            this.onLeaseFieldChange('city', preset.city);
            this.onLeaseFieldChange('region', preset.region);
        },

        selectCityOther() {
            const wasPreset = Boolean(this.matchedCityPreset);
            this.cityManualMode = true;
            this.cityQuery = 'Other (specify manually)';
            if (wasPreset) {
                this.lease.city = '';
                this.onLeaseFieldChange('city', '');
            }
            this.cityDropdownOpen = false;
            this.$nextTick(() => document.getElementById('lease_city_manual')?.focus());
        },

        clearCitySelection() {
            this.cityManualMode = false;
            this.cityQuery = '';
            this.lease.city = '';
            this.cityDropdownOpen = false;
            this.onLeaseFieldChange('city', '');
            this.$nextTick(() => document.getElementById('lease_city')?.focus());
        },

        onManualCityInput(value) {
            const match = this.cityPresets.find((item) => item.city.toLowerCase() === String(value || '').trim().toLowerCase());
            if (match && this.lease.region && this.lease.region !== match.region) {
                this.leaseErrors.region = `${match.city} belongs to ${match.region}. Select the matching region or pick it from the preset list.`;
            } else if (match && !this.lease.region) {
                this.lease.region = match.region;
                this.onLeaseFieldChange('region', match.region);
            }
            this.onLeaseFieldChange('city', value);
        },

        sortCityPresets(list) {
            return [...list].sort((a, b) =>
                String(a.city || '').localeCompare(String(b.city || ''), undefined, { sensitivity: 'base', numeric: true })
            );
        },

        get filteredManageCityPresets() {
            const q = this.cityPresetSearch.trim().toLowerCase();
            if (!q) return this.cityPresets;
            return this.cityPresets.filter((item) =>
                String(item.city || '').toLowerCase().includes(q)
                || String(item.region || '').toLowerCase().includes(q)
            );
        },

        openCityPresetDialog() {
            this.cityDropdownOpen = false;
            this.newCityPresetName = '';
            this.newCityPresetRegion = '';
            this.cityPresetSearch = '';
            this.cityPresetCityError = '';
            this.cityPresetRegionError = '';
            this.cityPresetError = '';
            this.cityPresetFeedback = '';
            this.editingCityPresetId = '';
            this.editCityPresetName = '';
            this.editCityPresetRegion = '';
            this.confirmingDeleteCityPresetId = '';
            this.selectedCityPresetIds = [];
            this.$refs.cityPresetDialog?.showModal();
            this.$nextTick(() => this.$refs.newCityPresetInput?.focus());
        },

        async saveAndCloseCityPresetDialog() {
            if (this.editingCityPresetId !== '') {
                await this.saveEditCityPreset();
                if (this.cityPresetError) return;
            }
            if (this.newCityPresetName.trim() !== '' || this.newCityPresetRegion !== '') {
                await this.saveCityPreset();
                if (this.cityPresetCityError || this.cityPresetRegionError || this.cityPresetError) return;
            }
            this.$refs.cityPresetDialog?.close();
        },

        async saveCityPreset() {
            if (this.isSavingCityPreset || !this.cityPresetStoreUrl) return;

            const city = this.newCityPresetName.trim();
            const region = this.newCityPresetRegion;
            this.cityPresetCityError = '';
            this.cityPresetRegionError = '';
            this.cityPresetError = '';
            this.cityPresetFeedback = '';

            if (!city) {
                this.cityPresetCityError = 'Enter a city or municipality.';
            }
            if (!region) {
                this.cityPresetRegionError = 'Select a region.';
            }
            if (this.cityPresetCityError || this.cityPresetRegionError) return;

            this.isSavingCityPreset = true;
            try {
                const response = await fetch(this.cityPresetStoreUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: JSON.stringify({ city, region }),
                });
                const result = await response.json();
                if (!response.ok || !result.preset) {
                    this.cityPresetCityError = result.errors?.city?.[0] || '';
                    this.cityPresetRegionError = result.errors?.region?.[0] || '';
                    if (!this.cityPresetCityError && !this.cityPresetRegionError) {
                        this.cityPresetError = result.message || 'Unable to add the city or municipality. Try again.';
                    }
                    return;
                }

                this.cityPresets = this.sortCityPresets([...this.cityPresets, result.preset]);
                this.newCityPresetName = '';
                this.newCityPresetRegion = '';
                this.selectCityPreset(result.preset);
                this.cityPresetFeedback = `Added "${result.preset.city}" (${result.preset.region}) and selected it on the form.`;
            } catch {
                this.cityPresetError = 'Unable to add the city or municipality. Try again.';
            } finally {
                this.isSavingCityPreset = false;
            }
        },

        startEditCityPreset(preset) {
            this.confirmingDeleteCityPresetId = '';
            this.cityPresetCityError = '';
            this.cityPresetRegionError = '';
            this.cityPresetError = '';
            this.cityPresetFeedback = '';
            this.editingCityPresetId = preset.id;
            this.editCityPresetName = preset.city;
            this.editCityPresetRegion = preset.region;
        },

        cancelEditCityPreset() {
            this.editingCityPresetId = '';
            this.editCityPresetName = '';
            this.editCityPresetRegion = '';
            this.cityPresetError = '';
        },

        async saveEditCityPreset() {
            if (this.isSavingCityPreset || this.editingCityPresetId === '' || !this.cityPresetUpdateUrl) return;

            const targetId = this.editingCityPresetId;
            const current = this.cityPresets.find((item) => String(item.id) === String(targetId));
            const nextCity = this.editCityPresetName.trim();
            const nextRegion = this.editCityPresetRegion;

            if (!nextCity) {
                this.cityPresetError = 'Enter a city or municipality.';
                return;
            }
            if (!nextRegion) {
                this.cityPresetError = 'Select a region.';
                return;
            }
            if (current && current.city === nextCity && current.region === nextRegion) {
                this.cancelEditCityPreset();
                return;
            }

            this.isSavingCityPreset = true;
            this.cityPresetError = '';
            this.cityPresetFeedback = '';

            try {
                const url = this.cityPresetUpdateUrl.replace('__preset__', encodeURIComponent(String(targetId)));
                const response = await fetch(url, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: JSON.stringify({ city: nextCity, region: nextRegion }),
                });
                const result = await response.json();
                if (!response.ok || !result.preset) {
                    this.cityPresetError = result.errors?.city?.[0]
                        || result.errors?.region?.[0]
                        || result.message
                        || 'Unable to update the city or municipality. Try again.';
                    return;
                }

                const updated = result.preset;
                const oldCity = String(result.old_city || current?.city || '');
                this.cityPresets = this.sortCityPresets(
                    this.cityPresets.map((item) => (String(item.id) === String(updated.id) ? updated : item))
                );

                if (oldCity && String(this.lease?.city || '').trim().toLowerCase() === oldCity.toLowerCase()) {
                    this.cityManualMode = false;
                    this.cityQuery = updated.city;
                    this.lease.city = updated.city;
                    this.lease.region = updated.region;
                    if (this.editSnapshot) {
                        const snapshot = JSON.parse(this.editSnapshot.values);
                        if (snapshot.lease && String(snapshot.lease.city || '').trim().toLowerCase() === oldCity.toLowerCase()) {
                            snapshot.lease.city = updated.city;
                            snapshot.lease.region = updated.region;
                            this.editSnapshot.values = JSON.stringify(snapshot);
                        }
                    }
                }

                this.editingCityPresetId = '';
                this.editCityPresetName = '';
                this.editCityPresetRegion = '';
                const updatedCount = Number(result.updated_sites || 0);
                this.cityPresetFeedback = updatedCount > 0
                    ? `Updated "${updated.city}" (${updated.region}) — ${updatedCount} ${updatedCount === 1 ? 'dealer' : 'dealers'} synced.`
                    : `Updated "${updated.city}" (${updated.region}).`;
            } catch {
                this.cityPresetError = 'Unable to update the city or municipality. Try again.';
            } finally {
                this.isSavingCityPreset = false;
            }
        },

        requestSingleCityPresetDelete(id) {
            this.editingCityPresetId = '';
            this.cityPresetError = '';
            this.cityPresetFeedback = '';
            this.confirmingDeleteCityPresetId = id;
        },

        cancelSingleCityPresetDelete() {
            this.confirmingDeleteCityPresetId = '';
        },

        async confirmSingleCityPresetDelete(id) {
            await this.deleteCityPresetIds([id]);
        },

        async removeSelectedCityPresets() {
            await this.deleteCityPresetIds([...this.selectedCityPresetIds]);
        },

        async deleteCityPresetIds(list) {
            const ids = [...new Set(list.map((v) => Number(v)).filter((n) => Number.isInteger(n) && n > 0))];
            if (this.isSavingCityPreset || !ids.length || !this.cityPresetDeleteUrl) return;

            const idSet = new Set(ids);
            const removedItems = this.cityPresets.filter((item) => idSet.has(Number(item.id)));
            const removedCityLowers = new Set(removedItems.map((item) => String(item.city || '').toLowerCase()));

            this.isSavingCityPreset = true;
            this.cityPresetError = '';
            this.cityPresetFeedback = '';

            try {
                const response = await fetch(this.cityPresetDeleteUrl, {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: JSON.stringify({ ids }),
                });
                if (!response.ok) {
                    const result = await response.json();
                    this.cityPresetError = result.errors?.ids?.[0]
                        || result.errors?.id?.[0]
                        || result.message
                        || 'Unable to remove the selected entries. Refresh the list and try again.';
                    return;
                }

                this.cityPresets = this.cityPresets.filter((item) => !idSet.has(Number(item.id)));
                this.selectedCityPresetIds = this.selectedCityPresetIds.filter((val) => !idSet.has(Number(val)));
                this.confirmingDeleteCityPresetId = '';

                if (removedCityLowers.has(String(this.lease?.city || '').trim().toLowerCase())) {
                    this.cityManualMode = false;
                    this.cityQuery = '';
                    this.lease.city = '';
                    this.lease.region = '';
                    this.onLeaseFieldChange('city', '');
                    this.onLeaseFieldChange('region', '');
                    if (this.editSnapshot) {
                        const snapshot = JSON.parse(this.editSnapshot.values);
                        if (snapshot.lease && removedCityLowers.has(String(snapshot.lease.city || '').trim().toLowerCase())) {
                            snapshot.lease.city = '';
                            snapshot.lease.region = '';
                            this.editSnapshot.values = JSON.stringify(snapshot);
                        }
                    }
                }

                this.cityPresetFeedback = removedItems.length === 1
                    ? `Removed "${removedItems[0].city}" from the list.`
                    : `Removed ${ids.length} entries from the list.`;
            } catch {
                this.cityPresetError = 'Unable to remove the selected entries. Try again.';
            } finally {
                this.isSavingCityPreset = false;
            }
        },

        resetLeasePickerSelection() {
            this.leasePickerPage = 1;
            this.leasePickerSelection = null;
            this.leasePickerConfirmed = false;
        },

        get filteredLeaseOptions() {
            const search = this.leasePickerSearch.trim().toLowerCase();
            const direction = this.leasePickerDirection === 'asc' ? 1 : -1;
            return this.eligibleLeases.filter(row => (!this.leasePickerTerm || this.leasePickerValidity(row.applicable_end_date || row.end_date).tone === this.leasePickerTerm)
                && [row.dealer, row.reference, row.address, row.city, row.region].join(' ').toLowerCase().includes(search))
                .sort((a, b) => direction * String(a[this.leasePickerSort] || '').localeCompare(String(b[this.leasePickerSort] || ''), undefined, { sensitivity: 'base', numeric: true }));
        },

        get leasePickerPages() { return Math.max(1, Math.ceil(this.filteredLeaseOptions.length / 4)); },
        get pagedLeaseOptions() { const page = Math.min(this.leasePickerPage, this.leasePickerPages); return this.filteredLeaseOptions.slice((page - 1) * 4, page * 4); },
        sortLeasePicker(column) {
            this.leasePickerDirection = this.leasePickerSort === column && this.leasePickerDirection === 'asc' ? 'desc' : 'asc';
            this.leasePickerSort = column;
            this.leasePickerPage = 1;
        },
        leasePickerValidity(endDate) {
            const end = this.parseIsoDate(endDate);
            const today = this.parseIsoDate(this.todayDate);
            if (!end || !today) return { label: 'Not recorded', tone: '' };
            const days = Math.round((end.utc - today.utc) / 86400000);
            if (days < 0) return { label: `${Math.abs(days)} ${days === -1 ? 'day' : 'days'} ago`, tone: 'expired' };
            if (days < 30) return { label: `${days} ${days === 1 ? 'day' : 'days'} left`, tone: 'expiring' };
            const months = Number((days / 30).toFixed(1));
            return { label: `${months} ${months === 1 ? 'month' : 'months'} left`, tone: today.utc >= addMonthsUtc(end, -6).utc ? 'expiring' : 'valid' };
        },

        openLeasePicker() {
            if (this.isLeasePickerDisabled) return;
            const hasInput = ['site_address', 'lot_area', 'city', 'region', 'start_date', 'end_date', 'monthly_rent', 'annual_escalation', 'escalation_start_date', 'lease_contract_file', 'tax_declaration_file', 'rpt_file', 'site_plan_file']
                .some(field => String(this.lease[field] || '').trim());
            if (this.lease.lease_source !== 'existing' && hasInput) {
                this.$refs.leaseSourceConfirmDialog.showModal();
                return;
            }
            return this.showLeasePicker();
        },

        async showLeasePicker() {
            if (this.isLeasePickerDisabled) return;
            this.leasePickerLoading = true;
            try {
                const response = await fetch(this.eligibleLeasesUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                if (!response.ok) throw new Error();
                this.eligibleLeases = (await response.json()).leases;
            } catch {
                this.showToast('Unable to load leases', 'Try opening the lease picker again.', 'error');
                return;
            } finally {
                this.leasePickerLoading = false;
            }
            if (this.isLeasePickerDisabled) return;
            this.leasePickerSearch = '';
            this.leasePickerTerm = '';
            this.leasePickerPage = 1;
            this.leasePickerSelection = this.eligibleLeases.find(option => option.id === this.lease.existing_lease_id) || null;
            this.leasePickerConfirmed = false;
            this.$refs.leasePickerDialog.showModal();
        },

        confirmLeasePicker() {
            if (!this.leasePickerSelection || !this.leasePickerConfirmed) return;
            const option = this.leasePickerSelection;
            this.$refs.leasePickerDialog.close();
            this.selectExistingLease(option);
        },

        selectExistingLease(option) {
            this.applyExistingLease(option);
        },

        applyExistingLease(option) {
            if (!this.leaseBeforeSelection) {
                this.leaseBeforeSelection = JSON.parse(JSON.stringify(this.lease));
                this.leaseFilesBeforeSelection = {};
                for (const id of leaseFileInputs) {
                    if (this.uploadedFileRegistry[id]) this.leaseFilesBeforeSelection[id] = this.uploadedFileRegistry[id];
                    delete this.uploadedFileRegistry[id];
                }
            }
            this.lease.lease_source = 'existing';
            this.lease.replace_pending_lease = this.replacePendingLeaseConfirmed;
            this.sharedLeaseEditing = false;
            this.lease.linked_dealers = option.linked_dealers || [];
            this.lease.shared_lease_dealers = option.shared_lease_dealers || this.lease.linked_dealers;
            this.lease.existing_lease_id = option.id;
            this.lease.lease_revision = option.revision;
            this.lease.site_address = option.address;
            this.lease.city = option.city;
            this.lease.region = option.region;
            this.lease.start_date = option.start_date;
            this.lease.end_date = option.end_date;
            this.lease.lot_area = option.lot_area;
            this.lease.monthly_rent = option.monthly_rent;
            this.lease.annual_escalation = option.annual_escalation;
            this.lease.escalation_start_date = option.escalation_start_date;
            this.lease.pretermination_date = option.pretermination_date || '';
            this.lease.pretermination_file = option.pretermination_file || '';
            this.lease.lease_contract_file = option.lease_contract_file;
            this.lease.tax_declaration_file = option.tax_declaration_file;
            this.lease.rpt_file = option.rpt_file;
            this.lease.site_plan_file = option.site_plan_file;
            this.lease.address_verified = true;
            this.isDirty = true;
        },

        confirmLeaseSelection() {
            this.$refs.leaseSourceConfirmDialog.close();
            this.replacePendingLeaseConfirmed = true;
            return this.showLeasePicker();
        },

        requestNewLease() {
            if (this.isSectionLocked('lease-details')) return;
            if (this.leaseBeforeSelection || this.lease.is_shared) {
                this.$refs.newLeaseConfirmDialog.showModal();
            }
        },

        restoreNewLease() {
            if (this.leaseBeforeSelection) {
                Object.assign(this.lease, this.leaseBeforeSelection, { lease_source: 'new', existing_lease_id: '', address_verified: false });
                this.leaseBeforeSelection = null;
                Object.assign(this.uploadedFileRegistry, this.leaseFilesBeforeSelection || {});
                this.leaseFilesBeforeSelection = null;
            } else if (this.lease.is_shared) {
                const leaseRevision = this.lease.lease_revision;
                this.pendingLeaseRenewal = false;
                this.currentSignedTerm = null;
                this.leaseHistoryHidden = true;
                const fields = ['site_address', 'lot_area', 'city', 'region', 'start_date', 'end_date', 'monthly_rent',
                    'annual_escalation', 'escalation_start_date', 'pretermination_date', 'applicable_end_date',
                    'lease_contract_file', 'tax_declaration_file', 'rpt_file', 'site_plan_file', 'pretermination_file',
                    'renewal_intent', 'renewal_duration_months', 'renewal_end_date'];
                this.lease = {
                    ...Object.fromEntries(fields.map(field => [field, ''])),
                    existing_lease_id: '', address_verified: false, shared_lease_confirmed: false,
                    lease_revision: leaseRevision, replace_shared_lease: true, is_shared: false,
                    uses_existing_lease: false, linked_dealers: [], shared_lease_dealers: [], primary_documents_available: false,
                };
                for (const id of leaseFileInputs) {
                    this.revokeUploadedFile(id);
                    const input = this.$root?.querySelector('#' + id);
                    if (input) input.value = '';
                }
            }
            this.lease.lease_source = 'new';
            this.lease.replace_pending_lease = false;
            this.replacePendingLeaseConfirmed = false;
            this.sharedLeaseEditing = false;
            this.isDirty = true;
        },

        async requestSharedLeaseEdit() {
            if (this.readOnlyDnd || this.isSubmitting || this.remindToSaveBeforeEditing('lease-details')
                || this.requiresNoticeOfAward('lease-details')) return;
            if (this.lease.lease_source === 'existing') {
                this.showToast('Save the lease link', 'Save Changes first, then edit the shared lease.', 'info');
                return;
            }
            document.getElementById('sharedLeaseEditDialog')?.showModal();
        },

        async confirmSharedLeaseEdit() {
            document.getElementById('sharedLeaseEditDialog')?.close();
            if (this.isSectionLocked('lease-details')) {
                await this.requestSectionEdit('lease-details');
                if (this.isSectionLocked('lease-details')) return;
            }
            this.sharedLeaseEditing = true;
            this.lease.shared_lease_confirmed = true;
        },

        clearLeaseFile(fieldKey, inputId) {
            this.revokeUploadedFile(inputId);
            this.lease[fieldKey] = '';
            this.isDirty = true;
            const input = document.getElementById(inputId);
            if (input) {
                input.value = '';
                input.focus();
            }
        },

        onLeaseFieldChange(fieldName, value) {
            this.isDirty = true;
            if (String(value || '').trim() !== '') {
                this.leaseErrors[fieldName] = '';
            }
            if (fieldName === 'start_date' && this.leaseErrors.end_date) {
                const start = this.parseIsoDate(this.lease.start_date);
                const end = this.parseIsoDate(this.lease.end_date);
                if (start && end && end.utc > start.utc) {
                    this.leaseErrors.end_date = '';
                }
            }
            if (['start_date', 'end_date', 'escalation_start_date'].includes(fieldName)) {
                const start = this.parseIsoDate(this.lease.start_date);
                const end = this.parseIsoDate(this.lease.end_date);
                const escStart = this.parseIsoDate(this.lease.escalation_start_date);
                if (!String(this.lease.escalation_start_date || '').trim()) {
                    this.leaseErrors.escalation_start_date = '';
                } else if (escStart) {
                    if (start && escStart.utc < start.utc) {
                        this.leaseErrors.escalation_start_date = 'Escalation Start Date cannot precede the Lease Start Date.';
                    } else if (end && escStart.utc > end.utc) {
                        this.leaseErrors.escalation_start_date = 'Escalation Start Date cannot be after the Lease End Date.';
                    } else {
                        this.leaseErrors.escalation_start_date = '';
                    }
                }
            }
            if (fieldName === 'end_date' && !this.currentSignedTerm?.lease_contract_file_id) {
                this.lease.renewal_intent = '';
                this.lease.renewal_duration_months = '';
                this.lease.renewal_end_date = '';
            }
            if (['start_date', 'end_date', 'pretermination_date', 'monthly_rent', 'annual_escalation', 'escalation_start_date'].includes(fieldName)) {
                this.scheduleEscalationForecastToast(fieldName);
            }
            this.refreshLeaseValidationSummary();
        },

        refreshLeaseValidationSummary() {
            const hasAny = Object.values(this.leaseErrors).some((msg) => Boolean(msg));
            if (!hasAny) {
                this.leaseValidationSummary = '';
            }
        },

        clearLeaseErrors() {
            Object.keys(this.leaseErrors).forEach((key) => {
                this.leaseErrors[key] = '';
            });
            this.leaseValidationSummary = '';
        },

        validateLeaseDetails() {
            this.clearLeaseErrors();

            let firstInvalidId = null;

            if (String(this.lease.site_address || '').trim() === '') {
                this.leaseErrors.site_address = `Site Address is required before saving ${this.propertyTenure === 'owned' ? 'Site Details' : 'Lease Documents'}.`;
                firstInvalidId = firstInvalidId || 'lease_site_address';
            }

            const lotArea = Number(this.lease.lot_area);
            if (String(this.lease.lot_area || '').trim() === '' || !Number.isFinite(lotArea) || lotArea <= 0) {
                this.leaseErrors.lot_area = 'Enter a valid Total Lot Area greater than zero.';
                firstInvalidId = firstInvalidId || 'lease_lot_area';
            }

            if (String(this.lease.city || '').trim() === '') {
                this.leaseErrors.city = `City / Municipality is required before saving ${this.propertyTenure === 'owned' ? 'Site Details' : 'Lease Documents'}.`;
                firstInvalidId = firstInvalidId || (this.cityManualMode ? 'lease_city_manual' : 'lease_city');
            }

            if (String(this.lease.region || '').trim() === '') {
                this.leaseErrors.region = 'Please select a Region.';
                firstInvalidId = firstInvalidId || 'lease_region';
            } else if (this.matchedCityPreset && this.lease.region !== this.matchedCityPreset.region) {
                this.leaseErrors.region = `${this.matchedCityPreset.city} belongs to ${this.matchedCityPreset.region}. Select the matching region.`;
                firstInvalidId = firstInvalidId || 'lease_region';
            }

            if (this.propertyTenure !== 'owned') {
            const start = this.parseIsoDate(this.lease.start_date);
            if (!start) {
                this.leaseErrors.start_date = 'Lease Start Date is required before saving Lease Documents.';
                firstInvalidId = firstInvalidId || 'lease_start_date';
            }

            const end = this.parseIsoDate(this.lease.end_date);
            if (!end) {
                this.leaseErrors.end_date = 'Lease End Date is required before saving Lease Documents.';
                firstInvalidId = firstInvalidId || 'lease_end_date';
            } else if (start && end.utc <= start.utc) {
                this.leaseErrors.end_date = 'Lease End Date must be after the Lease Start Date.';
                firstInvalidId = firstInvalidId || 'lease_end_date';
            }

            const rent = Number(this.lease.monthly_rent);
            if (String(this.lease.monthly_rent || '').trim() === '' || !Number.isFinite(rent) || rent <= 0) {
                this.leaseErrors.monthly_rent = 'Enter a Starting Monthly Rent greater than zero.';
                firstInvalidId = firstInvalidId || 'lease_monthly_rent';
            }

            const escRaw = String(this.lease.annual_escalation ?? '').trim();
            if (escRaw !== '') {
                const esc = Number(escRaw);
                if (!Number.isFinite(esc) || esc < 0 || esc > 100) {
                    this.leaseErrors.annual_escalation = 'Annual Escalation (%) must be between 0 and 100.';
                    firstInvalidId = firstInvalidId || 'lease_annual_escalation';
                }
            }

            const escStartRaw = String(this.lease.escalation_start_date || '').trim();
            if (escStartRaw !== '') {
                const escStart = this.parseIsoDate(escStartRaw);
                if (!escStart) {
                    this.leaseErrors.escalation_start_date = 'Enter a valid Escalation Start Date.';
                    firstInvalidId = firstInvalidId || 'lease_escalation_start_date';
                } else if (!this.canChooseLeaseEscalationDate) {
                    this.leaseErrors.escalation_start_date = 'Enter valid lease start and end dates first.';
                    firstInvalidId = firstInvalidId || 'lease_end_date';
                } else if (start && escStart.utc < start.utc) {
                    this.leaseErrors.escalation_start_date = 'Escalation Start Date cannot precede the Lease Start Date.';
                    firstInvalidId = firstInvalidId || 'lease_escalation_start_date';
                } else if (end && escStart.utc > end.utc) {
                    this.leaseErrors.escalation_start_date = 'Escalation Start Date cannot be after the Lease End Date.';
                    firstInvalidId = firstInvalidId || 'lease_escalation_start_date';
                }
            }

            }
            if (firstInvalidId) {
                this.leaseVisited = true;
                this.leaseValidationSummary = `Please complete the required fields in ${this.propertyTenure === 'owned' ? 'Site Details' : 'Lease Documents'} before saving.`;
                this.$nextTick(() => {
                    const target = document.getElementById(firstInvalidId);
                    target?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    target?.focus();
                });
                return false;
            }

            return true;
        },

        // ---- Section 4: Project Plan handlers ----
        soaHasDetails,

        ensureFinalRetentionSoa() {
            if (this.readOnlyDnd || !this.projectPlan.certificate_of_completion_file || !this.retentionCents
                || this.projectPlan.soas.some(row => row.is_retention)) return;
            const rows = this.projectPlan.soas;
            const onlyBlank = rows.length === 1 && !soaHasDetails(rows[0]);
            if (this.soaTotalAmountCents !== this.contractCostCents - this.retentionCents
                || (!onlyBlank && this.soaRowIssues.length)) return;
            const row = onlyBlank ? rows[0] : emptySoa(this.nextSoaKey++);
            Object.assign(row, { is_retention: true, amount: (this.retentionCents / 100).toFixed(2) });
            if (!onlyBlank) rows.push(row);
            this.isDirty = true;
        },

        addSoa() {
            if (this.isSubmitting || this.readOnlyDnd) return;
            if (this.projectPlan.soas.some(row => row.is_retention)) return;
            if (this.atRetentionLimit) {
                this.soaLimitAttempt = { add: true };
                this.$nextTick?.(() => document.getElementById('pp_soa_billing_error')?.scrollIntoView({ block: 'nearest' }));
                return;
            }
            if (!this.canAddSoa) return;
            const incomplete = this.projectPlan.soas.findIndex(row =>
                ['date', 'statement', 'voucher', 'amount', 'paid'].some(field => String(row[field] ?? '').trim() === '')
                || this.soaPaymentExceedsAmount(row)
                || this.soaRowIssues.some(issue => issue.index === this.projectPlan.soas.indexOf(row)));
            if (incomplete !== -1) {
                this.projectPlanErrors.soas = `Complete all required fields for SOA ${incomplete + 1} before adding another SOA.`;
                return;
            }
            this.soaLimitAttempt = null;
            this.projectPlanErrors.soas = '';
            this.projectPlan.soas.push(emptySoa(this.nextSoaKey++));
            this.isDirty = true;
        },

        removeLastSoa() {
            if (this.isSubmitting || this.projectPlan.soas.length <= 1) return;
            const index = this.projectPlan.soas.length - 1;
            const row = this.projectPlan.soas.pop();
            this.soaLimitAttempt = null;
            for (const feedback of Object.values(this.soaFieldFeedback[row.rowKey] ?? {})) {
                clearTimeout(feedback.timer);
            }
            delete this.soaFieldFeedback[row.rowKey];
            this.revokeUploadedFile('pp_soa_voucher_' + index);
            this.revokeUploadedFile('pp_soa_statement_' + index);
            this.projectPlanErrors.soas = '';
            this.refreshProjectPlanValidationSummary();
            this.isDirty = true;
        },

        soaOutstanding(row) {
            return this.soaPaymentExceedsAmount(row) ? null : (soaCents(row.amount) - soaCents(row.paid)) / 100;
        },

        soaPaymentExceedsAmount({ amount, paid }) {
            return Number(paid || 0) > Number(amount || 0);
        },

        showSoaFieldFeedback(row, field, message, persistent = false) {
            this.soaFieldFeedback[row.rowKey] ??= {};
            const feedback = this.soaFieldFeedback[row.rowKey];
            clearTimeout(feedback[field]?.timer);
            feedback[field] = {
                message,
                visible: true,
                timer: persistent ? null : setTimeout(() => {
                    feedback[field].visible = false;
                }, 2200),
            };
        },

        hideSoaFieldFeedback(row, field) {
            const feedback = this.soaFieldFeedback[row.rowKey]?.[field];
            if (!feedback) return;

            clearTimeout(feedback.timer);
            feedback.visible = false;
        },

        get soaHeldCents() {
            return this.projectPlan.certificate_of_completion_file ? 0 : (this.retentionCents ?? 0);
        },

        get soaLimitCents() {
            return this.canStartSoa ? this.contractCostCents - this.soaHeldCents : null;
        },

        get soaAvailableCents() {
            return Math.max(0, this.soaLimitCents - this.soaTotalAmountCents);
        },

        get atRetentionLimit() {
            return this.soaHeldCents > 0 && this.soaTotalAmountCents === this.soaLimitCents;
        },

        get canAddSoa() {
            return this.canStartSoa && !this.retentionPercentageError && this.soaAvailableCents > 0;
        },

        canEditSoa(row) {
            return this.canStartSoa && (this.canAddSoa || soaHasDetails(row));
        },

        soaRowMaxCents(row) {
            return Math.max(0, this.soaLimitCents - (this.soaTotalAmountCents - soaCents(row.amount)));
        },

        checkSoaLimit(row, value) {
            const exceeds = this.canStartSoa && soaCents(value) > this.soaRowMaxCents(row);
            this.soaLimitAttempt = exceeds ? { key: row.rowKey, cents: soaCents(value) } : null;
            return exceeds;
        },

        get soaLimitAlert() {
            if (!this.canStartSoa || !this.soaLimitAttempt) return '';
            if (this.soaLimitAttempt.add) {
                return this.atRetentionLimit
                    ? 'Billing limit reached. To bill retention, complete the Project Plan requirements and upload the Certificate of Completion.'
                    : '';
            }
            const index = this.projectPlan.soas.findIndex(row => row.rowKey === this.soaLimitAttempt.key);
            if (index < 0) return '';
            const maximum = this.soaRowMaxCents(this.projectPlan.soas[index]);
            if (this.soaLimitAttempt.cents <= maximum) return '';
            const reason = this.soaHeldCents ? ' Upload the Certificate of Completion to bill retention.' : '';
            return `SOA ${index + 1} cannot exceed ${this.formatSoaCurrency(maximum / 100)}.${reason}`;
        },

        onSoaMoneyInput(row, field, event) {
            const input = event.target;
            if (field === 'amount' && this.checkSoaLimit(row, input.value)) {
                input.value = row.amount;
                return;
            }
            if (this.soaPaymentExceedsAmount({ ...row, [field]: input.value })) {
                input.value = row[field];
                this.showSoaFieldFeedback(row, field, field === 'amount' ? 'Below paid' : 'Over SOA limit');
                return;
            }

            if (field === 'paid' || input.value !== '') this.hideSoaFieldFeedback(row, field);
            if (row[field] === input.value) return;
            row[field] = input.value;
            this.isDirty = true;
            this.projectPlanErrors.soas = '';
        },

        onSoaUpload(row, field, event) {
            const input = event.target;
            const file = input.files?.[0];
            if (!file) return;

            const allowedType = /\.(pdf|png|jpe?g)$/i.test(file.name)
                && (!file.type || ['application/pdf', 'image/png', 'image/jpeg'].includes(file.type));
            if (!allowedType || file.size > projectFileLimit) {
                input.value = '';
                this.showSoaFieldFeedback(row, field, allowedType ? 'Max 10 MB' : 'PDF, PNG or JPG', !row[field]);
                return;
            }

            this.registerUploadedFile(input.id, file);
            row[field] = file.name;
            this.hideSoaFieldFeedback(row, field);
            this.isDirty = true;
            this.projectPlanErrors.soas = '';
        },

        soaUploadFeedback(row, field) {
            const feedback = this.soaFieldFeedback[row.rowKey]?.[field];
            if (feedback?.visible) return feedback.message;
            if (row[field]) return '';

            return field === 'voucher' ? 'CV required' : 'File required';
        },

        finalSoaDisplay(amount) {
            return String(amount ?? '').replace(/\.00$/, '');
        },

        formatSoaCurrency(amount) {
            return amount === null ? '—' : formatPhpCurrency(amount, '₱');
        },

        get soaTotalAmountCents() {
            return this.projectPlan.soas.reduce((total, row) => total + soaCents(row.amount), 0);
        },

        soaMinDate(index) {
            const previous = this.parseIsoDate(this.projectPlan.soas[index - 1]?.date);
            if (!previous) return null;
            const next = new Date(previous.utc);
            next.setUTCDate(next.getUTCDate() + 1);
            return next.toISOString().slice(0, 10);
        },

        get soaRowIssues() {
            const rows = this.projectPlan.soas;
            if (!rows.some(soaHasDetails)) return [];

            const issues = [];
            const required = {
                date: 'Date required',
                statement: 'File required',
                voucher: 'CV required',
                amount: 'Amount required',
                paid: 'Paid required',
            };
            for (const [index, row] of rows.entries()) {
                for (const [field, message] of Object.entries(required)) {
                    if (String(row[field] ?? '').trim() === '') issues.push({ index, field, message });
                }
                const minimum = this.soaMinDate(index);
                if (minimum && row.date && row.date < minimum) {
                    issues.push({ index, field: 'date', message: 'Date must be after the previous SOA' });
                }
                if (String(row.amount ?? '').trim() !== '' && this.soaPaymentExceedsAmount(row)) {
                    issues.push({ index, field: 'paid', message: 'Over SOA limit' });
                }
            }
            return issues;
        },

        get soaBillingError() {
            if (!this.projectPlan.soas.some(soaHasDetails)) return '';
            if (!this.canStartSoa) {
                return 'Enter the awarded Total Project Cost before starting an SOA.';
            }
            if (this.soaHeldCents && this.soaTotalAmountCents === this.soaLimitCents && !soaCents(this.projectPlan.soas.at(-1)?.amount)) {
                return 'Billing limit reached. Upload the Certificate of Completion before adding another SOA.';
            }
            if (this.soaHeldCents && this.soaTotalAmountCents > this.soaLimitCents) {
                return `Total SOA Amount cannot exceed ${this.formatSoaCurrency(this.soaLimitCents / 100)} until the Certificate of Completion is uploaded.`;
            }
            return this.soaTotalAmountCents > this.contractCostCents ? 'Total SOA Amount cannot exceed the Total Project Cost.' : '';
        },

        validateSoas(quiet = false) {
            const issues = this.canStartSoa ? this.soaRowIssues : [];
            if (!issues.length && !this.soaBillingError) return true;
            if (quiet) return false;

            for (const { index, field, message } of issues) {
                if (field !== 'statement' && field !== 'voucher') {
                    this.showSoaFieldFeedback(this.projectPlan.soas[index], field, message);
                }
            }
            const first = issues[0];
            const targetId = this.canStartSoa
                ? (first ? `pp_soa_${first.field}_${first.index}` : 'pp_soa_billing_error')
                : 'pp_soa_start_hint';
            this.$nextTick(() => {
                const target = document.getElementById(targetId);
                target?.scrollIntoView({ block: 'center' });
                target?.focus();
            });
            return false;
        },

        get soaTotals() {
            const billed = this.soaTotalAmountCents;
            const paid = this.projectPlan.soas.reduce((total, row) => total + soaCents(row.paid), 0);
            const cost = this.contractCostCents;
            const hasExcessPayment = this.projectPlan.soas.some(row => this.soaPaymentExceedsAmount(row));
            return {
                billed: billed / 100,
                paid: hasExcessPayment ? null : paid / 100,
                outstanding: hasExcessPayment ? null : (billed - paid) / 100,
                unbilled: cost === null || billed > cost ? null : (cost - billed) / 100,
                remaining: cost === null || hasExcessPayment ? null : (cost - paid) / 100,
            };
        },

        get projectCostDisplay() {
            const cost = this.awardedContractor?.total_contract_cost;
            return cost == null || cost === '' ? '' : formatPhpCurrency(cost, '');
        },

        get retentionPercentageDisplay() {
            return String(this.projectPlan.retention_percentage ?? '').replace(/\.00$/, '');
        },

        get awardedContractor() {
            return this.projectPlan.contractors.find(row => row.awarded === 'yes');
        },

        get contractCostCents() {
            const value = this.awardedContractor?.total_contract_cost;
            return /^\d{1,12}(?:\.\d{1,2})?$/.test(String(value ?? '')) ? soaCents(value) : null;
        },

        get retentionPercentageError() {
            const value = String(this.projectPlan.retention_percentage ?? '').trim();
            if (!value) return '';
            return /^\d+(?:\.\d{1,2})?$/.test(value) && Number(value) > 0 && Number(value) <= 100
                ? '' : 'Enter a percentage from 0.01 to 100 with up to two decimal places.';
        },

        get retentionCents() {
            const percentage = this.projectPlan.retention_percentage;
            if (!this.canStartSoa || !Number(percentage) || this.retentionPercentageError) return null;
            // Use integer basis points to round half cents exactly at any allowed project cost.
            const product = BigInt(this.contractCostCents) * BigInt(Math.round(Number(percentage) * 100));
            return Number((product + 5000n) / 10000n);
        },

        get retentionAmount() {
            return this.retentionCents === null ? null : this.retentionCents / 100;
        },

        get canStartSoa() {
            return this.contractCostCents !== null
                && this.projectPlan.contractors.filter(row => row.awarded === 'yes').length === 1;
        },

        get hasCompleteBidAward() {
            return this.canStartSoa
                && Object.keys(this.biddingIssues).length === 0
                && this.hasBidComparison;
        },

        missingContractorFields(contractor) {
            return Object.entries(biddingFields).filter(([field]) => !String(contractor?.[field] ?? '').trim());
        },

        canAwardContractor(contractor) {
            return this.hasBidComparison && this.missingContractorFields(contractor).length === 0;
        },

        timelinePrerequisite(field) {
            if (!this.hasCompleteBidAward) {
                const missing = this.projectPlan.contractors.findIndex(row => this.missingContractorFields(row).length > 0);
                if (missing !== -1) return `Bidder ${missing + 1}: ${this.biddingPrerequisite('award', missing)}`;
                if (!this.hasBidComparison) return 'Upload the Bid Comparison Report first.';
                if (!this.awardedContractor) return 'Select an awarded contractor first.';
                return 'Enter a valid Total Project Cost first.';
            }
            if (field !== 'project_type' && !this.projectPlan.project_type) return 'Select a Project Type first.';
            if (field === 'actual_end_date' && !this.parseIsoDate(this.projectPlan.start_date)) {
                return 'Enter a valid Project Start Date first.';
            }
            return '';
        },

        biddingPrerequisite(field, index = null) {
            if (field === 'award') {
                const row = this.projectPlan.contractors[index];
                if (!row) return '';
                const missing = this.missingContractorFields(row);
                if (missing.length) return missing.map(([, [, message]]) => message).join(' ');
                return this.hasBidComparison ? '' : 'Upload the Bid Comparison Report before selecting an awarded contractor.';
            }
            if (!this.awardedContractor) return 'Select an awarded contractor first.';
            if (field === 'cost') return '';
            if (!this.canStartSoa) return 'Enter a valid Total Project Cost before setting retention.';
            if (field === 'amount' && this.retentionAmount === null) {
                return 'Enter a valid Percentage to calculate the Retention Amount.';
            }
            return '';
        },

        get biddingIssues() {
            const contractors = this.projectPlan.contractors;
            const awardedCount = contractors.filter(row => row.awarded === 'yes').length;
            const fields = [...Object.keys(biddingFields), 'total_contract_cost', 'bid_comparison_file'];
            const started = contractors.length > 1 || awardedCount > 0
                || contractors.some(row => fields.some(field => String(row[field] ?? '').trim() !== ''));
            if (!started) return {};

            const issues = {};
            contractors.forEach((row, index) => {
                for (const [, [slot, message]] of this.missingContractorFields(row)) {
                    issues[`pp_contractor_${slot}_${index}`] = message;
                }
            });
            if (awardedCount !== 1) issues.pp_contractor_award_0 = 'Select one contractor for the award.';
            if (awardedCount > 0 && !this.hasBidComparison) {
                issues.pp_bid_comparison_input = 'Upload the Bid Comparison Report for multiple bidders.';
            }
            return issues;
        },

        validateBidding(quiet = false) {
            const issues = this.biddingIssues;
            const [first] = Object.keys(issues);
            if (!first) return true;
            if (quiet) return false;

            this.biddingFieldErrors = issues;
            this.$nextTick(() => {
                const target = document.getElementById(first);
                target?.scrollIntoView({ block: 'center' });
                target?.focus();
            });
            return false;
        },

        get canUploadBidComparison() {
            return this.projectPlan.contractors.filter(row => !this.missingContractorFields(row).length).length >= 2;
        },

        get hasBidComparison() {
            return this.projectPlan.contractors.length <= 1 || Boolean(this.projectPlan.bid_comparison_file);
        },

        requestDealerAction(title, message, action, confirmLabel = 'Confirm') {
            const dialog = this.$refs?.dealerActionDialog;
            if (!dialog || dialog.open) return;
            this.pendingDealerAction = { title, message, action, confirmLabel };
            dialog.showModal();
        },

        cancelDealerAction() {
            this.pendingDealerAction = null;
            this.$refs.dealerActionDialog?.close();
        },

        acceptDealerAction() {
            const action = this.pendingDealerAction?.action;
            this.pendingDealerAction = null;
            this.$refs.dealerActionDialog?.close();
            if (action) action();
        },

        requestDealerFileRemoval(title, action, affectsAward = false) {
            this.requestDealerAction(
                `Remove ${title}?`,
                `This will remove the file from this dealer. ${affectsAward ? 'The contractor’s award will also be cleared. ' : ''}Dependent steps and requests may be affected when changes are saved.`,
                action,
            );
        },

        requestContractorRemoval(index) {
            const contractor = this.projectPlan.contractors[index];
            if (!contractor || this.isSubmitting || this.projectPlan.contractors.length <= 1) return;
            if (contractor.awarded === 'yes' || contractor.inspection_report_file || contractor.proposal_file || contractor.bid_comparison_file) {
                const awardMessage = contractor.awarded === 'yes' ? ' The award and its project cost will also be removed, which may affect billing.' : '';
                this.requestDealerAction('Remove contractor?', `This removes ${contractor.name || 'this contractor'} and its bidding files.${awardMessage}`, () => this.removeContractor(index));
                return;
            }
            this.removeContractor(index);
        },

        requestContractorAwardChange(selectedIndex, event) {
            const contractor = this.projectPlan.contractors[selectedIndex];
            if (!contractor) return;
            if (contractor.awarded !== 'yes' && !this.canAwardContractor(contractor)) {
                event.target.checked = false;
                return;
            }
            const oldIndex = this.projectPlan.contractors.findIndex(row => row.awarded === 'yes');
            if (oldIndex === selectedIndex) {
                event.target.checked = true;
                this.requestDealerAction('Clear the project award?',
                    `This will remove ${contractor.name} as the awarded contractor.${this.awardBillingWarning} Select a winner again before saving, then review the project cost, retention and billing.`,
                    () => {
                        contractor.awarded = 'no';
                        this.onProjectPlanFieldChange('contractors', '');
                    }, 'Clear award');
                return;
            }
            if (oldIndex < 0) {
                this.onContractorAwardChange(selectedIndex);
                return;
            }
            const selectedInput = event.target;
            selectedInput.checked = false;
            const oldInput = selectedInput.ownerDocument.getElementById(`pp_contractor_award_${oldIndex}`);
            if (oldInput) oldInput.checked = true;
            this.requestDealerAction('Change awarded contractor?',
                `Switch the award from ${this.awardedContractor.name} to ${contractor.name}?${this.awardBillingWarning} Review the project cost, retention, and SOA billing before saving.`,
                () => {
                    this.onContractorAwardChange(selectedIndex);
                    this.$nextTick(() => { selectedInput.checked = true; });
                }, 'Change Contractor');
        },

        requestAddContractor() {
            if (this.isSubmitting || !this.validatePreviousContractor()) return;
            if (this.awardedContractor && this.awardBillingWarning) {
                return this.requestDealerAction('Add another contractor?',
                    'This project already has SOA entries. Adding a contractor keeps the existing award and requires a bid comparison report.',
                    () => this.addContractor(), 'Add contractor');
            }
            return this.addContractor();
        },

        validatePreviousContractor() {
            const index = this.projectPlan.contractors.length - 1;
            if (index < 0) return true;
            const missing = this.missingContractorFields(this.projectPlan.contractors[index]);
            if (!missing.length) return true;

            for (const [, [slot, message]] of missing) {
                this.biddingFieldErrors[`pp_contractor_${slot}_${index}`] = message;
            }
            this.showToast('Complete the current contractor', 'Enter the contractor name and upload the Site Occular Report and Bid Proposal before adding another contractor.', 'warning');
            const first = `pp_contractor_${missing[0][1][0]}_${index}`;
            this.$nextTick(() => {
                const target = document.getElementById(first);
                target?.scrollIntoView({ block: 'center' });
                target?.focus();
            });
            return false;
        },

        get awardBillingWarning() {
            return this.projectPlan.soas.some(soaHasDetails) ? ' This project already has SOA entries.' : '';
        },

        addContractor() {
            if (this.isSubmitting || !this.validatePreviousContractor()) return;
            this.projectPlan.contractors.push({
                id: null,
                rowKey: this.nextContractorKey++,
                bid_comparison: '',
                bid_comparison_file: '',
                name: '',
                awarded: 'no',
                award_reason: '',
                total_contract_cost: '',
                proposal_file: '',
                inspection_report_file: '',
            });
            this.isDirty = true;
        },

        removeContractor(index) {
            if (this.isSubmitting || this.projectPlan.contractors.length <= 1) {
                return;
            }
            this.projectPlan.contractors.splice(index, 1);
            this.shiftRowUploads(['pp_contractor_proposal_', 'pp_contractor_inspection_', 'pp_contractor_comparison_'], index, this.projectPlan.contractors.length);
            this.biddingFieldErrors = {};
            this.isDirty = true;
            this.projectPlanErrors.contractors = '';
            this.refreshProjectPlanValidationSummary();
        },

        shiftRowUploads(prefixes, index, remainingCount) {
            for (const prefix of prefixes) {
                this.revokeUploadedFile(prefix + index);
                for (let i = index; i < remainingCount; i++) {
                    const next = this.uploadedFileRegistry[prefix + (i + 1)];
                    if (next) this.uploadedFileRegistry[prefix + i] = next;
                    delete this.uploadedFileRegistry[prefix + (i + 1)];
                }
            }
        },

        onContractorNameChange(index, name) {
            const contractor = this.projectPlan.contractors[index];
            contractor.name = name;
            if (name.trim()) {
                delete this.biddingFieldErrors[`pp_contractor_name_${index}`];
            } else {
                contractor.awarded = 'no';
            }
            this.onProjectPlanFieldChange('contractors', name);
        },

        onContractorAwardChange(selectedIndex) {
            if (!this.canAwardContractor(this.projectPlan.contractors[selectedIndex])) return;

            this.projectPlan.contractors.forEach((contractor, index) => {
                contractor.awarded = index === selectedIndex ? 'yes' : 'no';
            });
            delete this.biddingFieldErrors.pp_contractor_award_0;
            this.isDirty = true;
            this.projectPlanErrors.contractors = '';
            this.refreshProjectPlanValidationSummary();
        },

        onContractorFileSelected(index, field, event) {
            const files = event?.target?.files;
            if (files && files.length && this.projectPlan.contractors[index]) {
                this.registerUploadedFile(event.target?.id, files[0]);
                this.projectPlan.contractors[index][field] = files[0].name;
                delete this.biddingFieldErrors[event.target.id];
                this.isDirty = true;
                this.projectPlanErrors.contractors = '';
                this.refreshProjectPlanValidationSummary();
            }
        },

        clearContractorFile(index, field, inputId) {
            this.revokeUploadedFile(inputId);
            if (this.projectPlan.contractors[index]) {
                this.projectPlan.contractors[index][field] = '';
                this.projectPlan.contractors[index].awarded = 'no';
                this.isDirty = true;
            }
            const input = document.getElementById(inputId);
            if (input) {
                input.value = '';
                this.$nextTick(() => input.focus());
            }
        },

        onProjectPlanFileSelected(fieldKey, event) {
            const files = event?.target?.files;
            if (files && files.length) {
                if ((fieldKey === 'certificate_of_completion_file' && !this.canUploadCompletionCertificate)
                    || (fieldKey === 'bid_comparison_file' && !this.canUploadBidComparison)) {
                    event.target.value = '';
                    return;
                }
                this.registerUploadedFile(event.target?.id, files[0]);
                this.projectPlan[fieldKey] = files[0].name;
                if (fieldKey === 'certificate_of_completion_file') {
                    this.projectPlanErrors.soas = '';
                    this.soaLimitAttempt = null;
                    this.ensureFinalRetentionSoa();
            this.syncCityPresetState();
            this.$watch('lease.city', () => {
                if (!this.cityDropdownOpen && !this.cityManualMode) {
                    this.syncCityPresetState();
                }
            });
                }
                if (fieldKey === 'bid_comparison_file') delete this.biddingFieldErrors.pp_bid_comparison_input;
                if (fieldKey === 'final_architectural_plan_file') this.projectPlan.architectural_approval_status = '';
                this.isDirty = true;
                if (fieldKey in this.projectPlanErrors) {
                    this.projectPlanErrors[fieldKey] = '';
                    this.refreshProjectPlanValidationSummary();
                }
            }
        },

        clearProjectPlanFile(fieldKey, inputId) {
            this.revokeUploadedFile(inputId);
            this.projectPlan[fieldKey] = '';
            if (fieldKey === 'ocular_inspection_report_file') this.projectPlan.ocular_inspection_status = 'pending';
            if (fieldKey === 'final_architectural_plan_file') this.projectPlan.architectural_approval_status = '';
            this.isDirty = true;
            const input = document.getElementById(inputId);
            if (input) {
                input.value = '';
                input.focus();
            }
        },

        get missingEngineeringPlans() {
            const disciplines = this.projectPlan.disciplines;
            return Object.keys(disciplines).filter(key =>
                disciplines[key].status !== 'not_applicable' && !String(disciplines[key].plan_file || '').trim()
            );
        },

        get canUploadCompletionCertificate() {
            const pp = this.projectPlan;
            const { project_type, start_date, actual_end_date, turnover_date, punch_list_resolved } = pp;
            return Boolean(project_type && punch_list_resolved
                && [start_date, actual_end_date, turnover_date].every(date => this.parseIsoDate(date))
                && start_date <= actual_end_date && actual_end_date <= turnover_date
                && (!pp.revised_target_date || pp.target_revision_reason?.trim())
                && this.isOcularInspectionCompleted && pp.ocular_inspection_report_file
                && this.isArchitecturalDesignApproved && pp.final_architectural_plan_file
                && this.hasCompleteBidAward
                && Object.keys(this.projectPermitErrors(Object.keys(projectPermitLabels))).length === 0
                && this.missingEngineeringPlans.length === 0);
        },

        get canSetProjectTurnoverDate() {
            const { start_date, actual_end_date } = this.projectPlan;
            return Boolean(parseIsoDate(start_date) && parseIsoDate(actual_end_date) && start_date <= actual_end_date);
        },

        get canResolvePunchList() {
            const { turnover_date, actual_end_date, soas } = this.projectPlan;
            return this.canSetProjectTurnoverDate && Boolean(parseIsoDate(turnover_date)) && turnover_date >= actual_end_date
                && this.hasCompleteBidAward && !this.retentionPercentageError
                && (this.contractCostCents === (this.retentionCents ?? 0) || soas.some(soaHasDetails))
                && this.soaRowIssues.length === 0 && !this.soaBillingError;
        },

        setPunchListResolved(resolved) {
            if (resolved && !this.canResolvePunchList) return;
            this.projectPlan.punch_list_resolved = resolved;
            this.onProjectPlanFieldChange('punch_list_resolved', resolved);
        },

        onDisciplineChanged() {
            this.isDirty = true;
            this.discardLockedCompletionCertificate();
            this.projectPlanErrors.engineering_plans = '';
            this.refreshProjectPlanValidationSummary();
        },

        onDisciplineFileSelected(disciplineKey, event) {
            const files = event?.target?.files;
            if (files && files.length && this.projectPlan.disciplines[disciplineKey]) {
                this.registerUploadedFile(event.target?.id, files[0]);
                this.projectPlan.disciplines[disciplineKey].plan_file = files[0].name;
                this.onDisciplineChanged();
            }
        },

        clearDisciplineFile(disciplineKey, inputId) {
            this.revokeUploadedFile(inputId);
            if (this.projectPlan.disciplines[disciplineKey]) {
                this.projectPlan.disciplines[disciplineKey].plan_file = '';
                this.onDisciplineChanged();
            }
            const input = document.getElementById(inputId);
            if (input) {
                input.value = '';
                input.focus();
            }
        },

        discardLockedCompletionCertificate() {
            const certificateInput = 'pp_certificate_of_completion_input';
            if (this.uploadedFileRegistry[certificateInput]?.isObjectUrl && !this.canUploadCompletionCertificate) {
                this.revokeUploadedFile(certificateInput);
                const input = document.getElementById(certificateInput);
                if (input) input.value = '';
                this.projectPlan.certificate_of_completion_file = this.savedCompletionCertificate?.name || '';
                if (this.savedCompletionCertificate) this.uploadedFileRegistry[certificateInput] = this.savedCompletionCertificate;
            }
        },

        onProjectPlanFieldChange(fieldName, value) {
            this.isDirty = true;
            this.discardLockedCompletionCertificate();
            if (fieldName in this.projectPlanErrors && String(value ?? '').trim() !== '') {
                this.projectPlanErrors[fieldName] = '';
            }
            if (fieldName === 'revised_target_date' && String(value || '').trim() === '') {
                this.projectPlanErrors.target_revision_reason = '';
            }
            this.refreshProjectPlanValidationSummary();
        },

        refreshProjectPlanValidationSummary() {
            const hasAny = Object.values(this.projectPlanErrors).some((msg) => Boolean(msg));
            if (!hasAny) {
                this.projectPlanValidationSummary = '';
            }
        },

        clearProjectPlanErrors() {
            Object.keys(this.projectPlanErrors).forEach((key) => {
                this.projectPlanErrors[key] = '';
            });
            this.biddingFieldErrors = {};
            this.projectPlanValidationSummary = '';
        },

        projectPermitStarted(permit) {
            return (permit === 'building' ? ['number', 'date', 'file'] : ['number', 'file']).some(field =>
                String(this.projectPlan[permit + '_permit_' + field] ?? '').trim() !== ''
            );
        },

        projectPermitErrors(requiredPermits = []) {
            const errors = {};
            for (const [permit, label] of Object.entries(projectPermitLabels)) {
                if (!this.projectPermitStarted(permit) && !requiredPermits.includes(permit)) continue;

                const prefix = permit + '_permit_';
                if (!String(this.projectPlan[prefix + 'number'] ?? '').trim()) {
                    errors[prefix + 'number'] = `Enter the ${label} number.`;
                }
                if (permit === 'building' && !this.parseIsoDate(this.projectPlan[prefix + 'date'])) {
                    errors[prefix + 'date'] = `Enter the ${label} validity date.`;
                }
                if (!this.projectPlan[prefix + 'file']) {
                    errors[prefix + 'file'] = `Upload the ${label} file.`;
                }
            }
            return errors;
        },

        validateProjectPermits(quiet = false) {
            const errors = this.projectPermitErrors();
            const [first] = Object.keys(errors);
            if (!first) return true;
            if (quiet) return false;

            Object.assign(this.projectPlanErrors, errors);
            this.$nextTick(() => {
                const target = document.getElementById('pp_' + first + (first.endsWith('_file') ? '_input' : ''));
                target?.scrollIntoView({ block: 'center' });
                target?.focus();
            });
            return false;
        },

        validateProjectPlan() {
            this.clearProjectPlanErrors();
            const pp = this.projectPlan;
            let firstInvalidId = null;

            if (this.retentionPercentageError) {
                this.projectPlanErrors.retention_percentage = this.retentionPercentageError;
                firstInvalidId = 'pp_retention_percentage';
            }
            if (!pp.project_type) {
                this.projectPlanErrors.project_type = 'Please select a Project Type (Ground-Up Construction or Renovation).';
                firstInvalidId = firstInvalidId || 'pp_project_type';
            }

            if (pp.start_date && pp.actual_end_date && pp.actual_end_date < pp.start_date) {
                this.projectPlanErrors.actual_end_date = 'Project End Date must be on or after Project Start Date.';
                firstInvalidId = firstInvalidId || 'pp_actual_end_date';
            }

            if (String(pp.revised_target_date || '').trim() !== '' && String(pp.target_revision_reason || '').trim() === '') {
                this.projectPlanErrors.target_revision_reason = 'Provide a reason whenever revising the target turnover date.';
                firstInvalidId = firstInvalidId || 'pp_target_revision_reason';
            }

            const contractors = pp.contractors || [];
            const awarded = contractors.filter((c) => c.awarded === 'yes');
            this.biddingFieldErrors = this.biddingIssues;
            firstInvalidId ||= Object.keys(this.biddingFieldErrors)[0];

            if (awarded.length === 1) {
                if (this.contractCostCents === null) {
                    this.projectPlanErrors.contractors = 'Enter a valid Total Project Cost.';
                    firstInvalidId = firstInvalidId || 'pp_total_contract_cost';
                } else if (!this.hasBidComparison) {
                    this.projectPlanErrors.bid_comparison_file = 'Upload the Bid Comparison Report for multiple bidders.';
                    firstInvalidId ||= 'pp_bid_comparison_input';
                }
            }

            const constructionStarted = ['under_construction', 'completed', 'turned_over'].includes(pp.project_status);
            if (constructionStarted && awarded.length !== 1 && !this.projectPlanErrors.contractors) {
                this.projectPlanErrors.contractors = 'Starting construction requires a recorded contractor award.';
                firstInvalidId ||= 'pp_contractor_name_0';
            }
            const permitErrors = this.projectPermitErrors(constructionStarted ? ['building'] : []);
            for (const [field, message] of Object.entries(permitErrors)) {
                this.projectPlanErrors[field] = message;
                firstInvalidId ||= 'pp_' + field + (field.endsWith('_file') ? '_input' : '');
            }

            if (String(pp.turnover_date || '').trim() !== '' || pp.project_status === 'turned_over') {
                if (!String(pp.actual_end_date || '').trim()) {
                    this.projectPlanErrors.actual_end_date = 'Record the Project End Date before recording turnover.';
                    firstInvalidId = firstInvalidId || 'pp_actual_end_date';
                } else if (String(pp.turnover_date || '').trim() !== '' && pp.turnover_date < pp.actual_end_date) {
                    this.projectPlanErrors.turnover_date = 'Project Turnover Date cannot precede the Project End Date.';
                    firstInvalidId = firstInvalidId || 'pp_turnover_date';
                }
                if (pp.punch_list_resolved && !this.canResolvePunchList) {
                    this.projectPlanErrors.punch_list_resolved = 'Complete Bidding and SOA, and enter the Project Turnover Date before confirming the punch list.';
                    firstInvalidId ||= 'pp_punch_list_unresolved';
                } else if (!pp.punch_list_resolved) {
                    this.projectPlanErrors.punch_list_resolved = 'All punch-list items must be resolved before recording turnover.';
                    firstInvalidId = firstInvalidId || 'pp_punch_list_resolved';
                }
            }

            if (firstInvalidId) {
                this.projectPlanVisited = true;
                this.projectPlanValidationSummary = 'Please complete the required fields and prerequisites in Project Plan before saving.';
                this.$nextTick(() => {
                    const target = document.getElementById(firstInvalidId);
                    target?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    target?.focus();
                });
                return false;
            }

            return true;
        },

        // ---- Validation & Save ----
        refreshValidationSummary() {
            const hasAny = Object.values(this.errors).some((msg) => Boolean(msg));
            if (!hasAny) {
                this.validationSummary = '';
            }
        },

        clearAllErrors() {
            Object.keys(this.errors).forEach((key) => {
                this.errors[key] = '';
            });
            this.validationSummary = '';
        },

        validateDealerInformation() {
            this.clearAllErrors();

            let firstInvalidId = null;

            if (this.companyName.trim() === '') {
                this.errors.company_name = 'Please select a registered company or register a new one.';
                firstInvalidId = firstInvalidId || 'company_name_search';
            }

            if (this.dealerName.trim() === '') {
                this.errors.dealer_name = 'Proposed Dealer Name is required before continuing.';
                firstInvalidId = firstInvalidId || 'dealer_name';
            }

            if (this.facilityClassification.trim() === '') {
                this.errors.facility_classification = 'Please select a Facility Classification.';
                firstInvalidId = firstInvalidId || 'facility_classification';
            }

            if (this.facilityType.trim() === '') {
                this.errors.facility_type = 'Please select a Facility Type.';
                firstInvalidId = firstInvalidId || 'facility_type';
            }

            if (!this.hasCompleteFacilityHub) {
                this.errors.facility_hub = 'Please select a Facility Hub.';
                firstInvalidId = firstInvalidId || 'facility_hub';
            }

            if (firstInvalidId) {
                this.dealerInfoVisited = true;
                this.validationSummary = 'Please complete the required fields in Dealer Information before continuing.';
                this.$nextTick(() => {
                    const target = document.getElementById(firstInvalidId);
                    target?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    target?.focus();
                });
                return false;
            }

            return true;
        },

        focusDocumentError(inputId) {
            this.openSections.documents = true;
            this.activeStepId = 'documents';
            this.$nextTick(() => {
                const error = this.$root.querySelector(`#${inputId}-error`);
                error?.setAttribute('tabindex', '-1');
                error?.focus();
            });
        },

        requiresDealerIdentity(section) {
            return section !== 'dealer-information' && !this.hasDealerIdentity;
        },

        isSectionLocked(section) {
            if (this.leaseDirectoryView && section === 'lease-details' && this.editingSection !== section) return true;
            if (this.requiresNoticeOfAward(section)) return true;
            if (section === 'project-plan-billing' && this.propertyTenure !== 'owned' && this.applicableLeaseEndDate && this.applicableLeaseEndDate < this.todayDate) return true;
            if (this.dealerClosed && section !== 'lease-details') return true;
            if (this.readOnlyDnd || this.isSubmitting || this.requiresDealerIdentity(section)) return true;
            if (this.isCompletedEntry) return false;
            if (this.editingSection === section) return false;
            return this.savedCompleteSections.includes(section) || Boolean(this.editingSection && this.isDirty);
        },

        async activateUnfinishedSection(section, event) {
            if (this.readOnlyDnd || this.isCompletedEntry || this.isSubmitting
                || event?.target.closest('[data-company-edit], [data-dd-dealer-status]')) return;
            const target = event?.target.closest('label')?.control ?? event?.target;
            const isField = target?.matches('input:not([type="hidden"]), select, textarea');
            if (isField && this.remindToSaveBeforeEditing(section)) return;
            if (this.requiresDealerIdentity(section)) {
                if (event?.type === 'pointerdown' && isField) await this.requestSectionEdit(section);
                return;
            }
            if (this.requiresNoticeOfAward(section) || this.editingSection === section || (this.editingSection && this.isDirty)) return;
            if (isField && !this.savedCompleteSections.includes(section)) {
                await this.requestSectionEdit(section, target);
            } else if (!this.isSectionLocked(section)) {
                this.beginSectionEdit(section);
            }
        },

        async restoreEditingFocus(target) {
            if (!target || target.type === 'file') return;
            await this.$nextTick();
            if (document.activeElement === document.body && target.isConnected && !target.matches(':disabled')) {
                target.focus({ preventScroll: true });
            }
        },

        saveChangesBeforeExit() {
            const section = this.isCompletedEntry ? 'project-plan-billing' : this.editingSection;
            if (this.readOnlyDnd || !section || this.isNewDealerMissingIdentity) return null;
            if (section === 'lease-details' && (this.leaseBeforeSelection || this.lease.replace_shared_lease)) return null;
            return this.submitSection('save-before-exit', section);
        },

        async showDealerIdentityAlert(action) {
            this.dealerIdentityAlertAction = action;
            const alert = this.$refs?.dealerIdentityAlert;
            if (alert) await this.$nextTick(() => alert.focus());
        },

        remindToSaveBeforeEditing(section) {
            if (!this.editingSection || this.editingSection === section || !this.isDirty) return false;

            const label = this.editingSection === 'lease-details' && this.propertyTenure === 'owned'
                ? 'Site Details'
                : this.steps.find(step => step.id === this.editingSection)?.label || 'the current section';
            const title = 'Unsaved changes';
            const message = `Save or discard your changes in ${label} before editing another section.`;
            if (!this.toasts.some(toast => toast.title === title && toast.message === message)) {
                this.showToast(title, message, 'info');
            }
            return true;
        },

        async requestSectionEdit(section, target = null) {
            if (this.readOnlyDnd || this.isSubmitting || this.remindToSaveBeforeEditing(section)) return;
            if (this.requiresDealerIdentity(section)) {
                await this.showDealerIdentityAlert('edit');
                return;
            }
            if (this.requiresNoticeOfAward(section)) return;
            if (section === 'project-plan-billing' && this.propertyTenure !== 'owned' && this.applicableLeaseEndDate && this.applicableLeaseEndDate < this.todayDate) {
                this.showToast('Lease expired', 'Update or renew the lease before changing project work.', 'warning');
                return;
            }
            if (this.editingSection !== section) this.beginSectionEdit(section);
            await this.restoreEditingFocus(target);
        },

        beginSectionEdit(section) {
            if (this.readOnlyDnd || this.isSubmitting || this.requiresDealerIdentity(section)
                || this.requiresNoticeOfAward(section) || (this.editingSection && this.isDirty)) return;
            this.editSnapshot = this.captureSectionSnapshot();
            this.editingSection = section;
            this.activeStepId = section;
        },

        captureSectionSnapshot() {
            // Files in view mode are persisted metadata. Keep them separate from editable JSON values.
            const keys = ['companyId', 'companyName', 'companyQuery', 'dealerName',
                'facilityClassification', 'propertyTenure', 'facilityType', 'facilityHub', 'remarks', 'documents', 'lease',
                'pendingLeaseRenewal', 'currentSignedTerm', 'leaseHistoryHidden', 'projectPlan', 'statusChangedAt'];
            const values = Object.fromEntries(keys.map(key => [key, this[key]]));
            return { values: JSON.stringify(values), files: { ...this.uploadedFileRegistry } };
        },

        requestDiscardSection() {
            if (!this.isDirty) return this.cancelSectionEdit();
            this.requestDealerAction('Discard unsaved changes?',
                'Changes made since the last save in this section will be lost.',
                () => this.cancelSectionEdit(), 'Discard changes');
        },

        cancelSectionEdit() {
            if (this.isSubmitting || !this.editSnapshot) return;
            for (const file of Object.values(this.uploadedFileRegistry)) {
                if (file?.isObjectUrl) URL.revokeObjectURL(file.url);
            }
            Object.assign(this, JSON.parse(this.editSnapshot.values));
            this.uploadedFileRegistry = { ...this.editSnapshot.files };
            this.leaseBeforeSelection = null;
            this.leaseFilesBeforeSelection = null;
            this.replacePendingLeaseConfirmed = false;
            this.sharedLeaseEditing = false;
            this.$root?.querySelectorAll('input[type=file]').forEach(input => { input.value = ''; });
            this.companyDropdownOpen = false;
            this.documentFileErrors = {};
            this.clearAllErrors();
            this.clearLeaseErrors();
            this.clearProjectPlanErrors();
            this.isDirty = false;
            this.editingSection = null;
            this.editSnapshot = null;
        },

        saveEditingSection(section) {
            if (this.editingSection !== section || !this.isDirty || this.isSubmitting) return;
            return this.submitSection('continue', section);
        },

        async saveCompletedEntryChanges() {
            if (this.isSubmitting) return;
            const saved = await this.submitSection('continue', 'project-plan-billing');
            if (saved && this.completedUrl) {
                window.location.href = this.completedUrl;
            }
        },

        get canCompleteSavedEntry() {
            return this.readyToComplete && Boolean(this.completionUrl) && !this.isDirty;
        },

        openCompletionDialog() {
            const dialog = this.$refs.completeEntryDialog;
            if (dialog.open) return;

            this.completionError = '';
            dialog.showModal();
        },

        keepEditingDealerIdentity() {
            this.cancelPageExit();
            const field = this.companyId ? '#dealer_name' : '#company_name_search';
            this.$nextTick(() => this.$root.querySelector(field)?.focus());
        },

        async submitSection(action, section = 'dealer-information', decision = null, renewalContract = null) {
            if (this.isNewDealerMissingIdentity) {
                await this.showDealerIdentityAlert('save');
                return false;
            }

            const combinedSave = this.isCompletedEntry && !decision && section === 'project-plan-billing';
            if (this.isSubmitting || this.requiresDealerIdentity(section) || (!combinedSave && this.requiresNoticeOfAward(section))) {
                return;
            }

            const saveBeforeExit = action === 'save-before-exit';
            const scope = !this.dealerApplicationId || this.isCompletedEntry || config.recordIsCompleted ? 'all' : section;
            const readOnlyDecision = this.readOnlyDnd && Boolean(decision);
            const skipProject = combinedSave && this.isSectionLocked('project-plan-billing');
            const includesSection = id => !this.requiresNoticeOfAward(id)
                && !(skipProject && id === 'project-plan-billing')
                && (decision ? id === 'lease-details' : scope === 'all' || scope === id);
            const replacingSharedLease = includesSection('lease-details') && this.lease.replace_shared_lease;
            if (replacingSharedLease && (action !== 'continue' || section !== 'lease-details' || decision)) return false;
            if (includesSection('project-plan-billing')) this.discardLockedCompletionCertificate();
            if (section === 'project-plan-billing' && includesSection(section) && !this.validateBidding()) return false;
            if (includesSection('project-plan-billing') && (!this.validateProjectPermits() || !this.validateSoas())) return false;

            if (action === 'continue' && this.canCompleteSavedEntry) {
                this.openCompletionDialog();
                return;
            }

            if (includesSection('documents') && this.documents.secretary_certificate.notarization_status === 'notarized' && !this.hasSecretaryCertFile) {
                this.documentFileErrors.sc_notarized_file_input = 'Attach the signed and notarized Secretary Certificate or Board Resolution before saving.';
                this.focusDocumentError('sc_notarized_file_input');
                return;
            }

            this.documentFileErrors = {};
            this.clearAllErrors();
            this.clearLeaseErrors();
            this.clearProjectPlanErrors();

            this.isSubmitting = true;
            const submittedFacilityHub = this.facilityHub.trim();
            const submittedStatuses = Object.fromEntries(Object.entries(config.statusDates).map(
                ([group, fields]) => [group, this.documents[group][fields.status] || '']
            ));

            try {
                const lease = decision ? { ...decision } : { ...this.lease };
                if (!decision) {
                    delete lease.renewal_intent;
                    delete lease.renewal_duration_months;
                    delete lease.renewal_end_date;
                }
                const formData = new FormData();
                if (renewalContract instanceof File) formData.append('files[lease_contract_file_input]', renewalContract);
                formData.append('payload', JSON.stringify({
                    submit_action: !replacingSharedLease && (action === 'continue' || saveBeforeExit) ? 'progress' : action,
                    section,
                    section_scope: scope,
                    section_revision: this.sectionRevisions[scope],
                    ...(includesSection('dealer-information') && {
                        company_id: this.companyId,
                        company_name: this.companyName.trim(),
                        dealer_name: this.dealerName.trim(),
                        facility_classification: this.facilityClassification.trim(),
                        property_tenure: this.propertyTenure,
                        confirm_tenure_reset: this.confirmTenureReset,
                        facility_type: this.facilityType.trim(),
                        facility_hub: submittedFacilityHub,
                        remarks: this.remarks.trim(),
                    }),
                    ...(includesSection('documents') && { documents: this.documents, status_changed_at: this.statusChangedAt }),
                    ...(includesSection('documents') && this.documents.other_documents.dispatched === 'yes'
                        && this.savedStatuses.other_documents?.value !== 'yes' && config.companyDocumentsEndpoint
                        && this.corporateDocumentsList.every(doc => doc.available)
                        && { corporate_dispatch_document_ids: this.corporateDocumentsList.map(doc => Number(doc.id)) }),
                    ...(includesSection('lease-details') && { lease }),
                    ...(includesSection('project-plan-billing') && {
                        project_plan: { ...this.projectPlan, soas: this.projectPlan.soas.map(({ rowKey, ...row }) => row) },
                    }),
                }));

                for (const [inputId, entry] of Object.entries(decision ? {} : this.uploadedFileRegistry)) {
                    if (lease.lease_source === 'existing' && leaseFileInputs.includes(inputId)) continue;
                    if (!readOnlyDecision && entry?.file instanceof File && fileBelongsToSection(inputId, scope)
                        && (includesSection('lease-details') || !leaseFileInputs.includes(inputId))
                        && (includesSection('project-plan-billing') || !inputId.startsWith('pp_'))) {
                        if (inputId.startsWith('pp_') && entry.file.size > projectFileLimit) {
                            this.showToast('File too large', `Replace “${entry.name}” with a file up to 10 MB before saving.`, 'warning');
                            return false;
                        }
                        if (entry.preparing && !await entry.preparing) {
                            const input = globalThis.document?.getElementById(inputId);
                            if (input) input.value = '';
                            this.showToast('File unavailable', `Choose “${entry.name}” again before saving. Your other changes are still here.`, 'warning');
                            return false;
                        }
                        formData.append(`files[${inputId}]`, entry.file);
                    }
                }

                const uploadCount = [...formData.values()].filter(value => value instanceof File).length;
                if (uploadCount > config.maxFileUploads) {
                    this.showToast('Too many attachments', `You selected ${uploadCount} files. This server accepts up to ${config.maxFileUploads} files per save. Save in smaller groups or ask your administrator to raise the limit.`, 'warning');
                    return false;
                }

                const saveButton = this.$root?.querySelector?.('dialog[open] [data-save-dialog]')
                    || this.$root?.querySelector?.('[data-save-section="' + section + '"]');
                const response = await sendSave(this.storeUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                        'X-Upload-Count': String(uploadCount),
                    },
                    body: formData,
                }, this.$root, saveButton);

                const payload = await response.json().catch(() => ({}));

                if (response.status === 409) {
                    this.saveConflict = payload.message || 'This entry changed. Review the latest version before saving your edits.';
                    this.$nextTick(() => this.$refs.saveConflictBanner?.focus());
                    return false;
                }

                if (response.status === 422 && payload?.errors) {
                    if (payload.errors.files?.[0]) {
                        this.showToast('Upload incomplete', payload.errors.files[0], 'warning');
                        return false;
                    }
                    const documentErrorFields = {
                        'files.bp_final_file_input': 'bp_final_file_input',
                        'documents.business_plan.final_plan_file': 'bp_final_file_input',
                        'documents.business_plan.status': 'bp_final_file_input',
                        'documents.notice_of_award.award_file': this.isNoticeOfAwardUnlocked ? 'noa_award_file_input' : 'bp_final_file_input',
                        'files.noa_award_file_input': 'noa_award_file_input',
                        'files.sc_notarized_file_input': 'sc_notarized_file_input',
                        'documents.secretary_certificate.notarized_file': 'sc_notarized_file_input',
                        'files.da_executed_file_input': 'da_executed_file_input',
                        'documents.other_documents.dispatched': 'noa_award_file_input',
                    };
                    for (const [key, inputId] of Object.entries(documentErrorFields)) {
                        const message = payload.errors[key]?.[0];
                        if (message) this.documentFileErrors[inputId] ||= message;
                    }
                    for (const [key, messages] of Object.entries(payload.errors)) {
                        if (key.startsWith('files.' + additionalDocumentFilePrefix)) {
                            this.documentFileErrors[key.slice('files.'.length)] = messages[0];
                        } else {
                            const index = key.match(/^documents\.additional_documents\.(\d+)(?:\.|$)/)?.[1];
                            const item = this.documents.additional_documents?.[index];
                            if (item) this.documentFileErrors[additionalDocumentFilePrefix + item.id] ||= messages[0];
                        }
                    }
                    const firstDocumentError = Object.keys(this.documentFileErrors)[0];
                    if (firstDocumentError) {
                        this.focusDocumentError(firstDocumentError);
                        return;
                    }
                    const leaseFieldMap = {
                        'lease.renewal_intent': ['renewal_intent', 'lease_renewal_intent'],
                        'lease.renewal_duration_months': ['renewal_duration_months', 'lease_renewal_duration'],
                        'lease.renewal_end_date': ['renewal_end_date', 'lease_renewal_end_date'],
                        'lease.site_address': ['site_address', 'lease_site_address'],
                        'lease.lot_area': ['lot_area', 'lease_lot_area'],
                        'lease.city': ['city', 'lease_city'],
                        'lease.region': ['region', 'lease_region'],
                        'lease.start_date': ['start_date', 'lease_start_date'],
                        'lease.end_date': ['end_date', 'lease_end_date'],
                        'lease.monthly_rent': ['monthly_rent', 'lease_monthly_rent'],
                        'lease.annual_escalation': ['annual_escalation', 'lease_annual_escalation'],
                        'lease.escalation_start_date': ['escalation_start_date', 'lease_escalation_start_date'],
                        'lease.pretermination_date': ['pretermination_date', 'lease_pretermination_date'],
                    };
                    let firstLeaseErrorId = null;
                    for (const [errorKey, [field, elId]] of Object.entries(leaseFieldMap)) {
                        if (payload.errors[errorKey]?.[0]) {
                            this.leaseErrors[field] = payload.errors[errorKey][0];
                            firstLeaseErrorId = firstLeaseErrorId || elId;
                        }
                    }
                    if (firstLeaseErrorId) {
                        this.leaseVisited = true;
                        this.leaseValidationSummary = `Please review the highlighted fields in ${this.propertyTenure === 'owned' ? 'Site Details' : 'Lease Documents'} before saving.`;
                        this.$nextTick(() => {
                            const target = document.getElementById(firstLeaseErrorId);
                            target?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            target?.focus();
                        });
                        return;
                    }
                    const projectPlanFieldMap = {
                        'project_plan.soas': ['soas', 'pp_soa_billing_error'],
                        'project_plan.retention_percentage': ['retention_percentage', 'pp_retention_percentage'],
                        'project_plan.project_type': ['project_type', 'pp_project_type'],
                        'project_plan.target_completion_date': ['target_completion_date', 'pp_target_completion_date'],
                        'project_plan.target_revision_reason': ['target_revision_reason', 'pp_target_revision_reason'],
                        'project_plan.actual_end_date': ['actual_end_date', 'pp_actual_end_date'],
                        'project_plan.turnover_date': ['turnover_date', 'pp_turnover_date'],
                        'project_plan.punch_list_resolved': ['punch_list_resolved', 'pp_punch_list_resolved'],
                        'files.pp_ocular_inspection_report_input': ['ocular_inspection_report_file', 'pp_ocular_inspection_report_input'],
                        'files.pp_final_architectural_plan_input': ['final_architectural_plan_file', 'pp_final_architectural_plan_input'],
                        'project_plan.contractors': [null, 'pp_contractor_award_0'],
                        'project_plan.bid_comparison_file': ['bid_comparison_file', 'pp_bid_comparison_input'],
                        'files.pp_bid_comparison_input': ['bid_comparison_file', 'pp_bid_comparison_input'],
                        'project_plan.building_permit_number': ['building_permit_number', 'pp_building_permit_number'],
                        'project_plan.building_permit_date': ['building_permit_date', 'pp_building_permit_date'],
                        'project_plan.building_permit_file': ['building_permit_file', 'pp_building_permit_file_input'],
                        'files.pp_building_permit_file_input': ['building_permit_file', 'pp_building_permit_file_input'],
                        'project_plan.occupancy_permit_number': ['occupancy_permit_number', 'pp_occupancy_permit_number'],
                        'project_plan.occupancy_permit_date': ['occupancy_permit_date', 'pp_occupancy_permit_date'],
                        'project_plan.occupancy_permit_file': ['occupancy_permit_file', 'pp_occupancy_permit_file_input'],
                        'files.pp_occupancy_permit_file_input': ['occupancy_permit_file', 'pp_occupancy_permit_file_input'],
                        'project_plan.certificate_of_completion_file': ['certificate_of_completion_file', 'pp_certificate_of_completion_input'],
                        'files.pp_certificate_of_completion_input': ['certificate_of_completion_file', 'pp_certificate_of_completion_input'],
                    };
                    for (const key of Object.keys(this.projectPlan.disciplines)) {
                        const inputId = `pp_discipline_${key}_file`;
                        projectPlanFieldMap[`files.${inputId}`] = ['engineering_plans', inputId];
                    }
                    this.projectPlan.contractors.forEach((_, index) => {
                        const inputId = 'pp_contractor_comparison_' + index;
                        projectPlanFieldMap['files.' + inputId] = ['contractors', inputId];
                        projectPlanFieldMap['project_plan.contractors.' + index + '.total_contract_cost'] = ['contractors', 'pp_total_contract_cost'];
                        for (const [field, [slot]] of Object.entries(biddingFields)) {
                            const id = `pp_contractor_${slot}_${index}`;
                            projectPlanFieldMap[`project_plan.contractors.${index}.${field}`] = [null, id];
                            projectPlanFieldMap[`files.${id}`] = [null, id];
                        }
                    });
                    this.projectPlan.soas.forEach((row, index) => {
                        for (const field of ['date', 'amount', 'paid', 'voucher', 'statement']) {
                            const id = 'pp_soa_' + field + '_' + index;
                            projectPlanFieldMap['project_plan.soas.' + index + '.' + field] = ['soas', id];
                            projectPlanFieldMap['files.' + id] = ['soas', id];
                            if (payload.errors['files.' + id]?.[0]) {
                                this.showSoaFieldFeedback(row, field, 'File rejected');
                            }
                        }
                    });
                    let firstProjectErrorId = null;
                    for (const [errorKey, [field, elId]] of Object.entries(projectPlanFieldMap)) {
                        if (payload.errors[errorKey]?.[0]) {
                            if (field) this.projectPlanErrors[field] ||= payload.errors[errorKey][0];
                            else this.biddingFieldErrors[elId] ||= payload.errors[errorKey][0];
                            firstProjectErrorId = firstProjectErrorId || elId;
                        }
                    }
                    if (firstProjectErrorId) {
                        this.projectPlanVisited = true;
                        this.projectPlanValidationSummary = 'Please review the highlighted fields in Project Plan before saving.';
                        this.$nextTick(() => {
                            const target = document.getElementById(firstProjectErrorId);
                            target?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            target?.focus();
                        });
                        return;
                    }
                    this.dealerInfoVisited = true;
                    this.openSections['dealer-information'] = true;
                    this.errors.company_name = payload.errors.company_name?.[0] || '';
                    this.errors.dealer_name = payload.errors.dealer_name?.[0] || '';
                    this.errors.facility_classification = payload.errors.facility_classification?.[0] || '';
                    this.errors.facility_type = payload.errors.facility_type?.[0] || '';
                    this.errors.facility_hub = payload.errors.facility_hub?.[0] || '';
                    this.errors.remarks = payload.errors.remarks?.[0] || '';
                    this.validationSummary = 'Please review the highlighted fields before continuing.';
                    return;
                }

                if (!response.ok || payload.ok !== true) {
                    this.showToast('Unable to Save', 'Something went wrong while saving. Please try again.', 'warning');
                    return;
                }

                this.saveConflict = '';
                if (includesSection('project-plan-billing')) {
                    this.projectPlan.soas.forEach((row, index) => { row.source_index = index; });
                    if (Array.isArray(payload.contractor_ids)) {
                        payload.contractor_ids.forEach((id, index) => { this.projectPlan.contractors[index].id = id; });
                    }
                }
                if (payload.dealer_activity) this.dealerActivity = payload.dealer_activity;
                if (payload.section_revisions) {
                    if (scope === 'all' || payload.tenure_reset_applied || payload.tenure_changed) this.sectionRevisions = payload.section_revisions;
                    else this.sectionRevisions[scope] = payload.section_revisions[scope];
                }
                if (payload.tenure_reset_applied) {
                    this.confirmTenureReset = false;
                }
                if (payload.documents_after_company_change) {
                    this.documents = payload.documents_after_company_change;
                    for (const inputId of ['sc_notarized_file_input', 'da_executed_file_input']) {
                        this.revokeUploadedFile(inputId);
                        const input = document.getElementById(inputId);
                        if (input) input.value = '';
                    }
                    this.statusChangedAt = {};
                    if (payload.section_revisions) this.sectionRevisions.documents = payload.section_revisions.documents;
                }
                if (includesSection('documents') && Array.isArray(payload.additional_documents)) {
                    this.documents.additional_documents = payload.additional_documents;
                }
                this.savedCompleteSections = payload.saved_complete_sections ?? this.savedCompleteSections;
                if (includesSection('dealer-information')) this.savedFacilityHub = submittedFacilityHub;
                this.recordStatus = payload.status || 'incomplete';
                this.completionUrl = payload.completion_url || this.completionUrl;
                this.readyToComplete = payload.ready_to_complete === true;
                if (payload.company_documents) {
                    this.companyDocumentsByCompany[payload.company_id] = payload.company_documents;
                }
                if ('pending_lease_renewal' in payload) this.pendingLeaseRenewal = payload.pending_lease_renewal;
                if ('current_signed_term' in payload) this.currentSignedTerm = payload.current_signed_term;
                if (this.leaseDirectoryView && payload.lease_overview) this.leaseOverview = payload.lease_overview;
                if (includesSection('lease-details') && payload.lease_after_save) {
                    for (const file of Object.values(this.leaseFilesBeforeSelection || {})) {
                        if (file?.isObjectUrl && file.url) URL.revokeObjectURL(file.url);
                    }
                    Object.assign(this.lease, payload.lease_after_save);
                    this.lease.replace_shared_lease = false;
                    this.leaseBeforeSelection = null;
                    this.leaseFilesBeforeSelection = null;
                    this.sharedLeaseEditing = false;
                    this.replacePendingLeaseConfirmed = false;
                }
                if (includesSection('lease-details') && payload.lease_renewal_decision) {
                    Object.assign(this.lease, payload.lease_renewal_decision);
                }
                if (payload.lease_after_renewal_cancellation) Object.assign(this.lease, payload.lease_after_renewal_cancellation);
                this.dealerReference = payload.reference_code || this.dealerReference;
                this.savedAt = payload.saved_at || null;
                this.isDirty = false;
                if (payload.dealer_application_id) {
                    this.dealerApplicationId = payload.dealer_application_id;
                }
                if (payload.update_url) {
                    this.storeUrl = payload.update_url;
                }
                if ('additional_document_removal_url' in payload) this.additionalDocumentRemovalUrl = payload.additional_document_removal_url;
                if (payload.edit_url) this.editUrl = payload.edit_url;
                if (payload.eligible_leases_url) this.eligibleLeasesUrl = payload.eligible_leases_url;
                if (payload.edit_url && window.location.pathname.endsWith('/create')) {
                    window.history.replaceState({}, '', payload.edit_url);
                }
                if (payload.files && typeof payload.files === 'object') {
                    if (includesSection('project-plan-billing')) {
                        this.savedCompletionCertificate = payload.files.pp_certificate_of_completion_input || null;
                    }
                    for (const [inputId, fileMeta] of Object.entries(payload.files)) {
                        if (!fileBelongsToSection(inputId, scope)
                            && !(payload.documents_after_company_change && documentFileInputs.includes(inputId))) continue;
                        const prev = this.uploadedFileRegistry[inputId];
                        if (prev?.isObjectUrl && prev.url) {
                            URL.revokeObjectURL(prev.url);
                        }
                        this.uploadedFileRegistry[inputId] = fileMeta;
                    }
                }
                if (includesSection('documents') || payload.documents_after_company_change) {
                    for (const [group, date] of Object.entries(payload.document_dates || {})) {
                        const fields = config.statusDates[group];
                        const value = payload.documents_after_company_change ? this.documents[group][fields.status] || '' : submittedStatuses[group];
                        this.savedStatuses[group] = { value, date };
                        if ((this.documents[group][fields.status] || '') === value) {
                            this.documents[group][fields.date] = date;
                            delete this.statusChangedAt[group];
                        } else {
                            this.isDirty = true;
                        }
                    }
                }

                this.$root?.querySelectorAll('input[type=file]').forEach(input => {
                    if (fileBelongsToSection(input.id, scope)) input.value = '';
                });
                if (payload.document_request_departments?.length) {
                    const teams = payload.document_request_departments;
                    const departments = new Intl.ListFormat('en').format(teams);
                    const title = teams.length === 1 ? 'Document request sent' : 'Document requests sent';
                    this.showToast(title, `Requested the missing documents from ${departments}.`);
                }
                if (saveBeforeExit) {
                    if (this.isDirty) return false;
                    this.editSnapshot = this.captureSectionSnapshot();
                    return true;
                }
                this.editingSection = null;
                this.editSnapshot = null;
                if (decision) {
                    if (!payload.lease_renewal_decision) Object.assign(this.lease, decision);
                    return true;
                }
                if (action === 'draft') {
                    this.showToast(
                        'Draft Saved',
                        payload.message || 'Dealer Development draft saved.',
                        'info'
                    );
                } else {
                    if (section === 'dealer-information') {
                        this.dealerInfoVisited = true;
                    } else if (section === 'documents') {
                        this.documentsVisited = true;
                    } else if (section === 'lease-details') {
                        this.leaseVisited = true;
                    } else if (section === 'project-plan-billing') {
                        this.projectPlanVisited = true;
                    }
                    if (this.canCompleteSavedEntry) {
                        this.openCompletionDialog();
                    } else {
                        this.showToast('Section Saved', payload.message || 'Progress saved.', 'success');

                    }
                }
                return true;
            } catch (error) {
                if (!(error instanceof SaveConnectionError && error.reported)) {
                    this.showToast('Save not confirmed', 'Review the record before trying again. Your changes may already be saved.', 'warning');
                }
                return false;
            } finally {
                this.isSubmitting = false;
            }
        },

        async confirmCompletion() {
            if (this.isSubmitting || !this.canCompleteSavedEntry || !this.$refs.completeEntryDialog.open) return;

            this.isSubmitting = true;
            this.completionError = '';
            const fallbackError = 'Unable to complete this entry. Your changes are saved. Try again.';
            try {
                const response = await sendSave(this.completionUrl, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': this.csrfToken },
                }, this.$root, this.$refs.completeEntryDialog.querySelector?.('[data-save-dialog]'));
                const payload = await response.json().catch(() => ({}));
                if (!response.ok || !payload.redirect_url) {
                    this.completionError = payload.errors?.completion?.[0] || fallbackError;
                    return;
                }

                this.recordStatus = 'completed';
                this.readyToComplete = false;
                window.location.assign(payload.redirect_url);
            } catch {
                this.completionError = fallbackError;
            } finally {
                this.isSubmitting = false;
            }
        },

        handleCancel() {
            this.requestPageExit(() => window.location.assign(this.cancelUrl));
        },

        showToast(title, message, tone = 'success') {
            const id = ++this.nextToastId;
            this.toasts.push({ id, title, message, tone, timer: null });
            this.scheduleToast(this.toasts.at(-1));
        },

        scheduleToast(toast) {
            if (toast.timer !== null) return;
            const duration = toast.tone === 'warning' ? 10000 : 7000;
            toast.timer = setTimeout(() => this.dismissToast(toast.id), duration);
        },

        pauseToast(toast) {
            clearTimeout(toast.timer);
            toast.timer = null;
        },

        dismissToast(id) {
            const index = this.toasts.findIndex(toast => toast.id === id);
            if (index === -1) return;
            const [toast] = this.toasts.splice(index, 1);
            clearTimeout(toast.timer);
        },

        destroy() {
            this.sectionObservers.forEach(dispose => dispose());
            this.toasts.forEach(toast => clearTimeout(toast.timer));
        },
    }));
}
