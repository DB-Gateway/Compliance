@props(['model'])

<div class="dd-date-input">
    <x-ui.input type="date" x-model="{{ $model }}" {{ $attributes }} />
    <span class="dd-date-input-display" aria-hidden="true" x-cloak
        x-text="formatDealerDate({{ $model }}) || 'Month Day, Year'"
        :title="formatDealerDate({{ $model }})"></span>
</div>
