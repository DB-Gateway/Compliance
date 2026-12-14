@props([
    'id',
    'title' => null,
    'eyebrow' => null,
    'description' => null,
    'size' => 'md',
    'variant' => 'default',
    'open' => false,
    'dismissible' => true,
])

@php
    $sizeClass = match ($size) {
        'sm' => 'gateway-ui-dialog-sm',
        'lg' => 'gateway-ui-dialog-lg',
        'xl' => 'gateway-ui-dialog-xl',
        default => 'gateway-ui-dialog-md',
    };

    $headerVariantClass = match ($variant) {
        'success' => 'gateway-ui-dialog-header-success',
        'danger' => 'gateway-ui-dialog-header-danger',
        'info' => 'gateway-ui-dialog-header-info',
        default => '',
    };

    $badgeVariantClass = match ($variant) {
        'success' => 'gateway-ui-dialog-badge-icon-success',
        'danger' => 'gateway-ui-dialog-badge-icon-danger',
        'info' => 'gateway-ui-dialog-badge-icon-info',
        default => '',
    };

    $eyebrowVariantClass = match ($variant) {
        'success' => 'gateway-ui-dialog-eyebrow-success',
        'info' => 'gateway-ui-dialog-eyebrow-info',
        default => '',
    };

    $titleId = $id.'-title';
    $descId = $description ? $id.'-description' : null;
    $classes = trim(implode(' ', array_filter(['gateway-ui-dialog', $sizeClass])));
@endphp

<dialog
    id="{{ $id }}"
    data-gateway-ui-dialog
    @if ($title) aria-labelledby="{{ $titleId }}" @endif
    @if ($descId) aria-describedby="{{ $descId }}" @endif
    @if ($open) data-gateway-ui-dialog-auto-open @endif
    @if ($dismissible) data-gateway-ui-dialog-dismissible @endif
    {{ $attributes->merge(['class' => $classes]) }}
>
    @if ($title || $eyebrow || isset($header) || isset($icon))
        <div class="gateway-ui-dialog-header {{ $headerVariantClass }}">
            <div class="gateway-ui-dialog-header-main">
                @isset($icon)
                    <span class="gateway-ui-dialog-badge-icon {{ $badgeVariantClass }}" aria-hidden="true">{{ $icon }}</span>
                @endisset

                <div style="min-width: 0; flex: 1 1 auto;">
                    @if ($eyebrow)
                        <span class="gateway-ui-dialog-eyebrow {{ $eyebrowVariantClass }}">{{ $eyebrow }}</span>
                    @endif
                    @if ($title)
                        <h2 id="{{ $titleId }}" class="gateway-ui-dialog-title">{{ $title }}</h2>
                    @endif
                    @if ($description)
                        <p id="{{ $descId }}" class="gateway-ui-dialog-description">{{ $description }}</p>
                    @endif
                    @isset($header)
                        {{ $header }}
                    @endisset
                </div>
            </div>

            @if (isset($close))
                {{ $close }}
            @elseif ($dismissible)
                <button type="button" class="gateway-ui-dialog-close" data-gateway-ui-dialog-close aria-label="Close dialog">
                    <x-gateway-ui::icon name="x" />
                </button>
            @endif
        </div>
    @endif

    <div class="gateway-ui-dialog-body">
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="gateway-ui-dialog-footer">
            {{ $footer }}
        </div>
    @endisset
</dialog>
