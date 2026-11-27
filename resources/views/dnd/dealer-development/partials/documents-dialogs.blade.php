{{-- Secretary's Certificate Word Template Dialog --}}
<x-ui.dialog
    id="secCertDraftDialog"
    eyebrow="SECRETARY CERTIFICATE TEMPLATE"
    title="Secretary’s Certificate Draft"
    description="Pre-filled from the applying company and authorized signatory name. Export for external signing and notarization, then upload the executed copy in Part B."
    size="lg"
    variant="info"
>
    <x-slot:icon>
        <x-icons.scroll-text width="19" height="19" />
    </x-slot:icon>

    <div class="dd-template-preview">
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
    eyebrow="CORPORATE REPOSITORY"
    title="Verified Corporate Document"
    description="Read-only preview of the active document synced from the Gateway Corporate Repository."
    size="md"
    variant="info"
>
    <x-slot:icon>
        <x-icons.file-text width="19" height="19" />
    </x-slot:icon>

    <template x-if="previewDoc">
        <div style="display: grid; gap: 10px;">
            <div>
                <strong style="display: block; color: var(--ui-ink-strong); font-size: 14px;" x-text="previewDoc.title"></strong>
                <span style="color: var(--ui-ink-muted); font-size: 12px;" x-text="previewDoc.subtitle"></span>
            </div>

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
