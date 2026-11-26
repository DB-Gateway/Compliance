@props([
    'title' => null,
    'eyebrow' => null,
    'subtitle' => null,
    'flush' => false,
    'headingLevel' => 'h2',
    'titleId' => null,
    'variant' => 'default',
    'filled' => false,
    'footerClass' => null,
])

@php
    $headingTag = in_array($headingLevel, ['h2', 'h3', 'h4'], true) ? $headingLevel : 'h2';
    $bodyClass = $flush ? 'ui-panel-body ui-panel-body-flush' : 'ui-panel-body';
    $isFilled = $filled || $variant === 'filled';
    $panelClasses = trim('ui-panel'.($isFilled ? ' ui-panel-filled' : ''));
@endphp

<section {{ $attributes->merge(['class' => $panelClasses]) }}>
    @if ($title || $eyebrow || isset($header) || isset($icon) || isset($actions))
        <div class="ui-panel-header">
            @isset($header)
                {{ $header }}
            @else
                <div class="ui-panel-heading">
                    @isset($icon)
                        <span class="ui-panel-icon" aria-hidden="true">{{ $icon }}</span>
                    @endisset

                    <div style="min-width: 0; flex: 1 1 auto;">
                       
                        @if ($title)
                            <{{ $headingTag }} @if ($titleId) id="{{ $titleId }}" @endif class="ui-panel-title">{{ $title }}</{{ $headingTag }}>
                        @endif
                        @if ($subtitle)
                            <p class="ui-panel-subtitle">{{ $subtitle }}</p>
                        @endif
                    </div>
                </div>
            @endisset

            @isset($actions)
                <div class="ui-panel-actions">
                    {{ $actions }}
                </div>
            @endisset
        </div>
    @endif

    <div class="{{ $bodyClass }}">
        {{ $slot }}
    </div>

    @isset($footer)
        <div @class(['ui-panel-footer', $footerClass])>
            {{ $footer }}
        </div>
    @endisset
</section>
