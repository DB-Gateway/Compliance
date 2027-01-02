@props([
    'id',
    'title' => null,
    'eyebrow' => null,
    'description' => null,
    'size' => 'md',
    'variant' => 'default',
    'drawer' => false,
    'open' => false,
    'dismissible' => true,
])

@php
    $sizeClass = match ($size) {
        'sm' => 'ui-dialog-sm',
        'lg' => 'ui-dialog-lg',
        'xl' => 'ui-dialog-xl',
        default => 'ui-dialog-md',
    };

    $headerVariantClass = match ($variant) {
        'success' => 'ui-dialog-header-success',
        'danger' => 'ui-dialog-header-danger',
        'info' => 'ui-dialog-header-info',
        default => '',
    };

    $badgeVariantClass = match ($variant) {
        'success' => 'ui-dialog-badge-icon-success',
        'danger' => 'ui-dialog-badge-icon-danger',
        'info' => 'ui-dialog-badge-icon-info',
        default => '',
    };

    $eyebrowVariantClass = match ($variant) {
        'success' => 'ui-dialog-eyebrow-success',
        'info' => 'ui-dialog-eyebrow-info',
        default => '',
    };

    $isDrawer = $drawer || $variant === 'drawer';
    $titleId = $id.'-title';
    $descId = $description ? $id.'-description' : null;
    $classes = trim(implode(' ', array_filter(['ui-dialog', $sizeClass, $isDrawer ? 'ui-dialog-drawer' : null])));
@endphp

<dialog
    id="{{ $id }}"
    @if ($title) aria-labelledby="{{ $titleId }}" @endif
    @if ($descId) aria-describedby="{{ $descId }}" @endif
    @if ($open) data-dialog-auto-open="true" @endif
    @if ($dismissible) data-dialog-backdrop-close="true" @endif
    {{ $attributes->merge(['class' => $classes]) }}
>
    @if ($title || $eyebrow || isset($header) || isset($icon))
        <div class="ui-dialog-header {{ $headerVariantClass }}">
            <div class="ui-dialog-header-main">
                @isset($icon)
                    <span class="ui-dialog-badge-icon {{ $badgeVariantClass }}" aria-hidden="true">{{ $icon }}</span>
                @endisset

                <div class="min-w-0">
                    @if ($eyebrow)
                        <span class="ui-dialog-eyebrow {{ $eyebrowVariantClass }}">{{ $eyebrow }}</span>
                    @endif
                    @if ($title)
                        <h2 id="{{ $titleId }}" class="ui-dialog-title">{{ $title }}</h2>
                    @endif
                    @if ($description)
                        <p id="{{ $descId }}" class="ui-dialog-description">{{ $description }}</p>
                    @endif
                    @isset($header)
                        {{ $header }}
                    @endisset
                </div>
            </div>

            @if (isset($close))
                {{ $close }}
            @elseif ($dismissible)
                <button type="button" class="ui-dialog-close" data-dialog-close aria-label="Close dialog"><x-icons.x width="20" height="20" aria-hidden="true" /></button>
            @endif
        </div>
    @endif

    <div class="ui-dialog-body">
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="ui-dialog-footer">
            {{ $footer }}
        </div>
    @endisset
</dialog>
