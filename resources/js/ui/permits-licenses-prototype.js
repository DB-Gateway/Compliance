/**
 * Permits & Licenses Frontend Prototype â€” Modular Alpine.js Layer
 *
 * ISOLATED & REMOVABLE:
 * - Uses browser localStorage (`gw_cms_pl_prototype_v1`) overlaid on the
 *   server-rendered synthetic fixture JSON (`PrototypeFixtures::dataset()`).
 * - Zero production API mutations, zero database writes.
 * - Prepared for Codex backend integration: every simulated mutation method
 *   is isolated and annotated with its future Laravel endpoint contract.
 */

const STORAGE_KEY = 'gw_cms_pl_prototype_v2';
const ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png'];
const MAX_FILE_BYTES = 10 * 1024 * 1024; // 10 MB

function deepClone(obj) {
    if (obj === undefined || obj === null) return null;
    return JSON.parse(JSON.stringify(obj));
}

function loadState(seedData) {
    try {
        const raw = window.localStorage.getItem(STORAGE_KEY);
        if (raw) {
            const parsed = JSON.parse(raw);
            if (parsed && parsed.meta?.reference_date === seedData.meta?.reference_date && Array.isArray(parsed.companies)) {
                return parsed;
            }
        }
    } catch (_) {
        // Fallback to seed data if storage is blocked.
    }

    return deepClone(seedData);
}

function saveState(state) {
    try {
        window.localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
    } catch (_) {
        // Ignore storage quota / privacy errors in prototype mode.
    }
}

function resetState(seedData) {
    try {
        window.localStorage.removeItem(STORAGE_KEY);
    } catch (_) {
        // Ignore.
    }
    return deepClone(seedData);
}

function formatNowLabel() {
    return 'Nov 28, 2026 · Just now';
}

function parseIsoDate(dateStr) {
    if (!dateStr || !/^\d{4}-\d{2}-\d{2}$/.test(dateStr)) return null;
    const [y, m, d] = dateStr.split('-').map(Number);
    return new Date(Date.UTC(y, m - 1, d));
}

function formatDisplayDate(dateStr) {
    const dt = parseIsoDate(dateStr);
    if (!dt) return 'Not recorded';
    return dt.toLocaleDateString('en-US', {
        month: 'short',
        day: '2-digit',
        year: 'numeric',
        timeZone: 'UTC',
    });
}

/**
 * Compute date-derived validity condition (strictly separate from Pending/Completed status).
 * Inclusive expiry day: valid through validity_date, expired the next day.
 */
function evaluateValidity(validityDate, hasExpiry, referenceDateStr, reqKey = '') {
    if (!hasExpiry) {
        return {
            code: 'no_expiry',
            label: 'No expiry',
            badgeVariant: 'neutral',
            daysRemaining: null,
            hint: 'Non-expiring record',
        };
    }

    const expiry = parseIsoDate(validityDate);
    if (!expiry) {
        return {
            code: 'not_recorded',
            label: 'Not recorded',
            badgeVariant: 'neutral',
            daysRemaining: null,
            hint: 'Validity date not recorded',
        };
    }

    const today = parseIsoDate(referenceDateStr) || new Date();
    const diffDays = Math.round((expiry.getTime() - today.getTime()) / (1000 * 60 * 60 * 24));
    const windowDays = reqKey === 'pco_denr_coa' ? 185 : 62;

    if (diffDays < 0) {
        const overdue = Math.abs(diffDays);
        return {
            code: 'expired',
            label: `Expired (${overdue}d ago)`,
            shortLabel: 'Expired',
            badgeVariant: 'danger',
            daysRemaining: diffDays,
            hint: `Expired ${formatDisplayDate(validityDate)}`,
        };
    }

    if (diffDays <= windowDays) {
        return {
            code: 'expiring_soon',
            label: diffDays === 0 ? 'Expires today' : `Expiring (${diffDays}d left)`,
            shortLabel: 'Expiring soon',
            badgeVariant: 'in-progress',
            daysRemaining: diffDays,
            hint: `Valid through ${formatDisplayDate(validityDate)}`,
        };
    }

    return {
        code: 'valid',
        label: 'Valid',
        shortLabel: 'Valid',
        badgeVariant: 'resolved',
        daysRemaining: diffDays,
        hint: `Valid through ${formatDisplayDate(validityDate)}`,
    };
}

/**
 * Simple warning-only lease-vs-permit address comparator (non-blocking per S3).
 */
function compareAddress(leaseAddress, recordedAddress) {
    const lease = (leaseAddress || '').trim();
    const recorded = (recordedAddress || '').trim();
    if (!lease || !recorded) {
        return {
            status: 'Not verified',
            badgeVariant: 'neutral',
            note: !lease
                ? 'DND lease reference address is not yet recorded.'
                : 'Enter the address printed on the permit to compare against DND reference.',
        };
    }

    const normalize = (s) => s.toLowerCase().replace(/\s+/g, ' ').replace(/[.,]/g, '').trim();
    if (normalize(lease) === normalize(recorded)) {
        return {
            status: 'Matches',
            badgeVariant: 'resolved',
            note: 'Recorded permit address matches DND lease reference address.',
        };
    }

    return {
        status: 'Mismatch',
        badgeVariant: 'in-progress',
        note: 'Warning only: permit address differs from DND lease reference. Review before external submission; saving remains allowed.',
    };
}

function validateFileCandidate(file) {
    if (!file) return { ok: false, error: 'Please select a document file to upload.' };
    const ext = (file.name.split('.').pop() || '').toLowerCase();
    if (!ALLOWED_EXTENSIONS.includes(ext)) {
        return { ok: false, error: `Unsupported file format (.${ext}). Allowed: PDF, JPG, PNG.` };
    }
    if (file.size > MAX_FILE_BYTES) {
        return { ok: false, error: 'File exceeds the 10 MB prototype upload limit.' };
    }
    return { ok: true, error: '' };
}

function computeDealerMetrics(dealer, catalog, refDate) {
    let applicableTotal = 0;
    let applicableCompleted = 0;
    let pendingCount = 0;
    let expiringCount = 0;
    let expiredCount = 0;
    let undeterminedCount = 0;

    for (const [reqKey, meta] of Object.entries(catalog)) {
        const req = dealer.requirements?.[reqKey];
        if (!req) continue;

        if (req.applicability === 'undetermined') {
            undeterminedCount++;
            continue;
        }
        if (req.applicability === 'not_applicable') {
            continue;
        }

        applicableTotal++;
        if (req.status === 'Completed') {
            applicableCompleted++;
        } else {
            pendingCount++;
        }

        const validity = evaluateValidity(req.validity_date, Boolean(meta.has_expiry), refDate, reqKey);
        if (validity.code === 'expired') expiredCount++;
        else if (validity.code === 'expiring_soon') expiringCount++;
    }

    const missingDndCount = (dealer.dnd_documents || []).filter((d) => d.status !== 'Available').length;
    const pct = applicableTotal > 0 ? Math.round((applicableCompleted / applicableTotal) * 100) : null;

    return {
        applicableTotal,
        applicableCompleted,
        pendingCount,
        expiringCount,
        expiredCount,
        undeterminedCount,
        missingDndCount,
        completionPercent: pct,
    };
}

function openNativeDialog(id) {
    const dlg = document.getElementById(id);
    if (dlg && typeof dlg.showModal === 'function' && !dlg.open) {
        dlg.showModal();
    }
}

function closeNativeDialog(id) {
    const dlg = document.getElementById(id);
    if (dlg && typeof dlg.close === 'function' && dlg.open) {
        dlg.close();
    }
}

function sectionReqKeys(stepId) {
    const map = {
        bfp: ['bfp_fsic'],
        sanitary: ['sanitary_permit'],
        'building-inspection': ['building_inspection'],
        dti: ['dti_permit'],
        insurance: ['cgli', 'performance_bond'],
        bir: ['bir_ocn', 'bir_tin'],
        denr: ['dealer_denr', 'pco_denr_coa', 'dealer_denr_hwgr'],
    };
    return map[stepId] || [];
}

function isSectionComplete(dealer, stepId) {
    if (stepId === 'prerequisites') {
        const docs = dealer?.dnd_documents || [];
        return docs.length > 0 && docs.every((d) => d.status === 'Available');
    }
    const keys = sectionReqKeys(stepId);
    if (!keys.length) return false;
    return keys.every((k) => {
        if (isOptional(dealer?.requirements?.[k])) return true;
        const req = dealer?.requirements?.[k];
        return req && req.status === 'Completed';
    });
}

function isOptional(req) {
    return req?.bp_optional ?? (req?.applicability === 'not_applicable');
}

function renewalCandidates(state) {
    if (!state) return [];
    const refDate = state.meta.reference_date;
    const catalog = state.requirement_catalog;
    const rows = [];

    // Active expiring/expired renewable permits derived from dealers (never non-expiring!)
    for (const dealer of state.dealers || []) {
        for (const [reqKey, meta] of Object.entries(catalog)) {
            if (!meta.has_expiry) continue;
            const req = dealer.requirements?.[reqKey];
            if (!req || req.applicability !== 'applicable' || !req.validity_date) continue;

            const validity = evaluateValidity(req.validity_date, true, refDate, reqKey);
            const openRenewal = (state.renewals || []).find(
                (r) => r.dealer_key === dealer.key && r.requirement_key === reqKey && r.status === 'Pending'
            );

            // Include expired, <= 185 days remaining, or has an open renewal
            if (validity.daysRemaining !== null && (validity.daysRemaining <= 185 || openRenewal)) {
                rows.push({
                    id: `${dealer.key}--${reqKey}`,
                    dealer_key: dealer.key,
                    dealer_name: dealer.dealer_name,
                    company_name: dealer.company_name,
                    region: dealer.region,
                    requirement_key: reqKey,
                    permit_label: meta.label,
                    current_number: req.number || 'Not recorded',
                    validity_date: req.validity_date,
                    validity,
                    renewal_status: openRenewal ? 'Pending' : 'Not started',
                    renewal_key: openRenewal ? openRenewal.key : `start--${dealer.key}--${reqKey}`,
                    is_completed_record: false,
                });
            }
        }
    }

    // Also include completed renewal history entries when viewing Completed or All
    for (const rnw of state.renewals || []) {
        if (rnw.status !== 'Completed') continue;
        const dealer = (state.dealers || []).find((d) => d.key === rnw.dealer_key);
        if (!dealer) continue;
        rows.push({
            id: rnw.key,
            dealer_key: dealer.key,
            dealer_name: dealer.dealer_name,
            company_name: dealer.company_name,
            region: dealer.region,
            requirement_key: rnw.requirement_key,
            permit_label: rnw.permit_label,
            current_number: rnw.draft_number || rnw.current_number,
            validity_date: rnw.draft_validity_date || rnw.current_validity_date,
            validity: { code: 'completed_renewal', label: 'Renewed', badgeVariant: 'resolved', daysRemaining: 9999 },
            renewal_status: 'Completed',
            renewal_key: rnw.key,
            is_completed_record: true,
        });
    }

    return rows.sort((a, b) => (a.validity.daysRemaining ?? 9999) - (b.validity.daysRemaining ?? 9999));
}

export function registerPermitsLicensesPrototype(Alpine) {
    // Shared reactive store for toast messages, preview modal, notifications drawer, and live prototype state
    Alpine.store('plProto', {
        seed: null,
        state: null,
        routes: {},
        toast: { visible: false, title: '', message: '', variant: 'success', timer: null },
        previewDoc: null,

        hydrate(seedData, routes) {
            if (!seedData) return;
            if (!this.seed) {
                this.seed = seedData;
                this.state = loadState(seedData);
            }
            this.routes = { ...this.routes, ...(routes || {}) };
        },

        persist() {
            if (this.state) saveState(this.state);
        },

        resetAll() {
            if (!this.seed) return;
            this.state = resetState(this.seed);
            this.showToast('Prototype Data Reset', 'Synthetic fixtures restored to default scenario state.', 'info');
            window.dispatchEvent(new CustomEvent('pl-proto-updated'));
        },

        showToast(title, message, variant = 'success') {
            clearTimeout(this.toast.timer);
            this.toast.title = title;
            this.toast.message = message;
            this.toast.variant = variant;
            this.toast.visible = true;
            this.toast.timer = setTimeout(() => {
                this.toast.visible = false;
            }, 4600);
        },

        dismissToast() {
            clearTimeout(this.toast.timer);
            this.toast.visible = false;
        },

        openPreview(doc) {
            this.previewDoc = doc;
            openNativeDialog('plProtoPreviewDialog');
        },

        get unreadNotificationsCount() {
            return (this.state?.notifications || []).filter((n) => n.unread).length;
        },

        notificationUrl(item) {
            if (item.target_type === 'company') {
                return `${this.routes.companyShowBase}/${encodeURIComponent(item.target_key)}`;
            }
            if (item.target_type === 'dealer') {
                const tab = item.target_tab ? `?tab=${encodeURIComponent(item.target_tab)}` : '';
                return `${this.routes.dealerShowBase}/${encodeURIComponent(item.target_key)}${tab}`;
            }
            if (item.target_type === 'renewal') {
                return `${this.routes.renewalShowBase}/${encodeURIComponent(item.target_key)}`;
            }
            return this.routes.dashboard || '#';
        },

        openNotification(item) {
            item.unread = false;
            this.persist();
            window.location.assign(this.notificationUrl(item));
        },

        markAllNotificationsRead() {
            (this.state?.notifications || []).forEach((n) => {
                n.unread = false;
            });
            this.persist();
            this.showToast('Notifications Updated', 'All prototype alerts marked as read.', 'info');
        },
    });

    /* -------------------------------------------------------------------------
     * PL-P09 â€” Company Documents Listing
     * ------------------------------------------------------------------------- */
    Alpine.data('plCompanyDocsIndex', (config) => ({
        search: config.initialFilters?.search || '',
        status: config.initialFilters?.status || '',
        documentType: config.initialFilters?.document_type || '',
        scope: config.initialFilters?.scope || 'active',
        page: 1,
        perPage: 5,
        simulateEmptyRegistry: false,

        init() {
            Alpine.store('plProto').hydrate(config.dataset, config.routes);
        },

        get companies() {
            if (this.simulateEmptyRegistry) return [];
            return Alpine.store('plProto').state?.companies || [];
        },

        get docTypes() {
            return Alpine.store('plProto').state?.corporate_doc_types || {};
        },

        get activeCount() {
            return this.companies.filter((c) => c.is_active).length;
        },

        get archivedCount() {
            return this.companies.filter((c) => !c.is_active).length;
        },

        companyCompletedCount(company) {
            return ['vat_2303', 'sec_registration', 'gis'].filter(
                (k) => company.documents?.[k]?.status === 'Completed'
            ).length;
        },

        companyStatusForType(company, docType) {
            if (docType && company.documents?.[docType]) {
                return company.documents[docType].status;
            }
            return this.companyCompletedCount(company) === 3 ? 'Completed' : 'Pending';
        },

        companyHasUnavailableFile(company) {
            return ['vat_2303', 'sec_registration', 'gis'].some(
                (k) => company.documents?.[k]?.status === 'Completed' && company.documents?.[k]?.file_available === false
            );
        },

        get scopedCompanies() {
            return this.companies.filter((c) => (this.scope === 'archived' ? !c.is_active : c.is_active));
        },

        get filteredCompanies() {
            const q = this.search.trim().toLowerCase();
            return this.scopedCompanies.filter((c) => {
                if (q) {
                    const haystack = `${c.legal_name} ${c.code} ${c.legal_address}`.toLowerCase();
                    if (!haystack.includes(q)) return false;
                }

                if (this.status) {
                    const evalStatus = this.companyStatusForType(c, this.documentType);
                    if (evalStatus.toLowerCase() !== this.status.toLowerCase()) return false;
                }

                return true;
            });
        },

        get totalPages() {
            return Math.max(1, Math.ceil(this.filteredCompanies.length / this.perPage));
        },

        get paginatedCompanies() {
            const safePage = Math.min(this.page, this.totalPages);
            const start = (safePage - 1) * this.perPage;
            return this.filteredCompanies.slice(start, start + this.perPage);
        },

        get hasActiveFilters() {
            return Boolean(this.search.trim() || this.status || this.documentType);
        },

        setScope(newScope) {
            this.scope = newScope;
            this.page = 1;
        },

        resetFilters() {
            this.search = '';
            this.status = '';
            this.documentType = '';
            this.page = 1;
        },

        manageUrl(company) {
            const params = new URLSearchParams();
            if (this.search.trim()) params.set('search', this.search.trim());
            if (this.status) params.set('status', this.status);
            if (this.documentType) params.set('document_type', this.documentType);
            if (this.scope !== 'active') params.set('scope', this.scope);
            const backPath = `/permits-licenses/company-documents${params.toString() ? `?${params.toString()}` : ''}`;
            return `${config.routes.companyShowBase}/${encodeURIComponent(company.key)}?back=${encodeURIComponent(backPath)}`;
        },
    }));

    /* -------------------------------------------------------------------------
     * PL-P10 & PL-P11 â€” Company Documents Detail & Upload/Replace Form
     * ------------------------------------------------------------------------- */
    Alpine.data('plCompanyDocsShow', (config) => ({
        companyKey: config.companyKey,
        uploadModal: {
            docTypeKey: 'gis',
            docLabel: '',
            referenceNumber: '',
            filingDate: '',
            reportingYear: '',
            remarks: '',
            fileName: '',
            fileSize: '',
            isDragover: false,
            errorFile: '',
            errorGeneral: '',
            staleConflict: false,
            simulateFailure: false,
            simulateStale: false,
            isSubmitting: false,
            seenVersion: 0,
        },
        historyModal: {
            docTypeKey: 'gis',
        },

        init() {
            Alpine.store('plProto').hydrate(config.dataset, config.routes);
        },

        get company() {
            return (Alpine.store('plProto').state?.companies || []).find((c) => c.key === this.companyKey) || config.fallbackCompany;
        },

        get docTypes() {
            return Alpine.store('plProto').state?.corporate_doc_types || {};
        },

        get completedCount() {
            return ['vat_2303', 'sec_registration', 'gis'].filter(
                (k) => this.company?.documents?.[k]?.status === 'Completed'
            ).length;
        },

        currentDoc(typeKey) {
            const entry = this.company?.documents?.[typeKey];
            if (!entry || !entry.versions?.length) return null;
            return entry.versions.find((v) => v.is_current) || entry.versions[0];
        },

        openUploadModal(typeKey) {
            const entry = this.company?.documents?.[typeKey];
            const typeMeta = this.docTypes[typeKey];
            const nextVersion = (entry?.current_version || 0) + 1;

            this.uploadModal = {
                docTypeKey: typeKey,
                docLabel: '',
                referenceNumber: this.currentDoc(typeKey)?.reference_number || '',
                filingDate: '',
                reportingYear: typeMeta?.has_reporting_year ? '2026' : '',
                remarks: '',
                fileName: '',
                fileSize: '',
                isDragover: false,
                errorFile: '',
                errorGeneral: '',
                staleConflict: false,
                simulateFailure: false,
                simulateStale: false,
                isSubmitting: false,
                seenVersion: entry?.current_version || 0,
                defaultLabelPlaceholder: `${typeMeta?.label || 'Corporate Document'} (v${nextVersion})`,
            };

            const fileInput = document.getElementById('pl-corp-file-input');
            if (fileInput) fileInput.value = '';
            openNativeDialog('plCorpUploadDialog');
        },

        openHistoryModal(typeKey) {
            this.historyModal.docTypeKey = typeKey;
            openNativeDialog('plCorpHistoryDialog');
        },

        openDndPreview() {
            openNativeDialog('plDndHandoffDialog');
        },

        handleFileSelect(event) {
            const file = event.target?.files?.[0] || event.dataTransfer?.files?.[0];
            this.uploadModal.isDragover = false;
            if (!file) return;

            const check = validateFileCandidate(file);
            if (!check.ok) {
                this.uploadModal.errorFile = check.error;
                this.uploadModal.fileName = '';
                this.uploadModal.fileSize = '';
                return;
            }

            this.uploadModal.errorFile = '';
            this.uploadModal.errorGeneral = '';
            this.uploadModal.fileName = file.name;
            this.uploadModal.fileSize = `${(file.size / 1024).toFixed(0)} KB`;
        },

        clearSelectedFile() {
            this.uploadModal.fileName = '';
            this.uploadModal.fileSize = '';
            const fileInput = document.getElementById('pl-corp-file-input');
            if (fileInput) {
                fileInput.value = '';
                fileInput.focus();
            }
        },

        attachSampleMockFile() {
            const slug = (this.company?.code || 'CMP').replace(/[^A-Za-z0-9_-]/g, '_');
            const typeSlug = (this.uploadModal.docTypeKey || 'doc').toUpperCase();
            const nextVer = (this.company?.documents?.[this.uploadModal.docTypeKey]?.current_version || 0) + 1;
            this.uploadModal.errorFile = '';
            this.uploadModal.errorGeneral = '';
            this.uploadModal.fileName = `${slug}_${typeSlug}_MockScan_v${nextVer}_2026.pdf`;
            this.uploadModal.fileSize = '1,240 KB';
            if (!this.uploadModal.referenceNumber) {
                this.uploadModal.referenceNumber = `MOCK-${typeSlug}-2026-00${nextVer}8`;
            }
            if (!this.uploadModal.filingDate) {
                this.uploadModal.filingDate = '2026-11-28';
            }
        },

        /**
         * Future Codex backend contract: POST /permits-licenses/corporate-documents
         */
        submitUpload(mode = 'complete') {
            this.uploadModal.errorFile = '';
            this.uploadModal.errorGeneral = '';
            this.uploadModal.staleConflict = false;

            if (!this.company?.is_active) {
                this.uploadModal.errorGeneral = 'Archived companies are read-only. New uploads are disabled.';
                return;
            }

            if (mode === 'complete' && !this.uploadModal.fileName) {
                this.uploadModal.errorFile = 'Attach a valid PDF, JPG, or PNG file before uploading & marking Completed.';
                return;
            }

            if (this.uploadModal.simulateFailure) {
                this.uploadModal.errorGeneral = 'Simulated storage upload failure: private file write could not be verified. Your entered metadata has been preserved and existing document state was left untouched.';
                return;
            }

            if (this.uploadModal.simulateStale) {
                this.uploadModal.staleConflict = true;
                this.uploadModal.errorGeneral = 'Stale version conflict: another concurrent Permits & Licenses session uploaded a newer version while this dialog was open. Refresh and re-confirm before replacing.';
                return;
            }

            const store = Alpine.store('plProto');
            const targetCompany = store.state.companies.find((c) => c.key === this.companyKey);
            if (!targetCompany) return;

            const key = this.uploadModal.docTypeKey;
            const entry = targetCompany.documents[key];
            const typeMeta = this.docTypes[key];

            if (mode === 'draft') {
                store.showToast(
                    'Draft Saved (Pending)',
                    `${typeMeta.short_label} metadata saved locally as Pending. Upload a verified file to complete.`,
                    'info'
                );
                closeNativeDialog('plCorpUploadDialog');
                return;
            }

            // Mark previous versions historical (preserving them read-only for DND)
            (entry.versions || []).forEach((v) => {
                v.is_current = false;
            });

            const nextVer = (entry.current_version || 0) + 1;
            const resolvedLabel = this.uploadModal.docLabel.trim() || `${typeMeta.label} (v${nextVer})`;

            entry.versions.unshift({
                version: nextVer,
                is_current: true,
                label: resolvedLabel,
                reference_number: this.uploadModal.referenceNumber.trim(),
                filing_date: this.uploadModal.filingDate || null,
                reporting_year: typeMeta.has_reporting_year ? (this.uploadModal.reportingYear.trim() || null) : null,
                file_name: this.uploadModal.fileName,
                file_size: this.uploadModal.fileSize || '1.1 MB',
                uploaded_at: formatNowLabel(),
                uploaded_by: store.state.meta.account_label,
                remarks: this.uploadModal.remarks.trim(),
            });

            entry.current_version = nextVer;
            entry.status = 'Completed';
            entry.file_available = true;

            store.persist();
            closeNativeDialog('plCorpUploadDialog');
            store.showToast(
                `${typeMeta.short_label} Updated (v${nextVer})`,
                `${this.uploadModal.fileName} is now the active version for ${targetCompany.legal_name}. Prior versions remain preserved.`,
                'success'
            );
        },

        previewVersion(typeKey, ver) {
            const typeMeta = this.docTypes[typeKey];
            Alpine.store('plProto').openPreview({
                title: `${typeMeta?.label || typeKey} â€” v${ver.version}`,
                subtitle: `${this.company.legal_name} Â· ${ver.is_current ? 'Current Active Version' : 'Historical Pinned Version'}`,
                fileName: ver.file_name,
                fileSize: ver.file_size,
                reference: ver.reference_number || 'Not recorded',
                recordedAt: ver.uploaded_at,
                recordedBy: ver.uploaded_by,
                remarks: ver.remarks || 'No remarks recorded.',
            });
        },

        formatDate(d) {
            return formatDisplayDate(d);
        },
    }));

    /* -------------------------------------------------------------------------
     * PL-P02 â€” Dealer Compliance Listing
     * ------------------------------------------------------------------------- */
    Alpine.data('plDealerComplianceIndex', (config) => ({
        search: config.initialFilters?.search || '',
        queue: config.initialFilters?.queue || 'all',
        company: config.initialFilters?.company || '',
        brand: config.initialFilters?.brand || '',
        region: config.initialFilters?.region || '',
        classification: config.initialFilters?.classification || '',
        permitType: config.initialFilters?.permit_type || '',
        page: 1,
        perPage: 6,

        init() {
            Alpine.store('plProto').hydrate(config.dataset, config.routes);
        },

        get storeState() {
            return Alpine.store('plProto').state;
        },

        get enrichedDealers() {
            const state = this.storeState;
            if (!state) return [];
            return (state.dealers || []).map((dealer) => ({
                ...dealer,
                metrics: computeDealerMetrics(dealer, state.requirement_catalog, state.meta.reference_date),
            }));
        },

        get queueCounts() {
            const list = this.enrichedDealers;
            return {
                all: list.length,
                pending: list.filter((d) => d.metrics.pendingCount > 0 || d.metrics.undeterminedCount > 0).length,
                expiring: list.filter((d) => d.metrics.expiringCount > 0).length,
                expired: list.filter((d) => d.metrics.expiredCount > 0).length,
            };
        },

        get companyOptions() {
            return (this.storeState?.companies || []).filter((c) => c.is_active);
        },

        get filteredDealers() {
            const q = this.search.trim().toLowerCase();
            const state = this.storeState;
            const refDate = state?.meta?.reference_date;
            const catalog = state?.requirement_catalog || {};

            return this.enrichedDealers
                .filter((d) => {
                    if (this.queue === 'pending' && d.metrics.pendingCount === 0 && d.metrics.undeterminedCount === 0) return false;
                    if (this.queue === 'expiring' && d.metrics.expiringCount === 0) return false;
                    if (this.queue === 'expired' && d.metrics.expiredCount === 0) return false;

                    if (q) {
                        const hay = `${d.dealer_name} ${d.reference_id} ${d.company_name} ${d.city} ${d.brand}`.toLowerCase();
                        if (!hay.includes(q)) return false;
                    }
                    if (this.company && d.company_key !== this.company) return false;
                    if (this.brand && d.brand !== this.brand) return false;
                    if (this.region && d.region !== this.region) return false;
                    if (this.classification && d.classification !== this.classification) return false;
                    if (this.permitType) {
                        const req = d.requirements?.[this.permitType];
                        if (!req || req.applicability === 'not_applicable') return false;
                        if (this.queue === 'expired') {
                            const v = evaluateValidity(req.validity_date, Boolean(catalog[this.permitType]?.has_expiry), refDate, this.permitType);
                            if (v.code !== 'expired') return false;
                        }
                    }

                    return true;
                })
                .sort((a, b) => {
                    // Actionable records first (expired -> expiring -> pending -> alphabetical)
                    if (b.metrics.expiredCount !== a.metrics.expiredCount) return b.metrics.expiredCount - a.metrics.expiredCount;
                    if (b.metrics.expiringCount !== a.metrics.expiringCount) return b.metrics.expiringCount - a.metrics.expiringCount;
                    if (b.metrics.pendingCount !== a.metrics.pendingCount) return b.metrics.pendingCount - a.metrics.pendingCount;
                    return a.dealer_name.localeCompare(b.dealer_name);
                });
        },

        get hasActiveFilters() {
            return Boolean(
                this.search.trim()
                || this.queue !== 'all'
                || this.company
                || this.brand
                || this.region
                || this.classification
                || this.permitType
            );
        },

        setQueue(q) {
            this.queue = q;
            this.page = 1;
        },

        resetFilters() {
            this.search = '';
            this.queue = 'all';
            this.company = '';
            this.brand = '';
            this.region = '';
            this.classification = '';
            this.permitType = '';
            this.page = 1;
        },

        detailUrl(dealer) {
            const params = new URLSearchParams();
            if (this.search.trim()) params.set('search', this.search.trim());
            if (this.queue !== 'all') params.set('queue', this.queue);
            if (this.company) params.set('company', this.company);
            if (this.brand) params.set('brand', this.brand);
            if (this.region) params.set('region', this.region);
            if (this.classification) params.set('classification', this.classification);
            if (this.permitType) params.set('permit_type', this.permitType);
            const back = `/permits-licenses/dealer-compliance${params.toString() ? `?${params.toString()}` : ''}`;
            return `${config.routes.dealerShowBase}/${encodeURIComponent(dealer.key)}?back=${encodeURIComponent(back)}`;
        },
    }));

    /* -------------------------------------------------------------------------
     * PL-P03, PL-P04, PL-P05, PL-P08 â€” Dealer Compliance Detail, BP Package,
     * Focused Reusable Requirement Form & History Drawer
     * ------------------------------------------------------------------------- */
    Alpine.data('plDealerComplianceShow', (config) => ({
        dealerKey: config.dealerKey,
        activeTab: config.initialTab || 'business_local',
        steps: config.steps || [],
        activeStepId: (config.steps && config.steps[0]?.id) || 'prerequisites',
        openSections: {},
        isStepperStuck: false,
        inlineRequirements: {},
        supportingDocumentPreview: null,
        reqForm: {
            reqKey: 'bfp_fsic',
            applicability: 'applicable',
            applicabilityReason: '',
            number: '',
            validityDate: '',
            starRating: '',
            pcoName: '',
            pcoConfirmed: false,
            ctcSecured: 'no',
            recordedAddress: '',
            fileName: '',
            remarks: '',
            errors: {},
            generalError: '',
            simulateFailure: false,
            simulateStale: false,
        },
        historyFilterKey: 'all',

        init() {
            Alpine.store('plProto').hydrate(config.dataset, config.routes);
            for (const step of this.steps) {
                for (const reqKey of this.sectionReqKeys(step.id)) {
                    this.resetInlineRequirement(reqKey);
                }
            }
            this.$nextTick(() => {
                const wrap = this.$refs.stickyStepperWrap;
                if (wrap) {
                    const onScroll = () => {
                        this.isStepperStuck = wrap.getBoundingClientRect().top <= 1;
                    };
                    window.addEventListener('scroll', onScroll, { passive: true });
                    onScroll();
                }
            });
        },

        sectionReqKeys,
        isSectionComplete(stepId) {
            return isSectionComplete(this.dealer, stepId);
        },

        getStepStatus(stepId) {
            if (this.isSectionComplete(stepId)) return 'completed';
            if (this.activeStepId === stepId) return 'active';
            if (stepId === 'prerequisites') {
                const docs = this.dealer?.dnd_documents || [];
                return docs.some((d) => d.status !== 'Available') ? 'incomplete' : 'pending';
            }
            const keys = this.sectionReqKeys(stepId);
            const hasExpired = keys.some((k) => !this.isBpOptional(k) && this.validityFor(k).code === 'expired');
            if (hasExpired) return 'incomplete';
            return 'pending';
        },

        get activeStepLabel() {
            const found = this.steps.find((s) => s.id === this.activeStepId);
            return found ? found.label : (this.steps[0]?.label || 'Prerequisites');
        },

        get completedCount() {
            return this.steps.filter((s) => this.isSectionComplete(s.id)).length;
        },

        get completionPercent() {
            if (!this.steps.length) return 0;
            return Math.round((this.completedCount / this.steps.length) * 100);
        },

        stepButtonClasses(stepId) {
            const status = this.getStepStatus(stepId);
            return {
                'is-completed': status === 'completed',
                'is-incomplete': status === 'incomplete',
                'is-active': this.activeStepId === stepId,
                'is-pending': status === 'pending' && this.activeStepId !== stepId,
            };
        },

        stepConnectorClasses(stepId) {
            const status = this.getStepStatus(stepId);
            return {
                'is-completed': status === 'completed',
                'is-active': this.activeStepId === stepId,
                'is-pending': status !== 'completed' && this.activeStepId !== stepId,
            };
        },

        sectionPanelClasses(stepId) {
            const status = this.getStepStatus(stepId);
            return {
                'is-active': this.activeStepId === stepId,
                'is-completed': status === 'completed',
                'is-incomplete': status === 'incomplete',
            };
        },

        navigateToStep(stepId) {
            this.openSections[stepId] = true;
            this.activeStepId = stepId;
            this.$nextTick(() => {
                const target = document.getElementById(`section-${stepId}`);
                if (target) {
                    const stepper = this.$refs.stickyStepperWrap;
                    target.style.scrollMarginTop = `${stepper.offsetHeight + 8}px`;
                    target.querySelector('button[aria-expanded]')?.focus({ preventScroll: true });
                    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                    target.scrollIntoView({ behavior: reduced ? 'auto' : 'smooth', block: 'start' });
                }
            });
        },

        get state() {
            return Alpine.store('plProto').state;
        },

        get dealer() {
            return (this.state?.dealers || []).find((d) => d.key === this.dealerKey) || config.fallbackDealer;
        },

        get catalog() {
            return this.state?.requirement_catalog || {};
        },

        get metrics() {
            if (!this.dealer || !this.state) return {};
            return computeDealerMetrics(this.dealer, this.catalog, this.state.meta.reference_date);
        },

        get groupKeys() {
            return {
                business_local: ['business_permit', 'business_permit_receipt', 'business_permit_ctc', 'bfp_fsic', 'sanitary_permit', 'building_inspection'],
                dti_insurance: ['dti_permit', 'cgli', 'performance_bond'],
                bir: ['bir_ocn', 'bir_tin'],
                denr: ['dealer_denr', 'pco_denr_coa', 'dealer_denr_hwgr'],
            };
        },

        get bpRequirementKeys() {
            return [
                'bfp_fsic',
                'sanitary_permit',
                'building_inspection',
                'dti_permit',
                'cgli',
                'performance_bond',
                'bir_ocn',
                'bir_tin',
                'dealer_denr',
                'pco_denr_coa',
                'dealer_denr_hwgr',
                'business_permit_receipt',
                'business_permit_ctc',
            ].filter((key) => Boolean(this.catalog[key] && this.dealer?.requirements?.[key]));
        },

        isBpOptional(reqKey) {
            return isOptional(this.dealer?.requirements?.[reqKey]);
        },

        toggleBpOptional(reqKey) {
            const req = this.dealer?.requirements?.[reqKey];
            const meta = this.catalog[reqKey];
            if (!req || !meta) return;
            req.bp_optional = !this.isBpOptional(reqKey);
            this.dealer.activity_at = new Date().toISOString();
            Alpine.store('plProto').persist();
            Alpine.store('plProto').showToast(
                meta.label,
                req.bp_optional ? 'Marked as Optional for Business Permit.' : 'Marked as Required for Business Permit.',
                'info'
            );
        },

        validityFor(reqKey, validityDate = this.dealer?.requirements?.[reqKey]?.validity_date) {
            return evaluateValidity(validityDate, Boolean(this.catalog[reqKey]?.has_expiry), this.state?.meta?.reference_date, reqKey);
        },

        get bpAddressComparison() {
            const pkg = this.dealer?.business_permit_package;
            return compareAddress(this.dealer?.site_address, pkg?.recorded_address);
        },

        get salesSupportReadiness() {
            const bp = this.dealer?.requirements?.business_permit;
            const receipt = this.dealer?.requirements?.business_permit_receipt;
            const ctc = this.dealer?.requirements?.business_permit_ctc;
            const bpValidity = this.validityFor('business_permit');

            if (bp?.status !== 'Completed' || bpValidity.code === 'not_recorded') {
                return { ready: false, variant: 'pending', label: 'Waiting for Issued Business Permit' };
            }
            if (bpValidity.code === 'expired') {
                return { ready: false, variant: 'danger', label: 'Business Permit Expired â€” Not Ready' };
            }
            if (receipt?.status !== 'Completed') {
                return { ready: false, variant: 'in-progress', label: 'Waiting for Official Receipt' };
            }
            if (ctc?.status !== 'Completed' || ctc?.secured !== 'yes') {
                return { ready: false, variant: 'in-progress', label: 'Waiting for Certified True Copy' };
            }
            return { ready: true, variant: 'resolved', label: 'Ready for Sales Support (Valid BP + Receipt + CTC)' };
        },

        get formMeta() {
            return this.catalog[this.reqForm.reqKey] || {};
        },

        get formAddressPreview() {
            if (!this.formMeta.address_checked) return null;
            return compareAddress(this.dealer?.site_address, this.reqForm.recordedAddress);
        },

        resetInlineRequirement(reqKey, localFile = null) {
            const req = this.dealer?.requirements?.[reqKey];
            if (!req) return;

            this.inlineRequirements[reqKey] = {
                number: String(req.number ?? ''),
                validityDate: req.validity_date || '',
                fileName: req.file_name || '',
                localFile,
                errors: {},
                generalError: '',
            };
            const input = document.getElementById(`permit-document-${reqKey}`);
            if (input) input.value = '';
        },

        hasInlineChanges(reqKey) {
            const draft = this.inlineRequirements[reqKey];
            const req = this.dealer.requirements[reqKey];
            return draft.number.trim() !== String(req.number ?? '')
                || draft.validityDate !== (req.validity_date || '')
                || draft.fileName !== (req.file_name || '');
        },

        requirementForm(reqKey) {
            const req = this.dealer?.requirements?.[reqKey];
            if (!req || !this.catalog[reqKey]) return null;

            return {
                reqKey,
                applicability: req.applicability || 'applicable',
                applicabilityReason: req.applicability_reason || '',
                number: String(req.number ?? ''),
                validityDate: req.validity_date || '',
                starRating: req.star_rating || '',
                pcoName: req.pco_name || '',
                pcoConfirmed: Boolean(req.pco_confirmed),
                ctcSecured: req.secured || 'no',
                recordedAddress: req.recorded_address || this.dealer.site_address || '',
                fileName: req.file_name || '',
                remarks: req.remarks || '',
                errors: {},
                generalError: '',
                simulateFailure: false,
                simulateStale: false,
            };
        },

        openRequirementForm(reqKey) {
            const form = this.requirementForm(reqKey);
            if (!form) return;

            const draft = this.inlineRequirements[reqKey];
            if (draft) {
                const { number, validityDate, fileName, localFile } = draft;
                Object.assign(form, { number, validityDate, fileName, localFile });
            }
            this.reqForm = form;

            const input = document.getElementById('pl-req-file-input');
            if (input) input.value = '';
            openNativeDialog('plRequirementDialog');
        },

        applyDec31Suggestion() {
            const year = this.dealer?.business_permit_package?.period || '2026';
            this.reqForm.validityDate = `${year}-12-31`;
        },

        handleReqFile(event, form = this.reqForm) {
            const file = event.target?.files?.[0];
            if (!file) return;
            const check = validateFileCandidate(file);
            if (!check.ok) {
                form.errors.file = `${check.error} The selected file was skipped.`;
                event.target.value = '';
                return;
            }
            delete form.errors.file;
            form.fileName = file.name;
            form.localFile = file;
        },

        clearReqFile(inputId = 'pl-req-file-input', form = this.reqForm) {
            form.fileName = '';
            form.localFile = null;
            delete form.errors.file;
            const input = document.getElementById(inputId);
            if (input) {
                input.value = '';
                input.focus();
            }
        },

        attachSampleReqMockFile() {
            const ref = (this.dealer?.reference_id || 'FAC').replace(/[^A-Za-z0-9_-]/g, '_');
            const key = (this.reqForm.reqKey || 'permit').toUpperCase();
            delete this.reqForm.errors.file;
            this.reqForm.localFile = null;
            this.reqForm.fileName = `${ref}_${key}_MockEvidence_2026.pdf`;
            if (!this.reqForm.number && !this.formMeta.is_ctc) {
                this.reqForm.number = `MOCK-${key}-2026-0412`;
            }
            if (this.formMeta.has_expiry && !this.reqForm.validityDate) {
                this.reqForm.validityDate = this.formMeta.default_dec_31 ? '2026-12-31' : '2027-11-28';
            }
            if (this.formMeta.is_ctc) {
                this.reqForm.ctcSecured = 'yes';
            }
        },

        get changedSectionKeys() {
            return this.sectionReqKeys(this.activeStepId)
                .filter(key => this.inlineRequirements[key] && this.hasInlineChanges(key));
        },

        get nextStep() {
            const index = this.steps.findIndex(step => step.id === this.activeStepId);
            return this.steps[index + 1];
        },

        saveAndContinue() {
            const keys = this.changedSectionKeys;
            if (!keys.length) return;

            for (const key of keys) {
                if (!this.saveInlineRequirement(key)) {
                    this.navigateToStep(this.activeStepId);
                    return;
                }
            }

            if (this.nextStep) this.navigateToStep(this.nextStep.id);
        },

        saveInlineRequirement(reqKey) {
            const draft = this.inlineRequirements[reqKey];
            if (!draft || !this.hasInlineChanges(reqKey)) return;

            const form = this.requirementForm(reqKey);
            const { number, validityDate, fileName } = draft;
            Object.assign(form, { number, validityDate, fileName });
            const mode = this.dealer.requirements[reqKey].status === 'Completed' ? 'complete' : 'draft';

            if (this.persistRequirement(form, mode, { updateDetails: false })) {
                this.resetInlineRequirement(reqKey, draft.localFile);
                return true;
            }

            draft.errors = form.errors;
            draft.generalError = form.errors.applicabilityReason
                || form.errors.applicability
                || form.errors.pcoName
                || form.errors.pcoConfirmed
                || (form.generalError ? 'Review the highlighted fields or open Requirement details to save as Pending.' : '');
            return false;
        },

        saveRequirement(mode = 'draft') {
            if (!this.persistRequirement(this.reqForm, mode)) return;

            const reqKey = this.reqForm.reqKey;
            if (this.inlineRequirements[reqKey]) {
                this.resetInlineRequirement(reqKey, this.reqForm.localFile);
            }
            closeNativeDialog('plRequirementDialog');
        },

        /**
         * Future Codex backend contract: PUT /permits-licenses/dealers/{dealer}/requirements/{reqKey}
         */
        persistRequirement(form, mode, { updateDetails = true } = {}) {
            form.errors = {};
            form.generalError = '';
            const meta = this.catalog[form.reqKey];

            if (form.simulateFailure) {
                form.generalError = 'Simulated upload/save failure: evidence could not be stored. All entered values remain preserved below.';
                return;
            }
            if (form.simulateStale) {
                form.generalError = 'Concurrent update detected: another session modified this requirement. Re-open to load the latest version before overwriting.';
                return;
            }

            if (form.applicability === 'not_applicable' && !form.applicabilityReason.trim()) {
                form.errors.applicabilityReason = 'Provide an explicit reason when marking a requirement Not Applicable.';
                return;
            }

            if (mode === 'complete' && form.applicability === 'undetermined') {
                form.errors.applicability = 'Confirm applicability (Applicable or Not Applicable) before marking Completed.';
                return;
            }

            if (mode === 'complete' && form.applicability === 'applicable') {
                if (meta.is_ctc) {
                    if (form.ctcSecured !== 'yes') {
                        form.errors.ctcSecured = 'Certified True Copy must be marked Secured = Yes before completing.';
                    }
                    if (!form.fileName) {
                        form.errors.file = 'Upload the Certified True Copy scan before marking Completed.';
                    }
                } else {
                    if (!form.number.trim()) {
                        form.errors.number = `${meta.number_label || 'Reference number'} is required to mark Completed.`;
                    }
                    if (meta.has_expiry && !form.validityDate) {
                        form.errors.validityDate = 'Encode the validity date before marking Completed.';
                    }
                    if (meta.upload_required && !form.fileName) {
                        form.errors.file = 'Attach the required evidence file before marking Completed.';
                    }
                    if (meta.has_pco) {
                        if (!form.pcoName.trim()) {
                            form.errors.pcoName = 'Enter the accredited PCO full name.';
                        }
                        if (!form.pcoConfirmed) {
                            form.errors.pcoConfirmed = 'Confirm that this PCO COA covers this dealership facility.';
                        }
                    }
                }

                if (Object.keys(form.errors).length > 0) {
                    form.generalError = 'Review the highlighted fields below. You can still use "Save Draft (Pending)" to keep partial progress.';
                    return;
                }
            }

            const store = Alpine.store('plProto');
            const targetDealer = store.state.dealers.find((d) => d.key === this.dealerKey);
            if (!targetDealer?.requirements?.[form.reqKey]) return;

            const targetReq = targetDealer.requirements[form.reqKey];
            targetReq.number = form.number.trim();
            targetReq.validity_date = meta.has_expiry ? (form.validityDate || null) : null;
            targetReq.file_name = form.fileName;

            if (updateDetails) {
                targetReq.applicability = form.applicability;
                targetReq.applicability_reason = form.applicabilityReason.trim();
                targetReq.remarks = form.remarks.trim();

                if (meta.has_star_rating) {
                    targetReq.star_rating = form.starRating;
                    // Automatically prompt Performance Bond applicability if 5-star selected
                    if (form.starRating === '5' && targetDealer.requirements.performance_bond) {
                        targetDealer.requirements.performance_bond.applicability = 'applicable';
                        targetDealer.requirements.performance_bond.applicability_reason = 'DTI 5-Star rating recorded â€” Performance Bond required for DTI renewal (workbook r67â€“68).';
                    }
                }
                if (meta.has_pco) {
                    targetReq.pco_name = form.pcoName.trim();
                    targetReq.pco_confirmed = Boolean(form.pcoConfirmed);
                }
                if (meta.is_ctc) {
                    targetReq.secured = form.ctcSecured;
                }
                if (meta.address_checked) {
                    targetReq.recorded_address = form.recordedAddress.trim();
                    targetReq.address_status = compareAddress(targetDealer.site_address, targetReq.recorded_address).status;
                }
            }

            targetReq.status = mode === 'complete' ? 'Completed' : 'Pending';

            // Keep Business Permit package mirror synchronized
            if (form.reqKey === 'business_permit') {
                const pkg = targetDealer.business_permit_package;
                pkg.permit_status = targetReq.status;
                pkg.permit_number = targetReq.number;
                pkg.validity_date = targetReq.validity_date;
                pkg.file_name = targetReq.file_name;
                pkg.recorded_address = targetReq.recorded_address || '';
                pkg.address_status = targetReq.address_status || 'Not verified';
                pkg.remarks = targetReq.remarks;
            } else if (form.reqKey === 'business_permit_receipt') {
                const rcpt = targetDealer.business_permit_package.receipt;
                rcpt.status = targetReq.status;
                rcpt.receipt_number = targetReq.number;
                rcpt.file_name = targetReq.file_name;
            } else if (form.reqKey === 'business_permit_ctc') {
                const ctc = targetDealer.business_permit_package.ctc;
                ctc.status = targetReq.status;
                ctc.secured = targetReq.secured;
                ctc.file_name = targetReq.file_name;
                ctc.remarks = targetReq.remarks;
            }

            targetDealer.activity_at = new Date().toISOString();
            store.persist();
            store.showToast(
                mode === 'complete' ? `${meta.label} Marked Completed` : `${meta.label} Saved as Pending`,
                `Updated ${targetDealer.dealer_name}. Requirement totals and status badges refreshed.`,
                mode === 'complete' ? 'success' : 'info'
            );
            return true;
        },

        openHistory(reqKey = 'all') {
            this.historyFilterKey = reqKey;
            openNativeDialog('plPermitHistoryDialog');
        },

        get filteredHistory() {
            const list = this.dealer?.history || [];
            if (this.historyFilterKey === 'all') return list;
            return list.filter((h) => h.requirement_key === this.historyFilterKey);
        },

        renewalUrlFor(reqKey) {
            const req = this.dealer?.requirements?.[reqKey];
            const back = `/permits-licenses/dealer-compliance/${encodeURIComponent(this.dealerKey)}?tab=${encodeURIComponent(this.activeTab)}`;
            if (req?.open_renewal_key) {
                return `${config.routes.renewalShowBase}/${encodeURIComponent(req.open_renewal_key)}?back=${encodeURIComponent(back)}`;
            }
            return `${config.routes.renewalShowBase}/start--${encodeURIComponent(this.dealerKey)}--${encodeURIComponent(reqKey)}?back=${encodeURIComponent(back)}`;
        },

        previewSupportingDocument(reqKey) {
            const { fileName, localFile } = this.inlineRequirements[reqKey];
            if (!fileName) return;
            if (!localFile) {
                this.previewEvidence(this.catalog[reqKey].label, fileName);
                return;
            }

            const extension = fileName.split('.').pop().toLowerCase();
            const mimeType = { pdf: 'application/pdf', png: 'image/png', jpg: 'image/jpeg', jpeg: 'image/jpeg' }[extension];
            this.clearSupportingDocumentPreview();
            this.supportingDocumentPreview = {
                name: fileName,
                url: URL.createObjectURL(localFile.slice(0, localFile.size, mimeType)),
                isPdf: extension === 'pdf',
            };
            openNativeDialog('plSupportingDocumentPreviewDialog');
        },

        clearSupportingDocumentPreview() {
            if (!this.supportingDocumentPreview) return;

            URL.revokeObjectURL(this.supportingDocumentPreview.url);
            this.supportingDocumentPreview = null;
        },

        previewEvidence(title, fileName, owner) {
            Alpine.store('plProto').openPreview({
                title,
                subtitle: `${this.dealer.dealer_name} Â· Read-only Document Preview`,
                fileName,
                fileSize: 'Synthetic PDF',
                reference: this.dealer.reference_id,
                recordedAt: 'Current record',
                recordedBy: owner || 'Permits & Licenses Account',
                remarks: 'Prototype preview only. Real private download endpoints will be wired by Codex.',
            });
        },

        formatDate(d) {
            return formatDisplayDate(d);
        },
    }));

    /* -------------------------------------------------------------------------
     * PL-P06 â€” Renewals Listing
     * ------------------------------------------------------------------------- */
    Alpine.data('plRenewalsIndex', (config) => ({
        search: config.initialFilters?.search || '',
        windowFilter: config.initialFilters?.window || 'all',
        permitType: config.initialFilters?.permit_type || '',
        region: config.initialFilters?.region || '',
        renewalStatus: config.initialFilters?.renewal_status || 'all',

        init() {
            Alpine.store('plProto').hydrate(config.dataset, config.routes);
        },

        get state() {
            return Alpine.store('plProto').state;
        },

        get candidates() {
            return renewalCandidates(this.state);
        },

        get filteredCandidates() {
            const q = this.search.trim().toLowerCase();
            return this.candidates.filter((row) => {
                if (this.renewalStatus === 'all' && row.is_completed_record) return false;
                if (this.renewalStatus === 'open' && row.renewal_status !== 'Pending') return false;
                if (this.renewalStatus === 'not_started' && row.renewal_status !== 'Not started') return false;
                if (this.renewalStatus === 'completed' && row.renewal_status !== 'Completed') return false;

                if (q) {
                    const hay = `${row.dealer_name} ${row.company_name} ${row.permit_label} ${row.current_number}`.toLowerCase();
                    if (!hay.includes(q)) return false;
                }
                if (this.permitType && row.requirement_key !== this.permitType) return false;
                if (this.region && row.region !== this.region) return false;

                if (!row.is_completed_record && this.windowFilter !== 'all') {
                    const d = row.validity.daysRemaining;
                    if (this.windowFilter === 'expired' && !(d < 0)) return false;
                    if (this.windowFilter === '0_30' && !(d >= 0 && d <= 30)) return false;
                    if (this.windowFilter === '31_90' && !(d >= 31 && d <= 90)) return false;
                    if (this.windowFilter === '91_180' && !(d >= 91 && d <= 185)) return false;
                }

                return true;
            });
        },

        get renewablePermitTypes() {
            const out = {};
            for (const [k, meta] of Object.entries(this.state?.requirement_catalog || {})) {
                if (meta.has_expiry) out[k] = meta.label;
            }
            return out;
        },

        resetFilters() {
            this.search = '';
            this.windowFilter = 'all';
            this.permitType = '';
            this.region = '';
            this.renewalStatus = 'all';
        },

        manageUrl(row) {
            const params = new URLSearchParams();
            if (this.windowFilter !== 'all') params.set('window', this.windowFilter);
            if (this.renewalStatus !== 'all') params.set('renewal_status', this.renewalStatus);
            const back = `/permits-licenses/renewals${params.toString() ? `?${params.toString()}` : ''}`;
            return `${config.routes.renewalShowBase}/${encodeURIComponent(row.renewal_key)}?back=${encodeURIComponent(back)}`;
        },

        formatDate(d) {
            return formatDisplayDate(d);
        },
    }));

    /* -------------------------------------------------------------------------
     * PL-P07 â€” Renewal Detail & Completion Form
     * ------------------------------------------------------------------------- */
    Alpine.data('plRenewalDetail', (config) => ({
        renewalKey: config.renewalKey,
        startDealerKey: config.startDealerKey,
        startReqKey: config.startReqKey,
        form: {
            number: '',
            validityDate: '',
            fileName: '',
            remarks: '',
            errors: {},
            generalError: '',
        },

        init() {
            const store = Alpine.store('plProto');
            store.hydrate(config.dataset, config.routes);

            // If starting a renewal dynamically, reuse any existing open renewal (duplicate guard!) or create a local draft
            if (this.startDealerKey && this.startReqKey) {
                const existing = store.state.renewals.find(
                    (r) => r.dealer_key === this.startDealerKey && r.requirement_key === this.startReqKey && r.status === 'Pending'
                );
                if (existing) {
                    this.renewalKey = existing.key;
                } else {
                    const dealer = store.state.dealers.find((d) => d.key === this.startDealerKey);
                    const meta = store.state.requirement_catalog[this.startReqKey];
                    const req = dealer?.requirements?.[this.startReqKey];
                    if (dealer && meta && req) {
                        const newKey = `rnw-${dealer.key}-${this.startReqKey}-draft`;
                        store.state.renewals.unshift({
                            key: newKey,
                            dealer_key: dealer.key,
                            requirement_key: this.startReqKey,
                            permit_label: meta.label,
                            status: 'Pending',
                            current_number: req.number || 'Not recorded',
                            current_validity_date: req.validity_date || '',
                            current_file_name: req.file_name || '',
                            draft_number: '',
                            draft_validity_date: meta.default_dec_31 ? '2027-12-31' : '',
                            draft_file_name: '',
                            draft_remarks: '',
                            activity_at: new Date().toISOString(),
                            started_at: formatNowLabel(),
                            updated_at: formatNowLabel(),
                            prerequisites: [
                                { label: 'Current Issued Permit Preserved Read-Only', status: 'Active / Untouched', owner: 'Permits' },
                            ],
                        });
                        req.open_renewal_key = newKey;
                        this.renewalKey = newKey;
                        store.persist();
                    }
                }
            }

            if (this.renewal) {
                this.form.number = this.renewal.draft_number || '';
                this.form.validityDate = this.renewal.draft_validity_date || '';
                this.form.fileName = this.renewal.draft_file_name || '';
                this.form.remarks = this.renewal.draft_remarks || '';
            }
        },

        get state() {
            return Alpine.store('plProto').state;
        },

        get renewal() {
            return (this.state?.renewals || []).find((r) => r.key === this.renewalKey) || null;
        },

        get dealer() {
            if (!this.renewal) return null;
            return (this.state?.dealers || []).find((d) => d.key === this.renewal.dealer_key) || null;
        },

        get currentValidity() {
            if (!this.renewal) return evaluateValidity(null, true, this.state?.meta?.reference_date);
            return evaluateValidity(this.renewal.current_validity_date, true, this.state?.meta?.reference_date, this.renewal.requirement_key);
        },

        handleFile(event) {
            const file = event.target?.files?.[0];
            if (!file) return;
            const check = validateFileCandidate(file);
            if (!check.ok) {
                this.form.errors.file = check.error;
                return;
            }
            delete this.form.errors.file;
            this.form.fileName = file.name;
        },

        clearFile() {
            this.form.fileName = '';
            const inp = document.getElementById('pl-renewal-file-input');
            if (inp) inp.value = '';
        },

        attachSampleRenewalMockFile() {
            const key = (this.renewal?.requirement_key || 'permit').toUpperCase();
            delete this.form.errors.file;
            this.form.fileName = `${this.dealer?.reference_id || 'FAC'}_${key}_Renewed_2027.pdf`;
            if (!this.form.number) {
                this.form.number = `RNW-${key}-2027-00941`;
            }
            if (!this.form.validityDate) {
                this.form.validityDate = '2027-12-31';
            }
        },

        /**
         * Future Codex backend contract: PUT /permits-licenses/renewals/{renewal}
         */
        saveRenewal(mode = 'draft') {
            this.form.errors = {};
            this.form.generalError = '';
            const store = Alpine.store('plProto');
            const target = store.state.renewals.find((r) => r.key === this.renewalKey);
            if (!target || target.status === 'Completed') return;

            if (mode === 'complete') {
                if (!this.form.number.trim()) {
                    this.form.errors.number = 'Enter the newly issued permit / certificate / policy number.';
                }
                if (!this.form.validityDate) {
                    this.form.errors.validityDate = 'Enter the new validity date.';
                }
                if (!this.form.fileName) {
                    this.form.errors.file = 'Upload the newly issued document scan to complete renewal.';
                }
                if (Object.keys(this.form.errors).length > 0) {
                    this.form.generalError = 'Complete all required fields before activating the renewed permit, or save as a Pending draft.';
                    return;
                }
            }

            target.draft_number = this.form.number.trim();
            target.draft_validity_date = this.form.validityDate;
            target.draft_file_name = this.form.fileName;
            target.draft_remarks = this.form.remarks.trim();
            target.activity_at = new Date().toISOString();
            target.updated_at = formatNowLabel();

            if (mode === 'draft') {
                store.persist();
                store.showToast(
                    'Renewal Draft Saved (Pending)',
                    'Current issued permit remains active and unchanged while renewal preparation continues.',
                    'info'
                );
                return;
            }

            // Complete renewal: preserve former record in dealer history and activate successor
            const dealer = store.state.dealers.find((d) => d.key === target.dealer_key);
            if (dealer) {
                const req = dealer.requirements?.[target.requirement_key];
                if (req) {
                    dealer.history = dealer.history || [];
                    dealer.history.unshift({
                        requirement_key: target.requirement_key,
                        version: 'Superseded by Renewal',
                        number: req.number || target.current_number,
                        validity_range: `Valid through ${formatDisplayDate(req.validity_date || target.current_validity_date)}`,
                        file_name: req.file_name || target.current_file_name || 'Archived record',
                        recorded_at: formatNowLabel(),
                        recorded_by: store.state.meta.account_label,
                        is_current: false,
                    });

                    dealer.activity_at = target.activity_at;
                    req.number = target.draft_number;
                    req.validity_date = target.draft_validity_date;
                    req.file_name = target.draft_file_name;
                    req.status = 'Completed';
                    req.open_renewal_key = null;
                    req.remarks = target.draft_remarks;
                }
            }

            target.status = 'Completed';
            store.persist();
            store.showToast(
                'Renewal Completed',
                `${target.permit_label} activated with validity through ${formatDisplayDate(target.draft_validity_date)}. Former record preserved in history.`,
                'success'
            );
        },

        formatDate(d) {
            return formatDisplayDate(d);
        },
    }));

    /* -------------------------------------------------------------------------
     * PL-P01 â€” Dashboard (Derived Live Counts & Prioritized Work Queue)
     * ------------------------------------------------------------------------- */
    Alpine.data('plDashboard', (config) => ({
        init() {
            Alpine.store('plProto').hydrate(config.dataset, config.routes);
        },

        get state() {
            return Alpine.store('plProto').state;
        },

        get summary() {
            const state = this.state;
            if (!state) {
                return {
                    dealers: 0,
                    dealersPending: 0,
                    dealersReady: 0,
                    pendingReqs: 0,
                    expiringPermits: 0,
                    expiredPermits: 0,
                    openRenewals: 0,
                    companyDocGaps: 0,
                };
            }

            let dealersPending = 0;
            let pendingReqs = 0;
            let expiringPermits = 0;
            let expiredPermits = 0;

            const dealers = state.dealers || [];
            for (const dealer of dealers) {
                const m = computeDealerMetrics(dealer, state.requirement_catalog, state.meta.reference_date);
                if (m.pendingCount > 0 || m.undeterminedCount > 0) {
                    dealersPending++;
                }
                pendingReqs += m.pendingCount;
                expiringPermits += m.expiringCount;
                expiredPermits += m.expiredCount;
            }

            return {
                dealers: dealers.length,
                dealersPending,
                dealersReady: Math.max(0, dealers.length - dealersPending),
                pendingReqs,
                expiringPermits,
                expiredPermits,
                openRenewals: (state.renewals || []).filter((r) => r.status === 'Pending').length,
                companyDocGaps: this.companyDocumentGaps.length,
            };
        },

        query: '',
        region: '',
        type: 'All',
        selectedType: 'All',
        appliedQuery: '',
        appliedRegion: '',
        showAll: false,

        applyFilters() {
            this.appliedQuery = this.query.trim().toLowerCase();
            this.appliedRegion = this.region;
            this.setType(this.selectedType);
        },

        setType(type) {
            this.selectedType = this.type = type;
            this.showAll = false;
        },

        resetFilters() {
            this.query = this.region = '';
            this.selectedType = 'All';
            this.applyFilters();
        },

        get activities() {
            if (!this.state) return [];
            const { dealers, renewals } = this.state;
            // Older saved prototype records predate the activity timestamp field.
            const seedDates = new Map([...config.dataset.dealers, ...config.dataset.renewals]
                .map(record => [record.key, record.activity_at]));
            const dealerDates = new Map(dealers.map(d => [d.key, d.activity_at || seedDates.get(d.key)]));
            const rows = dealers.map(dealer => ({
                key: dealer.key, reference: dealer.reference_id, type: 'Permits',
                title: dealer.dealer_name, region: dealer.region, at: dealerDates.get(dealer.key),
                href: config.routes.dealerShowBase + '/' + encodeURIComponent(dealer.key),
                progress: config.steps.map(step => {
                    const done = isSectionComplete(dealer, step.id);
                    return { label: step.label, state: done ? 'done' : 'pending', status: done ? 'Completed' : 'Pending' };
                }),
            }));
            const records = new Map(renewals.map(record => [record.key, record]));
            for (const candidate of renewalCandidates(this.state)) {
                const record = records.get(candidate.renewal_key);
                const current = record ? (record.status === 'Completed' ? 2 : 1) : 0;
                const progress = ['Not Started', 'In Progress', 'Completed'].map((label, index) => {
                    if (index < current || (current === 2 && index === 2)) return { label, state: 'done', status: 'Completed' };
                    return index === current ? { label, state: 'current', status: 'Current' } : { label, state: 'pending', status: 'Pending' };
                });
                rows.push({
                    key: candidate.renewal_key, reference: candidate.current_number, type: 'Renewal',
                    title: candidate.permit_label + ' · ' + candidate.dealer_name, region: candidate.region,
                    at: record?.activity_at || seedDates.get(candidate.renewal_key) || dealerDates.get(candidate.dealer_key),
                    href: config.routes.renewalShowBase + '/' + encodeURIComponent(candidate.renewal_key),
                    progress,
                });
            }
            return rows.sort((a, b) => Date.parse(b.at) - Date.parse(a.at));
        },

        displayTime(value) {
            return new Date(value).toLocaleString('en-US', {
                timeZone: this.state.meta.timezone, month: 'short', day: 'numeric', year: 'numeric',
                hour: 'numeric', minute: '2-digit',
            });
        },

        get matchingRows() {
            return this.activities.filter(row => (!this.appliedRegion || row.region === this.appliedRegion)
                && (row.reference + ' ' + row.title).toLowerCase().includes(this.appliedQuery));
        },

        countType(type) {
            return this.matchingRows.filter(row => type === 'All' || row.type === type).length;
        },

        get visibleRows() {
            const rows = this.matchingRows.filter(row => this.type === 'All' || row.type === this.type);
            return this.showAll ? rows : rows.slice(0, 10);
        },

        get companyDocumentGaps() {
            const state = this.state;
            if (!state) return [];
            const types = state.corporate_doc_types;
            const gaps = [];

            for (const company of (state.companies || []).filter((c) => c.is_active)) {
                const missing = [];
                const unavailable = [];
                for (const key of ['vat_2303', 'sec_registration', 'gis']) {
                    const doc = company.documents?.[key];
                    if (doc?.status !== 'Completed') missing.push(types[key].short_label);
                    else if (doc?.file_available === false) unavailable.push(types[key].short_label);
                }

                if (missing.length || unavailable.length) {
                    gaps.push({
                        key: company.key,
                        legal_name: company.legal_name,
                        missing,
                        unavailable,
                        href: `${config.routes.companyShowBase}/${encodeURIComponent(company.key)}`,
                    });
                }
            }
            return gaps;
        },

        formatDate(d) {
            return formatDisplayDate(d);
        },
    }));
}
