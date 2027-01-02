@props([
    'title',
    'titleId' => null,
    'progressLabel' => null,
    'completed' => 0,
    'total' => 0,
    'percent' => 0,
    'summaryNoun' => 'sections complete',
    'completedExpr' => null,
    'percentExpr' => null,
    'complete' => false,
])

@php
    $resolvedTitleId = $titleId ?: 'lifecycle-rail-title';
    $resolvedProgressLabel = $progressLabel ?: $title.' progress';
@endphp

<aside {{ $attributes->merge(['class' => 'pl-lifecycle-rail', 'aria-labelledby' => $resolvedTitleId]) }}>
    <div class="pl-lifecycle-head">
        <h2 class="pl-lifecycle-title" id="{{ $resolvedTitleId }}">{{ $title }}</h2>
        <div class="pl-lifecycle-sub">
            @isset($summary)
                {{ $summary }}
            @else
                <span>
                    @if ($completedExpr)
                        <span x-text="{{ $completedExpr }}">{{ $completed }}</span>
                    @else
                        {{ $completed }}
                    @endif
                    of {{ $total }} {{ $summaryNoun }}
                </span>
            @endisset

            @if ($percentExpr)
                <strong x-text="{{ $percentExpr }} + '%'">{{ $percent }}%</strong>
            @else
                <strong>{{ $percent }}%</strong>
            @endif
        </div>
        <div class="pl-lifecycle-bar" role="progressbar" aria-label="{{ $resolvedProgressLabel }}"
            aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}"
            @if ($percentExpr) :aria-valuenow="{{ $percentExpr }}" @endif>
            <div @class(['pl-lifecycle-bar-fill', 'is-complete' => $complete])
                style="width: {{ $percent }}%"
                @if ($percentExpr)
                    :style="{ width: {{ $percentExpr }} + '%' }"
                    :class="{ 'is-complete': {{ $percentExpr }} === 100 }"
                @endif></div>
        </div>
    </div>

    <ul class="pl-lifecycle-list">
        {{ $slot }}
    </ul>

    @isset($footer)
        {{ $footer }}
    @endisset
</aside>
