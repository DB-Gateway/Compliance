import { draftExit } from './draft-exit.js';
import { sendSave } from './workspace-feedback.js';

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
        pendingDocumentRemoval: null,
        pageToast: null, signedUploadToast: null, toastSequence: 0,

        openDocumentRemovalDialog({ fileName, label, onConfirm }) {
            this.pendingDocumentRemoval = { fileName, label, onConfirm };
            document.getElementById('ltoRemoveDocumentDialog')?.showModal();
        },

        cancelDocumentRemoval() {
            this.pendingDocumentRemoval = null;
            document.getElementById('ltoRemoveDocumentDialog')?.close();
        },

        confirmDocumentRemoval() {
            const action = this.pendingDocumentRemoval?.onConfirm;
            this.pendingDocumentRemoval = null;
            document.getElementById('ltoRemoveDocumentDialog')?.close();
            action?.();
        },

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

        cancelPanelEdit(id) {
            const panel = document.getElementById('section-' + id);
            panel?.querySelectorAll('[data-lto-item]').forEach(form => {
                form.dispatchEvent(new CustomEvent('lto-cancel-document'));
            });
            delete this.editedPanels[id];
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

    Alpine.data('ltoItem', (key, initial, defaults, presetUrl = '/sales-support/lto-representative-presets', directoryPresets = []) => ({
        editing: FORM_ITEM_KEYS.includes(key) ? !(initial?.files?.length) : !initial,
        busy: false, error: '', hasExportedPdf: false, printValidationActive: false, printValidationSummary: '', selectedFiles: [], removedIndices: [], notarizedConfirmed: false, isDragging: false,
        stagedPresetId: null, stagedPresetFiles: [],
        hasMismatch: false, mismatchReasons: [], manualOverride: false,
        showroomModalStaged: [], showroomModalRemovedIndices: [], showroomModalError: '', showroomLightboxIndex: null,
        values: itemValues(key, defaults, initial?.fields),
        representativePresets: Array.isArray(directoryPresets) && directoryPresets.length
            ? [...directoryPresets]
            : [{ id: 'default', is_directory: false, is_default: true, representative: 'Corazon G. Ortega', designation: 'VP Sales Support', residential_address: '2280 Chino Roces Avenue Extension Magallanes Makati City', id_documents: [] }],
        presetError: '', presetFeedback: '', presetSaving: false,
        repModalView: 'list',
        editingRepPreset: null,
        repFormName: '', repFormDesignation: '', repFormAddress: '',
        repFormExistingIds: [], repFormRemovedIdKeys: [], repFormStagedIds: [],
        confirmingDeletePresetId: null,
        pendingRemoveSignedForm: null,
        bypassSecretaryPicker: false,

        async init() {
            if (key === 'authorized_signatory_ids') {
                window.addEventListener('lto-apply-representative-preset', (event) => {
                    const detail = event.detail || {};
                    if (detail.presetId && Array.isArray(detail.files) && detail.files.length) {
                        this.stagePresetFiles(detail.presetId, detail.files);
                        this.showToast('success', `Authorized Signatory ID(s) populated from ${detail.representative || 'preset'}. Click Save & Upload when ready.`);
                    }
                });
                window.addEventListener('lto-clear-representative-preset', () => {
                    this.selectedFiles = [];
                    this.stagedPresetId = null;
                    this.stagedPresetFiles = [];
                    const savedFiles = this.saved[key]?.files ?? [];
                    this.removedIndices = savedFiles.map((file, index) => file.index ?? index);
                    const input = this.$root?.querySelector('input[type=file]');
                    if (input) input.value = '';
                    this.error = '';
                    this.dirty[key] = this.removedIndices.length > 0;
                });
            }
            if (key === 'secretary_certificate') {
                window.addEventListener('lto-apply-secretary-preset', (event) => {
                    const { preset } = event.detail || {};
                    if (preset?.secretary_certificate) {
                        this.stagePresetFiles(preset.id, [preset.secretary_certificate]);
                    }
                });
                window.addEventListener('lto-secretary-custom-upload', (event) => {
                    if (event.detail?.sourceKey && event.detail.sourceKey !== 'secretary_certificate') return;
                    const input = document.getElementById('lto-secretary_certificate');
                    if (!input) return;
                    this.bypassSecretaryPicker = true;
                    input.click();
                    setTimeout(() => { this.bypassSecretaryPicker = false; }, 100);
                });
            }
            if (key === 'corporate_secretary_ids') {
                window.addEventListener('lto-apply-secretary-preset', (event) => {
                    const { preset } = event.detail || {};
                    if (preset?.id_documents?.length) {
                        this.stagePresetFiles(preset.id, preset.id_documents);
                    }
                });
                window.addEventListener('lto-secretary-custom-upload', (event) => {
                    if (event.detail?.sourceKey !== 'corporate_secretary_ids') return;
                    const input = document.getElementById('lto-corporate_secretary_ids');
                    if (!input) return;
                    this.bypassSecretaryPicker = true;
                    input.click();
                    setTimeout(() => { this.bypassSecretaryPicker = false; }, 100);
                });
            }
            if (!FORM_ITEM_KEYS.includes(key)) return;
            try {
                const response = await fetch(presetUrl, { headers: { Accept: 'application/json' } });
                if (response.ok) {
                    const saved = await response.json();
                    for (const item of saved) {
                        if (!this.representativePresets.some(existing => existing.representative.toLowerCase() === String(item.representative || '').toLowerCase())) {
                            this.representativePresets.push(item);
                        }
                    }
                }
            } catch { this.presetError = 'Could not load saved presets.'; }
        },

        cancelDocument() {
            this.values = itemValues(key, defaults, this.saved[key]?.fields);
            this.selectedFiles = [];
            this.removedIndices = [];
            this.stagedPresetId = null;
            this.stagedPresetFiles = [];
            this.error = '';
            const input = this.$root?.querySelector('input[type=file]');
            if (input) input.value = '';
            this.dirty[key] = false;
            this.editing = false;
        },

        stagePresetFiles(presetId, files) {
            const panelId = Object.keys(this.sections || {}).find(id => (this.sections[id] ?? []).includes(key));
            if (panelId) {
                this.editedPanels[panelId] = true;
            }
            this.selectedFiles = [];
            this.removedIndices = [];
            this.stagedPresetId = presetId;
            this.stagedPresetFiles = files.map((doc, index) => ({
                id: doc.id,
                name: doc.name,
                preview_url: doc.preview_url,
                download_url: doc.download_url,
                preset: true,
                index,
            }));
            const input = this.$root?.querySelector('input[type=file]');
            if (input) input.value = '';
            this.error = '';
            this.dirty[key] = true;
        },

        interceptSecretaryPicker(event, isLocked) {
            if (!['secretary_certificate', 'corporate_secretary_ids'].includes(key) || isLocked || this.bypassSecretaryPicker) return;
            const clickedDropzone = event.target.closest('label.dd-dropzone');
            const clickedReplace = event.target.closest('button[title="Replace"]');
            if (!clickedDropzone && !clickedReplace) return;
            event.preventDefault();
            event.stopPropagation();
            window.dispatchEvent(new CustomEvent('lto-open-secretary-preset-picker', { detail: { sourceKey: key } }));
        },

        isPresetSelected(preset) {
            const current = String(this.values.representative || '').trim().toLowerCase();
            return current !== '' && current === String(preset?.representative || '').trim().toLowerCase();
        },

        revokeRepStagedUrls() {
            this.repFormStagedIds.forEach(item => { if (item.objectUrl) URL.revokeObjectURL(item.objectUrl); });
        },

        formatRepFileSize(bytes) {
            if (!bytes) return '';
            if (bytes >= 1048576) return (bytes / 1048576).toFixed(1) + ' MB';
            if (bytes >= 1024) return Math.round(bytes / 1024) + ' KB';
            return bytes + ' B';
        },

        repFormRequiresIds() {
            return this.repModalView === 'create' || Boolean(this.editingRepPreset?.is_directory);
        },

        repFormActiveExistingIdCount() {
            return this.repFormExistingIds.filter(doc => !this.repFormRemovedIdKeys.includes(doc.id)).length;
        },

        repFormTotalIdCount() {
            return this.repFormActiveExistingIdCount() + this.repFormStagedIds.length;
        },

        openRepresentativePresetDialog() {
            if (this.hasSignedFile || !this.editing || this.busy) return;
            this.resetRepresentativePresetDialogState();
            const dialog = this.$refs?.representativePresetDialog || document.getElementById('ltoRepresentativePresetDialog');
            dialog?.showModal();
        },

        resetRepresentativePresetDialogState() {
            this.revokeRepStagedUrls();
            this.repModalView = 'list';
            this.editingRepPreset = null;
            this.repFormName = '';
            this.repFormDesignation = '';
            this.repFormAddress = '';
            this.repFormExistingIds = [];
            this.repFormRemovedIdKeys = [];
            this.repFormStagedIds = [];
            this.confirmingDeletePresetId = null;
            this.presetError = '';
            this.presetFeedback = '';
        },

        openCreateRepresentativePreset() {
            if (this.presetSaving) return;
            this.revokeRepStagedUrls();
            this.repModalView = 'create';
            this.editingRepPreset = null;
            this.repFormName = '';
            this.repFormDesignation = '';
            this.repFormAddress = '';
            this.repFormExistingIds = [];
            this.repFormRemovedIdKeys = [];
            this.repFormStagedIds = [];
            this.confirmingDeletePresetId = null;
            this.presetError = '';
            this.presetFeedback = '';
            this.$nextTick(() => this.$refs?.newPresetRepresentativeInput?.focus());
        },

        openEditRepresentativePreset(preset) {
            if (this.presetSaving || !preset) return;
            this.revokeRepStagedUrls();
            this.repModalView = 'edit';
            this.editingRepPreset = preset;
            this.repFormName = preset.representative || '';
            this.repFormDesignation = preset.designation || '';
            this.repFormAddress = preset.residential_address || '';
            this.repFormExistingIds = Array.isArray(preset.id_documents) ? [...preset.id_documents] : [];
            this.repFormRemovedIdKeys = [];
            this.repFormStagedIds = [];
            this.confirmingDeletePresetId = null;
            this.presetError = '';
            this.presetFeedback = '';
            this.$nextTick(() => this.$refs?.newPresetRepresentativeInput?.focus());
        },

        returnToRepresentativePresetList() {
            if (this.presetSaving) return;
            this.revokeRepStagedUrls();
            this.repModalView = 'list';
            this.editingRepPreset = null;
            this.repFormName = '';
            this.repFormDesignation = '';
            this.repFormAddress = '';
            this.repFormExistingIds = [];
            this.repFormRemovedIdKeys = [];
            this.repFormStagedIds = [];
            this.presetError = '';
        },

        triggerRepAddIds() {
            const picker = this.$refs?.repIdPicker;
            if (picker) {
                picker.value = '';
                picker.click();
            }
        },

        handleRepIdPick(event) {
            const files = Array.from(event.target.files || []);
            this.presetError = '';
            for (const file of files) {
                if (this.repFormTotalIdCount() >= 10) {
                    this.presetError = 'You can attach up to 10 ID documents per preset.';
                    break;
                }
                const isImage = file.type ? /^image\/(jpeg|png)$/i.test(file.type) : /\.(jpe?g|png)$/i.test(file.name);
                const isPdf = file.type ? file.type === 'application/pdf' : /\.pdf$/i.test(file.name);
                if (!isImage && !isPdf) {
                    this.presetError = 'Only PDF, JPG, and PNG files are accepted.';
                    continue;
                }
                if (Number(file.size || 0) > 10 * 1024 * 1024) {
                    this.presetError = 'Each ID document must be 10 MB or smaller.';
                    continue;
                }
                this.repFormStagedIds.push({
                    uid: `${Date.now()}-${Math.random().toString(36).slice(2)}`,
                    file,
                    name: file.name,
                    sizeLabel: this.formatRepFileSize(file.size),
                    isImage,
                    isPdf,
                    objectUrl: isImage && typeof URL !== 'undefined' ? URL.createObjectURL(file) : null,
                });
            }
        },

        removeRepStagedId(uid) {
            const idx = this.repFormStagedIds.findIndex(item => item.uid === uid);
            if (idx === -1) return;
            const [removed] = this.repFormStagedIds.splice(idx, 1);
            if (removed?.objectUrl && typeof URL !== 'undefined') URL.revokeObjectURL(removed.objectUrl);
        },

        toggleRemoveRepExistingId(docId) {
            if (this.repFormRemovedIdKeys.includes(docId)) {
                this.repFormRemovedIdKeys = this.repFormRemovedIdKeys.filter(id => id !== docId);
            } else {
                this.repFormRemovedIdKeys = [...this.repFormRemovedIdKeys, docId];
            }
            this.presetError = '';
        },

        clearRepresentativeSelection() {
            if (this.hasSignedFile) return;
            this.selectRepresentative('');
            if (typeof window !== 'undefined') {
                window.dispatchEvent(new CustomEvent('lto-clear-representative-preset'));
            }
        },

        selectRepresentative(name) {
            if (this.hasSignedFile) return;
            if (!name) {
                this.values.representative = '';
                this.values.designation = '';
                this.values['residential-address'] = '';
                return;
            }
            const normalized = String(name).trim().toLowerCase();
            const preset = this.representativePresets.find(item => String(item.representative || '').trim().toLowerCase() === normalized);
            if (!preset) return;
            this.values.representative = preset.representative;
            this.values.designation = preset.designation.toUpperCase();
            this.values['residential-address'] = preset.residential_address.toUpperCase();
            if (preset.preset_id && Array.isArray(preset.id_documents) && preset.id_documents.length) {
                window.dispatchEvent(new CustomEvent('lto-apply-representative-preset', {
                    detail: {
                        presetId: preset.preset_id,
                        representative: preset.representative,
                        files: preset.id_documents,
                    },
                }));
            }
        },

        async submitRepresentativePresetForm() {
            if (this.presetSaving) return;
            const name = this.repFormName.trim();
            const designation = this.repFormDesignation.trim();
            const residential_address = this.repFormAddress.trim();
            if (!name || !designation || !residential_address) {
                this.presetError = 'Complete all required representative fields.';
                return;
            }
            if (this.repFormRequiresIds() && this.repFormTotalIdCount() < 1) {
                this.presetError = 'Upload at least one ID document (PDF, JPG, or PNG).';
                return;
            }

            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
            const isEdit = this.repModalView === 'edit' && this.editingRepPreset;
            const isDirectoryEdit = isEdit && Boolean(this.editingRepPreset.is_directory && this.editingRepPreset.update_url);
            const directoryStoreUrl = document.getElementById('lto-representative-preset-form')?.dataset.directoryStoreUrl
                || '/sales-support/documents/presets/authorized-representatives';

            this.presetSaving = true;
            this.presetError = '';
            this.presetFeedback = '';

            try {
                let response;
                if (this.repModalView === 'create' || isDirectoryEdit) {
                    const payload = new FormData();
                    if (isDirectoryEdit) payload.set('_method', 'PATCH');
                    payload.set('name', name);
                    payload.set('designation', designation);
                    payload.set('residential_address', residential_address);
                    if (isDirectoryEdit) {
                        this.repFormRemovedIdKeys.forEach(id => payload.append('remove_id_document_ids[]', id));
                    }
                    this.repFormStagedIds.forEach(item => payload.append('id_documents[]', item.file));

                    response = await fetch(isDirectoryEdit ? this.editingRepPreset.update_url : directoryStoreUrl, {
                        method: 'POST',
                        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: payload,
                    });
                } else {
                    response = await fetch(`${presetUrl}/${this.editingRepPreset.id}`, {
                        method: 'PUT',
                        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({ representative: name, designation, residential_address }),
                    });
                }

                const data = await response.json().catch(() => ({}));
                if (!response.ok) {
                    throw new Error(Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'Could not save the preset.');
                }

                const wasSelected = isEdit && this.isPresetSelected(this.editingRepPreset);
                if (isEdit) {
                    const idx = this.representativePresets.findIndex(p => String(p.id) === String(this.editingRepPreset.id));
                    if (idx !== -1) this.representativePresets.splice(idx, 1, data);
                } else {
                    this.representativePresets.push(data);
                }

                if ((this.repModalView === 'create' || wasSelected) && !this.hasSignedFile) {
                    this.selectRepresentative(data.representative);
                }

                const feedback = isEdit
                    ? `Updated "${data.representative}".`
                    : `Added "${data.representative}".`;
                this.returnToRepresentativePresetList();
                this.presetFeedback = feedback;
            } catch (error) {
                this.presetError = error.message || 'Could not save the preset.';
            } finally {
                this.presetSaving = false;
            }
        },

        requestDeleteRepresentativePreset(id) {
            if (this.presetSaving) return;
            this.presetError = '';
            this.presetFeedback = '';
            this.confirmingDeletePresetId = id;
        },

        cancelDeleteRepresentativePreset() {
            this.confirmingDeletePresetId = null;
        },

        async confirmDeleteRepresentativePreset(id) {
            if (this.presetSaving) return;
            const target = this.representativePresets.find(p => String(p.id) === String(id));
            if (!target) return;
            const wasSelected = this.isPresetSelected(target);
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

            this.presetSaving = true;
            this.presetError = '';
            this.presetFeedback = '';
            try {
                let response;
                if (target.is_directory && target.delete_url) {
                    const payload = new FormData();
                    payload.set('_method', 'DELETE');
                    payload.set('confirm', '1');
                    response = await fetch(target.delete_url, {
                        method: 'POST',
                        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: payload,
                    });
                } else {
                    response = await fetch(`${presetUrl}/${target.id}`, {
                        method: 'DELETE',
                        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                    });
                }

                const data = await response.json().catch(() => ({}));
                if (!response.ok) {
                    throw new Error(Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'Could not delete the preset.');
                }

                this.representativePresets = this.representativePresets.filter(p => String(p.id) !== String(target.id));
                this.confirmingDeletePresetId = null;
                if (wasSelected && !this.hasSignedFile) {
                    this.selectRepresentative('');
                }
                this.presetFeedback = `Deleted "${target.representative}".`;
            } catch (error) {
                this.presetError = error.message || 'Could not delete the preset.';
            } finally {
                this.presetSaving = false;
            }
        },

        get hasSignedFile() {
            return Boolean(this.saved?.[key]?.files?.length);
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

        get selectedFileMeta() {
            const file = this.selectedFiles[0];
            if (!file) return 'Ready to upload';
            const bytes = Number(file.size || 0);
            if (bytes >= 1048576) return `Ready to upload · ${(bytes / 1048576).toFixed(1)} MB`;
            if (bytes >= 1024) return `Ready to upload · ${Math.round(bytes / 1024)} KB`;
            return bytes > 0 ? `Ready to upload · ${bytes} B` : 'Ready to upload';
        },

        handleSignedDrop(event) {
            if (this.busy) return;
            const dropped = Array.from(event.dataTransfer?.files || []);
            if (!dropped.length) return;
            const file = dropped[0];
            const validType = /\.(pdf|jpe?g|png)$/i.test(file.name)
                || ['application/pdf', 'image/jpeg', 'image/png'].includes(file.type);
            if (!validType) {
                this.error = 'Upload a PDF, JPG, or PNG file.';
                return;
            }
            if (Number(file.size || 0) > 10 * 1024 * 1024) {
                this.error = 'The file must not be greater than 10 MB.';
                return;
            }
            const input = typeof document !== 'undefined' ? document.getElementById('lto-' + key) : null;
            if (input && typeof DataTransfer !== 'undefined') {
                const transfer = new DataTransfer();
                transfer.items.add(file);
                input.files = transfer.files;
                this.selectAttachment(input);
                return;
            }
            this.selectAttachment({ files: [file] });
        },

        get savedShowroomFiles() {
            return (this.saved[key]?.files ?? []).map((file, index) => ({ ...file, index: file.index ?? index }));
        },

        get showroomSavedCount() {
            return this.savedShowroomFiles.length;
        },

        get showroomCounterLabel() {
            const count = this.showroomSavedCount;
            return `${count}/${Math.max(2, count)}`;
        },

        get showroomModalSavedRemainingCount() {
            return this.savedShowroomFiles.filter(f => !this.showroomModalRemovedIndices.includes(f.index)).length;
        },

        get showroomModalTotalCount() {
            return this.showroomModalSavedRemainingCount + this.showroomModalStaged.length;
        },

        get showroomModalDirty() {
            return this.showroomModalStaged.length > 0 || this.showroomModalRemovedIndices.length > 0;
        },

        get showroomLightboxItems() {
            const saved = this.savedShowroomFiles.map(photo => ({
                key: 'saved-' + photo.index,
                name: photo.name,
                src: photo.url + (String(photo.url || '').includes('?') ? '&' : '?') + 'preview=1',
                downloadUrl: photo.url,
            }));
            const staged = this.showroomModalStaged.map(photo => ({
                key: 'staged-' + photo.uid,
                name: photo.name,
                src: photo.objectUrl,
                downloadUrl: null,
            }));
            return [...saved, ...staged];
        },

        get activeShowroomLightboxItem() {
            if (this.showroomLightboxIndex === null) return null;
            return this.showroomLightboxItems[this.showroomLightboxIndex] ?? null;
        },

        revokeShowroomStagedUrls() {
            this.showroomModalStaged.forEach(item => {
                if (item.objectUrl && typeof URL !== 'undefined') URL.revokeObjectURL(item.objectUrl);
            });
        },

        openShowroomModal() {
            this.showroomModalError = '';
            this.showroomLightboxIndex = null;
            document.getElementById('ltoShowroomPhotosDialog')?.showModal();
        },

        stageShowroomFiles(fileList) {
            const incoming = Array.from(fileList || []);
            if (!incoming.length) return;
            this.showroomModalError = '';
            for (const file of incoming) {
                const validType = /\.(jpe?g|png)$/i.test(file.name) || ['image/jpeg', 'image/png'].includes(file.type);
                if (!validType) {
                    this.showroomModalError = 'Only JPG or PNG photos are allowed.';
                    continue;
                }
                if (Number(file.size || 0) > 10 * 1024 * 1024) {
                    this.showroomModalError = 'Each photo must be 10 MB or smaller.';
                    continue;
                }
                if (this.showroomModalTotalCount >= 20) {
                    this.showroomModalError = 'You can upload up to 20 showroom photos.';
                    break;
                }
                this.showroomModalStaged.push({
                    uid: `${Date.now()}-${Math.random().toString(36).slice(2)}`,
                    file,
                    name: file.name,
                    sizeLabel: this.formatRepFileSize(file.size),
                    objectUrl: typeof URL !== 'undefined' && URL.createObjectURL ? URL.createObjectURL(file) : '',
                });
            }
        },

        removeShowroomStaged(uid) {
            const idx = this.showroomModalStaged.findIndex(item => item.uid === uid);
            if (idx === -1) return;
            const [removed] = this.showroomModalStaged.splice(idx, 1);
            if (removed?.objectUrl && typeof URL !== 'undefined') URL.revokeObjectURL(removed.objectUrl);
            this.showroomModalError = '';
        },

        requestRemoveShowroomSaved(photo) {
            if (!photo) return;
            if (typeof this.openDocumentRemovalDialog === 'function') {
                this.openDocumentRemovalDialog({
                    fileName: photo.name,
                    label: 'Showroom with display units',
                    onConfirm: () => this.toggleShowroomSavedRemoval(photo.index),
                });
                return;
            }
            this.toggleShowroomSavedRemoval(photo.index);
        },

        toggleShowroomSavedRemoval(index) {
            if (this.showroomModalRemovedIndices.includes(index)) {
                this.showroomModalRemovedIndices = this.showroomModalRemovedIndices.filter(i => i !== index);
            } else {
                this.showroomModalRemovedIndices = [...this.showroomModalRemovedIndices, index];
            }
            this.showroomModalError = '';
        },

        cancelShowroomModal() {
            if (this.busy) return;
            this.revokeShowroomStagedUrls();
            this.showroomModalStaged = [];
            this.showroomModalRemovedIndices = [];
            this.showroomModalError = '';
            this.showroomLightboxIndex = null;
            document.getElementById('ltoShowroomPhotosDialog')?.close();
        },

        openShowroomLightbox(index) {
            if (index < 0 || index >= this.showroomLightboxItems.length) return;
            this.showroomLightboxIndex = index;
        },

        openShowroomLightboxByKey(itemKey) {
            const idx = this.showroomLightboxItems.findIndex(item => item.key === itemKey);
            if (idx !== -1) this.showroomLightboxIndex = idx;
        },

        closeShowroomLightbox() {
            if (typeof document !== 'undefined' && document.fullscreenElement) {
                document.exitFullscreen?.().catch(() => {});
            }
            this.showroomLightboxIndex = null;
        },

        prevShowroomLightbox() {
            const total = this.showroomLightboxItems.length;
            if (!total || this.showroomLightboxIndex === null) return;
            this.showroomLightboxIndex = (this.showroomLightboxIndex - 1 + total) % total;
        },

        nextShowroomLightbox() {
            const total = this.showroomLightboxItems.length;
            if (!total || this.showroomLightboxIndex === null) return;
            this.showroomLightboxIndex = (this.showroomLightboxIndex + 1) % total;
        },

        fullscreenShowroomLightbox() {
            const stage = this.$refs?.showroomLightboxStage;
            if (!stage?.requestFullscreen) return;
            if (typeof document !== 'undefined' && document.fullscreenElement) {
                document.exitFullscreen?.().catch(() => {});
            } else {
                stage.requestFullscreen().catch(() => {});
            }
        },

        async uploadShowroomPhotos(form) {
            if (this.busy || !this.showroomModalDirty || !form) return false;
            const payload = new FormData();
            const token = typeof document !== 'undefined'
                ? (document.querySelector('meta[name="csrf-token"]')?.content || form.elements?._token?.value || '')
                : '';
            if (token) payload.set('_token', token);
            payload.set('version', String(this.saved[key]?.version ?? 0));
            payload.set('append_attachments', '1');
            this.showroomModalStaged.forEach(item => payload.append('attachments[]', item.file));
            this.showroomModalRemovedIndices.forEach(index => payload.append('remove_indices[]', String(index)));

            this.busy = true;
            this.showroomModalError = '';
            try {
                const saveButton = form.querySelector?.('#ltoShowroomPhotosDialog .ui-btn-primary') ?? null;
                const response = await sendSave(form.action, {
                    method: 'POST',
                    body: payload,
                    headers: { Accept: 'application/json' },
                }, form, saveButton);
                const data = await response.json().catch(() => ({}));
                if (!response.ok || !data.version) {
                    this.showroomModalError = Object.values(data.errors ?? {}).flat().join(' ')
                        || ([403, 409].includes(response.status) && data.message ? data.message : 'Could not upload showroom photos.');
                    return false;
                }
                this.saved[key] = data;
                this.dirty[key] = false;
                this.revokeShowroomStagedUrls();
                this.showroomModalStaged = [];
                this.showroomModalRemovedIndices = [];
                this.showroomLightboxIndex = null;
                this.editing = false;
                document.getElementById('ltoShowroomPhotosDialog')?.close();
                this.showToast?.('success', 'Showroom photos updated.');
                return true;
            } catch {
                this.showroomModalError = 'Could not reach the server. Your staged photos are still here.';
                return false;
            } finally {
                this.busy = false;
            }
        },

        get attachmentRows() {
            if (this.selectedFiles.length) {
                return this.selectedFiles.map((file, index) => ({ name: file.name, file, index }));
            }
            if (this.stagedPresetFiles.length) {
                return this.stagedPresetFiles.map((doc, index) => ({ ...doc, index }));
            }
            return (this.saved[key]?.files ?? []).map((file, index) => ({ ...file, index: file.index ?? index }))
                .filter(row => !this.removedIndices.includes(row.index));
        },

        get attachmentName() {
            return this.attachmentRows.map(row => row.name).join(', ');
        },

        uploadTime(row) {
            if (row?.file || row?.preset) return 'Ready to upload';
            if (!row?.uploaded_at) return 'Upload date unavailable';
            const date = new Date(row.uploaded_at);
            if (Number.isNaN(date.getTime())) return 'Upload date unavailable';
            return 'Uploaded on ' + new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Manila', month: 'long', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' }).format(date);
        },

        selectAttachment(input) {
            if (!input.files?.length) return;
            this.selectedFiles = Array.from(input.files);
            this.stagedPresetId = null;
            this.stagedPresetFiles = [];
            this.removedIndices = [];
            this.error = '';
            if (FORM_ITEM_KEYS.includes(key)) {
                this.signedUploadToast = null;
                this.resetMismatch();
            } else {
                this.dirty[key] = true;
            }
        },

        requestRemoveAttachment(row = this.attachmentRows[0], label = 'this document') {
            if (!row) return;
            if (typeof this.openDocumentRemovalDialog === 'function') {
                this.openDocumentRemovalDialog({
                    fileName: row.name,
                    label,
                    onConfirm: () => this.removeAttachment(row),
                });
                return;
            }
            this.removeAttachment(row);
        },

        removeAttachment(row = this.attachmentRows[0]) {
            if (!row) return;
            if (this.selectedFiles.length) {
                this.selectedFiles.splice(row.index, 1);
                if (!this.selectedFiles.length) {
                    this.removedIndices = (this.saved[key]?.files ?? []).map((file, index) => file.index ?? index);
                }
            } else if (this.stagedPresetFiles.length) {
                this.stagedPresetFiles.splice(row.index, 1);
                if (!this.stagedPresetFiles.length) {
                    this.stagedPresetId = null;
                    this.removedIndices = (this.saved[key]?.files ?? []).map((file, index) => file.index ?? index);
                }
            } else {
                this.removedIndices.push(row.index);
            }
            const input = this.$root?.querySelector('input[type=file]');
            if (input) input.value = '';
            this.error = '';
            this.dirty[key] = Boolean(this.selectedFiles.length || this.stagedPresetFiles.length || this.removedIndices.length);
        },

        clearAttachment() {
            this.selectedFiles = [];
            this.stagedPresetId = null;
            this.stagedPresetFiles = [];
            this.removedIndices = [];
            this.error = '';
            this.resetMismatch();
            const input = typeof document !== 'undefined' ? document.getElementById('lto-' + key) : null;
            if (input) input.value = '';
            if (key === 'lto_accreditation') {
                const savedValidity = this.saved[key]?.fields?.['validity-date'] ?? '';
                this.dirty[key] = this.values['validity-date'] !== savedValidity;
            }
        },

        requestRemoveSignedForm(form) {
            if (this.busy || !this.hasSignedFile) return;
            this.pendingRemoveSignedForm = form;
            const dialog = this.$refs?.removeSignedFormDialog || document.getElementById('ltoRemoveSignedFormDialog');
            dialog?.showModal();
        },

        cancelRemoveSignedForm() {
            if (this.busy) return;
            this.pendingRemoveSignedForm = null;
            const dialog = this.$refs?.removeSignedFormDialog || document.getElementById('ltoRemoveSignedFormDialog');
            dialog?.close();
        },

        async confirmRemoveSignedForm() {
            const form = this.pendingRemoveSignedForm;
            if (!form || this.busy) return;
            const removed = await this.removeSignedFormFile(form);
            if (removed) {
                this.pendingRemoveSignedForm = null;
                const dialog = this.$refs?.removeSignedFormDialog || document.getElementById('ltoRemoveSignedFormDialog');
                dialog?.close();
            }
        },

        async removeSignedFormFile(form) {
            if (this.busy || !this.hasSignedFile) return false;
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
                    return false;
                }
                this.saved[key] = data;
                this.values = itemValues(key, defaults, {});
                this.selectedFiles = [];
                this.removedIndices = [];
                this.editing = true;
                this.dirty[key] = false;
                this.showToast('success', 'Signed form removed. Complete the fields to export or upload a new form.');
                return true;
            } catch {
                this.showToast('error', 'Could not reach the server. Please try again.');
                return false;
            } finally {
                this.busy = false;
            }
        },

        previewAttachment(title, row = this.attachmentRows[0]) {
            if (!row) return;
            this.$dispatch('company-document-preview', {
                title, file_name: row.name,
                ...(row.file
                    ? { blob: row.file }
                    : (row.preview_url
                        ? { preview_url: row.preview_url, download_url: row.download_url || row.preview_url }
                        : { preview_url: row.url + '&preview=1', download_url: row.url })),
            });
        },

        handleSignedFormInvalid(event) {
            event.preventDefault();
            this.printValidationActive = true;
            const form = event.currentTarget;
            const invalid = this.updatePrintValidation(form);
            if (event.target === invalid[0]) invalid[0]?.focus?.();
        },

        updatePrintValidation(form) {
            if (!form) return [];
            const fields = Array.from(form.elements).filter(field => field.willValidate && !field.disabled && field.type !== 'file');
            const invalid = fields.filter(field => !field.validity.valid);

            for (const field of fields) {
                const container = field.closest('.ui-field') || field.parentElement;
                const errorId = `${field.id || field.name}-client-error`;
                let errorEl = container?.querySelector(`[data-client-field-error][id="${CSS.escape(errorId)}"]`);
                const ids = (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(id => id && id !== errorId);

                if (!field.validity.valid) {
                    field.setAttribute('aria-invalid', 'true');
                    if (container && !errorEl) {
                        errorEl = document.createElement('p');
                        errorEl.id = errorId;
                        errorEl.className = 'ui-field-error';
                        errorEl.setAttribute('role', 'alert');
                        errorEl.setAttribute('data-client-field-error', '');
                        container.appendChild(errorEl);
                    }
                    const labelEl = field.labels?.[0];
                    const label = (labelEl?.textContent || field.name || 'This field').replace(/\(Required\)|\*/gi, '').replace(/\s+/g, ' ').trim();
                    const msg = field.validity.valueMissing ? `${label} is required.` : (field.validationMessage || `Check ${label}.`);
                    if (errorEl && errorEl.textContent !== msg) errorEl.textContent = msg;
                    ids.push(errorId);
                } else {
                    field.setAttribute('aria-invalid', 'false');
                    errorEl?.remove();
                }

                if (ids.length) field.setAttribute('aria-describedby', ids.join(' '));
                else field.removeAttribute('aria-describedby');
            }

            if (invalid.length >= 2) {
                this.printValidationSummary = `Fix ${invalid.length} fields before exporting PDF.`;
            } else {
                this.printValidationSummary = '';
                if (invalid.length === 0) this.printValidationActive = false;
            }
            return invalid;
        },

        async exportPrintable(form, url) {
            if (this.busy) return;
            this.printValidationActive = true;
            const invalid = this.updatePrintValidation(form);
            if (invalid.length) {
                invalid[0]?.focus?.();
                return;
            }
            this.busy = true;
            this.printValidationSummary = '';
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
                    this.printValidationSummary = message;
                    return;
                }
                this.hasExportedPdf = true;
                this.$dispatch('company-document-preview', {
                    title: key === 'renewal-signed-form' ? 'Printable LTO Renewal' : 'Printable LTO Application',
                    file_name: response.headers.get('Content-Disposition')?.match(/filename="([^"]+)"/)?.[1] || 'LTO-Application.pdf',
                    blob: await response.blob(),
                });
            } catch {
                this.printValidationSummary = 'Could not preview the printable PDF. Please try again.';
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
            if (this.stagedPresetId && this.stagedPresetFiles.length) {
                payload.set('preset_id', String(this.stagedPresetId));
                this.stagedPresetFiles.forEach(doc => {
                    if (doc.id) payload.append('preset_file_ids[]', String(doc.id));
                });
            } else {
                this.selectedFiles.forEach(file => payload.append('attachments[]', file));
                this.removedIndices.forEach(index => payload.append('remove_indices[]', index));
            }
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
                const saveButton = !signedUpload
                    ? (form.closest?.('.ui-panel')?.querySelector?.('.pl-permit-actions-end button.ui-btn-primary') ?? null)
                    : null;
                const requestOptions = {
                    method: 'POST', body: payload, headers: { Accept: 'application/json' },
                };
                const response = await (signedUpload
                    ? fetch(form.action, requestOptions)
                    : sendSave(form.action, requestOptions, form, saveButton));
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
                    this.stagedPresetId = null;
                    this.stagedPresetFiles = [];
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

    Alpine.data('ltoSecretaryPresetPicker', (presets = []) => ({
        presets,
        selectedPresetId: null,
        pickerSourceKey: 'secretary_certificate',
        applyingId: null,
        replacedIds: {},
        replacingTarget: null,

        get selectedPreset() {
            return this.presets.find(p => p.id === this.selectedPresetId) || null;
        },

        selectPreset(preset) {
            if (this.applyingId !== null) return;
            this.selectedPresetId = preset?.id ?? null;
        },

        init() {
            window.addEventListener('lto-open-secretary-preset-picker', (event) => {
                this.pickerSourceKey = event.detail?.sourceKey || 'secretary_certificate';
                if (this.selectedPresetId === null && this.presets.length) {
                    const fallback = this.presets.find(p => p.is_default) || this.presets[0];
                    this.selectedPresetId = fallback?.id ?? null;
                }
                document.getElementById('ltoSecretaryPresetPickerDialog')?.showModal();
            });
        },

        effectiveIdDocuments(preset) {
            const overrides = this.replacedIds[preset?.id] || {};
            return (preset?.id_documents || []).map(doc => {
                const replacement = overrides[doc.id];
                return replacement ? { ...replacement, original_id: doc.id } : doc;
            });
        },

        otherSecretaryIds(preset, currentDoc) {
            const usedIds = new Set(this.effectiveIdDocuments(preset).map(doc => String(doc.id)));
            if (currentDoc?.id) usedIds.add(String(currentDoc.id));
            const options = [];
            for (const candidate of this.presets) {
                for (const doc of (candidate.id_documents || [])) {
                    if (!usedIds.has(String(doc.id))) {
                        options.push({ ...doc, sourcePresetName: candidate.name });
                    }
                }
            }
            return options;
        },

        get replacementCandidates() {
            return this.replacingTarget
                ? this.otherSecretaryIds(this.replacingTarget.preset, this.replacingTarget.currentDoc)
                : [];
        },

        isReplacingTarget(presetId, docId) {
            return this.replacingTarget?.presetId === presetId && (this.replacingTarget?.originalDocId ?? this.replacingTarget?.docId) === docId;
        },

        openReplaceIdModal(preset, doc) {
            this.replacingTarget = {
                presetId: preset.id,
                originalDocId: doc.original_id || doc.id,
                currentDoc: doc,
                preset,
            };
            document.getElementById('ltoSecretaryReplaceIdDialog')?.showModal();
        },

        closeReplaceIdModal() {
            this.replacingTarget = null;
            document.getElementById('ltoSecretaryReplaceIdDialog')?.close();
        },

        toggleReplaceIdPicker(presetId, docId) {
            if (this.isReplacingTarget(presetId, docId)) {
                this.replacingTarget = null;
                return;
            }
            this.replacingTarget = { presetId, docId };
        },

        selectReplacementId(presetId, originalDocId, replacementDoc) {
            const current = this.replacedIds[presetId] || {};
            this.replacedIds = {
                ...this.replacedIds,
                [presetId]: { ...current, [originalDocId]: replacementDoc },
            };
            this.closeReplaceIdModal();
        },

        previewPresetDoc(title, doc) {
            if (!doc?.preview_url || typeof window === 'undefined') return;
            window.dispatchEvent(new CustomEvent('company-document-preview', {
                detail: {
                    title,
                    file_name: doc.name,
                    preview_url: doc.preview_url,
                    download_url: doc.download_url,
                },
            }));
        },

        applyPreset(preset) {
            const effectivePreset = {
                ...preset,
                id_documents: this.effectiveIdDocuments(preset),
            };
            window.dispatchEvent(new CustomEvent('lto-apply-secretary-preset', {
                detail: { preset: effectivePreset },
            }));
            document.getElementById('ltoSecretaryPresetPickerDialog')?.close();

            const msg = preset.secretary_certificate
                ? `Secretary's Certificate and Corporate Secretary IDs populated from ${preset.name}. Click Save & Upload when ready.`
                : `Corporate Secretary IDs populated from ${preset.name}. Upload a Secretary's Certificate and click Save & Upload when ready.`;
            this.showToast?.('success', msg);
        },

        chooseCustomFile() {
            document.getElementById('ltoSecretaryPresetPickerDialog')?.close();
            window.dispatchEvent(new CustomEvent('lto-secretary-custom-upload', { detail: { sourceKey: this.pickerSourceKey } }));
        },
    }));
}
