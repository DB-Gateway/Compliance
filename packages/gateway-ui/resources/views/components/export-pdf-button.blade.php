@props(['href', 'reference' => null, 'previewUrl' => null, 'previewName' => null, 'previewId' => 'uploadedFilePreviewDialog'])

<x-gateway-ui::export-button
    :href="$href"
    title="Export PDF"
    :aria-label="$reference ? 'Export PDF for '.$reference : 'Export PDF'"
    :data-gateway-ui-preview="$previewUrl ? $previewId : null"
    :data-preview-url="$previewUrl"
    :data-preview-name="$previewUrl ? ($previewName ?? ($reference ? $reference.'.pdf' : 'Export.pdf')) : null"
    :data-preview-mime="$previewUrl ? 'application/pdf' : null"
    :data-download-url="$previewUrl ? $href : null"
    {{ $attributes }}
>
    PDF
</x-gateway-ui::export-button>
