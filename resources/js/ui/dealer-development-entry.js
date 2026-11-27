export function registerDealerDevelopmentEntry(Alpine) {
    Alpine.data('dealerDevelopmentEntry', (config) => ({
        steps: config.steps || [],
        companies: config.companies || [],
        companyDocs: config.companyDocuments || {
            financial_statements: [],
            vat_registrations: [],
            sec_registrations: [],
            gis_records: [],
        },
        storeUrl: config.storeUrl || '',
        companyStoreUrl: config.companyStoreUrl || '',
        cancelUrl: config.cancelUrl || '/dnd/dealer-development',
        csrfToken: config.csrfToken || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',

        // Section 1: Dealer Information values
        companyId: config.initial?.company_id || '',
        companyName: config.initial?.company_name || '',
        companyQuery: config.initial?.company_name || '',
        dealerName: config.initial?.dealer_name || '',
        proposedLocation: config.initial?.proposed_location || '',
        facilityClassification: config.initial?.facility_classification || '',
        facilityType: config.initial?.facility_type || '',
        recordStatus: config.initial?.status || 'new',
        savedAt: config.initial?.saved_at || null,

        // Section 2: Documents (Parts A–D)
        documents: config.initial?.documents || {
            business_plan: { status: '', date: '', final_plan_file: '' },
            secretary_certificate: { signatory_name: '', notarization_status: 'pending_notarization', notarized_file: '' },
            other_documents: { dispatched: 'not_yet', dispatched_date: '' },
            dealer_agreement: { status: 'pending', date: '', executed_file: '' },
        },
        businessPlanStatusError: '',
        statusChangedAt: {},
        savedStatuses: {},
        previewDoc: null,

        // Section 3: Lease Details
        todayDate: config.todayDate || new Intl.DateTimeFormat('en-CA', {
            timeZone: config.timezone || 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit',
        }).format(new Date()),
        lease: {
            lease_contract_file: '',
            tax_declaration_file: '',
            rpt_file: '',
            site_address: '',
            lot_area: '',
            city: '',
            region: '',
            site_plan_file: '',
            start_date: '',
            end_date: '',
            monthly_rent: '',
            annual_escalation: '',
            ...(config.initial?.lease || {}),
        },
        leaseErrors: {
            site_address: '',
            lot_area: '',
            city: '',
            region: '',
            start_date: '',
            end_date: '',
            monthly_rent: '',
            annual_escalation: '',
        },
        leaseValidationSummary: '',

        // UI & Stepper state
        activeStepId: 'dealer-information',
        dealerInfoVisited: Boolean(config.hasServerErrors),
        documentsVisited: false,
        leaseVisited: false,
        isStepperStuck: false,
        isProgrammaticScroll: false,
        scrollTimer: null,
        isSubmitting: false,
        isDirty: false,

        // Combobox state
        companyDropdownOpen: false,
        highlightedIndex: 0,

        // Inline validation errors (Dealer Information)
        errors: {
            company_name: config.serverErrors?.company_name || '',
            dealer_name: config.serverErrors?.dealer_name || '',
            proposed_location: config.serverErrors?.proposed_location || '',
            facility_classification: config.serverErrors?.facility_classification || '',
            facility_type: config.serverErrors?.facility_type || '',
        },
        validationSummary: config.hasServerErrors
            ? 'Please complete the required fields in Dealer Information before continuing.'
            : '',

        // Register New Company modal state
        newCompanyName: '',
        newCompanyAddress: '',
        newCompanyError: '',
        isSavingCompany: false,

        // Toast state
        toast: {
            visible: false,
            tone: 'success',
            title: '',
            message: '',
            timer: null,
        },

        init() {
            if (this.companyName && !this.companyId) {
                const match = this.companies.find(
                    (company) => company.name.toLowerCase() === this.companyName.trim().toLowerCase()
                );
                if (match) {
                    this.companyId = match.id;
                }
            }

            if (config.flashStatus) {
                this.showToast('Saved', config.flashStatus, 'success');
            }

            for (const [group, fields] of Object.entries(config.statusDates)) {
                this.savedStatuses[group] = {
                    value: this.documents[group][fields.status] || '',
                    date: this.documents[group][fields.date] || '',
                };
            }
            this.setupScrollTracking();
        },

        updateStatusDate(group, value) {
            const fields = config.statusDates[group];
            const previous = this.savedStatuses[group];
            this.isDirty = true;
            delete this.statusChangedAt[group];
            if (value === fields.empty || value === previous.value) {
                this.documents[group][fields.date] = value === fields.empty ? '' : previous.date;
                return;
            }

            const changedAt = new Date();
            this.statusChangedAt[group] = changedAt.toISOString();
            this.documents[group][fields.date] = new Intl.DateTimeFormat('en-CA', {
                timeZone: config.timezone, year: 'numeric', month: '2-digit', day: '2-digit',
            }).format(changedAt);
        },

        // ---- Completion & Stepper Status ----
        get isDealerInfoComplete() {
            return (
                this.companyName.trim() !== '' &&
                this.dealerName.trim() !== '' &&
                this.proposedLocation.trim() !== '' &&
                this.facilityClassification.trim() !== '' &&
                this.facilityType.trim() !== ''
            );
        },

        get isBusinessPlanApproved() {
            return this.documents?.business_plan?.status === 'approved';
        },

        get isSecretaryCertComplete() {
            const sc = this.documents?.secretary_certificate || {};
            return (
                (sc.notarization_status === 'notarized' || sc.notarization_status === 'reused') &&
                String(sc.notarized_file || '').trim() !== ''
            );
        },

        get isOtherDocsDispatched() {
            return this.documents?.other_documents?.dispatched === 'yes';
        },

        get isDealerAgreementExecuted() {
            const da = this.documents?.dealer_agreement || {};
            return da.status === 'executed' && String(da.executed_file || '').trim() !== '';
        },

        get hasDocumentsActivity() {
            const bp = this.documents?.business_plan || {};
            const sc = this.documents?.secretary_certificate || {};
            const od = this.documents?.other_documents || {};
            const da = this.documents?.dealer_agreement || {};
            return (
                Boolean(bp.status) ||
                Boolean(bp.final_plan_file) ||
                Boolean(sc.signatory_name) ||
                Boolean(sc.notarized_file) ||
                od.dispatched === 'yes' ||
                da.status !== 'pending' ||
                Boolean(da.executed_file)
            );
        },

        get businessPlanGuidance() {
            if (!this.documents.business_plan.status) return 'Choose the distributor’s current status to save Documents.';
            if (this.isBusinessPlanApproved) return 'You can record approval before the final copy arrives.';
            return 'Attach the final copy once the distributor approves the plan.';
        },

        get remainingDocumentMilestones() {
            const remaining = [];
            if (!this.isBusinessPlanApproved) remaining.push('Record distributor approval of the Business Plan.');
            if (!this.isSecretaryCertComplete) remaining.push('Attach the Secretary Certificate and mark it notarized or reused.');
            if (!this.isOtherDocsDispatched) remaining.push('Confirm dispatch of the corporate documents.');
            if (!this.isDealerAgreementExecuted) remaining.push('Attach the executed Dealer Agreement and mark it signed and notarized.');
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

        diffCalendarSpan(startDate, endDateInclusive) {
            const endExclusive = new Date(endDateInclusive.utc + 86400000);
            let years = endExclusive.getUTCFullYear() - startDate.year;
            let months = (endExclusive.getUTCMonth() + 1) - startDate.month;
            let days = endExclusive.getUTCDate() - startDate.day;

            if (days < 0) {
                months -= 1;
                const prevMonthDays = new Date(
                    Date.UTC(endExclusive.getUTCFullYear(), endExclusive.getUTCMonth(), 0)
                ).getUTCDate();
                days += prevMonthDays;
            }
            if (months < 0) {
                years -= 1;
                months += 12;
            }

            const totalMonths = Math.max(0, years * 12 + months);
            const totalDays = Math.max(0, Math.round((endExclusive.getTime() - startDate.utc) / 86400000));

            return { years: Math.max(0, years), months: Math.max(0, months), days: Math.max(0, days), totalMonths, totalDays };
        },

        formatDurationParts(span, includeTotalMonths = false) {
            const parts = [];
            if (span.years > 0) {
                parts.push(`${span.years} ${span.years === 1 ? 'Year' : 'Years'}`);
            }
            if (span.months > 0) {
                parts.push(`${span.months} ${span.months === 1 ? 'Month' : 'Months'}`);
            }
            if (!parts.length) {
                parts.push(`${span.totalDays} ${span.totalDays === 1 ? 'Day' : 'Days'}`);
            }
            const base = parts.join(', ');
            if (includeTotalMonths && span.years > 0) {
                return `${base} (${span.totalMonths} ${span.totalMonths === 1 ? 'Month' : 'Months'})`;
            }
            return base;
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
            return this.formatDurationParts(this.diffCalendarSpan(start, end), true);
        },

        get leaseRemainingPeriodMeta() {
            const start = this.parseIsoDate(this.lease?.start_date);
            const end = this.parseIsoDate(this.lease?.end_date);
            if (!start || !end || end.utc <= start.utc) {
                return { label: 'Pending valid dates', tone: 'is-pending' };
            }
            const today = this.parseIsoDate(this.todayDate);
            if (!today) {
                return { label: 'Pending valid dates', tone: 'is-pending' };
            }
            if (today.utc > end.utc) {
                return { label: 'Expired', tone: 'is-expired' };
            }
            const anchor = today.utc < start.utc ? start : today;
            const span = this.diffCalendarSpan(anchor, end);
            return {
                label: this.formatDurationParts(span, false),
                tone: 'is-remaining',
            };
        },

        get leaseRemainingPeriodLabel() {
            return this.leaseRemainingPeriodMeta.label;
        },

        get leaseRemainingPeriodTone() {
            return this.leaseRemainingPeriodMeta.tone;
        },

        get hasLeaseActivity() {
            const lease = this.lease || {};
            return Object.values(lease).some((val) => String(val || '').trim() !== '');
        },

        get remainingLeaseMilestones() {
            const lease = this.lease || {};
            const remaining = [];
            if (!String(lease.lease_contract_file || '').trim()) {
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
                remaining.push('Complete physical site address, lot area, city and region.');
            }
            if (!String(lease.site_plan_file || '').trim()) {
                remaining.push('Attach the Official Site Plan Blueprint.');
            }
            const start = this.parseIsoDate(lease.start_date);
            const end = this.parseIsoDate(lease.end_date);
            const rent = Number(lease.monthly_rent);
            if (!start || !end || end.utc <= start.utc || !Number.isFinite(rent) || rent <= 0) {
                remaining.push('Enter valid lease start/end dates and starting monthly rent.');
            }
            return remaining;
        },

        get isLeaseDetailsComplete() {
            return this.remainingLeaseMilestones.length === 0;
        },

        get completedCount() {
            let count = 0;
            if (this.isDealerInfoComplete) count += 1;
            if (this.isDocumentsComplete) count += 1;
            if (this.isLeaseDetailsComplete) count += 1;
            return count;
        },

        get completionPercent() {
            if (!this.steps.length) {
                return 0;
            }
            return Math.round((this.completedCount / this.steps.length) * 100);
        },

        get activeStepIndex() {
            const idx = this.steps.findIndex((step) => step.id === this.activeStepId);
            return idx >= 0 ? idx : 0;
        },

        get activeStepLabel() {
            return this.steps[this.activeStepIndex]?.label || 'Dealer Information';
        },

        get filteredCompanies() {
            const term = this.companyQuery.trim().toLowerCase();
            if (!term) {
                return this.companies;
            }
            return this.companies.filter((company) => {
                return (
                    company.name.toLowerCase().includes(term) ||
                    (company.address || '').toLowerCase().includes(term)
                );
            });
        },

        get hasExactCompanyMatch() {
            const term = this.companyQuery.trim().toLowerCase();
            if (!term) {
                return true;
            }
            return this.companies.some((company) => company.name.toLowerCase() === term);
        },

        get corporateDocumentsList() {
            const fs = this.companyDocs.financial_statements?.[0];
            const vat = this.companyDocs.vat_registrations?.[0];
            const sec = this.companyDocs.sec_registrations?.[0];
            const gis = this.companyDocs.gis_records?.[0];

            return [
                {
                    id: fs?.id || 'fs-2025-v1',
                    title: 'Latest Audited Financial Statement (AFS)',
                    subtitle: `Maintained by BIR · Period ending ${fs?.period_end || '2025-12-31'}`,
                    file_name: fs?.file_name || 'AFS_2025_v1.0_BIR_Stamped.pdf',
                    owner: 'BIR Compliance Team',
                    updated_at: fs?.uploaded_at || 'Apr 15, 2026',
                },
                {
                    id: vat?.id || 'vat-2026-v1',
                    title: 'BIR Certificate of Registration (Form 2303)',
                    subtitle: 'Maintained by Permits & Licenses · TIN Registered & VAT Compliant',
                    file_name: vat?.file_name || 'BIR_Form_2303_COR_2026.pdf',
                    owner: 'Permits & Licenses',
                    updated_at: vat?.updated_at || 'Jan 18, 2026',
                },
                {
                    id: sec?.id || 'sec-2025-amended',
                    title: 'SEC Registration Certificate',
                    subtitle: 'Maintained by Permits & Licenses · Active corporate standing',
                    file_name: sec?.file_name || 'SEC_Registration_Amended_2025.pdf',
                    owner: 'Permits & Licenses',
                    updated_at: sec?.updated_at || 'Aug 12, 2025',
                },
                {
                    id: gis?.id || 'gis-2026',
                    title: 'General Information Sheet (GIS)',
                    subtitle: 'Maintained by Permits & Licenses · Latest annual SEC filing',
                    file_name: gis?.file_name || 'GIS_2026_SEC_Received.pdf',
                    owner: 'Permits & Licenses',
                    updated_at: gis?.updated_at || 'May 22, 2026',
                },
            ];
        },

        getStepStatus(stepId) {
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

            return {
                'is-active-section': isActive,
                'is-completed-section': (stepId === 'dealer-information' || stepId === 'documents' || stepId === 'lease-details') && status === 'completed',
                'is-incomplete-section': (stepId === 'dealer-information' || stepId === 'documents' || stepId === 'lease-details') && status === 'incomplete',
            };
        },

        navigateToStep(stepId) {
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

            this.activeStepId = stepId;

            const targetEl = document.getElementById(step.anchor);
            if (!targetEl) {
                return;
            }

            this.isProgrammaticScroll = true;
            clearTimeout(this.scrollTimer);

            const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            targetEl.scrollIntoView({
                behavior: prefersReducedMotion ? 'auto' : 'smooth',
                block: 'start',
            });

            const trigger = this.$root.querySelector(`[data-step-trigger="${stepId}"]`);
            if (trigger && typeof trigger.scrollIntoView === 'function') {
                trigger.scrollIntoView({
                    behavior: prefersReducedMotion ? 'auto' : 'smooth',
                    inline: 'nearest',
                    block: 'nearest',
                });
            }

            this.scrollTimer = setTimeout(() => {
                this.isProgrammaticScroll = false;
            }, 650);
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

                const nearBottom = window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 24;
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
            if (String(value || '').trim() !== '') {
                this.errors[fieldName] = '';
                this.refreshValidationSummary();
            }
        },

        openCompanyDropdown() {
            this.companyDropdownOpen = true;
            this.highlightedIndex = 0;
        },

        closeCompanyDropdown(commitReset = true) {
            this.companyDropdownOpen = false;
            if (commitReset && this.companyQuery.trim() !== this.companyName.trim()) {
                const exact = this.companies.find(
                    (company) => company.name.toLowerCase() === this.companyQuery.trim().toLowerCase()
                );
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
                return;
            }

            const exact = this.companies.find(
                (company) => company.name.toLowerCase() === this.companyQuery.trim().toLowerCase()
            );

            if (exact) {
                this.companyId = exact.id;
                this.companyName = exact.name;
                this.errors.company_name = '';
                this.refreshValidationSummary();
            } else if (this.companyId) {
                this.companyId = '';
                this.companyName = '';
            }
        },

        selectCompany(company) {
            this.companyId = company.id;
            this.companyName = company.name;
            this.companyQuery = company.name;
            this.companyDropdownOpen = false;
            this.isDirty = true;
            this.errors.company_name = '';
            this.refreshValidationSummary();
        },

        clearCompany() {
            this.companyId = '';
            this.companyName = '';
            this.companyQuery = '';
            this.isDirty = true;
            this.companyDropdownOpen = true;
            this.highlightedIndex = 0;
            this.$nextTick(() => {
                this.$refs.companySearchInput?.focus();
            });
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

            const duplicate = this.companies.find(
                (company) => company.name.toLowerCase() === trimmedName.toLowerCase()
            );

            if (duplicate) {
                this.newCompanyError = 'This company already exists in the list.';
                document.getElementById('new_company_name')?.focus();
                return;
            }

            this.isSavingCompany = true;
            this.newCompanyError = '';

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

                this.companies.push(created);
                this.selectCompany(created);
                this.closeAddCompanyModal();
                this.showToast('Company Registered', `"${created.name}" has been registered and selected.`, 'success');
            } catch (error) {
                this.newCompanyError = 'Network error while registering company. Please try again.';
            } finally {
                this.isSavingCompany = false;
            }
        },

        // ---- Section 2: Documents (Parts A–D) handlers ----
        openSecretaryCertTemplateModal() {
            const dialog = document.getElementById('secCertDraftDialog');
            if (dialog && typeof dialog.showModal === 'function' && !dialog.open) {
                dialog.showModal();
            }
        },

        openCorporateDocPreview(doc) {
            this.previewDoc = doc;
            const dialog = document.getElementById('corporateDocPreviewDialog');
            if (dialog && typeof dialog.showModal === 'function' && !dialog.open) {
                dialog.showModal();
            }
        },

        // ---- Section 3: Lease Details handlers ----
        onLeaseFileSelected(fieldKey, event) {
            const files = event?.target?.files;
            if (files && files.length) {
                this.lease[fieldKey] = files[0].name;
                this.isDirty = true;
            }
        },

        clearLeaseFile(fieldKey, inputId) {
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
                this.leaseErrors.site_address = 'Physical Site Address is required before saving Lease Details.';
                firstInvalidId = firstInvalidId || 'lease_site_address';
            }

            const lotArea = Number(this.lease.lot_area);
            if (String(this.lease.lot_area || '').trim() === '' || !Number.isFinite(lotArea) || lotArea <= 0) {
                this.leaseErrors.lot_area = 'Enter a valid Total Lot Area greater than zero.';
                firstInvalidId = firstInvalidId || 'lease_lot_area';
            }

            if (String(this.lease.city || '').trim() === '') {
                this.leaseErrors.city = 'City / Municipality is required before saving Lease Details.';
                firstInvalidId = firstInvalidId || 'lease_city';
            }

            if (String(this.lease.region || '').trim() === '') {
                this.leaseErrors.region = 'Please select a Region.';
                firstInvalidId = firstInvalidId || 'lease_region';
            }

            const start = this.parseIsoDate(this.lease.start_date);
            if (!start) {
                this.leaseErrors.start_date = 'Lease Start Date is required before saving Lease Details.';
                firstInvalidId = firstInvalidId || 'lease_start_date';
            }

            const end = this.parseIsoDate(this.lease.end_date);
            if (!end) {
                this.leaseErrors.end_date = 'Lease End Date is required before saving Lease Details.';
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

            if (firstInvalidId) {
                this.leaseVisited = true;
                this.leaseValidationSummary = 'Please complete the required fields in Lease Details before saving.';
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

            if (this.proposedLocation.trim() === '') {
                this.errors.proposed_location = 'Proposed Location is required before continuing.';
                firstInvalidId = firstInvalidId || 'proposed_location';
            }

            if (this.facilityClassification.trim() === '') {
                this.errors.facility_classification = 'Please select a Facility Classification.';
                firstInvalidId = firstInvalidId || 'facility_classification';
            }

            if (this.facilityType.trim() === '') {
                this.errors.facility_type = 'Please select a Facility Type.';
                firstInvalidId = firstInvalidId || 'facility_type';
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

        async submitSection(action, section = 'dealer-information') {
            if (this.isSubmitting) {
                return;
            }

            if (action === 'continue' && section === 'dealer-information') {
                if (!this.validateDealerInformation()) {
                    return;
                }
            } else if (action === 'continue' && section === 'documents' && !this.documents.business_plan.status) {
                this.businessPlanStatusError = 'Choose a Business Plan status before saving Documents.';
                this.$root.querySelector('#bp_status')?.focus();
                return;
            } else if (action === 'continue' && section === 'lease-details') {
                if (!this.validateLeaseDetails()) {
                    return;
                }
            } else if (action === 'draft') {
                this.businessPlanStatusError = '';
                this.clearAllErrors();
                this.clearLeaseErrors();
            }

            this.isSubmitting = true;
            const submittedStatuses = Object.fromEntries(Object.entries(config.statusDates).map(
                ([group, fields]) => [group, this.documents[group][fields.status] || '']
            ));

            try {
                const response = await fetch(this.storeUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: JSON.stringify({
                        submit_action: action,
                        section,
                        company_id: this.companyId,
                        company_name: this.companyName.trim(),
                        dealer_name: this.dealerName.trim(),
                        proposed_location: this.proposedLocation.trim(),
                        facility_classification: this.facilityClassification.trim(),
                        facility_type: this.facilityType.trim(),
                        documents: this.documents,
                        lease: this.lease,
                        status_changed_at: this.statusChangedAt,
                    }),
                });

                const payload = await response.json().catch(() => ({}));

                if (response.status === 422 && payload?.errors) {
                    if (payload.errors['documents.business_plan.status']) {
                        this.businessPlanStatusError = payload.errors['documents.business_plan.status'][0];
                        this.$root.querySelector('#bp_status')?.focus();
                        return;
                    }
                    const leaseFieldMap = {
                        'lease.site_address': ['site_address', 'lease_site_address'],
                        'lease.lot_area': ['lot_area', 'lease_lot_area'],
                        'lease.city': ['city', 'lease_city'],
                        'lease.region': ['region', 'lease_region'],
                        'lease.start_date': ['start_date', 'lease_start_date'],
                        'lease.end_date': ['end_date', 'lease_end_date'],
                        'lease.monthly_rent': ['monthly_rent', 'lease_monthly_rent'],
                        'lease.annual_escalation': ['annual_escalation', 'lease_annual_escalation'],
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
                        this.leaseValidationSummary = 'Please review the highlighted fields in Lease Details before saving.';
                        this.$nextTick(() => {
                            const target = document.getElementById(firstLeaseErrorId);
                            target?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            target?.focus();
                        });
                        return;
                    }
                    this.dealerInfoVisited = true;
                    this.errors.company_name = payload.errors.company_name?.[0] || '';
                    this.errors.dealer_name = payload.errors.dealer_name?.[0] || '';
                    this.errors.proposed_location = payload.errors.proposed_location?.[0] || '';
                    this.errors.facility_classification = payload.errors.facility_classification?.[0] || '';
                    this.errors.facility_type = payload.errors.facility_type?.[0] || '';
                    this.validationSummary = 'Please review the highlighted fields before continuing.';
                    return;
                }

                if (!response.ok) {
                    this.showToast('Unable to Save', 'Something went wrong while saving. Please try again.', 'warning');
                    return;
                }

                this.recordStatus = payload.status || (action === 'draft' ? 'draft' : 'in_progress');
                this.savedAt = payload.saved_at || null;
                this.isDirty = false;
                for (const [group, date] of Object.entries(payload.document_dates || {})) {
                    const fields = config.statusDates[group];
                    const value = submittedStatuses[group];
                    this.savedStatuses[group] = { value, date };
                    if ((this.documents[group][fields.status] || '') === value) {
                        this.documents[group][fields.date] = date;
                        delete this.statusChangedAt[group];
                    } else {
                        this.isDirty = true;
                    }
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
                    }
                    this.showToast(
                        'Section Saved',
                        payload.message || 'Progress saved.',
                        'success'
                    );
                    if (payload.next_section) {
                        this.navigateToStep(payload.next_section);
                    }
                }
            } catch (error) {
                this.showToast('Connection Issue', 'Could not reach the server. Please try again.', 'warning');
            } finally {
                this.isSubmitting = false;
            }
        },

        handleCancel() {
            if (!this.isDirty) {
                window.location.href = this.cancelUrl;
                return;
            }

            const dialog = document.getElementById('cancelEntryDialog');
            if (dialog && typeof dialog.showModal === 'function') {
                dialog.showModal();
            } else {
                window.location.href = this.cancelUrl;
            }
        },

        showToast(title, message, tone = 'success') {
            clearTimeout(this.toast.timer);
            this.toast.title = title;
            this.toast.message = message;
            this.toast.tone = tone;
            this.toast.visible = true;
            this.toast.timer = setTimeout(() => {
                this.toast.visible = false;
            }, 4500);
        },

        dismissToast() {
            clearTimeout(this.toast.timer);
            this.toast.visible = false;
        },
    }));
}
