@props([
    'eyebrow' => null,
    'title' => null,
    'subtitle' => null,
    'backUrl' => null,
    'backLabel' => 'Back',
    'ariaLabel' => null,
    'titleAttr' => null,
])

@if ($eyebrow || $title || isset($meta) || isset($actions))
    <header {{ $attributes->merge(['class' => 'ui-page-header']) }}>
        @if ($eyebrow || $title)
            <div class="ui-page-header-main">
                @if ($eyebrow)
                    <span class="ui-page-header-eyebrow">{{ $eyebrow }}</span>
                @endif
                @if ($title)
                    <h1
                        class="ui-page-header-title"
                        @if ($ariaLabel) aria-label="{{ $ariaLabel }}" @endif
                        @if ($titleAttr) title="{{ $titleAttr }}" @endif
                    >{{ $title }}</h1>
                @endif
            </div>
        @endif

        @if (isset($meta) || isset($actions))
            <div class="ui-page-header-actions">
                @isset($meta)
                    {{ $meta }}
                @endisset

                @isset($actions)
                    {{ $actions }}
                @endisset
            </div>
        @endif
    </header>
@endif
