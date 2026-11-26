@props(['href', 'size' => 'sm'])

<x-ui.button :href="$href" variant="soft-danger" :size="$size" {{ $attributes->class(['ui-btn-file-action']) }}>
    <x-slot:icon><x-icons.download width="13" height="13" /></x-slot:icon>
    {{ $slot }}
</x-ui.button>
