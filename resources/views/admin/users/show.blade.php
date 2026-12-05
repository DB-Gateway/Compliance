<x-app-layout :page-title="$pageTitle">
    @php($directoryQuery = request()->only(['search', 'month', 'role', 'status', 'page']))
    <x-ui.page-header title="User Details">
        <x-slot:actions>
            <x-ui.button :href="route('admin.users.index', $directoryQuery)" variant="secondary">Back to Users</x-ui.button>
            <x-ui.button :href="route('admin.users.edit', ['user' => $managedUser] + $directoryQuery)">
                <x-slot:icon><x-icons.pencil /></x-slot:icon>
                Edit User
            </x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.panel :title="$managedUser->name" :subtitle="$managedUser->username" class="mt-4">
        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <dt class="ui-field-label">Role</dt>
                <dd class="mt-1">{{ $managedUser->role_display_name }}</dd>
            </div>
            <div>
                <dt class="ui-field-label">Email</dt>
                <dd class="mt-1 break-words">{{ $managedUser->recoveryEmail() ?? 'Not set' }}</dd>
            </div>
            <div>
                <dt class="ui-field-label">Department</dt>
                <dd class="mt-1">{{ $managedUser->department ?: 'Not set' }}</dd>
            </div>
            <div>
                <dt class="ui-field-label">Account Status</dt>
                <dd class="mt-1">
                    <x-ui.badge :variant="$managedUser->account_status === 'suspended' ? 'danger' : $managedUser->account_status">
                        {{ ucfirst($managedUser->account_status) }}
                    </x-ui.badge>
                </dd>
            </div>
            <div>
                <dt class="ui-field-label">Assigned Area</dt>
                <dd class="mt-1">{{ $managedUser->isSystemAdministrator() ? 'All Areas' : ($managedUser->area?->name ?? 'All Areas / Network-wide') }}</dd>
            </div>
            <div>
                <dt class="ui-field-label">Primary Branch</dt>
                <dd class="mt-1">{{ $managedUser->isSystemAdministrator() ? 'All Branches' : ($managedUser->branch?->name ?? 'Not set') }}</dd>
            </div>
            <div>
                <dt class="ui-field-label">Password Setup</dt>
                <dd class="mt-1">
                    @if ($managedUser->must_change_password)
                        {{ $managedUser->imported_default_password ? 'Reset required' : 'Password change required' }}
                    @else
                        Completed
                    @endif
                </dd>
            </div>
            <div>
                <dt class="ui-field-label">Additional Branches</dt>
                <dd class="mt-1">
                    @if ($managedUser->isSystemAdministrator())
                        All Branches
                    @elseif ($managedUser->assignedBranches->isEmpty())
                        None
                    @else
                        <ul class="space-y-1">
                            @foreach ($managedUser->assignedBranches->sortBy('name') as $branch)
                                <li>{{ $branch->name }}</li>
                            @endforeach
                        </ul>
                    @endif
                </dd>
            </div>
        </dl>
    </x-ui.panel>
</x-app-layout>
