import { companyFolderView } from './company-folder-view.js';
import { printUploadedFile } from './print-uploaded-file.js';

export function registerDndDocuments(Alpine) {
    Alpine.data('dndDocuments', () => ({
        ...companyFolderView(),
        uploadedFilePreview: {},
        selected: null,
        actionItem: {},
        newTitle: '',
        replacementFile: '',
        replacementConfirmed: false,

        contextMenuOpen: false,
        contextItem: null,

        clearSelection() {
            this.closeContextMenu();
            this.selected = null;
            this.actionItem = {};
        },

        selectItem(key) {
            this.closeContextMenu();
            this.selected = key;
        },

        openContextMenu(event) {
            const item = event.target.closest('[data-directory-item]');
            if (!item || !this.$el.contains(item)) {
                this.closeContextMenu();
                return;
            }
            event.preventDefault();
            this.selected = item.dataset.directoryKey;
            this.contextItem = item.matches('[tabindex]') ? item : item.querySelector('a, [tabindex]');
            this.actionItem = JSON.parse(item.dataset.directoryItem);
            const bounds = item.getBoundingClientRect();
            const x = event.type === 'keydown' ? bounds.left : event.clientX;
            const y = event.type === 'keydown' ? bounds.bottom : event.clientY;
            this.contextMenuOpen = true;
            this.$nextTick(() => {
                if (!this.contextMenuOpen) return;
                const menu = document.getElementById('dnd-directory-item-menu');
                if (!menu) return;
                const maxX = document.documentElement.clientWidth - menu.offsetWidth - 8;
                const maxY = document.documentElement.clientHeight - menu.offsetHeight - 8;
                menu.style.left = Math.max(8, Math.min(x, maxX)) + 'px';
                menu.style.top = Math.max(8, Math.min(y, maxY)) + 'px';
                [...menu.querySelectorAll('button')].find(button => button.getClientRects().length)?.focus({ preventScroll: true });
            });
        },

        closeContextMenu(restoreFocus = false) {
            if (restoreFocus) this.contextItem?.focus({ preventScroll: true });
            this.contextMenuOpen = false;
            this.contextItem = null;
        },

        showItemDialog(action) {
            this.newTitle = this.actionItem.title;
            this.closeContextMenu(true);
            const dialog = document.getElementById('storage-' + action);
            if (action === 'delete') dialog.querySelector('form').reset();
            if (action === 'replace') {
                dialog.querySelector('form').reset();
                this.replacementFile = '';
                this.replacementConfirmed = false;
            }
            this.$nextTick(() => dialog.showModal());
        },

        get canPrintUploadedFile() {
            return ['pdf', 'image'].includes(this.uploadedFilePreview.kind);
        },

        openPreview(file) {
            const name = file.file_name;
            const mime = file.mime_type || '';
            let kind = 'other';
            if (mime === 'application/pdf' || /\.pdf$/i.test(name)) {
                kind = 'pdf';
            } else if (/^image\/(png|jpeg)$/.test(mime) || /\.(png|jpe?g)$/i.test(name)) {
                kind = 'image';
            }

            this.uploadedFilePreview = {
                title: file.title,
                name,
                kind,
                url: file.preview_url,
                downloadUrl: file.download_url,
            };
            document.getElementById('uploadedFilePreviewDialog').showModal();
        },

        closeUploadedFileModal() {
            document.getElementById('uploadedFilePreviewDialog').close();
            this.uploadedFilePreview = {};
        },

        printUploadedFile,

        downloadUploadedFile() {
            if (this.uploadedFilePreview.downloadUrl) {
                window.location.assign(this.uploadedFilePreview.downloadUrl);
            }
        },
    }));

    const MAX_PRESET_FILE_BYTES = 10 * 1024 * 1024;
    const isAllowedImage = (file) => file.type
        ? /^image\/(jpeg|png)$/i.test(file.type)
        : /\.(jpe?g|png)$/i.test(file.name);
    const isAllowedPdf = (file) => file.type
        ? file.type === 'application/pdf'
        : /\.pdf$/i.test(file.name);

    Alpine.data('ltoPresetModal', (storeUrl, initial = {}) => ({
        mode: initial.mode === 'edit' && initial.preset ? 'edit' : 'create',
        storeUrl,
        formAction: initial.mode === 'edit' && initial.preset?.update_url ? initial.preset.update_url : storeUrl,
        editingPresetId: initial.mode === 'edit' && initial.preset ? initial.preset.id : null,
        presetName: initial.name || '',
        designation: initial.designation || '',
        residentialAddress: initial.residentialAddress || '',
        existingCertificate: initial.mode === 'edit' ? (initial.preset?.secretary_certificate || null) : null,
        removeCertificate: Boolean(initial.removeCertificate),
        stagedCertificate: null,
        existingIds: initial.mode === 'edit' && Array.isArray(initial.preset?.id_documents) ? initial.preset.id_documents : [],
        removedIdKeys: Array.isArray(initial.removedIdKeys) ? initial.removedIdKeys : [],
        stagedIds: [],
        clientError: '',
        deleteTarget: null,
        pendingRemoveDoc: null,

        requestRemovePresetDoc(fileName, label, onConfirm) {
            this.pendingRemoveDoc = { fileName, label, onConfirm };
            document.getElementById('lto-preset-remove-doc-modal')?.showModal();
        },

        cancelRemovePresetDoc() {
            this.pendingRemoveDoc = null;
            document.getElementById('lto-preset-remove-doc-modal')?.close();
        },

        confirmRemovePresetDoc() {
            const action = this.pendingRemoveDoc?.onConfirm;
            this.pendingRemoveDoc = null;
            document.getElementById('lto-preset-remove-doc-modal')?.close();
            action?.();
        },

        revokeStagedUrls() {
            this.stagedIds.forEach(item => { if (item.objectUrl) URL.revokeObjectURL(item.objectUrl); });
            if (this.stagedCertificate?.objectUrl) URL.revokeObjectURL(this.stagedCertificate.objectUrl);
        },

        openCreate() {
            this.revokeStagedUrls();
            this.mode = 'create';
            this.formAction = this.storeUrl;
            this.editingPresetId = null;
            this.presetName = '';
            this.designation = '';
            this.residentialAddress = '';
            this.existingCertificate = null;
            this.removeCertificate = false;
            this.stagedCertificate = null;
            this.existingIds = [];
            this.removedIdKeys = [];
            this.stagedIds = [];
            this.clientError = '';
            this.syncFileInputs();
            document.getElementById('lto-preset-modal')?.showModal();
        },

        openEdit(preset) {
            this.revokeStagedUrls();
            this.mode = 'edit';
            this.formAction = preset.update_url;
            this.editingPresetId = preset.id ?? null;
            this.presetName = preset.name || '';
            this.designation = preset.designation || '';
            this.residentialAddress = preset.residential_address || '';
            this.existingCertificate = preset.secretary_certificate || null;
            this.removeCertificate = false;
            this.stagedCertificate = null;
            this.existingIds = Array.isArray(preset.id_documents) ? preset.id_documents : [];
            this.removedIdKeys = [];
            this.stagedIds = [];
            this.clientError = '';
            this.syncFileInputs();
            document.getElementById('lto-preset-modal')?.showModal();
        },

        openDelete(preset) {
            this.deleteTarget = preset;
            document.getElementById('lto-preset-delete-modal')?.showModal();
        },

        formatSize(bytes) {
            if (!bytes) return '';
            if (bytes >= 1048576) return (bytes / 1048576).toFixed(1) + ' MB';
            if (bytes >= 1024) return Math.round(bytes / 1024) + ' KB';
            return bytes + ' B';
        },

        activeExistingIdCount() {
            return this.existingIds.filter(doc => !this.removedIdKeys.includes(doc.id)).length;
        },

        totalIdCount() {
            return this.activeExistingIdCount() + this.stagedIds.length;
        },

        triggerAddIds() {
            const picker = this.$refs.idPicker;
            if (picker) {
                picker.value = '';
                picker.click();
            }
        },

        handleIdPick(event) {
            const files = Array.from(event.target.files || []);
            this.clientError = '';
            for (const file of files) {
                if (this.totalIdCount() >= 10) {
                    this.clientError = 'You can attach up to 10 ID documents per preset.';
                    break;
                }
                const isImage = isAllowedImage(file);
                const isPdf = isAllowedPdf(file);
                if (!isImage && !isPdf) {
                    this.clientError = 'Only PDF, JPG, and PNG files are accepted.';
                    continue;
                }
                if (file.size > MAX_PRESET_FILE_BYTES) {
                    this.clientError = 'Each ID document must be 10 MB or smaller.';
                    continue;
                }
                this.stagedIds.push({
                    uid: `${Date.now()}-${Math.random().toString(36).slice(2)}`,
                    file,
                    name: file.name,
                    sizeLabel: this.formatSize(file.size),
                    isImage,
                    isPdf,
                    objectUrl: isImage ? URL.createObjectURL(file) : null,
                });
            }
            this.syncFileInputs();
        },

        removeStagedId(uid) {
            const idx = this.stagedIds.findIndex(item => item.uid === uid);
            if (idx === -1) return;
            const [removed] = this.stagedIds.splice(idx, 1);
            if (removed?.objectUrl) URL.revokeObjectURL(removed.objectUrl);
            this.syncFileInputs();
        },

        toggleRemoveExistingId(docId) {
            if (this.removedIdKeys.includes(docId)) {
                this.removedIdKeys = this.removedIdKeys.filter(id => id !== docId);
            } else {
                this.removedIdKeys = [...this.removedIdKeys, docId];
            }
            this.clientError = '';
        },

        triggerCertificatePick() {
            const picker = this.$refs.certPicker;
            if (picker) {
                picker.value = '';
                picker.click();
            }
        },

        handleCertificatePick(event) {
            const file = (event.target.files || [])[0];
            if (!file) return;
            this.clientError = '';
            const isImage = isAllowedImage(file);
            const isPdf = isAllowedPdf(file);
            if (!isImage && !isPdf) {
                this.clientError = 'Secretary Certificate must be a PDF, JPG, or PNG file.';
                return;
            }
            if (file.size > MAX_PRESET_FILE_BYTES) {
                this.clientError = 'Secretary Certificate must be 10 MB or smaller.';
                return;
            }
            if (this.stagedCertificate?.objectUrl) URL.revokeObjectURL(this.stagedCertificate.objectUrl);
            this.stagedCertificate = {
                file,
                name: file.name,
                sizeLabel: this.formatSize(file.size),
                isImage,
                isPdf,
                objectUrl: isImage ? URL.createObjectURL(file) : null,
            };
            this.removeCertificate = false;
            this.syncFileInputs();
        },

        clearStagedCertificate() {
            if (this.stagedCertificate?.objectUrl) URL.revokeObjectURL(this.stagedCertificate.objectUrl);
            this.stagedCertificate = null;
            this.syncFileInputs();
        },

        syncFileInputs() {
            if (this.$refs.idSubmitInput && typeof DataTransfer !== 'undefined') {
                const dt = new DataTransfer();
                this.stagedIds.forEach(item => dt.items.add(item.file));
                this.$refs.idSubmitInput.files = dt.files;
            }
            if (this.$refs.certSubmitInput && typeof DataTransfer !== 'undefined') {
                const dt = new DataTransfer();
                if (this.stagedCertificate?.file) dt.items.add(this.stagedCertificate.file);
                this.$refs.certSubmitInput.files = dt.files;
            }
        },

        handleSubmit(event) {
            this.clientError = '';
            if (this.totalIdCount() < 1) {
                event.preventDefault();
                this.clientError = 'Upload at least one ID document (PDF, JPG, or PNG).';
                return;
            }
            this.syncFileInputs();
        },
    }));
}
