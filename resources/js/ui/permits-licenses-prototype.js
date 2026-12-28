import { companyFolderView } from './company-folder-view.js';
import { printUploadedFile } from './print-uploaded-file.js';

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

function openNativeDialog(id) {
    const dlg = document.getElementById(id);
    if (dlg && typeof dlg.showModal === 'function' && !dlg.open) {
        dlg.showModal();
    }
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
    Alpine.data('companyDocumentPreview', () => ({
        uploadedFilePreview: {},
        previewObjectUrl: null,
        openPreview(file) {
            this.closePreview();
            if (file.blob instanceof Blob) {
                this.previewObjectUrl = URL.createObjectURL(file.blob);
            }
            const formatSize = (bytes) => {
                const value = Number(bytes);
                if (!Number.isFinite(value) || value <= 0) return '';
                if (value >= 1048576) return `${(value / 1048576).toFixed(1)} MB`;
                return `${Math.max(1, Math.round(value / 1024))} KB`;
            };
            const previewUrl = this.previewObjectUrl ?? file.preview_url;
            const sizeLabel = file.size_label || formatSize(file.file_size ?? file.blob?.size);
            this.uploadedFilePreview = {
                title: file.title,
                name: file.file_name,
                referenceNumber: file.reference_number || '',
                sizeLabel,
                url: previewUrl,
                downloadUrl: this.previewObjectUrl ?? file.download_url,
                kind: /\.(png|jpe?g)$/i.test(file.file_name) ? 'image' : 'pdf',
            };
            openNativeDialog('viewCurrentFileDialog');
            if (!sizeLabel && previewUrl && !this.previewObjectUrl) {
                const targetUrl = previewUrl;
                fetch(targetUrl, { method: 'HEAD', credentials: 'same-origin' })
                    .then((response) => {
                        if (!response.ok || this.uploadedFilePreview.url !== targetUrl) return;
                        const label = formatSize(response.headers.get('content-length'));
                        if (label) this.uploadedFilePreview.sizeLabel = label;
                    })
                    .catch(() => {});
            }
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
                const needsUrgencySort = this.sortBy === 'urgency' || this.sortBy === 'expiry_asc';
                const needsFiles = Boolean(this.expiryStatus || this.category || q || needsUrgencySort);
                const evaluatedByCompany = needsFiles ? new Map() : null;
                const getEvaluatedFiles = (company) => {
                    if (!evaluatedByCompany.has(company)) {
                        evaluatedByCompany.set(company, (company.files || []).map((f) => this.evaluateFile(f)));
                    }
                    return evaluatedByCompany.get(company);
                };

                const list = this.companyFolders.filter((company) => {
                    if (this.gapOnly && !company.corporate_gap) {
                        return false;
                    }

                    if (this.expiryStatus || this.category) {
                        const files = getEvaluatedFiles(company);
                        const hasMatchingFile = files.some((f) => {
                            if (this.expiryStatus && f.validity.code !== this.expiryStatus) return false;
                            if (this.category && f.category_key !== this.category) return false;
                            return true;
                        });
                        if (!hasMatchingFile) return false;
                    }

                    if (q) {
                        const companyMatch = `${company.name} ${company.code}`.toLowerCase().includes(q);
                        if (!companyMatch) {
                            const fileMatch = getEvaluatedFiles(company).some((f) => `${f.title} ${f.file_name} ${f.category_label}`.toLowerCase().includes(q));
                            const dealerMatch = (company.dealer_folders || []).some(folder => this.matchesDealerFolder(folder, q));
                            if (!fileMatch && !dealerMatch) return false;
                        }
                    }

                    return true;
                });

                if (needsUrgencySort) {
                    const rankByCompany = new Map();
                    for (const comp of list) {
                        const evaluated = getEvaluatedFiles(comp);
                        let minRank = 9;
                        let minDays = 99999;
                        for (const f of evaluated) {
                            if (f.validity.urgencyRank < minRank) minRank = f.validity.urgencyRank;
                            if (f.validity.daysRemaining !== null && f.validity.daysRemaining < minDays) {
                                minDays = f.validity.daysRemaining;
                            }
                        }
                        rankByCompany.set(comp, [minRank, minDays]);
                    }
                    return [...list].sort((a, b) => {
                        const [rA, dA] = rankByCompany.get(a);
                        const [rB, dB] = rankByCompany.get(b);
                        if (rA !== rB) return rA - rB;
                        if (dA !== dB) return dA - dB;
                        return a.name.localeCompare(b.name);
                    });
                }

                return [...list].sort((a, b) => {
                    if (this.sortBy === 'name_desc') {
                        return b.name.localeCompare(a.name);
                    }
                    if (this.sortBy === 'updated_desc') {
                        return (b.updated_at || '').localeCompare(a.updated_at || '');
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
}
