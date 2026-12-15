@props(['id', 'name', 'label', 'options', 'allLabel', 'value' => null, 'highlighted' => false, 'icon' => null, 'selectAriaLabel' => null])

<x-ui.field :label="$label" :for="$id" {{ $attributes->class(['min-w-0 flex-[1_1_9.5rem] lg:flex-[1_1_0%]']) }}>
    @if ($icon)
        <div class="relative">
            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center {{ $highlighted ? 'text-[var(--ui-cobalt-700)]' : 'text-[var(--ui-ink-subtle)]' }}" aria-hidden="true">
                <x-dynamic-component :component="'icons.'.$icon" width="15" height="15" />
            </span>
            <x-ui.select :id="$id" :name="$name" :aria-label="$selectAriaLabel" :class="trim(($highlighted ? 'ui-filter-control-active ' : '').'!pl-9')">
                <option value="">{{ $allLabel }}</option>
                @foreach ($options as $key => $option)
                    <option value="{{ $key }}" @selected((string) $value === (string) $key)>{{ $option }}</option>
                @endforeach
            </x-ui.select>
        </div>
    @else
        <x-ui.select :id="$id" :name="$name" :aria-label="$selectAriaLabel" :class="$highlighted ? 'ui-filter-control-active' : null">
            <option value="">{{ $allLabel }}</option>
            @foreach ($options as $key => $option)
                <option value="{{ $key }}" @selected((string) $value === (string) $key)>{{ $option }}</option>
            @endforeach
        </x-ui.select>
    @endif
</x-ui.field>
