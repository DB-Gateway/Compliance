<x-app-layout page-title="Roles">
    <x-ui.page-header title="Roles" />

    @include('admin.users.section-nav', ['active' => 'roles', 'directoryQuery' => request()->only(['search', 'month', 'role', 'status', 'page'])])

    @php($rolesInUse = count(array_filter($roles, fn ($role) => $role['user_count'] > 0)))
    <x-ui.dashboard-cards :columns="3" aria-label="Role assignment summary" class="mt-4">
        <x-ui.dashboard-card title="Built-in roles" icon="shield" tone="info" :value="count($roles)" small />
        <x-ui.dashboard-card title="Roles in use" icon="users" tone="success" :value="$rolesInUse" small />
        <x-ui.dashboard-card title="Roles without users" icon="circle-minus" tone="neutral" :value="count($roles) - $rolesInUse" small />
    </x-ui.dashboard-cards>

    <x-ui.table caption="Built-in roles" class="mt-4">
        <x-slot:head>
            <tr>
                <th scope="col">Role</th>
                <th scope="col">Effective Workspaces</th>
                <th scope="col">Main Actions</th>
                <th scope="col" class="tabular-nums">Total Users</th>
                <th scope="col">Actions</th>
            </tr>
        </x-slot:head>

        @foreach ($roles as $role)
            <tr>
                <td data-label="Role" class="font-semibold">{{ $role['name'] }}</td>
                <td data-label="Effective Workspaces">
                    <ul class="space-y-1">
                        @foreach ($role['workspaces'] as $workspace)
                            <li>{{ $workspace }}</li>
                        @endforeach
                    </ul>
                </td>
                <td data-label="Main Actions">
                    <ul class="space-y-1">
                        @foreach ($role['permissions'] as $permission)
                            <li>{{ $permission }}</li>
                        @endforeach
                    </ul>
                </td>
                <td data-label="Total Users" class="tabular-nums">{{ $role['user_count'] }}</td>
                <td data-label="Actions">
                    <x-ui.button :href="route('admin.users.index', ['role' => $role['key']])" variant="secondary" size="sm"
                        aria-label="View users with the {{ $role['name'] }} role">View users</x-ui.button>
                </td>
            </tr>
        @endforeach
    </x-ui.table>
</x-app-layout>
