@props(['model', 'shortMonth' => false])

<div class="dd-date-input">
    <x-ui.input type="date" x-model="{{ $model }}" {{ $attributes }} />
    <span class="dd-date-input-display" :class="{ 'is-placeholder': !({{ $model }}) }" aria-hidden="true" x-cloak
        x-text="formatDealerDate({{ $model }}{{ $shortMonth ? ", 'short'" : '' }}) || '{{ $shortMonth ? 'MM/DD/YYYY' : 'Month Day, Year' }}'"
        :title="formatDealerDate({{ $model }})"></span>
</div>
