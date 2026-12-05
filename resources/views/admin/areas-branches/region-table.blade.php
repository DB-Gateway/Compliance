<x-ui.table :caption="'Branches in '.$regionLabel">
    <x-slot:toolbar>
        <h2 class="ui-panel-title break-words">{{ $regionLabel }}</h2>
    </x-slot:toolbar>

    <x-slot:head>
        <tr>
            <th scope="col">Branch</th>
            <th scope="col">Brand</th>
            <th scope="col">City</th>
            <th scope="col">Status</th>
            <th scope="col">Actions</th>
        </tr>
    </x-slot:head>

    @foreach ($branchesInRegion as $branch)
        <tr>
            <td data-label="Branch">
                <div class="flex min-w-0 items-center gap-2">
                    <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-[var(--ui-navy-700)] text-white" aria-hidden="true">
                        <x-icons.map-pin width="16" height="16" />
                    </span>
                    <div class="min-w-0">
                        <a class="{{ $branchLink }}" href="{{ route('admin.branches.show', $branch) }}">{{ $branch->name }}</a>
                        <span class="block break-words text-xs text-[var(--ui-ink-muted)]">{{ $branch->code }}</span>
                    </div>
                </div>
            </td>
            <td data-label="Brand">{{ $branch->brands->pluck('name')->join(', ') ?: ($branch->brand ?: '—') }}</td>
            <td data-label="City">{{ $cities[$branch->code] ?? '—' }}</td>
            <td data-label="Status">
                <x-ui.badge :variant="$branch->is_active ? 'active' : 'inactive'">
                    {{ $branch->is_active ? 'Active' : 'Inactive' }}
                </x-ui.badge>
            </td>
            <td data-label="Actions">
                <div class="flex flex-wrap items-center gap-1.5">
                    <x-ui.button :href="route('admin.branches.show', $branch)" variant="secondary" size="sm" icon-only
                        aria-label="View {{ $branch->name }}" title="View Branch">
                        <x-slot:icon><x-icons.eye /></x-slot:icon>
                    </x-ui.button>
                    <x-ui.button :href="route('admin.branches.edit', $branch)" variant="secondary" size="sm" icon-only
                        aria-label="Edit {{ $branch->name }}" title="Edit Branch">
                        <x-slot:icon><x-icons.pencil /></x-slot:icon>
                    </x-ui.button>
                    <x-ui.button type="button" variant="soft-danger" size="sm" icon-only
                        aria-label="Delete {{ $branch->name }}" title="Delete Branch"
                        data-dialog-open="delete-branch" data-branch-name="{{ $branch->name }}"
                        data-branch-delete-url="{{ route('admin.branches.destroy', $branch) }}">
                        <x-slot:icon><x-icons.trash-2 /></x-slot:icon>
                    </x-ui.button>
                </div>
            </td>
        </tr>
    @endforeach
</x-ui.table>
