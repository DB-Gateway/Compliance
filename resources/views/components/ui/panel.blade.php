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
    $disclosureState = $disclosure ? "openSections['{$disclosure}']" : null;
@endphp

<section {{ $attributes->merge(['class' => $panelClasses]) }}>
    @if ($variant === 'dossier')
        <div @class(['dd-completed-section-summary dossier-panel-header', 'dossier-panel-static' => ! $disclosure])>
            <div class="dd-completed-section-heading">
                @isset($icon)
                    <span class="dd-completed-section-icon" aria-hidden="true">{{ $icon }}</span>
                @endisset
                <div class="min-w-0">
                    <{{ $headingTag }} @if ($titleId) id="{{ $titleId }}" @endif class="dd-completed-section-title">
                        @if ($disclosure)
                            <button type="button" class="dossier-panel-trigger"
                                aria-controls="{{ $disclosure }}-content" aria-expanded="{{ $initiallyOpen ? 'true' : 'false' }}"
                                :aria-expanded="Boolean({{ $disclosureState }})"
                                @click="{{ $disclosureState }} = !{{ $disclosureState }}">
                                {{ $title }}
                            </button>
                        @else
                            {{ $title }}
                        @endif
                    </{{ $headingTag }}>
                    @if ($subtitle)<p class="ui-panel-subtitle">{{ $subtitle }}</p>@endif
                </div>
                @isset($actions){{ $actions }}@endisset
            </div>
            @if ($disclosure)
                <span class="dd-completed-chevron" aria-hidden="true">
                    <x-icons.chevron-down width="20" height="20" />
                </span>
            @endif
        </div>
    @elseif ($title || $eyebrow || isset($header) || isset($icon) || isset($actions))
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
                                        :aria-expanded="Boolean({{ $disclosureState }})"
                                        @click="{{ $disclosureState }} = !{{ $disclosureState }}">
                                        <x-icons.chevron-down width="16" height="16" class="ui-disclosure-chevron" />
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

    <x-ui.disclosure-body
        :id="$disclosure ? $disclosure.'-content' : null"
        :expanded="$disclosureState"
        :initially-open="$initiallyOpen"
    >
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
    </x-ui.disclosure-body>
</section>
