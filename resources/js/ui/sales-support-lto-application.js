import { draftExit } from './draft-exit.js';

const FORM_SECTIONS = ['application-form', 'renewal-form'];
const FORM_ITEM_KEYS = ['signed-form', 'renewal-signed-form'];
const LOCKED_DND_FIELDS = ['business-name', 'business-address'];

function itemValues(key, defaults, savedFields) {
    if (!FORM_ITEM_KEYS.includes(key)) return { ...defaults, ...savedFields };

    return Object.fromEntries(Object.entries(defaults).map(([name, fallback]) => {
        const value = LOCKED_DND_FIELDS.includes(name)
            ? fallback
            : (savedFields?.[name] ?? fallback);
        return [name, ['email', 'date'].includes(name) ? value : value.toUpperCase()];
    }));
}

export function registerSalesSupportLtoApplication(Alpine) {
    Alpine.data('salesSupportLtoApplication', (sections, initial, isRenewal = false, issuedRenewal = false, dealerClosed = false) => ({
        sections, saved: initial, dirty: {}, activeSection: Object.keys(sections)[0],
        ...draftExit,
        editedPanels: {}, savingPanels: {}, requestedSection: null,
        pageToast: null, signedUploadToast: null, toastSequence: 0,

        showToast(variant, message, inSignedUpload = false, progress = null) {
            const property = inSignedUpload ? 'signedUploadToast' : 'pageToast';
            this[property] = { id: ++this.toastSequence, variant, message, progress };
        },

        updateToastProgress(progress, message = null, inSignedUpload = false) {
            const property = inSignedUpload ? 'signedUploadToast' : 'pageToast';
            if (!this[property]) return;
            this[property].progress = Math.min(100, Math.max(0, Math.round(progress)));
            if (message !== null) this[property].message = message;
        },

        showValidationToast(event, inSignedUpload = false) {
            event.preventDefault();
            if (event.target !== event.currentTarget.querySelector('input:invalid, select:invalid, textarea:invalid')) return;

            event.target.focus();
            this.showToast('warning', event.target.validationMessage, inSignedUpload);
        },

        itemComplete(key) {
            const saved = this.saved[key];
            return key === 'confirmation' ? Boolean(saved) : Boolean(saved?.files?.length);
        },

        sectionItems(id) {
            return id === 'lto-accreditation' ? ['lto_accreditation'] : (this.sections[id] ?? []);
        },

        panelDirty(id) {
            return this.sectionItems(id).some(key => this.dirty[key]);
        },

        panelComplete(id) {
            return issuedRenewal || this.sectionItems(id).every(key => this.itemComplete(key));
        },

        panelEditing(id) {
            if (dealerClosed) return false;
            if (id === 'lto-accreditation' && this.accreditationLocked) return false;
            return Boolean(this.editedPanels[id]) || !this.panelComplete(id);
        },

        panelLocked(id) {
            if (dealerClosed) return true;
            if (id === 'lto-accreditation' && this.accreditationLocked) return true;
            return !this.panelEditing(id) || Boolean(this.savingPanels[id]) || (this.activeSection !== id && this.isDirty);
        },

        get accreditationIssued() {
            return issuedRenewal || Boolean(this.saved.lto_accreditation?.files?.length);
        },

        get accreditationValidity() {
            return this.saved.lto_accreditation?.validity;
        },

        get accreditationReady() {
            return this.checklistComplete || (!isRenewal && this.accreditationIssued);
        },

        get accreditationLocked() {
            return !this.accreditationReady;
        },

        get accreditationStatus() {
            if (this.accreditationLocked) return 'locked';
            if (this.dirty.lto_accreditation) return 'pending';
            if (this.accreditationIssued) return 'issued';
            return 'not-started';
        },

        async beginPanelEdit(id) {
            if (await this.activateSection(id)) this.editedPanels[id] = true;
        },

        status(id) {
            if (this.panelDirty(id)) return FORM_SECTIONS.includes(id) ? 'Pending' : 'In progress';
            if (this.panelComplete(id)) return 'Completed';
            return this.sections[id].some(key => this.itemComplete(key)) ? 'In progress' : 'Not started';
        },

        get requirementsReady() {
            return Object.keys(this.sections).filter(id => this.panelComplete(id)).length;
        },

        get checklistComplete() {
            return this.requirementsReady === Object.keys(this.sections).length;
        },

        get ready() {
            return this.requirementsReady + Number(isRenewal && this.accreditationIssued);
        },

        get percent() {
            if (!isRenewal && this.checklistComplete && !this.accreditationIssued) return 98;

            return Math.round(this.ready * 100 / (Object.keys(this.sections).length + Number(isRenewal)));
        },

        get isDirty() {
            return Object.keys(this.sections).some(id => !FORM_SECTIONS.includes(id) && this.panelDirty(id))
                || (!this.accreditationLocked && this.panelDirty('lto-accreditation'));
        },

        get isSubmitting() {
            return Object.values(this.savingPanels).some(Boolean);
        },

        async activateSection(id) {
            this.requestedSection = id;
            if (id === this.activeSection) return true;
            const previous = this.activeSection;
            if (!FORM_SECTIONS.includes(previous) && this.panelDirty(previous)) {
                if (!await this.savePanel(previous, false)) return false;
            }
            if (id !== this.requestedSection) return false;
            delete this.editedPanels[previous];
            this.activeSection = id;
            return true;
        },

        async focusSection(id) {
            if (!await this.activateSection(id)) return;
            const panel = document.getElementById('section-' + id);
            panel.focus({ preventScroll: true });
            panel.scrollIntoView({ block: 'start', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
        },

        autosaveChanges() {
            const pending = Object.keys(this.sections).filter(id => !FORM_SECTIONS.includes(id) && this.panelDirty(id));
            if (!this.accreditationLocked && this.panelDirty('lto-accreditation')) {
                pending.push('lto-accreditation');
            }
            return Promise.all(pending.map(id => this.savePanel(id, false)));
        },

        savePanel(id, announce = true) {
            if (this.savingPanels[id]) return this.savingPanels[id];
            if (!this.panelDirty(id) || FORM_SECTIONS.includes(id)) return;
            const request = this.persistPanel(id, announce).finally(() => { delete this.savingPanels[id]; });
            this.savingPanels[id] = request;
            return request;
        },

        async persistPanel(id, announce) {
            const saves = [];
            const panel = document.getElementById('section-' + id);
            for (const form of panel.querySelectorAll('[data-lto-item]')) {
                if (this.dirty[form.dataset.ltoItem]) {
                    form.dispatchEvent(new CustomEvent('lto-save-document', { detail: saves }));
                }
            }
            const results = await Promise.all(saves);
            if (this.panelDirty(id) || !results.length || results.some(saved => !saved)) {
                this.showToast('warning', results.some(Boolean)
                    ? 'Some documents were saved. Check the errors below each remaining upload.'
                    : 'Changes could not be saved. Review this section and try again.');
                return false;
            }
            delete this.editedPanels[id];
            if (announce) {
                const readyMessage = isRenewal ? 'All four renewal checklist sections are ready.' : 'All five sections are ready.';
                const message = id === 'lto-accreditation' && this.accreditationIssued
                    ? 'LTO Accreditation is now completed.'
                    : (this.checklistComplete ? readyMessage : 'Changes saved.');
                this.showToast('success', message);
            }
            return true;
        },
    }));

    Alpine.data('ltoItem', (key, initial, defaults, presetUrl = '/sales-support/lto-representative-presets') => ({
        editing: FORM_ITEM_KEYS.includes(key) ? !(initial?.files?.length) : !initial,
        busy: false, error: '', selectedFiles: [], removedIndices: [], notarizedConfirmed: false,
        hasMismatch: false, mismatchReasons: [], manualOverride: false,
        values: itemValues(key, defaults, initial?.fields),
        representativePresets: [{ id: 'default', representative: 'Corazon G. Ortega', designation: 'VP Sales Support', residential_address: '2280 Chino Roces Avenue Extension Magallanes Makati City' }],
        presetError: '', presetSaving: false,

        async init() {
            if (key !== 'signed-form') return;
            try {
                const response = await fetch(presetUrl, { headers: { Accept: 'application/json' } });
                if (response.ok) this.representativePresets.push(...await response.json());
            } catch { this.presetError = 'Could not load saved presets.'; }
        },

        selectRepresentative(name) {
            if (!name) {
                this.values.representative = '';
                this.values.designation = '';
                this.values['residential-address'] = '';
                return;
            }
            const preset = this.representativePresets.find(item => item.representative === name);
            if (!preset) return;
            this.values.representative = preset.representative;
            this.values.designation = preset.designation.toUpperCase();
            this.values['residential-address'] = preset.residential_address.toUpperCase();
        },

        async saveRepresentativePreset(form) {
            if (!form.reportValidity() || this.presetSaving) return;
            this.presetSaving = true;
            this.presetError = '';
            try {
                const response = await fetch(presetUrl, {
                    method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: new FormData(form),
                });
                const data = await response.json();
                if (!response.ok) throw new Error(Object.values(data.errors ?? {}).flat().join(' ') || 'Could not save the preset.');
                this.representativePresets.push(data);
                this.selectRepresentative(data.representative);
                form.reset();
                document.getElementById('ltoRepresentativePresetDialog').close();
            } catch (error) { this.presetError = error.message || 'Could not save the preset.'; }
            finally { this.presetSaving = false; }
        },

        get hasSignedFile() {
            return Boolean(this.saved[key]?.files?.length);
        },

        resetMismatch() {
            this.hasMismatch = false;
            this.mismatchReasons = [];
            this.manualOverride = false;
        },

        trackFieldInput(event) {
            if (event.target.type === 'file') return;
            this.capitalizeField(event);
            this.dirty[key] = true;
        },

        capitalizeField(event) {
            const input = event.target;
            const name = input.dataset.uppercaseField;
            if (!name || event.isComposing) return;
            const original = input.value;
            const uppercase = original.toUpperCase();
            if (uppercase === original) return;
            const start = original.slice(0, input.selectionStart).toUpperCase().length;
            const end = original.slice(0, input.selectionEnd).toUpperCase().length;
            input.value = uppercase;
            input.setSelectionRange(start, end);
            this.values[name] = uppercase;
        },

        get picked() {
            return this.selectedFiles.map(file => file.name).join(', ');
        },

        get attachmentRows() {
            if (this.selectedFiles.length) {
                return this.selectedFiles.map((file, index) => ({ name: file.name, file, index }));
            }
            return (this.saved[key]?.files ?? []).map((file, index) => ({ ...file, index: file.index ?? index }))
                .filter(row => !this.removedIndices.includes(row.index));
        },

        get attachmentName() {
            return this.attachmentRows.map(row => row.name).join(', ');
        },

        uploadTime(row) {
            if (row?.file) return 'Ready to upload';
            if (!row?.uploaded_at) return 'Upload date unavailable';
            const date = new Date(row.uploaded_at);
            if (Number.isNaN(date.getTime())) return 'Upload date unavailable';
            return 'Uploaded on ' + new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Manila', month: 'long', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' }).format(date);
        },

        selectAttachment(input) {
            if (!input.files?.length) return;
            this.selectedFiles = Array.from(input.files);
            this.removedIndices = [];
            this.error = '';
            if (FORM_ITEM_KEYS.includes(key)) {
                this.signedUploadToast = null;
                this.resetMismatch();
            } else {
                this.dirty[key] = true;
            }
        },

        removeAttachment(row = this.attachmentRows[0]) {
            if (!row) return;
            if (this.selectedFiles.length) {
                this.selectedFiles.splice(row.index, 1);
                if (!this.selectedFiles.length) {
                    this.removedIndices = (this.saved[key]?.files ?? []).map((file, index) => file.index ?? index);
                }
            } else {
                this.removedIndices.push(row.index);
            }
            const input = this.$root?.querySelector('input[type=file]');
            if (input) input.value = '';
            this.error = '';
            this.dirty[key] = Boolean(this.selectedFiles.length || this.removedIndices.length);
        },

        clearAttachment() {
            this.selectedFiles = [];
            this.removedIndices = [];
            this.error = '';
            this.resetMismatch();
            const input = document.getElementById('lto-' + key);
            if (input) input.value = '';
            if (key === 'lto_accreditation') {
                const savedValidity = this.saved[key]?.fields?.['validity-date'] ?? '';
                this.dirty[key] = this.values['validity-date'] !== savedValidity;
            }
        },

        async removeSignedFormFile(form) {
            if (this.busy || !this.hasSignedFile) return;
            const payload = new FormData();
            payload.set('_token', form.elements._token.value);
            payload.set('version', this.saved[key]?.version ?? 0);
            payload.append('remove_indices[]', '0');
            this.busy = true;
            this.error = '';
            try {
                const response = await fetch(form.action, {
                    method: 'POST', body: payload, headers: { Accept: 'application/json' },
                });
                const data = await response.json().catch(() => ({}));
                if (!response.ok || !data.version) {
                    const message = Object.values(data.errors ?? {}).flat().join(' ') ||
                        ([403, 409].includes(response.status) && data.message ? data.message : 'Could not remove the uploaded form.');
                    this.showToast(response.status === 422 ? 'warning' : 'error', message);
                    return;
                }
                this.saved[key] = data;
                this.values = itemValues(key, defaults, {});
                this.selectedFiles = [];
                this.removedIndices = [];
                this.editing = true;
                this.dirty[key] = false;
                this.showToast('success', 'Signed form removed. Complete the fields to export or upload a new form.');
            } catch {
                this.showToast('error', 'Could not reach the server. Please try again.');
            } finally {
                this.busy = false;
            }
        },

        previewAttachment(title, row = this.attachmentRows[0]) {
            if (!row) return;
            this.$dispatch('company-document-preview', {
                title, file_name: row.name,
                ...(row.file ? { blob: row.file } : { preview_url: row.url + '&preview=1', download_url: row.url }),
            });
        },

        async exportPrintable(form, url) {
            if (this.busy || !form.reportValidity()) return;
            this.busy = true;
            this.pageToast = null;
            try {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': form.elements._token.value,
                    },
                    body: JSON.stringify({ fields: this.values }),
                });
                if (!response.ok || !response.headers.get('Content-Type')?.startsWith('application/pdf')) {
                    const data = await response.json().catch(() => ({}));
                    const message = Object.values(data.errors ?? {}).flat().join(' ') ||
                        (response.status === 403 && data.message ? data.message : 'Could not generate the printable PDF.');
                    this.showToast(response.status === 422 ? 'warning' : 'error', message);
                    return;
                }
                this.$dispatch('company-document-preview', {
                    title: key === 'renewal-signed-form' ? 'Printable LTO Renewal' : 'Printable LTO Application',
                    file_name: response.headers.get('Content-Disposition')?.match(/filename="([^"]+)"/)?.[1] || 'LTO-Application.pdf',
                    blob: await response.blob(),
                });
            } catch {
                this.showToast('error', 'Could not preview the printable PDF. Please try again.');
            } finally {
                this.busy = false;
            }
        },

        reportSaveError(message, variant, announce, signedUpload) {
            if (announce) {
                this.showToast(variant, message, signedUpload);
            } else {
                this.error = message;
            }
        },

        async save(form, announce = true) {
            if (this.busy || !form.reportValidity()) return;
            const signedUpload = FORM_ITEM_KEYS.includes(key);
            const payload = new FormData(form);
            payload.delete('attachments[]');
            this.selectedFiles.forEach(file => payload.append('attachments[]', file));
            this.removedIndices.forEach(index => payload.append('remove_indices[]', index));
            payload.set('version', this.saved[key]?.version ?? 0);
            if (signedUpload && this.manualOverride) {
                payload.set('manual_override', '1');
                const hasFilledFields = Object.entries(this.values).some(([name, val]) => !LOCKED_DND_FIELDS.includes(name) && name !== 'date' && String(val ?? '').trim() !== '');
                if (hasFilledFields) {
                    payload.set('fields', JSON.stringify(this.values));
                }
            }
            this.busy = true;
            this.error = '';
            let progressTimer = null;
            if (signedUpload) {
                let pct = 15;
                this.showToast('loading', 'Uploading document…', true, pct);
                progressTimer = setInterval(() => {
                    if (pct < 45) {
                        pct += 15;
                        this.updateToastProgress(pct, 'Uploading document…', true);
                    } else if (pct < 88) {
                        pct += 11;
                        this.updateToastProgress(
                            Math.min(pct, 88),
                            'Analyzing document…',
                            true
                        );
                    }
                }, 140);
            }
            try {
                const response = await fetch(form.action, {
                    method: 'POST', body: payload, headers: { Accept: 'application/json' },
                });
                const data = await response.json().catch(() => ({}));
                if (progressTimer) {
                    clearInterval(progressTimer);
                    progressTimer = null;
                }
                if (signedUpload && response.status === 422 && data.mismatch) {
                    this.hasMismatch = true;
                    this.mismatchReasons = data.mismatches ?? [data.message || 'Document fields did not match.'];
                    this.manualOverride = false;
                    this.showToast('warning', data.message || 'Document fields mismatched. Review and approve manually if accurate.', true);
                    return;
                }
                if (!response.ok || !data.version) {
                    const message = Object.values(data.errors ?? {}).flat().join(' ') ||
                        ([403, 409].includes(response.status) && data.message ? data.message : 'Could not save. Check your session and try again.');
                    this.reportSaveError(message, response.status === 422 ? 'warning' : 'error', announce, signedUpload);
                    return;
                }
                if (signedUpload) {
                    this.updateToastProgress(100, data.matched ? 'Document verified' : 'Upload complete', true);
                    await new Promise(resolve => setTimeout(resolve, 220));
                }
                this.saved[key] = data;
                if (signedUpload) {
                    this.values = itemValues(key, defaults, data.fields);
                    form.reset();
                    this.selectedFiles = [];
                    this.removedIndices = [];
                    this.notarizedConfirmed = false;
                    this.resetMismatch();
                    this.signedUploadToast = null;
                    this.editing = false;
                    this.dirty[key] = false;
                    form.closest('dialog')?.close();
                } else {
                    this.values = itemValues(key, defaults, data.fields);
                    const input = form.querySelector('input[type=file]');
                    if (input) input.value = '';
                    this.selectedFiles = [];
                    this.removedIndices = [];
                    this.editing = false;
                    this.dirty[key] = false;
                }
                if (announce) {
                    const readyMessage = key === 'renewal-signed-form' ? 'All four renewal checklist sections are ready.' : 'All five sections are ready.';
                    this.showToast('success', this.checklistComplete
                        ? readyMessage
                        : (data.message || (signedUpload ? 'Signed and notarized form uploaded.' : 'Changes saved.')));
                }
                return true;
            } catch {
                this.reportSaveError('Could not reach the server. Your changes are still here.', 'error', announce, signedUpload);
            } finally {
                if (progressTimer) clearInterval(progressTimer);
                this.busy = false;
            }
        },
    }));
}
