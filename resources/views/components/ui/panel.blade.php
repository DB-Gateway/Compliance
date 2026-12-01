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
    'disclosure' => null,
    'initiallyOpen' => false,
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
                            <{{ $headingTag }} @if ($titleId) id="{{ $titleId }}" @endif class="ui-panel-title">
                                @if ($disclosure)
                                    <button type="button" class="inline-flex min-h-11 items-center gap-2 text-left"
                                        aria-controls="{{ $disclosure }}-content" aria-expanded="{{ $initiallyOpen ? 'true' : 'false' }}"
                                        :aria-expanded="Boolean(openSections['{{ $disclosure }}'])"
                                        @click="openSections['{{ $disclosure }}'] = !openSections['{{ $disclosure }}']">
                                        <x-icons.chevron-right width="16" height="16" aria-hidden="true" x-bind:class="openSections['{{ $disclosure }}'] && 'rotate-90'" />
                                        {{ $title }}
                                    </button>
                                @else
                                    {{ $title }}
                                @endif
                            </{{ $headingTag }}>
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

    @if ($disclosure)
        <div id="{{ $disclosure }}-content" x-show="openSections['{{ $disclosure }}']" @unless($initiallyOpen) x-cloak @endunless>
    @endif
    @if (trim((string) $slot) !== '')
        <div class="{{ $bodyClass }}">
            {{ $slot }}
        </div>
    @endif

    @isset($footer)
        <div @class(['ui-panel-footer', $footerClass])>
            {{ $footer }}
        </div>
    @endisset
    @if ($disclosure)
        </div>
    @endif
</section>
