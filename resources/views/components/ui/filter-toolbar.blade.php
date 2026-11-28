@props([
    'action',
    'resetUrl' => null,
    'submitLabel' => 'Search',
])

<form method="GET" action="{{ $action }}" {{ $attributes->class(['flex w-full flex-wrap items-end gap-3 lg:flex-nowrap']) }}>
    {{ $slot }}

    <div class="flex shrink-0 flex-nowrap items-center gap-2">
        <x-ui.button class="whitespace-nowrap">{{ $submitLabel }}</x-ui.button>
        @if ($resetUrl)
            <x-ui.button :href="$resetUrl" variant="secondary" class="whitespace-nowrap">Reset</x-ui.button>
        @endif
    </div>
</form>
