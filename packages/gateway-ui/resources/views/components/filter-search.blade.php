@props(['id', 'name' => 'search', 'label' => 'Search', 'value' => '', 'icon' => 'search'])

<x-gateway-ui::field :label="$label" :for="$id" class="gateway-ui-filter-field gateway-ui-filter-field-search">
    <div @class(['gateway-ui-filter-control', 'has-icon' => $icon, 'is-active' => filled($value)])>
        @if ($icon)
            <span class="gateway-ui-filter-icon"><x-gateway-ui::icon :name="$icon" width="15" height="15" /></span>
        @endif
        <x-gateway-ui::input :id="$id" :name="$name" type="search" :value="$value" {{ $attributes }} />
    </div>
</x-gateway-ui::field>
