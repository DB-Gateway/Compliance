{{-- Uploaded File Preview Modal (Native Browser PDF Viewer + Print/Download/Cancel) --}}
<x-ui.dialog
    id="uploadedFilePreviewDialog"
    size="xl"
    variant="info"
    class="dd-file-preview-dialog"
    aria-labelledby="uploadedFilePreviewDialog-title"
>
    <x-slot:icon>
        <x-icons.eye width="19" height="19" />
    </x-slot:icon>

    <x-slot:header>
        <div class="dd-preview-header-row">
            <div class="dd-preview-header-copy">
                <span
                    class="ui-dialog-eyebrow ui-dialog-eyebrow-info"
                    x-text="uploadedFilePreview.title || 'Uploaded File'"
                >Uploaded File</span>
                <h2
                    id="uploadedFilePreviewDialog-title"
                    class="ui-dialog-title dd-preview-header-filename"
                    x-text="uploadedFilePreview.name || 'Uploaded File'"
                >Uploaded File</h2>
            </div>
            <span
                class="dd-preview-header-size"
                x-show="uploadedFilePreview.sizeLabel"
                x-text="uploadedFilePreview.sizeLabel"
                x-cloak
            ></span>
        </div>
    </x-slot:header>

    <div class="dd-file-preview-shell">
        {{ $slot }}
        <div class="dd-file-preview-stage">
            <template x-if="uploadedFilePreview.url && uploadedFilePreview.kind === 'pdf'">
                <iframe
                    x-ref="uploadedFileFrame"
                    :src="uploadedFilePreview.url"
                    :title="uploadedFilePreview.name || 'PDF Preview'"
                    class="dd-file-preview-frame"
                ></iframe>
            </template>

            <template x-if="uploadedFilePreview.url && uploadedFilePreview.kind === 'image'">
                <div class="dd-file-preview-image-wrap">
                    <img
                        :src="uploadedFilePreview.url"
                        :alt="uploadedFilePreview.name || 'Image Preview'"
                        class="dd-file-preview-image"
                    >
                </div>
            </template>

            <template x-if="!uploadedFilePreview.url || uploadedFilePreview.kind === 'other'">
                <div class="dd-file-preview-fallback">
                    <span class="dd-file-preview-fallback-icon" aria-hidden="true">
                        <x-icons.file-text width="28" height="28" />
                    </span>
                    <strong class="dd-file-preview-fallback-name" x-text="uploadedFilePreview.name"></strong>
                    <p class="dd-file-preview-fallback-copy" x-show="uploadedFilePreview.url && uploadedFilePreview.kind === 'other'">
                        Browser preview is not available for this file format. Use Download to open it locally.
                    </p>
                    <p class="dd-file-preview-fallback-copy" x-show="!uploadedFilePreview.url">
                        Live preview is available for files uploaded in this session. Re-upload the file to preview, print, or download it.
                    </p>
                </div>
            </template>
        </div>
    </div>

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" x-on:click="closeUploadedFileModal()">
            Cancel
        </x-ui.button>
        <x-ui.button
            type="button"
            variant="secondary"
            x-on:click="printUploadedFile()"
            x-bind:disabled="!canPrintUploadedFile"
        >
            <x-slot:icon><x-icons.printer width="15" height="15" /></x-slot:icon>
            <span>Print</span>
        </x-ui.button>
        <x-ui.button
            type="button"
            variant="primary"
            x-on:click="downloadUploadedFile()"
            x-bind:disabled="!uploadedFilePreview.url"
        >
            <x-slot:icon><x-icons.download width="15" height="15" /></x-slot:icon>
            <span>Download</span>
        </x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
