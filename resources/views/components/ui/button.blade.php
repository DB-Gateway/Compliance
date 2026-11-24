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
        'primary', 'crimson' => 'ui-btn-primary',
        'navy' => 'ui-btn-navy',
        'success' => 'ui-btn-success',
        'secondary', 'outline' => 'ui-btn-secondary',
        'danger' => 'ui-btn-danger',
        'soft-danger' => 'ui-btn-soft-danger',
        'ghost' => 'ui-btn-ghost',
        default => 'ui-btn-primary',
    };

    $sizeClass = match ($size) {
        'sm' => 'ui-btn-sm',
        'lg' => 'ui-btn-lg',
        default => 'ui-btn-md',
    };

    $classes = trim(implode(' ', array_filter([
        'ui-btn',
        $variantClass,
        $sizeClass,
        $block ? 'ui-btn-block' : '',
        $iconOnly ? 'ui-btn-icon-only' : '',
    ])));
@endphp

@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @isset($icon)
            <span class="ui-btn-icon" aria-hidden="true">{{ $icon }}</span>
        @endisset
        <span class="ui-btn-label">{{ $slot }}</span>
        @isset($trailing)
            <span class="ui-btn-trailing" aria-hidden="true">{{ $trailing }}</span>
        @endisset
    </a>
@else
    <button {{ $attributes->merge(['type' => $type, 'class' => $classes]) }}>
        @isset($icon)
            <span class="ui-btn-icon" aria-hidden="true">{{ $icon }}</span>
        @endisset
        <span class="ui-btn-label">{{ $slot }}</span>
        @isset($trailing)
            <span class="ui-btn-trailing" aria-hidden="true">{{ $trailing }}</span>
        @endisset
    </button>
@endif
