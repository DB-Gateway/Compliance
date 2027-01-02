@props([
    'id',
    'name',
    'label' => null,
    'allLabel' => 'Any time',
    'options' => [],
    'value' => '',
    'from' => '',
    'to' => '',
    'fromName' => null,
    'toName' => null,
    'highlighted' => null,
    'icon' => 'calendar',
    'selectAriaLabel' => null,
    'dialogId' => null,
    'dialogTitle' => 'Last Updated',
])

@php
    $resolvedFromName = $fromName ?? $name.'_from';
    $resolvedToName = $toName ?? $name.'_to';
    $resolvedDialogId = $dialogId ?? $id.'-range';
    $resolvedHighlighted = $highlighted ?? ($value !== '');
@endphp

<div {{ $attributes->merge(['class' => 'ui-date-range-filter relative min-w-0']) }}
    x-data="directoryRange(@js($value), @js($from), @js($to))"
    @change="if ($event.target.value === 'custom') openRange(); else period = $event.target.value">
    <x-ui.filter-select
        :id="$id"
        :name="$name"
        :label="$label"
        :all-label="$allLabel"
        :options="$options"
        :value="$value"
        :highlighted="$resolvedHighlighted"
        :icon="$icon"
        :select-aria-label="$selectAriaLabel"
    />
    <button
        type="button"
        x-cloak
        x-show="period === 'custom'"
        @click="openRange()"
        class="ui-date-range-edit"
        aria-label="Edit custom date range"
        aria-haspopup="dialog"
    >Edit</button>
    <input type="hidden" name="{{ $resolvedFromName }}" :value="from" :disabled="period !== 'custom'">
    <input type="hidden" name="{{ $resolvedToName }}" :value="to" :disabled="period !== 'custom'">

    <template x-teleport="body">
        <x-ui.dialog
            :id="$resolvedDialogId"
            :title="$dialogTitle"
            x-ref="range"
            @close="document.getElementById('{{ $id }}').value = period"
        >
            <form id="{{ $resolvedDialogId }}-form" class="grid grid-cols-1 gap-4 sm:grid-cols-2"
                @submit.prevent="from = start; to = end; period = 'custom'; $refs.range.close()">
                <x-ui.field label="Start date" for="{{ $resolvedDialogId }}-start" required>
                    <x-ui.dnd-date-input id="{{ $resolvedDialogId }}-start" model="start" short-month required autofocus />
                </x-ui.field>
                <x-ui.field label="End date" for="{{ $resolvedDialogId }}-end" required>
                    <x-ui.dnd-date-input id="{{ $resolvedDialogId }}-end" model="end" short-month required x-bind:min="start" />
                </x-ui.field>
            </form>
            <x-slot:footer>
                <x-ui.button type="button" variant="secondary" @click="$refs.range.close()">Cancel</x-ui.button>
                <x-ui.button type="submit" form="{{ $resolvedDialogId }}-form">Set range</x-ui.button>
            </x-slot:footer>
        </x-ui.dialog>
    </template>
</div>
