@props([
    'variant' => 'primary',
    'size' => 'md',
    'type' => 'submit',
    'href' => null,
    'block' => false,
    'iconOnly' => false,
])

@php
    $variantClass = match ($variant) {
        'primary', 'crimson' => 'gateway-ui-btn-primary',
        'navy' => 'gateway-ui-btn-navy',
        'success' => 'gateway-ui-btn-success',
        'secondary', 'outline' => 'gateway-ui-btn-secondary',
        'danger' => 'gateway-ui-btn-danger',
        'soft-danger' => 'gateway-ui-btn-soft-danger',
        'ghost' => 'gateway-ui-btn-ghost',
        default => 'gateway-ui-btn-primary',
    };

    $sizeClass = match ($size) {
        'sm' => 'gateway-ui-btn-sm',
        'lg' => 'gateway-ui-btn-lg',
        default => 'gateway-ui-btn-md',
    };

    $classes = trim(implode(' ', array_filter([
        'gateway-ui-btn',
        $variantClass,
        $sizeClass,
        $block ? 'gateway-ui-btn-block' : '',
        $iconOnly ? 'gateway-ui-btn-icon-only' : '',
    ])));
@endphp

@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @isset($icon)
            <span class="gateway-ui-btn-icon" aria-hidden="true">{{ $icon }}</span>
        @endisset
        <span class="gateway-ui-btn-label">{{ $slot }}</span>
        @isset($trailing)
            <span class="gateway-ui-btn-trailing" aria-hidden="true">{{ $trailing }}</span>
        @endisset
    </a>
@else
    <button {{ $attributes->merge(['type' => $type, 'class' => $classes]) }}>
        @isset($icon)
            <span class="gateway-ui-btn-icon" aria-hidden="true">{{ $icon }}</span>
        @endisset
        <span class="gateway-ui-btn-label">{{ $slot }}</span>
        @isset($trailing)
            <span class="gateway-ui-btn-trailing" aria-hidden="true">{{ $trailing }}</span>
        @endisset
    </button>
@endif
