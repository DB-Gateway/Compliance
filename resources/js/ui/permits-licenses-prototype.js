import { companyFolderView } from './company-folder-view.js';
import { printUploadedFile } from './print-uploaded-file.js';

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

// Older browsers may already hold several cycles with the same key, newest first.
function repairRenewalKeys(state) {
    const used = new Set();
    for (const renewal of [...(state.renewals || [])].reverse()) {
        const base = renewal.key;
        let cycle = 1;
        while (used.has(renewal.key)) {
            renewal.key = base + '-' + (++cycle);
        }
        used.add(renewal.key);
        if (renewal.key !== base && renewal.status === 'Pending') {
            const dealer = state.dealers.find((row) => row.key === renewal.dealer_key);
            const requirement = dealer?.requirements?.[renewal.requirement_key];
            if (requirement) requirement.open_renewal_key = renewal.key;
        }
    }
}

function loadState(seedData) {
    try {
        const raw = window.localStorage.getItem(STORAGE_KEY);
        if (raw) {
            const parsed = JSON.parse(raw);
            if (parsed && parsed.meta?.reference_date === seedData.meta?.reference_date && Array.isArray(parsed.companies)) {
                repairRenewalKeys(parsed);
                if (!Array.isArray(parsed.company_document_folders) && Array.isArray(seedData.company_document_folders)) {
                    parsed.company_document_folders = deepClone(seedData.company_document_folders);
                }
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
        month: 'long',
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

function evaluateDirectoryFile(file, referenceDate) {
    const v = evaluateValidity(file.expiry_date, Boolean(file.has_expiry), referenceDate, file.req_key || '');
    let badgeLabel = v.label;
    if (v.code === 'expired') {
        const days = Math.abs(v.daysRemaining ?? 0);
        badgeLabel = `Expired · ${days} ${days === 1 ? 'day' : 'days'} ago`;
    } else if (v.code === 'expiring_soon') {
        const days = v.daysRemaining ?? 0;
        badgeLabel = days === 0
            ? 'Expires today'
            : `Expiring · ${days} ${days === 1 ? 'day' : 'days'} left`;
    } else if (v.code === 'no_expiry') {
        badgeLabel = 'No Expiry';
    }

    const urgencyRank = v.code === 'expired'
        ? 0
        : (v.code === 'expiring_soon' ? 1 : (v.code === 'valid' ? 2 : 3));

    return {
        ...file,
        validity: {
            ...v,
            badgeLabel,
            urgencyRank,
        },
    };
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
     * PL-P09 — Company Documents File Manager
     * ------------------------------------------------------------------------- */
    Alpine.data('companyDocumentPreview', () => ({
        uploadedFilePreview: {},
        previewObjectUrl: null,
        openPreview(file) {
            this.closePreview();
            if (file.blob instanceof Blob) {
                this.previewObjectUrl = URL.createObjectURL(file.blob);
            }
            this.uploadedFilePreview = {
                title: file.title,
                name: file.file_name,
                url: this.previewObjectUrl ?? file.preview_url,
                downloadUrl: this.previewObjectUrl ?? file.download_url,
                kind: /\.(png|jpe?g)$/i.test(file.file_name) ? 'image' : 'pdf',
            };
            openNativeDialog('viewCurrentFileDialog');
        },
        closePreview() {
            const url = this.previewObjectUrl;
            this.previewObjectUrl = null;
            this.uploadedFilePreview = {};
            if (url) setTimeout(() => URL.revokeObjectURL(url), 1000);
        },
        destroy() {
            this.closePreview();
        },
        downloadUploadedFile() {
            const { downloadUrl, name } = this.uploadedFilePreview;
            if (!downloadUrl) return;
            if (this.previewObjectUrl) {
                const link = document.createElement('a');
                link.href = downloadUrl;
                link.download = name;
                document.body.append(link);
                link.click();
                link.remove();
            } else {
                window.location.assign(downloadUrl);
            }
        },
        printUploadedFile,
    }));

    Alpine.data('companyFolderView', companyFolderView);

    Alpine.data('plCompanyDocsIndex', (config) => {
        const rawStatus = (config.initialFilters?.status || '').toLowerCase();
        const mappedStatus = ['expired', 'expiring_soon', 'valid', 'no_expiry'].includes(rawStatus)
            ? rawStatus
            : '';
        const gapOnly = ['pending', 'gaps'].includes(rawStatus);

        const initialCompany = config.initialFilters?.company || '';
        const initialFolder = config.initialFilters?.folder || '';
        let fileRequest = null;
        let fileSearchTimer = null;
        return {
            search: config.initialFilters?.search || '',
            expiryStatus: mappedStatus,
            gapOnly,
            category: config.initialFilters?.category || '',
            sortBy: config.initialFilters?.sort || (initialCompany ? 'urgency' : 'name_asc'),
            ...companyFolderView(config.initialFilters?.view),
            activeCompanyKey: initialCompany || null,
            activeCategoryKey: initialCompany && initialFolder ? initialFolder : null,
            filePage: 1,
            remoteFolder: config.filesUrl ? config.folders[0] : null,
            filesLoading: false,
            filesError: false,
            requestedFilePage: 1,

            init() {
                // Consume a layout deep link so reload and Back respect later selections.
                const url = new URL(window.location.href);
                if (url.searchParams.has('view')) {
                    url.searchParams.delete('view');
                    window.history.replaceState(window.history.state, '', url);
                }
                if (this.activeCompanyKey === 'gfmc') this.activeCompanyKey = this.companyFolders.find(c => c.code === 'GFMC')?.key;
                if (this.activeCompanyKey && !this.companyFolders.some((c) => c.key === this.activeCompanyKey)) {
                    this.activeCompanyKey = null;
                    this.activeCategoryKey = null;
                }
                for (const key of ['search', 'expiryStatus', 'category', 'sortBy', 'activeCompanyKey', 'activeCategoryKey']) {
                    this.$watch(key, () => this.changeFilePage(1, this.remoteFolder ? 180 : 0));
                }
            },

            destroy() {
                clearTimeout(fileSearchTimer);
                fileRequest?.abort();
            },

            changeFilePage(page, delay = 0) {
                if (!this.remoteFolder) {
                    this.filePage = page;
                    return;
                }

                clearTimeout(fileSearchTimer);
                fileRequest?.abort();
                this.requestedFilePage = page;
                this.filesLoading = true;
                this.filesError = false;
                if (delay) {
                    fileSearchTimer = setTimeout(() => this.loadFilePage(page), delay);
                    return;
                }

                return this.loadFilePage(page);
            },

            async loadFilePage(page) {
                const request = new AbortController();
                fileRequest = request;
                const url = new URL(config.filesUrl, window.location.href);
                url.search = new URLSearchParams({
                    page,
                    search: this.search.trim(),
                    category: this.category,
                    folder: this.activeCategoryKey || '',
                    sort: this.sortBy,
                });

                try {
                    const response = await fetch(url, {
                        headers: { Accept: 'application/json' },
                        cache: 'no-store',
                        signal: request.signal,
                    });
                    if (!response.ok) throw new Error('Unable to load company documents');
                    const folder = await response.json();
                    if (!request.signal.aborted) this.remoteFolder = folder;
                } catch {
                    if (!request.signal.aborted) this.filesError = true;
                } finally {
                    if (!request.signal.aborted) this.filesLoading = false;
                }
            },

            get referenceDate() {
                return config.referenceDate;
            },

            get companyFolders() {
                return config.folders;
            },

            get activeCompany() {
                if (!this.activeCompanyKey) return null;
                return this.companyFolders.find((c) => c.key === this.activeCompanyKey) || null;
            },

            get activeCategory() {
                if (!this.activeCompany || !this.activeCategoryKey) return null;
                return (this.activeCompany.categories || []).find((cat) => cat.key === this.activeCategoryKey) || null;
            },

            evaluateFile(file) {
                return evaluateDirectoryFile(file, this.referenceDate);
            },

            matchesFileFilters(enrichedFile, query) {
                if (this.expiryStatus && enrichedFile.validity.code !== this.expiryStatus) {
                    return false;
                }
                if (this.category && enrichedFile.category_key !== this.category) {
                    return false;
                }
                if (query) {
                    const hay = `${enrichedFile.title} ${enrichedFile.file_name} ${enrichedFile.category_label} ${enrichedFile.reference_number || ''}`.toLowerCase();
                    if (!hay.includes(query)) return false;
                }
                return true;
            },

            matchesDealerFolder(folder, query) {
                return `${folder.name} ${folder.reference}`.toLowerCase().includes(query);
            },

            get filteredCompanyFolders() {
                const q = this.search.trim().toLowerCase();
                const list = this.companyFolders.filter((company) => {
                    const files = (company.files || []).map((f) => this.evaluateFile(f));

                    if (this.gapOnly && !company.corporate_gap) {
                        return false;
                    }

                    if (this.expiryStatus || this.category) {
                        const hasMatchingFile = files.some((f) => {
                            if (this.expiryStatus && f.validity.code !== this.expiryStatus) return false;
                            if (this.category && f.category_key !== this.category) return false;
                            return true;
                        });
                        if (!hasMatchingFile) return false;
                    }

                    if (q) {
                        const companyMatch = `${company.name} ${company.code}`.toLowerCase().includes(q);
                        const fileMatch = files.some((f) => `${f.title} ${f.file_name} ${f.category_label}`.toLowerCase().includes(q));
                        const dealerMatch = (company.dealer_folders || []).some(folder => this.matchesDealerFolder(folder, q));
                        if (!companyMatch && !fileMatch && !dealerMatch) return false;
                    }

                    return true;
                });

                return [...list].sort((a, b) => {
                    if (this.sortBy === 'name_desc') {
                        return b.name.localeCompare(a.name);
                    }
                    if (this.sortBy === 'updated_desc') {
                        return (b.updated_at || '').localeCompare(a.updated_at || '');
                    }
                    if (this.sortBy === 'urgency' || this.sortBy === 'expiry_asc') {
                        const rankFor = (comp) => {
                            const evaluated = (comp.files || []).map((f) => this.evaluateFile(f));
                            const ranks = evaluated.map((f) => f.validity.urgencyRank);
                            const minRank = ranks.length ? Math.min(...ranks) : 9;
                            const minDays = evaluated
                                .filter((f) => f.validity.daysRemaining !== null)
                                .reduce((acc, f) => Math.min(acc, f.validity.daysRemaining), 99999);
                            return [minRank, minDays];
                        };
                        const [rA, dA] = rankFor(a);
                        const [rB, dB] = rankFor(b);
                        if (rA !== rB) return rA - rB;
                        if (dA !== dB) return dA - dB;
                    }
                    return a.name.localeCompare(b.name);
                });
            },

            get visibleCategoryFolders() {
                if (!this.activeCompany || this.activeCategoryKey) return [];
                if (this.remoteFolder) {
                    return this.remoteFolder.categories.filter(cat => this.remoteFolder.file_page.categories.includes(cat.key));
                }
                const q = this.search.trim().toLowerCase();
                const categories = this.activeCompany.categories || [];
                const files = (this.activeCompany.files || []).map((f) => this.evaluateFile(f));

                return categories.filter((cat) => {
                    if (this.category && cat.key !== this.category) return false;
                    const catFiles = files.filter((f) => f.category_key === cat.key);
                    if (this.expiryStatus && !catFiles.some((f) => f.validity.code === this.expiryStatus)) {
                        return false;
                    }
                    if (q) {
                        const nameMatch = cat.name.toLowerCase().includes(q);
                        const fileMatch = catFiles.some((f) => this.matchesFileFilters(f, q));
                        if (!nameMatch && !fileMatch) return false;
                    }
                    return true;
                });
            },

            get visibleDealerFolders() {
                const company = this.activeCompany;
                if (!company || this.activeCategoryKey || this.category || this.expiryStatus) return [];

                const query = this.search.trim().toLowerCase();
                const folders = company.dealer_folders || [];
                if (!query || `${company.name} ${company.code}`.toLowerCase().includes(query)) return folders;

                return folders.filter(folder => this.matchesDealerFolder(folder, query));
            },

            get matchingFiles() {
                if (!this.activeCompany) return [];
                const q = this.search.trim().toLowerCase();
                const files = (this.activeCompany.files || [])
                    .map((f) => this.evaluateFile(f))
                    .filter((f) => {
                        if (this.activeCategoryKey && f.category_key !== this.activeCategoryKey) {
                            return false;
                        }
                        return this.matchesFileFilters(f, q);
                    });

                return files.sort((a, b) => {
                    if (this.sortBy === 'name_asc') {
                        return a.title.localeCompare(b.title);
                    }
                    if (this.sortBy === 'name_desc') {
                        return b.title.localeCompare(a.title);
                    }
                    if (this.sortBy === 'updated_desc') {
                        return (b.updated_at || '').localeCompare(a.updated_at || '');
                    }
                    if (this.sortBy === 'expiry_asc') {
                        const da = a.validity.daysRemaining ?? 99999;
                        const db = b.validity.daysRemaining ?? 99999;
                        if (da !== db) return da - db;
                        return a.title.localeCompare(b.title);
                    }
                    // Default 'urgency': expired -> expiring soon -> valid -> no expiry, then nearest days
                    if (a.validity.urgencyRank !== b.validity.urgencyRank) {
                        return a.validity.urgencyRank - b.validity.urgencyRank;
                    }
                    const da = a.validity.daysRemaining ?? 99999;
                    const db = b.validity.daysRemaining ?? 99999;
                    if (da !== db) return da - db;
                    return a.title.localeCompare(b.title);
                });
            },

            get visibleFiles() {
                if (this.remoteFolder) return this.remoteFolder.files;
                const start = (this.filePage - 1) * config.filesPerPage;
                return this.matchingFiles.slice(start, start + config.filesPerPage);
            },

            get filePagination() {
                if (this.remoteFolder) return this.remoteFolder.file_page;
                const total = this.matchingFiles.length;
                return {
                    current: this.filePage,
                    last: Math.max(1, Math.ceil(total / config.filesPerPage)),
                    total,
                };
            },

            get hasActiveFilters() {
                return Boolean(this.search.trim() || this.expiryStatus || this.category);
            },

            openCompany(companyKey) {
                this.activeCompanyKey = companyKey;
                this.activeCategoryKey = null;
                this.sortBy = 'urgency';
            },

            openCategory(categoryKey) {
                this.activeCategoryKey = categoryKey;
            },

            goRoot() {
                this.activeCompanyKey = null;
                this.activeCategoryKey = null;
                this.sortBy = 'name_asc';
            },

            goBack() {
                if (this.activeCategoryKey) {
                    this.activeCategoryKey = null;
                    return;
                }
                this.goRoot();
            },

            resetFilters() {
                this.search = '';
                this.expiryStatus = '';
                this.category = '';
            },

            formatDate(dateStr) {
                if (!dateStr) return '—';
                return formatDisplayDate(dateStr);
            },

            previewFile(file) {
                if (file.available) this.$dispatch('company-document-preview', { ...file, title: file.category_key === 'corporate' ? `${file.title} — ${this.activeCompany.name}` : file.title });
            },

            downloadFile(file) {
                if (file.available) window.location.assign(file.download_url);
            },
        };
    });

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
                title: `${typeMeta?.label || typeKey} — v${ver.version}`,
                subtitle: `${this.company.legal_name} · ${ver.is_current ? 'Current Active Version' : 'Historical Pinned Version'}`,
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
        permitFilter: 'all',
        permitSearch: '',
        expandedPermits: {},
        openPrereqKey: null,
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

        isPermitExpanded(reqKey) {
            return Boolean(this.expandedPermits[reqKey]);
        },

        togglePermitRow(reqKey) {
            this.expandedPermits[reqKey] = !this.expandedPermits[reqKey];
        },

        isPermitOptionalizable(reqKey) {
            return !['business_permit', 'bfp_fsic'].includes(reqKey);
        },

        hasPermitProgress(reqKey) {
            const req = this.dealer?.requirements?.[reqKey];
            if (!req) return false;
            return Boolean(
                String(req.number ?? '').trim()
                || String(req.file_name ?? '').trim()
                || String(req.validity_date ?? '').trim()
                || req.draft_started
            );
        },

        workflowStatusFor(reqKey) {
            const req = this.dealer?.requirements?.[reqKey];
            if (!req) return 'Pending';
            if (this.isBpOptional(reqKey)) return 'Optional';

            if (reqKey === 'business_permit') {
                const receipt = this.dealer?.requirements?.business_permit_receipt;
                const ctc = this.dealer?.requirements?.business_permit_ctc;
                const receiptDone = !receipt || this.isBpOptional('business_permit_receipt') || receipt.status === 'Completed';
                const ctcDone = !ctc || this.isBpOptional('business_permit_ctc') || (ctc.status === 'Completed' && ctc.secured === 'yes');
                const anyStarted = req.status === 'Completed'
                    || this.hasPermitProgress('business_permit')
                    || this.hasPermitProgress('business_permit_receipt')
                    || this.hasPermitProgress('business_permit_ctc');

                if (req.status === 'Completed' && receiptDone && ctcDone) return 'Completed';
                if (anyStarted) return 'Incomplete';
                return 'Pending';
            }

            if (req.status === 'Completed') return 'Completed';
            if (this.hasPermitProgress(reqKey)) return 'Incomplete';
            return 'Pending';
        },

        validityBadgeFor(reqKey) {
            if (this.isBpOptional(reqKey)) return null;
            const req = this.dealer?.requirements?.[reqKey];
            if (!req || !req.validity_date) return null;
            const validity = this.validityFor(reqKey);
            if (validity.code === 'expired') {
                return {
                    code: 'expired',
                    label: 'Expired',
                    hint: validity.hint,
                };
            }
            if (validity.code === 'expiring_soon') {
                const days = validity.daysRemaining;
                return {
                    code: 'expiring',
                    label: days === 0 ? 'Expiring · Today' : `Expiring · ${days}d`,
                    hint: validity.hint,
                };
            }
            return null;
        },

        prerequisitesFor(reqKey) {
            if (reqKey === 'business_permit') {
                const items = [];
                for (const doc of this.dealer?.dnd_documents || []) {
                    const ready = doc.status === 'Available';
                    items.push({
                        key: `dnd-${doc.key}`,
                        label: `${doc.label} (DND)`,
                        ready,
                        stateLabel: ready ? 'Ready' : 'Pending',
                        stateTone: ready ? 'ready' : 'pending',
                    });
                }

                const permitPrereqs = [
                    { key: 'bfp_fsic', label: 'BFP / FSIC Certificate' },
                    { key: 'sanitary_permit', label: 'Sanitary Permit' },
                    { key: 'building_inspection', label: 'Building Inspection Cert.' },
                    { key: 'dti_permit', label: 'DTI Permit' },
                    { key: 'dealer_denr', label: 'Dealer DENR Certificate' },
                ];

                for (const p of permitPrereqs) {
                    const req = this.dealer?.requirements?.[p.key];
                    if (!req || req.applicability === 'not_applicable') continue;
                    const opt = this.isBpOptional(p.key);
                    const val = this.validityFor(p.key);
                    const wf = this.workflowStatusFor(p.key);

                    if (opt) {
                        items.push({
                            key: p.key,
                            label: p.label,
                            ready: true,
                            stateLabel: 'Optional',
                            stateTone: 'optional',
                        });
                    } else if (val.code === 'expired') {
                        items.push({
                            key: p.key,
                            label: p.label,
                            ready: false,
                            stateLabel: 'Expired',
                            stateTone: 'expired',
                        });
                    } else if (wf === 'Completed') {
                        items.push({
                            key: p.key,
                            label: p.label,
                            ready: true,
                            stateLabel: 'Ready',
                            stateTone: 'ready',
                        });
                    } else if (wf === 'Incomplete') {
                        items.push({
                            key: p.key,
                            label: p.label,
                            ready: false,
                            stateLabel: 'Incomplete',
                            stateTone: 'incomplete',
                        });
                    } else {
                        items.push({
                            key: p.key,
                            label: p.label,
                            ready: false,
                            stateLabel: 'Pending',
                            stateTone: 'pending',
                        });
                    }
                }
                return items;
            }

            if (reqKey === 'performance_bond') {
                const dti = this.dealer?.requirements?.dti_permit;
                const dtiVal = this.validityFor('dti_permit');
                const ready = dti?.status === 'Completed' && dtiVal.code !== 'expired';
                return [
                    {
                        key: 'dti_permit',
                        label: `DTI Permit${dti?.star_rating ? ` (${dti.star_rating}-Star)` : ''}`,
                        ready,
                        stateLabel: dtiVal.code === 'expired' ? 'Expired' : (ready ? 'Ready' : 'Pending'),
                        stateTone: dtiVal.code === 'expired' ? 'expired' : (ready ? 'ready' : 'pending'),
                    },
                ];
            }

            return [];
        },

        permitInfoFields(reqKey) {
            const req = this.dealer?.requirements?.[reqKey];
            const meta = this.catalog[reqKey] || {};
            if (!req) return [];

            const fields = [
                {
                    label: (meta.number_label || 'Permit Number').toUpperCase(),
                    value: String(req.number ?? '').trim() || 'Not yet recorded',
                    muted: !String(req.number ?? '').trim(),
                },
            ];

            if (meta.has_star_rating) {
                fields.push({
                    label: 'STAR RATING',
                    value: req.star_rating ? `${req.star_rating}-Star Accredited` : 'Not yet rated',
                    muted: !req.star_rating,
                });
            } else if (meta.has_pco) {
                fields.push({
                    label: 'ACCREDITED PCO',
                    value: req.pco_name || 'Not yet recorded',
                    muted: !req.pco_name,
                });
            } else if (reqKey === 'business_permit') {
                const pkg = this.dealer?.business_permit_package;
                fields.push({
                    label: 'ISSUED DATE',
                    value: pkg?.issued_date ? formatDisplayDate(pkg.issued_date) : 'Not yet recorded',
                    muted: !pkg?.issued_date,
                });
            } else {
                fields.push({
                    label: 'APPLICABILITY',
                    value: req.applicability_reason || 'Applicable dealership permit',
                    muted: false,
                });
            }

            fields.push({
                label: 'EXPIRY DATE',
                value: meta.has_expiry
                    ? (req.validity_date ? formatDisplayDate(req.validity_date) : 'Not yet set')
                    : 'No expiry',
                muted: meta.has_expiry && !req.validity_date,
            });

            if (meta.address_checked) {
                fields.push({
                    label: 'PRINTED ADDRESS',
                    value: req.recorded_address || this.dealer?.site_address || 'Not yet recorded',
                    muted: !(req.recorded_address || this.dealer?.site_address),
                });
            } else {
                fields.push({
                    label: 'REMARKS',
                    value: req.remarks || 'No remarks recorded',
                    muted: !req.remarks,
                });
            }

            return fields;
        },

        permitDocuments(reqKey) {
            const req = this.dealer?.requirements?.[reqKey];
            const meta = this.catalog[reqKey] || {};
            if (!req) return [];

            if (reqKey === 'business_permit') {
                const receipt = this.dealer?.requirements?.business_permit_receipt;
                const ctc = this.dealer?.requirements?.business_permit_ctc;
                const docs = [
                    {
                        id: 'business_permit',
                        reqKey: 'business_permit',
                        label: 'Business Permit Certificate',
                        fileName: req.file_name || '',
                        hasFile: Boolean(req.file_name),
                        subtitle: req.file_name
                            ? `${req.file_name} · Ref ${req.number || 'Recorded'}`
                            : 'No file attached yet · Required',
                        optionalizable: false,
                        isOptional: false,
                    },
                ];

                if (receipt) {
                    docs.push({
                        id: 'business_permit_receipt',
                        reqKey: 'business_permit_receipt',
                        label: 'Business Permit Official Receipt',
                        fileName: receipt.file_name || '',
                        hasFile: Boolean(receipt.file_name),
                        subtitle: receipt.file_name
                            ? `${receipt.file_name} · OR ${receipt.number || 'Recorded'}`
                            : 'No file attached yet · Required',
                        optionalizable: false,
                        isOptional: false,
                    });
                }

                if (ctc) {
                    const ctcOpt = this.isBpOptional('business_permit_ctc');
                    docs.push({
                        id: 'business_permit_ctc',
                        reqKey: 'business_permit_ctc',
                        label: 'Certified True Copy (CTC)',
                        fileName: ctc.file_name || '',
                        hasFile: Boolean(ctc.file_name),
                        subtitle: ctcOpt
                            ? 'Marked optional for this dealership'
                            : (ctc.file_name
                                ? `${ctc.file_name} · Secured`
                                : 'No file attached yet · Can be marked optional'),
                        optionalizable: true,
                        isOptional: ctcOpt,
                    });
                }

                return docs;
            }

            if (reqKey === 'bir_tin') {
                return [
                    {
                        id: 'bir_tin',
                        reqKey: 'bir_tin',
                        label: 'Branch TIN Reference',
                        fileName: '',
                        hasFile: false,
                        isInfoOnly: true,
                        subtitle: req.number
                            ? `Encoded Branch TIN: ${req.number}`
                            : 'No TIN encoded yet · Enter TIN via Edit or Create',
                        optionalizable: this.isPermitOptionalizable(reqKey),
                        isOptional: this.isBpOptional(reqKey),
                    },
                ];
            }

            const docs = [
                {
                    id: reqKey,
                    reqKey,
                    label: meta.label || reqKey,
                    fileName: req.file_name || '',
                    hasFile: Boolean(req.file_name),
                    subtitle: req.file_name
                        ? `${req.file_name}${req.number ? ` · Ref ${req.number}` : ''}`
                        : (this.isPermitOptionalizable(reqKey)
                            ? 'No file attached yet · Can be marked optional'
                            : 'No file attached yet · Required'),
                    optionalizable: this.isPermitOptionalizable(reqKey),
                    isOptional: this.isBpOptional(reqKey),
                },
            ];

            if (reqKey === 'dti_permit' && this.dealer?.requirements?.performance_bond) {
                const bond = this.dealer.requirements.performance_bond;
                const bondOpt = this.isBpOptional('performance_bond');
                docs.push({
                    id: 'dti-performance-bond',
                    reqKey: 'performance_bond',
                    label: '5-Star Performance Bond Copy',
                    fileName: bond.file_name || '',
                    hasFile: Boolean(bond.file_name),
                    subtitle: bondOpt
                        ? 'Marked optional for this dealership'
                        : (bond.file_name
                            ? `${bond.file_name} · Ref ${bond.number || 'Recorded'}`
                            : 'No file attached yet · Can be marked optional'),
                    optionalizable: true,
                    isOptional: bondOpt,
                });
            }

            return docs;
        },

        handleRowQuickUpload(event, reqKey) {
            const file = event.target?.files?.[0];
            if (!file) return;
            const check = validateFileCandidate(file);
            const store = Alpine.store('plProto');
            if (!check.ok) {
                store.showToast('Invalid File', check.error, 'warning');
                event.target.value = '';
                return;
            }

            const targetDealer = store.state.dealers.find((d) => d.key === this.dealerKey);
            const targetReq = targetDealer?.requirements?.[reqKey];
            const meta = this.catalog[reqKey];
            if (!targetReq || !meta) return;

            targetReq.file_name = file.name;
            targetReq.draft_started = true;
            if (targetReq.bp_optional) targetReq.bp_optional = false;

            if (reqKey === 'business_permit' && targetDealer.business_permit_package) {
                targetDealer.business_permit_package.file_name = file.name;
            } else if (reqKey === 'business_permit_receipt' && targetDealer.business_permit_package?.receipt) {
                targetDealer.business_permit_package.receipt.file_name = file.name;
            } else if (reqKey === 'business_permit_ctc' && targetDealer.business_permit_package?.ctc) {
                targetDealer.business_permit_package.ctc.file_name = file.name;
            }

            if (this.inlineRequirements[reqKey]) {
                this.resetInlineRequirement(reqKey, file);
            }

            targetDealer.activity_at = new Date().toISOString();
            store.persist();
            store.showToast(
                'Document Attached',
                `${file.name} attached to ${meta.label}. Complete remaining details to mark Completed.`,
                'info'
            );
            event.target.value = '';
        },

        get applicablePermits() {
            return Object.entries(config.dataset.filter_options.permit_types)
                .filter(([key]) => this.dealer?.requirements?.[key]?.applicability === 'applicable')
                .map(([key, label]) => {
                    const req = this.dealer.requirements[key];
                    const workflowStatus = this.workflowStatusFor(key);
                    const validity = this.validityFor(key);
                    const validityBadge = this.validityBadgeFor(key);
                    const prerequisites = this.prerequisitesFor(key);
                    const prereqReadyCount = prerequisites.filter((p) => p.ready).length;

                    return {
                        key,
                        label,
                        status: req.status,
                        workflowStatus,
                        isOptional: this.isBpOptional(key),
                        optionalizable: this.isPermitOptionalizable(key),
                        number: String(req.number ?? '').trim(),
                        validity,
                        validityBadge,
                        prerequisites,
                        prereqReadyCount,
                        prereqTotalCount: prerequisites.length,
                        infoFields: this.permitInfoFields(key),
                        documents: this.permitDocuments(key),
                    };
                });
        },

        get permitSummary() {
            const list = this.applicablePermits;
            return {
                total: list.length,
                completed: list.filter((p) => p.workflowStatus === 'Completed').length,
                incomplete: list.filter((p) => p.workflowStatus === 'Incomplete').length,
                pending: list.filter((p) => p.workflowStatus === 'Pending').length,
                optional: list.filter((p) => p.workflowStatus === 'Optional').length,
                attention: list.filter((p) => Boolean(p.validityBadge)).length,
            };
        },

        get filteredApplicablePermits() {
            const q = this.permitSearch.trim().toLowerCase();
            return this.applicablePermits.filter((permit) => {
                if (this.permitFilter === 'pending' && permit.workflowStatus !== 'Pending') return false;
                if (this.permitFilter === 'incomplete' && permit.workflowStatus !== 'Incomplete') return false;
                if (this.permitFilter === 'completed' && permit.workflowStatus !== 'Completed') return false;
                if (this.permitFilter === 'attention' && !permit.validityBadge) return false;

                if (q) {
                    const hay = `${permit.label} ${permit.number}`.toLowerCase();
                    if (!hay.includes(q)) return false;
                }
                return true;
            });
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
                req.bp_optional ? 'Marked as Optional.' : 'Marked as Required.',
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
            targetReq.draft_started = mode !== 'complete';
            if (mode === 'complete' && targetReq.bp_optional) {
                targetReq.bp_optional = false;
            }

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
                mode === 'complete' ? `${meta.label} Marked Completed` : `${meta.label} Saved as Incomplete`,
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
                        const base = 'rnw-' + dealer.key + '-' + this.startReqKey + '-draft';
                        const used = new Set(store.state.renewals.map((row) => row.key));
                        let cycle = 1;
                        let newKey = base;
                        while (used.has(newKey)) {
                            newKey = base + '-' + (++cycle);
                        }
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

            if (this.renewal && this.startDealerKey) {
                const url = new URL(window.location.href);
                url.pathname = new URL(config.routes.renewalShowBase).pathname + '/' + encodeURIComponent(this.renewalKey);
                window.history.replaceState(window.history.state, '', url);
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
                timeZone: this.state.meta.timezone, month: 'long', day: 'numeric', year: 'numeric',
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
