@props(['id' => 'uploadedFilePreviewDialog'])

<x-gateway-ui::dialog
    :id="$id"
    size="xl"
    variant="info"
    class="gateway-ui-file-preview-dialog"
    :aria-labelledby="$id.'-title'"
    data-gateway-ui-file-preview
    {{ $attributes }}
>
    <x-slot:icon><x-gateway-ui::icon name="eye" width="19" height="19" /></x-slot:icon>
    <x-slot:header>
        <div class="gateway-ui-preview-header-row">
            <div class="gateway-ui-preview-header-copy">
                <span class="gateway-ui-dialog-eyebrow gateway-ui-dialog-eyebrow-info" data-preview-title>Uploaded File</span>
                <h2 id="{{ $id }}-title" class="gateway-ui-dialog-title gateway-ui-preview-header-filename" data-preview-filename>Uploaded File</h2>
            </div>
            <span class="gateway-ui-preview-header-size" data-preview-size hidden></span>
        </div>
    </x-slot:header>

    <div class="gateway-ui-file-preview-shell">
        {{ $slot }}
        <div class="gateway-ui-file-preview-stage">
            <iframe class="gateway-ui-file-preview-frame" data-preview-frame title="PDF preview" hidden></iframe>
            <div class="gateway-ui-file-preview-image-wrap" data-preview-image-wrap hidden>
                <img class="gateway-ui-file-preview-image" data-preview-image alt="">
            </div>
            <div class="gateway-ui-file-preview-fallback" data-preview-fallback hidden>
                <span class="gateway-ui-file-preview-fallback-icon">
                    <x-gateway-ui::icon name="file-text" width="28" height="28" />
                </span>
                <strong class="gateway-ui-file-preview-fallback-name" data-preview-fallback-name></strong>
                <p class="gateway-ui-file-preview-fallback-copy" data-preview-fallback-copy></p>
            </div>
        </div>
        <p class="gateway-ui-field-error" data-preview-print-error role="status" hidden></p>
    </div>

    <x-slot:footer>
        <x-gateway-ui::button type="button" variant="secondary" data-gateway-ui-dialog-close>Cancel</x-gateway-ui::button>
        <x-gateway-ui::button type="button" variant="secondary" data-preview-print disabled>
            <x-slot:icon><x-gateway-ui::icon name="printer" width="15" height="15" /></x-slot:icon>
            Print
        </x-gateway-ui::button>
        <x-gateway-ui::button type="button" data-preview-download disabled>
            <x-slot:icon><x-gateway-ui::icon name="download" width="15" height="15" /></x-slot:icon>
            Download
        </x-gateway-ui::button>
    </x-slot:footer>
</x-gateway-ui::dialog>
