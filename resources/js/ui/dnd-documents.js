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
}
