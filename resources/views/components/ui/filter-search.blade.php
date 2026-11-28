@props(['id', 'name' => 'search', 'label' => 'Search', 'value' => '', 'icon' => null])

<x-ui.field :label="$label" :for="$id" class="min-w-0 flex-[1.35_1_11rem] lg:flex-[1.35_1_0%]">
    @if ($icon)
        <div class="relative">
            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center {{ $value !== '' ? 'text-[var(--ui-cobalt-700)]' : 'text-[var(--ui-ink-subtle)]' }}" aria-hidden="true">
                <x-dynamic-component :component="'icons.'.$icon" width="15" height="15" />
            </span>
            <x-ui.input :id="$id" :name="$name" type="search" :value="$value" {{ $attributes->class(['!pl-9']) }} />
        </div>
    @else
        <x-ui.input :id="$id" :name="$name" type="search" :value="$value" {{ $attributes }} />
    @endif
</x-ui.field>
