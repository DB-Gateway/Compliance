@props([
    'href',
    'reference' => null,
    'previewUrl' => null,
])

<x-ui.export-button
    :href="$href"
    title="Export PDF"
    :aria-label="filled($reference) ? 'Export PDF for '.$reference : 'Export PDF'"
    :data-pdf-preview-trigger="filled($previewUrl) ? 'data-pdf-preview-trigger' : null"
    :data-pdf-preview-url="filled($previewUrl) ? $previewUrl : null"
    {{ $attributes }}
>
    PDF
</x-ui.export-button>
