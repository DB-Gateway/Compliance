@props(['align' => 'right', 'width' => '48', 'contentClasses' => 'py-1 bg-white'])

@php
$dropdownId = 'ui-dropdown-'.\Illuminate\Support\Str::random(8);
@endphp

<div {{ $attributes->only(['class'])->merge(['class' => 'ui-dropdown-menu']) }}>
    <button type="button" popovertarget="{{ $dropdownId }}" class="inline-flex items-center">{{ $trigger }}</button>

    <div
        id="{{ $dropdownId }}"
        popover="auto"
        data-ui-dropdown-panel
        class="ui-dropdown-panel {{ $align === 'left' ? 'ui-dropdown-align-start' : 'ui-dropdown-align-end' }} {{ $contentClasses }}"
        @click="$el.hidePopover()"
    >
        {{ $content }}
    </div>
</div>
