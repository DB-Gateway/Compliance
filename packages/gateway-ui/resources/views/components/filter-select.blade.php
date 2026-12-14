@props(['id', 'name', 'label', 'options', 'allLabel' => 'All', 'value' => null, 'highlighted' => null, 'icon' => null])

@php($isActive = $highlighted ?? filled($value))

<x-gateway-ui::field :label="$label" :for="$id" class="gateway-ui-filter-field">
    <div @class(['gateway-ui-filter-control', 'has-icon' => $icon, 'is-active' => $isActive])>
        @if ($icon)
            <span class="gateway-ui-filter-icon"><x-gateway-ui::icon :name="$icon" width="15" height="15" /></span>
        @endif
        <x-gateway-ui::select
            :id="$id"
            :name="$name"
            {{ $attributes->class(['gateway-ui-filter-control-active' => $isActive]) }}
        >
            <option value="" @selected(blank($value))>{{ $allLabel }}</option>
            @foreach ($options as $key => $option)
                <option value="{{ $key }}" @selected((string) $value === (string) $key)>{{ $option }}</option>
            @endforeach
        </x-gateway-ui::select>
    </div>
</x-gateway-ui::field>
