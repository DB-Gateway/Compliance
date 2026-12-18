@props(['status'])

<td data-label="Dealer Status" class="dd-dealer-status-column">
    <x-ui.badge :variant="$status === 'Active' ? 'active' : 'neutral'" class="dd-directory-status-badge">
        {{ $status }}
    </x-ui.badge>
</td>
