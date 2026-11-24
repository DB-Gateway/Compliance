@props(['title', 'href' => null, 'value' => null, 'hint' => null, 'icon' => 'inbox', 'tone' => 'request', 'substats' => [], 'small' => false, 'active' => false])
@php($hasSubstatMenu = collect($substats)->contains(fn ($stat) => ! empty($stat['children'])))
@php($iconView = 'components.icons.'.(preg_match('/\A[a-z0-9-]+\z/', $icon) ? $icon : 'inbox'))
<article {{ $attributes->class(['branch-card', 'branch-card-'.$tone, 'branch-card-small' => $small, 'branch-card-static' => $href === null, 'is-active' => $active, 'has-substat-menu' => $hasSubstatMenu]) }}>
    @if ($href !== null)
        <a class="branch-card-link" href="{{ $href }}" aria-label="{{ $title }}" @if ($active) aria-current="page" @endif></a>
    @endif
    <div class="branch-card-heading">
        <span class="branch-card-icon" aria-hidden="true">
            @include($iconView, ['attributes' => new \Illuminate\View\ComponentAttributeBag(['width' => 21, 'height' => 21])])
        </span>
        <h2>{{ $title }}</h2>
    </div>
    @if ($value !== null)<strong class="branch-total">{{ $value }}</strong>@endif
    @if (filled($hint))<p class="branch-card-hint">{{ $hint }}</p>@endif
    @if ($substats)
        <div class="branch-substats">
            @foreach ($substats as $stat)
                @if (! empty($stat['children']))
                    <div class="branch-substat-wrap">
                        @if (! empty($stat['href']))
                            <a class="branch-substat state-{{ $stat['state'] }} {{ ! empty($stat['active']) ? 'is-active' : '' }}" href="{{ $stat['href'] }}" @if (! empty($stat['active'])) aria-current="page" @endif><span><i aria-hidden="true"></i>{{ $stat['label'] }}</span><strong>{{ $stat['count'] }}</strong></a>
                        @else
                            <div class="branch-substat state-{{ $stat['state'] }} {{ ! empty($stat['active']) ? 'is-active' : '' }}"><span><i aria-hidden="true"></i>{{ $stat['label'] }}</span><strong>{{ $stat['count'] }}</strong></div>
                        @endif
                        <div class="branch-substat-menu" role="menu" aria-label="Filter {{ $stat['label'] }} by position">
                            @foreach ($stat['children'] as $child)
                                <a class="branch-substat-option {{ ! empty($child['active']) ? 'is-active' : '' }}" href="{{ $child['href'] }}" role="menuitem" @if (! empty($child['active'])) aria-current="page" @endif>
                                    <span>{{ $child['label'] }}</span>
                                    @if (isset($child['count']))
                                        <strong>{{ $child['count'] }}</strong>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                @elseif (! empty($stat['href']))
                    <a class="branch-substat state-{{ $stat['state'] }} {{ ! empty($stat['active']) ? 'is-active' : '' }}" href="{{ $stat['href'] }}" @if (! empty($stat['active'])) aria-current="page" @endif><span><i aria-hidden="true"></i>{{ $stat['label'] }}</span><strong>{{ $stat['count'] }}</strong></a>
                @else
                    <div class="branch-substat state-{{ $stat['state'] }} {{ ! empty($stat['active']) ? 'is-active' : '' }}"><span><i aria-hidden="true"></i>{{ $stat['label'] }}</span><strong>{{ $stat['count'] }}</strong></div>
                @endif
            @endforeach
        </div>
    @endif
</article>
