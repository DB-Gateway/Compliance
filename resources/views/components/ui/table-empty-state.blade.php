@props([
    'colspan' => null,
    'title' => null,
    'description' => null,
    'icon' => null,
    'actionLabel' => null,
    'actionHref' => null,
])

@if ($colspan !== null)
    <tr>
        <td colspan="{{ $colspan }}" class="ui-table-empty-cell">
            <x-ui.empty-state
                :title="$title"
                :description="$description"
                :icon="$icon"
                :action-label="$actionLabel"
                :action-href="$actionHref"
                {{ $attributes }}
            >
                @isset($actions)
                    <x-slot:actions>{{ $actions }}</x-slot:actions>
                @endisset
                {{ $slot }}
            </x-ui.empty-state>
        </td>
    </tr>
@else
    <x-ui.empty-state
        :title="$title"
        :description="$description"
        :icon="$icon"
        :action-label="$actionLabel"
        :action-href="$actionHref"
        {{ $attributes }}
    >
        @isset($actions)
            <x-slot:actions>{{ $actions }}</x-slot:actions>
        @endisset
        {{ $slot }}
    </x-ui.empty-state>
@endif
