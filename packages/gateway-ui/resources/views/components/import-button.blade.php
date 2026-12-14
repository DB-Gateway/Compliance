@props(['for', 'size' => 'sm'])

<x-gateway-ui::button
    type="button"
    variant="soft-danger"
    :size="$size"
    :data-gateway-ui-import="$for"
    {{ $attributes->class(['gateway-ui-btn-file-action']) }}
>
    <x-slot:icon><x-gateway-ui::icon name="upload" width="13" height="13" /></x-slot:icon>
    {{ $slot }}
</x-gateway-ui::button>
