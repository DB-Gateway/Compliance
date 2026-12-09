import { printUploadedFile } from './print-uploaded-file.js';
import { computeLeaseEscalationForecast, parseIsoDate } from './lease-escalation.js';

export function registerDealerDevelopmentCompleted(Alpine) {
    Alpine.data('dealerDevelopmentCompleted', (config = {}) => ({
        activeSection: 'section-dealer-info',
        allOpen: true,
        lease: config.lease || {},
        todayDate: config.todayDate || '',
        missingValue: config.missingValue ?? '—',
        leaseEscalationTableOpen: true,
        previewGroupTitle: '',
        previewGroupFiles: [],
        previewGroupIndex: 0,
        uploadedFilePreview: {
            title: '',
            name: '',
            type: '',
            sizeLabel: '',
            url: '',
            downloadUrl: '',
            kind: 'other',
        },
        downloadMenu: {
            open: false,
            key: '',
            files: [],
            style: '',
        },
        _scrollHandler: null,
        _resizeHandler: null,

        init() {
            this.syncAllOpenState();

            const sectionIds = [
                'section-dealer-info',
                'section-documents',
                'section-corporate-documents',
                'section-lease',
                'section-project',
            ];

            this._scrollHandler = () => {
                if (this.downloadMenu.open) {
                    this.closeDownloadMenu();
                }

                const threshold = 130;
                let current = sectionIds[0];
                for (const id of sectionIds) {
                    const el = document.getElementById(id);
                    if (!el) continue;
                    const rect = el.getBoundingClientRect();
                    if (rect.top <= threshold) {
                        current = id;
                    }
                }
                this.activeSection = current;
            };

            this._resizeHandler = () => {
                if (this.downloadMenu.open) {
                    this.closeDownloadMenu();
                }
            };

            window.addEventListener('scroll', this._scrollHandler, { passive: true });
            window.addEventListener('resize', this._resizeHandler, { passive: true });
        },

        destroy() {
            if (this._scrollHandler) {
                window.removeEventListener('scroll', this._scrollHandler);
            }
            if (this._resizeHandler) {
                window.removeEventListener('resize', this._resizeHandler);
            }
        },

        get canPrintUploadedFile() {
            return Boolean(
                this.uploadedFilePreview.url
                && (this.uploadedFilePreview.kind === 'pdf' || this.uploadedFilePreview.kind === 'image'),
            );
        },

        diffCalendarSpan(startDate, endDateInclusive) {
            const endExclusive = new Date(endDateInclusive.utc + 86400000);
            let years = endExclusive.getUTCFullYear() - startDate.year;
            let months = (endExclusive.getUTCMonth() + 1) - startDate.month;
            let days = endExclusive.getUTCDate() - startDate.day;

            if (days < 0) {
                months -= 1;
                const prevMonthDays = new Date(
                    Date.UTC(endExclusive.getUTCFullYear(), endExclusive.getUTCMonth(), 0),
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
            const start = parseIsoDate(this.lease?.start_date);
            const end = parseIsoDate(this.lease?.end_date);
            if (!start || !end || end.utc <= start.utc) {
                return this.missingValue;
            }
            return this.formatDurationParts(this.diffCalendarSpan(start, end), true);
        },

        get leaseRemainingPeriodMeta() {
            const start = parseIsoDate(this.lease?.start_date);
            const end = parseIsoDate(this.lease?.end_date);
            if (!start || !end || end.utc <= start.utc) {
                return { label: this.missingValue, tone: 'is-pending' };
            }
            const today = parseIsoDate(this.todayDate);
            if (!today) {
                return { label: this.missingValue, tone: 'is-pending' };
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

        get leaseEscalationForecast() {
            return computeLeaseEscalationForecast(this.lease, this.todayDate);
        },

        jumpToSection(targetId) {
            const section = document.getElementById(targetId);
            if (!section) return;

            if (section.tagName === 'DETAILS') {
                section.open = true;
            }
            this.syncAllOpenState();
            this.activeSection = targetId;

            const prefersReduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            section.scrollIntoView({
                behavior: prefersReduced ? 'auto' : 'smooth',
                block: 'start',
            });
        },

        toggleAllSections() {
            const sections = Array.from(this.$el.querySelectorAll('details.dossier-section'));
            const nextOpen = !sections.every((section) => section.open);
            sections.forEach((section) => {
                section.open = nextOpen;
            });
            this.allOpen = nextOpen;
        },

        syncAllOpenState() {
            const sections = Array.from(this.$el.querySelectorAll('details.dossier-section'));
            this.allOpen = sections.length > 0 && sections.every((section) => section.open);
        },

        exportPdf() {
            const sections = Array.from(this.$el.querySelectorAll('details.dossier-section'));
            sections.forEach((section) => {
                section.open = true;
            });
            this.syncAllOpenState();
            this.closeDownloadMenu();
            window.print();
        },

        toggleDownloadMenu(key, files, triggerEl) {
            if (this.downloadMenu.open && this.downloadMenu.key === key) {
                this.closeDownloadMenu();
                return;
            }

            const rect = triggerEl.getBoundingClientRect();
            const menuWidth = Math.min(300, window.innerWidth - 24);
            const left = Math.max(12, Math.min(rect.right - menuWidth, window.innerWidth - menuWidth - 12));
            const estimatedHeight = Math.min(320, (files?.length || 1) * 52 + 16);
            const openUpward = rect.bottom + estimatedHeight + 12 > window.innerHeight && rect.top > estimatedHeight + 16;
            const top = openUpward
                ? Math.max(12, rect.top - estimatedHeight - 6)
                : Math.min(window.innerHeight - 64, rect.bottom + 6);

            this.downloadMenu = {
                open: true,
                key,
                files: Array.isArray(files) ? files : [],
                style: `top: ${Math.round(top)}px; left: ${Math.round(left)}px; width: ${Math.round(menuWidth)}px;`,
            };
        },

        closeDownloadMenu() {
            this.downloadMenu.open = false;
            this.downloadMenu.key = '';
        },

        formatFileSize(bytes) {
            const num = Number(bytes);
            if (!Number.isFinite(num) || num <= 0) return '';
            if (num < 1024) return `${num} B`;
            if (num < 1024 * 1024) return `${(num / 1024).toFixed(1)} KB`;
            return `${(num / (1024 * 1024)).toFixed(2)} MB`;
        },

        detectPreviewKind(fileName, mimeType) {
            const mime = String(mimeType || '').toLowerCase();
            const lower = String(fileName || '').toLowerCase();
            if (mime === 'application/pdf' || lower.endsWith('.pdf')) {
                return 'pdf';
            }
            if (mime.startsWith('image/') || /\.(png|jpe?g|gif|webp|bmp|svg)$/.test(lower)) {
                return 'image';
            }
            return 'other';
        },

        openFileGroup(groupTitle, files) {
            const list = Array.isArray(files) ? files.filter((item) => item && item.name) : [];
            if (list.length === 0) return;

            this.closeDownloadMenu();
            this.previewGroupTitle = groupTitle || 'Uploaded File';
            this.previewGroupFiles = list;
            this.selectPreviewGroupFile(0);

            const dialog = document.getElementById('uploadedFilePreviewDialog');
            if (dialog && typeof dialog.showModal === 'function' && !dialog.open) {
                dialog.showModal();
            }
        },

        selectPreviewGroupFile(index) {
            const file = this.previewGroupFiles[index];
            if (!file) return;

            this.previewGroupIndex = index;
            this.uploadedFilePreview = {
                title: file.label || this.previewGroupTitle || 'Uploaded File',
                name: file.name || 'Uploaded File',
                type: file.mime || '',
                sizeLabel: this.formatFileSize(file.size),
                url: file.preview_url || '',
                downloadUrl: file.download_url || file.preview_url || '',
                kind: this.detectPreviewKind(file.name, file.mime),
            };
        },

        closeUploadedFileModal() {
            const dialog = document.getElementById('uploadedFilePreviewDialog');
            if (dialog && dialog.open) {
                dialog.close();
            }
        },

        printUploadedFile,

        downloadUploadedFile() {
            const url = this.uploadedFilePreview.downloadUrl || this.uploadedFilePreview.url;
            if (!url) return;

            const link = document.createElement('a');
            link.href = url;
            link.download = this.uploadedFilePreview.name || 'document';
            link.rel = 'noopener';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        },
    }));
}
