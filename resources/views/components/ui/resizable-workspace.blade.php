@props([
    'storageKey' => null,
    'mainId' => 'workspace-main',
    'mainClass' => 'pl-permits-main',
    'dividerLabel' => 'Resize panels',
])

<div {{ $attributes->merge(['class' => 'pl-permits-workspace pl-resizable-workspace'])->when($storageKey, fn ($bag) => $bag->merge(['data-panel-width-key' => $storageKey])) }}>
    <div id="{{ $mainId }}" class="{{ $mainClass }}">
        {{ $slot }}
    </div>

    <x-ui.workspace-divider :controls="$mainId" :label="$dividerLabel" />

    @isset($rail)
        {{ $rail }}
    @endisset
</div>
