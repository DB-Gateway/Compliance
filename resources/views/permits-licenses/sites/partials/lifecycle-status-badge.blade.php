@php
    $badges = [
        'locked' => ['Locked', 'neutral', 'lock-keyhole'],
        'not-started' => ['Not Started', 'neutral', null],
        'pending' => ['Pending', 'in-progress', null],
        'completed' => ['Completed', 'resolved', null],
        'issued' => ['Completed', 'resolved', null],
        'optional' => ['Optional', 'neutral', 'circle-minus'],
    ];
    $states = in_array($visibleStatus, ['locked', 'not-started', 'pending'], true)
        ? (($isBusinessPermit ?? false)
            ? ['locked', 'not-started', 'pending'] : ['not-started', 'pending'])
        : [$visibleStatus];
@endphp

@foreach ($states as $state)
    @php([$label, $variant, $icon] = $badges[$state])
    <span class="inline-flex" data-lifecycle-status-badge="{{ $state }}"
        x-show="({{ $statusExpression }}) === @js($state)"
        @if ($state !== $visibleStatus) x-cloak @endif>
        <x-ui.badge :variant="$variant" size="sm" :dot="$icon === null">
            @if ($icon)
                <x-dynamic-component :component="'icons.'.$icon" width="12" height="12" aria-hidden="true" />
            @endif
            {{ $label }}
        </x-ui.badge>
    </span>
@endforeach
