@props(['action', 'resetUrl' => null, 'submitLabel' => 'Apply Filters'])

<form method="GET" action="{{ $action }}" {{ $attributes->class(['gateway-ui-filter-toolbar']) }}>
    {{ $slot }}
    <div class="gateway-ui-filter-actions">
        <x-gateway-ui::button>{{ $submitLabel }}</x-gateway-ui::button>
        @if ($resetUrl)
            <x-gateway-ui::button :href="$resetUrl" variant="secondary">Reset</x-gateway-ui::button>
        @endif
    </div>
</form>
