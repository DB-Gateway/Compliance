@props([
    'variant' => 'neutral',
    'size' => 'md',
    'dot' => false,
])

@php
    $normalized = strtolower(str_replace('_', '-', trim((string) $variant)));

    $variantClass = match ($normalized) {
        'open', 'submitted', 'new' => 'gateway-ui-badge-open',
        'under-review', 'assigned', 'review' => 'gateway-ui-badge-under-review',
        'in-progress', 'active-work' => 'gateway-ui-badge-in-progress',
        'resolved', 'accomplished', 'completed', 'done', 'active', 'success' => 'gateway-ui-badge-resolved',
        'closed', 'archived' => 'gateway-ui-badge-closed',
        'cancelled', 'pending', 'neutral', 'inactive' => 'gateway-ui-badge-cancelled',
        'denied', 'overdue', 'danger', 'error', 'brand' => 'gateway-ui-badge-denied',
        'info' => 'gateway-ui-badge-info',
        default => 'gateway-ui-badge-neutral',
    };

    $sizeClass = $size === 'sm' ? 'gateway-ui-badge-sm' : '';
    $classes = trim(implode(' ', array_filter(['gateway-ui-badge', $variantClass, $sizeClass])));
@endphp

<span {{ $attributes->merge(['class' => $classes]) }}>
    @if ($dot)
        <span class="gateway-ui-badge-dot" aria-hidden="true"></span>
    @endif
    <span>{{ $slot }}</span>
</span>
