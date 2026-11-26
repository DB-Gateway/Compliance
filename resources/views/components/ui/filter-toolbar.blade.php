@props([
    'action',
    'resetUrl' => null,
    'submitLabel' => 'Search',
])

<form method="GET" action="{{ $action }}" {{ $attributes->class(['flex w-full flex-wrap items-end gap-3']) }}>
    {{ $slot }}

    <div class="flex flex-wrap gap-2">
        <x-ui.button>{{ $submitLabel }}</x-ui.button>
        @if ($resetUrl)
            <x-ui.button :href="$resetUrl" variant="secondary">Reset</x-ui.button>
        @endif
    </div>
</form>
