@props([
    'title' => null,
    'description' => null,
    'icon' => null,
    'actionLabel' => null,
    'actionHref' => null,
])

<div {{ $attributes->merge(['class' => 'ui-empty-state dd-empty-state']) }}>
    @if ($icon || isset($iconSlot))
        <span class="ui-empty-state-icon" aria-hidden="true">
            @isset($iconSlot)
                {{ $iconSlot }}
            @else
                <x-dynamic-component :component="'icons.'.$icon" width="20" height="20" />
            @endisset
        </span>
    @endif

    @if ($title)
        <p class="ui-empty-state-title dd-empty-title">{{ $title }}</p>
    @endif

    @if ($description || trim((string) $slot) !== '')
        <p class="ui-empty-state-copy dd-empty-copy">{{ $description ?? $slot }}</p>
    @endif

    @if ($actionLabel && $actionHref)
        <div class="ui-empty-state-actions">
            <a class="ui-table-ref" href="{{ $actionHref }}">{{ $actionLabel }}</a>
        </div>
    @elseif (isset($actions))
        <div class="ui-empty-state-actions">{{ $actions }}</div>
    @endif
</div>
