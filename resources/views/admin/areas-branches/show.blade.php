<x-app-layout>
    <x-ui.page-header :title="$branch->name" eyebrow="Branch Master Data">
        <x-slot:actions>
            <x-ui.button :href="route('admin.areas-branches.index')" variant="secondary">Back to Branches</x-ui.button>
            <x-ui.button :href="route('admin.branches.edit', $branch)">Edit Branch</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('success'))
        <x-ui.alert variant="success" class="mb-4">{{ session('success') }}</x-ui.alert>
    @endif

    <x-ui.panel title="Branch Information">
        <dl class="grid gap-4 sm:grid-cols-2">
            <div>
                <dt class="ui-field-label">Branch Code</dt>
                <dd class="mt-1">{{ $branch->code }}</dd>
            </div>
            <div>
                <dt class="ui-field-label">Assigned Area</dt>
                <dd class="mt-1">{{ $branch->area?->name ?? 'Unassigned' }}</dd>
            </div>
            <div>
                <dt class="ui-field-label">Status</dt>
                <dd class="mt-1">
                    <x-ui.badge :variant="$branch->is_active ? 'active' : 'inactive'">
                        {{ $branch->is_active ? 'Active' : 'Inactive' }}
                    </x-ui.badge>
                </dd>
            </div>
            <div>
                <dt class="ui-field-label">Brands</dt>
                <dd class="mt-1 flex flex-wrap gap-2">
                    @forelse ($branch->brands as $brand)
                        <x-ui.badge variant="info">{{ $brand->name }}</x-ui.badge>
                    @empty
                        {{ $branch->brand ?: 'Unassigned' }}
                    @endforelse
                </dd>
            </div>
            @foreach ([
                'Branch Head Name' => $branch->branch_head_name,
                'Branch Head Role' => $branch->branch_head_role,
                'Branch Head Mobile' => $branch->branch_head_mobile,
                'Address' => $branch->address,
            ] as $label => $value)
                @if (filled($value))
                    <div>
                        <dt class="ui-field-label">{{ $label }}</dt>
                        <dd class="mt-1 break-words">{{ $value }}</dd>
                    </div>
                @endif
            @endforeach
        </dl>
    </x-ui.panel>

    @php
        $primaryUsers = $branch->primaryUsers->keyBy('id');
        $assignedUsers = $branch->primaryUsers->merge($branch->assignedUsers)->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);
    @endphp
    <x-ui.panel title="Assigned Users" class="mt-4">
        @if ($assignedUsers->isEmpty())
            <p class="text-sm text-[var(--ui-ink-muted)]">No users are assigned to this branch.</p>
        @else
            <ul class="divide-y divide-slate-200">
                @foreach ($assignedUsers as $user)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-3">
                        <div>
                            <a class="font-semibold underline underline-offset-2" href="{{ route('admin.users.show', $user) }}">{{ $user->name }}</a>
                            <p class="text-sm text-[var(--ui-ink-muted)]">{{ $user->username }}</p>
                        </div>
                        <x-ui.badge variant="neutral">{{ $primaryUsers->has($user->id) ? 'Primary' : 'Additional' }}</x-ui.badge>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panel>

    <div class="mt-4 flex justify-end">
        <x-ui.button type="button" variant="danger" data-dialog-open="delete-branch">Delete Branch</x-ui.button>
    </div>
    @include('admin.areas-branches.delete-dialog')
</x-app-layout>
