@props([
    'id',
    'label' => 'Actions',
    'variant' => 'secondary',
    'size' => 'sm',
    'iconOnly' => false,
    'align' => 'end',
    'triggerClass' => '',
    'menuClass' => '',
])

@php
    $variantClass = match ($variant) {
        'primary', 'crimson' => 'primary',
        'navy' => 'navy',
        'secondary', 'outline' => 'secondary',
        'ghost' => 'ghost',
        'danger' => 'danger',
        'soft-danger' => 'soft-danger',
        default => 'secondary',
    };

    $sizeClass = match ($size) {
        'sm' => 'sm',
        'lg' => 'lg',
        default => 'md',
    };

    $triggerClasses = trim(implode(' ', array_filter([
        'ui-btn',
        'ui-btn-'.$variantClass,
        'ui-btn-'.$sizeClass,
        $iconOnly ? 'ui-btn-icon-only' : null,
        'ui-dropdown-trigger',
        $triggerClass,
    ])));

    $panelClasses = trim(implode(' ', array_filter([
        'ui-dropdown-panel',
        'ui-dropdown-align-'.($align === 'start' ? 'start' : 'end'),
        $menuClass,
    ])));
@endphp

<div {{ $attributes->merge(['class' => 'ui-dropdown-menu']) }}>
    @isset($trigger)
        {{ $trigger }}
    @else
        <button
            type="button"
            popovertarget="{{ $id }}"
            class="{{ $triggerClasses }}"
            @if ($iconOnly) aria-label="{{ $label }}" @endif
        >
            @isset($icon)
                <span class="ui-btn-icon" aria-hidden="true">{{ $icon }}</span>
            @endisset
            @if (! $iconOnly)
                <span class="ui-btn-label">{{ $label }}</span>
                <x-icons.chevron-down width="14" height="14" class="ui-dropdown-chevron" aria-hidden="true" />
            @endif
        </button>
    @endisset

    <div
        id="{{ $id }}"
        popover="auto"
        data-ui-dropdown-panel
        class="{{ $panelClasses }}"
    >
        {{ $slot }}
    </div>
</div>
