(() => {
    'use strict';

    const fileSelections = new WeakMap();
    const dialogOpeners = new WeakMap();
    const previews = new WeakMap();
    const toastTimers = new WeakMap();

    const parts = (root, names, prefix) => Object.fromEntries(
        names.map((name) => [name, root.querySelector(`[data-${prefix}-${name}]`)])
    );

    function fileUrl(value) {
        if (!value) return null;

        try {
            const url = new URL(value, document.baseURI);
            return ['https:', 'http:', 'blob:'].includes(url.protocol) ? url.href : null;
        } catch {
            return null;
        }
    }

    function openDialog(dialog, opener) {
        if (dialog.open) return;
        dialogOpeners.set(dialog, opener);
        dialog.showModal();
    }

    function showPreview(trigger, file, opener = trigger) {
        const dialogId = trigger.dataset.gatewayUiPreview || 'uploadedFilePreviewDialog';
        const dialog = document.getElementById(dialogId);
        if (!dialog?.matches('dialog[data-gateway-ui-file-preview]')) return false;

        const fields = parts(dialog, [
            'title', 'filename', 'size', 'frame', 'image-wrap', 'image', 'fallback', 'fallback-name',
            'fallback-copy', 'print', 'download', 'print-error',
        ], 'preview');
        const metadata = trigger.dataset;
        const name = file?.name || metadata.previewName || 'Uploaded File';
        const title = metadata.previewTitle || 'Uploaded File';
        const mime = (file?.type || metadata.previewMime || '').toLowerCase();
        const byExtension = !mime || mime === 'application/octet-stream';
        const isPdf = mime === 'application/pdf' || (byExtension && /\.pdf$/i.test(name));
        const isImage = mime.startsWith('image/') || (byExtension && /\.(?:avif|gif|jpe?g|png|webp|bmp|svg|ico)$/i.test(name));
        const kind = isPdf ? 'pdf' : isImage ? 'image' : 'other';

        const oldPreview = previews.get(dialog);
        if (oldPreview?.objectUrl) URL.revokeObjectURL(oldPreview.objectUrl);

        const objectUrl = file ? URL.createObjectURL(file) : null;
        const url = objectUrl || fileUrl(metadata.previewUrl);
        const downloadUrl = objectUrl || fileUrl(metadata.downloadUrl) || url;
        const size = file ? formatSize(file.size) : metadata.previewSize;
        previews.set(dialog, { objectUrl, url, downloadUrl, kind, name });

        fields.title.textContent = title;
        fields.filename.textContent = name;
        fields.size.textContent = size || '';
        fields.size.hidden = !size;
        fields.frame.title = name;
        fields.image.alt = name;
        fields['print-error'].hidden = true;
        fields.download.disabled = !downloadUrl;
        fields.print.disabled = !url || kind === 'other';
        fields.frame.hidden = !url || kind !== 'pdf';
        fields['image-wrap'].hidden = !url || kind !== 'image';
        fields.fallback.hidden = Boolean(url && kind !== 'other');
        fields['fallback-name'].textContent = name;
        fields['fallback-copy'].textContent = url
            ? 'Browser preview is not available for this file format. Use Download to open it locally.'
            : downloadUrl ? 'Use Download to open this file locally.' : 'This file is unavailable for preview.';
        fields.image.onerror = () => {
            fields['image-wrap'].hidden = true;
            fields.fallback.hidden = false;
            fields.print.disabled = true;
            fields['fallback-copy'].textContent = downloadUrl
                ? 'The image could not be loaded. Use Download to open it locally.'
                : 'The image could not be loaded.';
        };

        if (!fields.frame.hidden) fields.frame.src = url;
        else fields.frame.removeAttribute('src');
        if (!fields['image-wrap'].hidden) fields.image.src = url;
        else fields.image.removeAttribute('src');

        openDialog(dialog, opener);
        return true;
    }

    function formatSize(bytes) {
        if (bytes < 1024) return `${bytes} B`;
        if (bytes < 1024 ** 2) return `${(bytes / 1024).toFixed(1)} KB`;
        return `${(bytes / (1024 ** 2)).toFixed(1)} MB`;
    }

    function printPreview(dialog) {
        const preview = previews.get(dialog);
        if (!preview?.url) return;

        if (preview.kind === 'pdf') {
            try {
                dialog.querySelector('[data-preview-frame]').contentWindow.print();
            } catch {
                window.open(preview.url, '_blank', 'noopener');
            }
            return;
        }

        if (preview.kind !== 'image') return;
        const printFrame = document.createElement('iframe');
        printFrame.title = 'Print image';
        printFrame.className = 'gateway-ui-print-image-frame';
        printFrame.setAttribute('aria-hidden', 'true');
        printFrame.tabIndex = -1;
        dialog.append(printFrame);

        const printDocument = printFrame.contentDocument;
        if (!printDocument) {
            printFrame.remove();
            return;
        }

        const image = printDocument.createElement('img');
        const printWindow = printFrame.contentWindow;
        const removeFrame = () => printFrame.remove();
        printDocument.title = preview.name;
        printDocument.body.style.cssText = 'margin:0;display:grid;place-items:center';
        image.style.cssText = 'max-width:100%;max-height:100vh;object-fit:contain';
        image.alt = preview.name;
        image.addEventListener('load', () => {
            printWindow.addEventListener('afterprint', removeFrame, { once: true });
            printWindow.print();
        }, { once: true });
        image.addEventListener('error', () => {
            const error = dialog.querySelector('[data-preview-print-error]');
            error.textContent = 'The image could not be loaded for printing.';
            error.hidden = false;
            removeFrame();
        }, { once: true });
        printDocument.body.append(image);
        image.src = preview.url;
    }

    function downloadPreview(dialog) {
        const preview = previews.get(dialog);
        if (!preview?.downloadUrl) return;

        const link = document.createElement('a');
        link.href = preview.downloadUrl;
        link.download = preview.name;
        link.rel = 'noopener';
        if (new URL(preview.downloadUrl).origin !== location.origin) link.target = '_blank';
        dialog.append(link);
        link.click();
        link.remove();
    }

    function renderUpload(upload) {
        const fields = parts(upload, ['input', 'empty', 'attached', 'preview', 'name', 'compact-name', 'remove', 'remove-saved', 'view'], 'upload');
        const selected = fileSelections.get(fields.input);
        const hasSavedFile = Boolean(upload.dataset.uploadSavedName) && fields['remove-saved']?.value !== '1';
        const filename = selected?.name || (hasSavedFile ? upload.dataset.uploadSavedName : '');
        const { uploadSavedUrl, uploadSavedMime, uploadSavedDownload } = upload.dataset;

        fields.empty.hidden = Boolean(filename);
        fields.attached.hidden = !filename;
        fields.input.required = upload.dataset.uploadRequired === 'true' && !hasSavedFile;
        fields.input.tabIndex = filename ? -1 : 0;
        fields.name.textContent = filename;
        fields.name.title = filename;
        fields.preview.title = filename;
        fields.preview.disabled = !selected && !uploadSavedUrl && !uploadSavedDownload;
        fields.preview.dataset.previewName = filename;
        fields.preview.dataset.previewUrl = selected || !hasSavedFile ? '' : uploadSavedUrl;
        fields.preview.dataset.downloadUrl = selected || !hasSavedFile ? '' : uploadSavedDownload;
        fields.preview.dataset.previewMime = selected || !hasSavedFile ? '' : uploadSavedMime;

        if (fields.view) fields.view.disabled = fields.preview.disabled;
        if (fields.remove) fields.remove.hidden = !selected && !fields['remove-saved'];
        if (fields['compact-name']) {
            fields['compact-name'].hidden = !filename;
            fields['compact-name'].textContent = filename;
            fields['compact-name'].title = filename;
        }
    }

    function uploadError(input, message) {
        const error = input.closest('[data-gateway-ui-upload]').querySelector('[data-upload-error]');
        error.textContent = message;
        error.hidden = !message;
        if (message) input.setAttribute('aria-invalid', 'true');
        else input.removeAttribute('aria-invalid');
        input.setCustomValidity(message);
    }

    function matchesAccept(file, accept) {
        const formats = accept.toLowerCase().split(',').map((format) => format.trim()).filter(Boolean);
        if (!formats.length) return true;

        const name = file.name.toLowerCase();
        const mime = file.type.toLowerCase();
        return formats.some((format) => {
            if (format.startsWith('.')) return name.endsWith(format);
            if (format.endsWith('/*')) return mime.startsWith(format.slice(0, -1));
            return mime === format;
        });
    }

    function updateUpload(input) {
        const file = input.files[0];
        if (!file) return;

        const upload = input.closest('[data-gateway-ui-upload]');
        const maxBytes = Number(upload.dataset.uploadMaxBytes);
        let message = '';
        if (!matchesAccept(file, input.accept)) message = 'Choose a file in one of the accepted formats.';
        else if (maxBytes && file.size > maxBytes) message = `Choose a file no larger than ${formatSize(maxBytes)}.`;

        uploadError(input, message);
        if (message) {
            const earlierFile = fileSelections.get(input);
            input.value = '';
            if (earlierFile) {
                const files = new DataTransfer();
                files.items.add(earlierFile);
                input.files = files.files;
            }
            return;
        }

        fileSelections.set(input, file);
        const removeSaved = upload.querySelector('[data-upload-remove-saved]');
        if (removeSaved) removeSaved.value = '0';
        renderUpload(upload);
        if (document.activeElement === input) upload.querySelector('[data-upload-preview]').focus();
    }

    function removeUpload(upload) {
        const input = upload.querySelector('[data-upload-input]');
        if (!fileSelections.delete(input)) {
            const removeSaved = upload.querySelector('[data-upload-remove-saved]');
            if (removeSaved) removeSaved.value = '1';
        }
        input.value = '';
        uploadError(input, '');
        renderUpload(upload);
        const visibleControl = input.tabIndex === -1 ? upload.querySelector('[data-upload-replace]') : input;
        visibleControl?.focus();
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function dismissToast(toast) {
        const state = toastTimers.get(toast);
        const shouldRestoreFocus = toast.contains(document.activeElement);
        const nextControl = toast.nextElementSibling?.querySelector('[data-toast-dismiss]')
            || toast.previousElementSibling?.querySelector('[data-toast-dismiss]');
        clearTimeout(state?.pending);
        toast.remove();
        if (shouldRestoreFocus) {
            const focusTarget = state?.opener?.isConnected && state.opener.matches(':not(:disabled)')
                ? state.opener
                : nextControl;
            if (focusTarget?.isConnected) focusTarget.focus();
        }
    }

    function startToast(toast, opener) {
        if (toastTimers.has(toast)) return;
        const duration = Number(toast.dataset.toastDuration || 4500);
        const pending = duration > 0 ? setTimeout(() => dismissToast(toast), duration) : null;
        toastTimers.set(toast, { opener, pending });
    }

    function showToast({ title, message, variant, duration, stackId }, opener) {
        const stack = stackId ? document.getElementById(stackId) : document.querySelector('[data-gateway-ui-toast-stack]');
        const template = stack?.querySelector('template[data-gateway-ui-toast-template]');
        if (!template) return;

        const toast = template.content.firstElementChild.cloneNode(true);
        toast.querySelector('[data-toast-card-title]').textContent = title || '';
        toast.querySelector('[data-toast-card-message]').textContent = message || '';
        toast.classList.toggle('is-info', variant === 'info');
        toast.classList.toggle('is-warning', variant === 'warning');
        if (duration != null) toast.dataset.toastDuration = duration;
        stack.append(toast);
        startToast(toast, opener);
    }

    document.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof Element) || event.defaultPrevented) return;

        const importTrigger = target.closest('[data-gateway-ui-import]');
        if (importTrigger) {
            const input = document.getElementById(importTrigger.dataset.gatewayUiImport);
            if (input?.matches('input[type="file"]:not(:disabled)')) input.click();
            return;
        }

        const upload = target.closest('[data-gateway-ui-upload]');
        if (upload) {
            const input = upload.querySelector('[data-upload-input]');
            if (target.closest('[data-upload-replace]')) {
                input?.click();
                return;
            }
            if (target.closest('[data-upload-remove]')) {
                removeUpload(upload);
                return;
            }
            if (target.closest('[data-upload-view]')) {
                const trigger = upload.querySelector('[data-upload-preview]');
                showPreview(trigger, fileSelections.get(input), target.closest('[data-upload-view]'));
                return;
            }
        }

        const previewTrigger = target.closest('[data-gateway-ui-preview]');
        if (previewTrigger && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
            const localFile = upload ? fileSelections.get(upload.querySelector('[data-upload-input]')) : null;
            if (showPreview(previewTrigger, localFile)) event.preventDefault();
            return;
        }

        const dialogTrigger = target.closest('[data-gateway-ui-dialog-open]');
        if (dialogTrigger) {
            const dialog = document.getElementById(dialogTrigger.dataset.gatewayUiDialogOpen);
            if (dialog?.matches('dialog[data-gateway-ui-dialog]')) {
                event.preventDefault();
                openDialog(dialog, dialogTrigger);
            }
            return;
        }

        const dialog = target.closest('dialog[data-gateway-ui-dialog]');
        if (dialog) {
            if (target.closest('[data-gateway-ui-dialog-close]')) dialog.close();
            if (target.closest('[data-preview-print]')) printPreview(dialog);
            if (target.closest('[data-preview-download]')) downloadPreview(dialog);
            if (target === dialog && dialog.hasAttribute('data-gateway-ui-dialog-dismissible')) {
                const { left, top, right, bottom } = dialog.getBoundingClientRect();
                if (event.clientX < left || event.clientX > right || event.clientY < top || event.clientY > bottom) {
                    dialog.close();
                }
            }
        }

        const toastTrigger = target.closest('[data-gateway-ui-toast]');
        if (toastTrigger) {
            showToast({
                title: toastTrigger.dataset.toastTitle,
                message: toastTrigger.dataset.toastMessage,
                variant: toastTrigger.dataset.toastVariant,
                duration: toastTrigger.dataset.toastDuration,
                stackId: toastTrigger.dataset.gatewayUiToast,
            }, toastTrigger);
        }
        const toastDismiss = target.closest('[data-toast-dismiss]');
        if (toastDismiss) dismissToast(toastDismiss.closest('[data-gateway-ui-toast-card]'));
    });

    document.addEventListener('close', (event) => {
        const dialog = event.target;
        if (!dialog.matches?.('dialog[data-gateway-ui-dialog]')) return;

        const preview = previews.get(dialog);
        if (preview) {
            dialog.querySelector('[data-preview-frame]').removeAttribute('src');
            dialog.querySelector('[data-preview-image]').removeAttribute('src');
            dialog.querySelectorAll('.gateway-ui-print-image-frame').forEach((frame) => frame.remove());
            if (preview.objectUrl) URL.revokeObjectURL(preview.objectUrl);
            previews.delete(dialog);
        }
        const opener = dialogOpeners.get(dialog);
        if (opener?.isConnected) opener.focus();
        dialogOpeners.delete(dialog);
    }, true);

    document.addEventListener('cancel', (event) => {
        if (event.target.matches?.('dialog[data-gateway-ui-dialog]:not([data-gateway-ui-dialog-dismissible])')) {
            event.preventDefault();
        }
    }, true);

    document.addEventListener('change', ({ target }) => {
        if (target.matches?.('[data-upload-input]')) updateUpload(target);
    }, true);

    document.addEventListener('reset', (event) => {
        queueMicrotask(() => {
            if (event.defaultPrevented) return;
            event.target.querySelectorAll('[data-upload-input]').forEach((input) => {
                fileSelections.delete(input);
                uploadError(input, '');
                renderUpload(input.closest('[data-gateway-ui-upload]'));
            });
        });
    });

    document.addEventListener('dragover', (event) => {
        const upload = event.target.closest?.('[data-gateway-ui-upload]:has([data-upload-input]:not(:disabled))');
        if (!upload || !event.dataTransfer?.types.includes('Files')) return;

        event.preventDefault();
        event.dataTransfer.dropEffect = 'copy';
        upload.classList.add('is-dragging');
    });

    document.addEventListener('dragleave', (event) => {
        const upload = event.target.closest?.('[data-gateway-ui-upload].is-dragging');
        if (upload && !upload.contains(event.relatedTarget)) upload.classList.remove('is-dragging');
    });

    document.addEventListener('drop', (event) => {
        const upload = event.target.closest?.('[data-gateway-ui-upload]');
        const input = upload?.querySelector('[data-upload-input]:not(:disabled)');
        if (!input || !event.dataTransfer?.files.length) return;

        event.preventDefault();
        upload.classList.remove('is-dragging');
        const files = new DataTransfer();
        files.items.add(event.dataTransfer.files[0]);
        input.files = files.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    });

    document.addEventListener('gateway-ui:toast', (event) => {
        if (event.detail) showToast(event.detail, event.detail.opener);
    });

    document.querySelectorAll('dialog[data-gateway-ui-dialog-auto-open]').forEach((dialog) => openDialog(dialog, null));
    document.querySelectorAll('[data-gateway-ui-toast-card]').forEach((toast) => startToast(toast, null));
})();
