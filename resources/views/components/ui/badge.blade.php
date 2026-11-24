@props([
    'variant' => 'neutral',
    'size' => 'md',
    'dot' => false,
])

@php
    $normalized = strtolower(str_replace('_', '-', trim((string) $variant)));

    $variantClass = match ($normalized) {
        'open', 'submitted', 'new' => 'ui-badge-open',
        'under-review', 'assigned', 'review' => 'ui-badge-under-review',
        'in-progress', 'active-work' => 'ui-badge-in-progress',
        'resolved', 'accomplished', 'done', 'active', 'success' => 'ui-badge-resolved',
        'closed', 'archived' => 'ui-badge-closed',
        'cancelled', 'pending', 'neutral', 'inactive' => 'ui-badge-cancelled',
        'denied', 'overdue', 'danger', 'error', 'brand' => 'ui-badge-denied',
        'info' => 'ui-badge-info',
        default => 'ui-badge-neutral',
    };

    $sizeClass = $size === 'sm' ? 'ui-badge-sm' : '';
    $classes = trim(implode(' ', array_filter(['ui-badge', $variantClass, $sizeClass])));
@endphp

<span {{ $attributes->merge(['class' => $classes]) }}>
    @if ($dot)
        <span class="ui-badge-dot" aria-hidden="true"></span>
    @endif
    <span>{{ $slot }}</span>
</span>
