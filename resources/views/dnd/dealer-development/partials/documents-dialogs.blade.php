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
                <div><strong>Applying Company:</strong> <span x-text="companyName"></span></div>
                <a :href="previewDoc.download_url + '?preview=1'" target="_blank" rel="noopener">Open original file</a>
                <a :href="previewDoc.download_url">Download file</a>
            </div>
        </div>
    </template>

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" data-dialog-close>
            Close
        </x-ui.button>
    </x-slot:footer>
</x-ui.dialog>

<x-ui.file-preview-dialog />
