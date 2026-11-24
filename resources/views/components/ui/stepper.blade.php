@props([
    'steps' => ['Under Review', 'In Progress', 'Resolved', 'Closed'],
    'current' => 0,
    'status' => null,
    'currentLabel' => 'Current stage',
    'ariaLabel' => 'Progress sequence',
])

<nav {{ $attributes->merge(['class' => 'ui-panel detail-progress']) }} aria-label="{{ $ariaLabel }}">
    @foreach ($steps as $index => $step)
        @php
            $label = is_array($step) ? ($step['label'] ?? '') : $step;
            $sub = is_array($step) ? ($step['sub'] ?? null) : null;
            $isDone = $current !== null && $index < (int) $current;
            $isCurrent = $current !== null && $index === (int) $current;
            $stepStatus = $isCurrent && $status ? 'step-'.$status : '';
        @endphp
        <div class="detail-step {{ $isDone ? 'done' : '' }} {{ $isCurrent ? 'current '.$stepStatus : '' }}" @if ($isCurrent) aria-current="step" @endif>
            <span class="detail-step-content">
                <span class="detail-step-number" aria-hidden="true">
                    @if ($isDone)
                        <x-icons.check width="15" height="15" />
                    @else
                        {{ $index + 1 }}
                    @endif
                </span>
                <span class="detail-step-meta">
                    <span>{{ $label }}</span>
                    @if ($sub)
                        <span class="detail-step-sub">{{ $sub }}</span>
                    @elseif ($isCurrent && $currentLabel)
                        <span class="detail-step-sub{{ is_array($step) && ($step['state_label'] ?? null) === 'Revision' ? ' is-revision' : '' }}">{{ $currentLabel }}</span>
                    @endif
                </span>
            </span>
        </div>
    @endforeach
</nav>
