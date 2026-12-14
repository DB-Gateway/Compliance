@props(['title' => null, 'subtitle' => null, 'headingLevel' => 'h2', 'flush' => false])

@php($headingTag = in_array($headingLevel, ['h2', 'h3', 'h4'], true) ? $headingLevel : 'h2')

<section {{ $attributes->class(['gateway-ui-panel']) }}>
    @if ($title || $subtitle || isset($actions))
        <header class="gateway-ui-panel-header">
            <div class="gateway-ui-panel-heading">
                @isset($icon)<span class="gateway-ui-panel-icon" aria-hidden="true">{{ $icon }}</span>@endisset
                <div>
                    @if ($title)<{{ $headingTag }} class="gateway-ui-panel-title">{{ $title }}</{{ $headingTag }}>@endif
                    @if ($subtitle)<p class="gateway-ui-panel-subtitle">{{ $subtitle }}</p>@endif
                </div>
            </div>
            @isset($actions)<div class="gateway-ui-panel-actions">{{ $actions }}</div>@endisset
        </header>
    @endif
    <div @class(['gateway-ui-panel-body', 'gateway-ui-panel-body-flush' => $flush])>{{ $slot }}</div>
    @isset($footer)<footer class="gateway-ui-panel-footer">{{ $footer }}</footer>@endisset
</section>
