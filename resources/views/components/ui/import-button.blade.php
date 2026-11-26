@props(['size' => 'sm'])

<x-ui.button type="button" variant="soft-danger" :size="$size" {{ $attributes->class(['ui-btn-file-action']) }}>
    <x-slot:icon><x-icons.upload width="13" height="13" /></x-slot:icon>
    {{ $slot }}
</x-ui.button>
