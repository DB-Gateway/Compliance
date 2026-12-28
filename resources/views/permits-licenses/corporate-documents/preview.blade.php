<div x-data="companyDocumentPreview" @company-document-preview.window="openPreview($event.detail)">
    <x-ui.dialog id="viewCurrentFileDialog" size="xl"
        aria-labelledby="viewCurrentFileDialog-title" aria-describedby="viewCurrentFileDialog-description"
        @close="closePreview()">
        <x-slot:header>
            <h2 id="viewCurrentFileDialog-title" class="ui-dialog-title break-words" x-text="uploadedFilePreview.name"></h2>
            <p id="viewCurrentFileDialog-description" class="ui-dialog-description">
                <span x-text="uploadedFilePreview.title"></span>
                <template x-if="uploadedFilePreview.referenceNumber">
                    <span class="ml-1.5 font-medium text-[var(--ui-ink)]" x-text="'· Permit #: ' + uploadedFilePreview.referenceNumber"></span>
                </template>
            </p>
        </x-slot:header>

        <div class="dr-preview-frame-wrap">
            <template x-if="uploadedFilePreview.kind === 'pdf'">
                <iframe x-ref="uploadedFileFrame" :src="uploadedFilePreview.url" :title="uploadedFilePreview.name" class="dr-pdf-frame"></iframe>
            </template>
            <template x-if="uploadedFilePreview.kind === 'image'">
                <img :src="uploadedFilePreview.url" :alt="uploadedFilePreview.name" class="dr-image-preview">
            </template>
        </div>

        <x-slot:footer>
            <span class="mr-auto text-xs font-normal text-[var(--ui-ink-muted)]" x-show="uploadedFilePreview.sizeLabel" x-text="uploadedFilePreview.sizeLabel" x-cloak></span>
            <x-ui.button type="button" variant="secondary" data-dialog-close>{{ ($previewOnly ?? false) ? 'Close' : 'Cancel' }}</x-ui.button>
            @unless ($previewOnly ?? false)
                <x-ui.button type="button" variant="secondary" @click="printUploadedFile()">
                    <x-slot:icon><x-icons.printer width="15" height="15" /></x-slot:icon>
                    Print
                </x-ui.button>
                <x-ui.button type="button" variant="primary" @click="downloadUploadedFile()">
                    <x-slot:icon><x-icons.download width="15" height="15" /></x-slot:icon>
                    Download
                </x-ui.button>
            @endunless
        </x-slot:footer>
    </x-ui.dialog>
</div>
