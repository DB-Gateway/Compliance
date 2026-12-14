@props([
    'title',
    'href' => null,
    'value' => null,
    'hint' => null,
    'icon' => 'inbox',
    'tone' => 'request',
    'substats' => [],
    'small' => false,
    'active' => false,
    'headingTag' => 'h2',
])

@php
    $heading = in_array($headingTag, ['h2', 'h3', 'h4'], true) ? $headingTag : 'h2';
    $hasSubstatMenu = collect($substats)->contains(fn ($stat) => ! empty($stat['children']));
@endphp

<article {{ $attributes->class([
    'gateway-ui-branch-card',
    'gateway-ui-branch-card-'.$tone,
    'gateway-ui-branch-card-small' => $small,
    'gateway-ui-branch-card-static' => $href === null,
    'is-active' => $active,
    'has-substat-menu' => $hasSubstatMenu,
]) }}>
    @if ($href)
        <a class="gateway-ui-branch-card-link" href="{{ $href }}" aria-label="{{ $title }}" @if ($active) aria-current="page" @endif></a>
    @endif
    <div class="gateway-ui-branch-card-heading">
        <span class="gateway-ui-branch-card-icon"><x-gateway-ui::icon :name="$icon" fallback="inbox" width="21" height="21" /></span>
        <{{ $heading }}>{{ $title }}</{{ $heading }}>
    </div>
    @if ($value !== null)<strong class="gateway-ui-branch-total">{{ $value }}</strong>@endif
    @if (filled($hint))<p class="gateway-ui-branch-card-hint">{{ $hint }}</p>@endif

    @if ($substats)
        <div class="gateway-ui-branch-substats">
            @foreach ($substats as $stat)
                @php
                    $state = $stat['state'] ?? 'neutral';
                    $label = $stat['label'] ?? '';
                    $count = $stat['count'] ?? 0;
                    $link = $stat['href'] ?? null;
                    $current = $stat['active'] ?? false;
                    $children = $stat['children'] ?? [];
                    $tag = $link ? 'a' : 'div';
                @endphp
                <div class="gateway-ui-branch-substat-wrap">
                    <{{ $tag }}
                        @class(['gateway-ui-branch-substat', 'state-'.$state, 'is-active' => $current])
                        @if ($link) href="{{ $link }}" @if ($current) aria-current="page" @endif @endif
                    >
                        <span><i aria-hidden="true"></i>{{ $label }}</span><strong>{{ $count }}</strong>
                    </{{ $tag }}>
                    @if ($children)
                        <details class="gateway-ui-branch-substat-details">
                            <summary aria-label="{{ $stat['menu_label'] ?? 'Filter '.$label }}">
                                <x-gateway-ui::icon name="chevron-down" width="13" height="13" />
                            </summary>
                            <ul class="gateway-ui-branch-substat-menu">
                                @foreach ($children as $child)
                                    @php($childTag = filled($child['href'] ?? null) ? 'a' : 'span')
                                    <li>
                                        <{{ $childTag }}
                                            @class(['gateway-ui-branch-substat-option', 'is-active' => $child['active'] ?? false])
                                            @if ($childTag === 'a')
                                                href="{{ $child['href'] }}" @if ($child['active'] ?? false) aria-current="page" @endif
                                            @endif
                                        >
                                            <span>{{ $child['label'] }}</span>
                                            @if (isset($child['count']))<strong>{{ $child['count'] }}</strong>@endif
                                        </{{ $childTag }}>
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</article>
