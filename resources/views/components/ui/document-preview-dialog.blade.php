@props([
    'id' => 'viewCurrentFileDialog',
    'previewOnly' => false,
    'eventName' => 'company-document-preview',
    'referenceLabel' => 'Permit #',
])

<div x-data="companyDocumentPreview" {{ '@' . $eventName }}.window="openPreview($event.detail)">
    <x-ui.dialog
        :id="$id"
        size="xl"
        variant="info"
        class="ui-file-preview-dialog dd-file-preview-dialog"
        aria-labelledby="{{ $id }}-title"
        @close="closePreview()"
    >
        <x-slot:icon>
            <x-icons.eye width="19" height="19" />
        </x-slot:icon>

        <x-slot:header>
            <div class="ui-preview-header-row">
                <div class="ui-preview-header-copy">
                    <span class="ui-dialog-eyebrow ui-dialog-eyebrow-info">
                        <span x-text="uploadedFilePreview.title || 'Document Preview'">Document Preview</span>
                        <template x-if="uploadedFilePreview.referenceNumber">
                            <span x-text="' · {{ $referenceLabel }}: ' + uploadedFilePreview.referenceNumber"></span>
                        </template>
                    </span>
                    <h2
                        id="{{ $id }}-title"
                        class="ui-dialog-title ui-preview-header-filename"
                        x-text="uploadedFilePreview.name || 'Document Preview'"
                    >Document Preview</h2>
                </div>
            </div>
        </x-slot:header>

        <div class="ui-file-preview-shell">
            <div class="ui-file-preview-stage">
                <template x-if="uploadedFilePreview.url && uploadedFilePreview.kind === 'pdf'">
                    <iframe
                        x-ref="uploadedFileFrame"
                        :src="uploadedFilePreview.url"
                        :title="uploadedFilePreview.name || 'PDF Preview'"
                        class="ui-file-preview-frame"
                    ></iframe>
                </template>

                <template x-if="uploadedFilePreview.url && uploadedFilePreview.kind === 'image'">
                    <div class="ui-file-preview-image-wrap">
                        <img
                            :src="uploadedFilePreview.url"
                            :alt="uploadedFilePreview.name || 'Image Preview'"
                            class="ui-file-preview-image"
                        >
                    </div>
                </template>

                <template x-if="!uploadedFilePreview.url || uploadedFilePreview.kind === 'other'">
                    <div class="ui-file-preview-fallback">
                        <span class="ui-file-preview-fallback-icon" aria-hidden="true">
                            <x-icons.file-text width="28" height="28" />
                        </span>
                        <strong class="ui-file-preview-fallback-name" x-text="uploadedFilePreview.name"></strong>
                        <p class="ui-file-preview-fallback-copy" x-show="uploadedFilePreview.url && uploadedFilePreview.kind === 'other'">
                            Browser preview is not available for this file format. Use Download to open it locally.
                        </p>
                        <p class="ui-file-preview-fallback-copy" x-show="!uploadedFilePreview.url">
                            Preview is not available for this file. Use Download to open it locally.
                        </p>
                    </div>
                </template>
            </div>
        </div>

        <x-slot:footer>
            <span class="mr-auto text-xs font-normal text-[var(--ui-ink-muted)]" x-show="uploadedFilePreview.sizeLabel" x-text="uploadedFilePreview.sizeLabel" x-cloak></span>
            <x-ui.button type="button" variant="secondary" data-dialog-close>{{ $previewOnly ? 'Close' : 'Cancel' }}</x-ui.button>
            @unless ($previewOnly)
                <x-ui.button type="button" variant="secondary" @click="printUploadedFile()" x-bind:disabled="!uploadedFilePreview.url">
                    <x-slot:icon><x-icons.printer width="15" height="15" /></x-slot:icon>
                    <span>Print</span>
                </x-ui.button>
                <x-ui.button type="button" variant="primary" @click="downloadUploadedFile()" x-bind:disabled="!uploadedFilePreview.url">
                    <x-slot:icon><x-icons.download width="15" height="15" /></x-slot:icon>
                    <span>Download</span>
                </x-ui.button>
            @endunless
        </x-slot:footer>
    </x-ui.dialog>
</div>
