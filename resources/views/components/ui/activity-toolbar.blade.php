@props([
    'title' => 'Recent Activity',
    'tabs' => [],
    'tabsLabel' => 'Activity type',
    'viewAllUrl' => null,
    'viewAllLabel' => 'View All Activity',
])

<div {{ $attributes->merge(['class' => 'branch-activity-heading']) }}>
    <div class="branch-activity-controls">
        <h2>{{ $title }}</h2>

        @isset($subtitle)
            {{ $subtitle }}
        @endisset

        @if (count($tabs) > 0)
            <nav class="branch-filters" aria-label="{{ $tabsLabel }}">
                @foreach ($tabs as $tab)
                    <a @class(['req-tab-btn', 'is-active' => ! empty($tab['active'])])
                        href="{{ $tab['href'] }}"
                        @if (! empty($tab['active'])) aria-current="page" @endif>{{ $tab['label'] }}@if (array_key_exists('count', $tab) && $tab['count'] !== null) ({{ $tab['count'] }})@endif</a>
                @endforeach
            </nav>
        @endif
    </div>

    @if ($viewAllUrl)
        <a class="branch-view-all" href="{{ $viewAllUrl }}">{{ $viewAllLabel }}</a>
    @endif

    @isset($actions)
        {{ $actions }}
    @endisset
</div>

{{ $slot }}
