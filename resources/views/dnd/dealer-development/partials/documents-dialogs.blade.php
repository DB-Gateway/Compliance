{{-- Secretary Certificate Template Preview --}}
<x-ui.dialog
    id="secCertDraftDialog"
    size="xl"
    variant="info"
    class="dd-file-preview-dialog"
    aria-labelledby="secCertDraftDialog-title"
>
    <x-slot:icon>
        <x-icons.scroll-text width="19" height="19" />
    </x-slot:icon>

    <x-slot:header>
        <div class="dd-preview-header-row">
            <div class="dd-preview-header-copy">
                <h2 id="secCertDraftDialog-title" class="ui-dialog-title dd-preview-header-filename">{{ $secretaryCertificateFilename }}</h2>
            </div>
            <span class="dd-preview-header-size">PDF Template</span>
        </div>
    </x-slot:header>

    <div class="dd-template-preview" x-ref="secretaryCertificateTemplate">
        <h3>Secretary’s Certificate</h3>
        <p style="margin: 0 0 10px;">
            I, the duly elected and qualified Corporate Secretary of
            <strong x-text="companyName || '[Applying Company]'"></strong>,
            a corporation duly organized and existing under Philippine laws, do hereby certify that at a duly constituted meeting of the Board of Directors, the following resolution was approved:
        </p>
        <p style="margin: 0 0 10px;">
            <em>
                “RESOLVED, that <strong x-text="documents.secretary_certificate.signatory_name || '[Authorized Signatory Name]'"></strong>
                be, and is hereby authorized to sign, execute, and deliver all dealership application documents, business plans, and agreements on behalf of
                <strong x-text="companyName || '[Applying Company]'"></strong>
                for the proposed dealership outlet <strong x-text="dealerName || '[Proposed Dealer Name]'"></strong>.”
            </em>
        </p>
    </div>

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" data-dialog-close>
            Close
        </x-ui.button>
    </x-slot:footer>
</x-ui.dialog>

{{-- Corporate Repository Document Preview Dialog --}}
<x-ui.dialog
    id="corporateDocPreviewDialog"
    size="xl"
    variant="info"
    class="dd-file-preview-dialog"
    aria-labelledby="corporateDocPreviewDialog-title"
>
    <x-slot:icon>
        <x-icons.file-text width="19" height="19" />
    </x-slot:icon>

    <x-slot:header>
        <div class="dd-preview-header-row">
            <div class="dd-preview-header-copy">
                <span
                    class="ui-dialog-eyebrow ui-dialog-eyebrow-info"
                    x-text="previewDoc?.title || 'Verified Corporate Document'"
                >Verified Corporate Document</span>
                <h2
                    id="corporateDocPreviewDialog-title"
                    class="ui-dialog-title dd-preview-header-filename"
                    x-text="previewDoc?.file_name || 'Corporate Document'"
                >Corporate Document</h2>
            </div>
            <span
                class="dd-preview-header-size"
                x-show="previewDoc?.file_size || previewDoc?.subtitle"
                x-text="previewDoc?.file_size || previewDoc?.subtitle"
                x-cloak
            ></span>
        </div>
    </x-slot:header>

    <template x-if="previewDoc">
        <div style="display: grid; gap: 10px;">
            <div style="padding: 12px 14px; border: 1px solid var(--ui-border); border-radius: 8px; background: var(--ui-surface-subtle); font-size: 12.5px; display: grid; gap: 6px;">
                <div><strong>File:</strong> <span x-text="previewDoc.file_name"></span></div>
                <div><strong>Maintained By:</strong> <span x-text="previewDoc.owner"></span></div>
                <div><strong>Last Updated:</strong> <span x-text="previewDoc.updated_at"></span></div>
                <div><strong>Applying Company:</strong> <span x-text="companyName || 'Gateway Corporate Entity'"></span></div>
            </div>
        </div>
    </template>

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" data-dialog-close>
            Close
        </x-ui.button>
    </x-slot:footer>
</x-ui.dialog>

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
