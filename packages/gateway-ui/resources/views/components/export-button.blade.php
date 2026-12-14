@props(['href', 'size' => 'sm'])

<x-gateway-ui::button :href="$href" variant="soft-danger" :size="$size" {{ $attributes->class(['gateway-ui-btn-file-action']) }}>
    <x-slot:icon><x-gateway-ui::icon name="download" width="13" height="13" /></x-slot:icon>
    {{ $slot }}
</x-gateway-ui::button>
