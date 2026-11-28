@props([
    'title',
    'href' => null,
    'value' => null,
    'valueXText' => null,
    'hint' => null,
    'icon' => 'inbox',
    'tone' => 'request',
    'substats' => null,
    'pending' => null,
    'completed' => null,
    'small' => false,
    'active' => false,
    'headingTag' => 'h2',
])

@php
    $safeHeadingTag = in_array($headingTag, ['h2', 'h3', 'h4'], true) ? $headingTag : 'h2';
    $candidateIcon = 'components.icons.'.(is_string($icon) && preg_match('/\A[a-z0-9-]+\z/', $icon) ? $icon : 'inbox');
    $iconView = view()->exists($candidateIcon) ? $candidateIcon : 'components.icons.inbox';

    $normalizeStat = static function (array|int|string $stat, string $defaultState = 'pending', string $defaultLabel = ''): array {
        if (! is_array($stat)) {
            $stat = ['count' => $stat];
        }

        return [
            'state' => $stat['state'] ?? $defaultState,
            'label' => $stat['label'] ?? $defaultLabel,
            'count' => $stat['count'] ?? 0,
            'x_text' => $stat['x_text'] ?? null,
            'href' => $stat['href'] ?? null,
            'active' => ! empty($stat['active']),
            'children' => is_array($stat['children'] ?? null) ? $stat['children'] : [],
            'menu_label' => $stat['menu_label'] ?? null,
        ];
    };

    if ($substats !== null) {
        $resolvedSubstats = array_map(
            static fn ($stat) => $normalizeStat($stat),
            $substats
        );
    } elseif (($value === null && $valueXText === null) || $pending !== null || $completed !== null) {
        $resolvedSubstats = [
            $normalizeStat($pending ?? 0, 'pending', 'Pending'),
            $normalizeStat($completed ?? 0, 'completed', 'Completed'),
        ];
    } else {
        $resolvedSubstats = [];
    }

    $hasSubstatMenu = collect($resolvedSubstats)->contains(fn ($stat) => ! empty($stat['children']));
@endphp

<article {{ $attributes->class(['branch-card', 'branch-card-'.$tone, 'branch-card-small' => $small, 'branch-card-static' => $href === null, 'is-active' => $active, 'has-substat-menu' => $hasSubstatMenu]) }}>
    @if ($href !== null)
        <a class="branch-card-link" href="{{ $href }}" aria-label="{{ $title }}"@if ($active) aria-current="page"@endif></a>
    @endif
    <div class="branch-card-heading">
        <span class="branch-card-icon" aria-hidden="true">
            @include($iconView, ['attributes' => new \Illuminate\View\ComponentAttributeBag(['width' => 21, 'height' => 21])])
        </span>
        <{{ $safeHeadingTag }}>{{ $title }}</{{ $safeHeadingTag }}>
    </div>
    @if ($value !== null || $valueXText !== null)<strong class="branch-total"{!! $valueXText ? ' x-text="'.e($valueXText).'"' : '' !!}>{{ $value }}</strong>@endif
    @if (filled($hint))<p class="branch-card-hint">{{ $hint }}</p>@endif
    @if ($resolvedSubstats)
        <div class="branch-substats">
            @foreach ($resolvedSubstats as $stat)
                @if (! empty($stat['children']))
                    <div class="branch-substat-wrap">
                        @if (! empty($stat['href']))
                            <a class="branch-substat state-{{ $stat['state'] }} {{ ! empty($stat['active']) ? 'is-active' : '' }}" href="{{ $stat['href'] }}" @if (! empty($stat['active'])) aria-current="page" @endif><span><i aria-hidden="true"></i>{{ $stat['label'] }}</span><strong{!! ! empty($stat['x_text']) ? ' x-text="'.e($stat['x_text']).'"' : '' !!}>{{ $stat['count'] }}</strong></a>
                        @else
                            <div class="branch-substat state-{{ $stat['state'] }} {{ ! empty($stat['active']) ? 'is-active' : '' }}"><span><i aria-hidden="true"></i>{{ $stat['label'] }}</span><strong{!! ! empty($stat['x_text']) ? ' x-text="'.e($stat['x_text']).'"' : '' !!}>{{ $stat['count'] }}</strong></div>
                        @endif
                        <div class="branch-substat-menu" role="menu" aria-label="{{ $stat['menu_label'] ?? 'Filter '.$stat['label'] }}">
                            @foreach ($stat['children'] as $child)
                                @if (! empty($child['href']))
                                    <a class="branch-substat-option {{ ! empty($child['active']) ? 'is-active' : '' }}" href="{{ $child['href'] }}" role="menuitem" @if (! empty($child['active'])) aria-current="page" @endif>
                                        <span>{{ $child['label'] }}</span>
                                        @if (isset($child['count']))
                                            <strong>{{ $child['count'] }}</strong>
                                        @endif
                                    </a>
                                @else
                                    <div class="branch-substat-option {{ ! empty($child['active']) ? 'is-active' : '' }}" role="menuitem">
                                        <span>{{ $child['label'] }}</span>
                                        @if (isset($child['count']))
                                            <strong>{{ $child['count'] }}</strong>
                                        @endif
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @elseif (! empty($stat['href']))
                    <a class="branch-substat state-{{ $stat['state'] }} {{ ! empty($stat['active']) ? 'is-active' : '' }}" href="{{ $stat['href'] }}" @if (! empty($stat['active'])) aria-current="page" @endif><span><i aria-hidden="true"></i>{{ $stat['label'] }}</span><strong{!! ! empty($stat['x_text']) ? ' x-text="'.e($stat['x_text']).'"' : '' !!}>{{ $stat['count'] }}</strong></a>
                @else
                    <div class="branch-substat state-{{ $stat['state'] }} {{ ! empty($stat['active']) ? 'is-active' : '' }}"><span><i aria-hidden="true"></i>{{ $stat['label'] }}</span><strong{!! ! empty($stat['x_text']) ? ' x-text="'.e($stat['x_text']).'"' : '' !!}>{{ $stat['count'] }}</strong></div>
                @endif
            @endforeach
        </div>
    @endif
</article>
