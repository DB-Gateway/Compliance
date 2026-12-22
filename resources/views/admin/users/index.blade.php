<x-app-layout page-title="Users">
    @php
        $createErrors = $errors->getBag('createUser');
        $importErrors = $errors->getBag('importUsers');
        $pageErrors = $errors->getBag('default');
        $importResult = session('import_result');
    @endphp

    <style>
        dialog.user-drawer {
            inset: 0 0 0 auto;
            margin: 0;
            width: min(100%, 41rem);
            max-width: none;
            height: 100dvh;
            max-height: none;
            border-radius: 0;
            overflow: auto;
        }

        dialog.user-drawer-import {
            width: min(100%, 35rem);
        }

        body:has(dialog.user-drawer[open]) {
            overflow: hidden;
        }

        .user-drawer .ui-dialog-body {
            max-height: none;
            overflow: visible;
        }
    </style>

    <x-ui.page-header title="Users">
        <x-slot:actions>
            <x-ui.export-button :href="route('admin.users.export-credentials')" size="md">
                Export Users
            </x-ui.export-button>
            <x-ui.import-button id="openImportUsers" size="md" data-dialog-open="importUsersModal"
                aria-haspopup="dialog" aria-controls="importUsersModal">
                Import CSV
            </x-ui.import-button>
            <x-ui.button id="openCreateUser" type="button" data-dialog-open="createUserModal"
                aria-haspopup="dialog" aria-controls="createUserModal">
                <x-slot:icon><x-icons.plus /></x-slot:icon>
                Create User
            </x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @fragment('filter-users-nav')
    @include('admin.users.section-nav', ['active' => 'users'])
    @endfragment

    @if (session('success'))
        <x-ui.toast id="users-success-toast" :title="session('success')" />
    @endif

    <div class="mt-4 grid gap-4">
        @if (session('temporary_credentials'))
            <x-ui.panel title="Temporary Credentials Generated">
                <dl class="my-2 grid gap-1">
                    <div><dt class="inline font-semibold">Name</dt> <dd class="inline">{{ session('temporary_credentials.name') }}</dd></div>
                    <div><dt class="inline font-semibold">Username</dt> <dd class="inline">{{ session('temporary_credentials.username') }}</dd></div>
                    <div><dt class="inline font-semibold">Temporary Password</dt> <dd class="inline font-mono">{{ session('temporary_credentials.password') }}</dd></div>
                </dl>
                <p>Share the password securely. The user must change it at their next sign-in.</p>
            </x-ui.panel>
        @endif

        @if ($importResult)
            <x-ui.alert :variant="($importResult['credentials_unavailable'] ?? false) || $importResult['skipped'] ? 'warning' : 'info'"
                title="Import Results" :toast-duration="0">
                <p>{{ $importResult['imported'] }} created · {{ $importResult['skipped'] }} skipped</p>
                @if (! empty($importResult['errors']))
                    <ul class="mt-1 list-disc pl-4">
                        @foreach ($importResult['errors'] as $importError)
                            <li>{{ $importError }}</li>
                        @endforeach
                    </ul>
                @endif

                @if (! empty($importResult['credentials_url']))
                    <p class="my-2">The credentials download is available for 15 minutes in this session. Share each password securely.</p>
                    <x-ui.button :href="$importResult['credentials_url']" variant="secondary" size="sm">
                        <x-slot:icon><x-icons.download /></x-slot:icon>
                        Download Temporary Credentials
                    </x-ui.button>
                @elseif (! empty($importResult['credentials_unavailable']))
                    <p>Use Reset Password on each new account to issue temporary credentials.</p>
                @endif
            </x-ui.alert>
        @endif

        @if ($pageErrors->any())
            <x-ui.alert variant="error" title="Action Could Not Be Completed" :messages="$pageErrors->all()" />
        @endif

        @php
            $statusScope = array_diff_key($filters, ['status' => true]);
            $statusStyles = [
                'active' => ['circle-check', 'success'],
                'suspended' => ['clock', 'warning'],
                'inactive' => ['circle-minus', 'neutral'],
            ];
        @endphp
        @fragment('filter-users-summary')
        <x-ui.dashboard-cards aria-label="Account status summary" data-filter-region="users-status-summary">
            <x-ui.dashboard-card title="All users" icon="users" tone="info" :value="number_format($statusCounts->sum())"
                :href="route('admin.users.index', $statusScope)" :active="! isset($filters['status'])" small />
            @foreach ($statusOptions as $status => $label)
                <x-ui.dashboard-card :title="$label" :icon="$statusStyles[$status][0]" :tone="$statusStyles[$status][1]"
                    :value="number_format($statusCounts->get($status, 0))"
                    :href="route('admin.users.index', $statusScope + ['status' => $status])"
                    :active="($filters['status'] ?? null) === $status" small />
            @endforeach
        </x-ui.dashboard-cards>
        @endfragment

        @fragment('filter-users-results')
        <x-ui.table caption="User accounts" data-filter-region="users-results">
            <x-slot:toolbar>
                <x-ui.filter-toolbar :action="route('admin.users.index')" :reset-url="route('admin.users.index')"
                    submit-label="Apply filters" aria-label="Filter user accounts">
                    <x-ui.filter-search id="user-search" label="Search" :value="$filters['search'] ?? null"
                        placeholder="Name, username, department or role" />
                    <x-ui.field label="Creation Month" for="user-month" class="min-w-0 flex-[1_1_9.5rem] lg:flex-[1_1_0%]">
                        <x-ui.input id="user-month" name="month" type="month" :value="$filters['month'] ?? null" />
                    </x-ui.field>
                    <x-ui.filter-select id="user-role" name="role" label="Role" all-label="All roles"
                        :options="$roles" :value="$filters['role'] ?? null" />
                    <x-ui.filter-select id="user-status" name="status" label="Status" all-label="All statuses"
                        :options="$statusOptions" :value="$filters['status'] ?? null" />
                </x-ui.filter-toolbar>
            </x-slot:toolbar>

            <x-slot:head>
                <tr>
                    <th scope="col">User</th>
                    <th scope="col">Role</th>
                    <th scope="col">Area</th>
                    <th scope="col">Primary Branch</th>
                    <th scope="col">Status</th>
                    <th scope="col">Password Setup</th>
                    <th scope="col">Actions</th>
                </tr>
            </x-slot:head>

            @foreach ($users as $user)
                <tr>
                    <td data-label="User">
                        <div class="flex min-w-0 items-center gap-2">
                            <span aria-hidden="true" class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-[var(--ui-navy-700)] font-bold text-white">
                                {{ Str::upper(Str::substr($user->name, 0, 1)) }}
                            </span>
                            <span class="min-w-0 [overflow-wrap:anywhere]">
                                <span class="block font-semibold">{{ $user->name }}</span>
                                <span class="text-xs text-[var(--ui-ink-muted)]">{{ $user->username }}</span>
                            </span>
                        </div>
                    </td>
                    <td data-label="Role">
                        <div class="min-w-0 [overflow-wrap:anywhere]">
                            <span class="font-semibold">{{ $user->role_display_name }}</span>
                            @if ($user->department)
                                <span class="mt-1 block text-xs text-[var(--ui-ink-muted)]">{{ $user->department }}</span>
                            @endif
                        </div>
                    </td>
                    <td data-label="Area"><span class="min-w-0 [overflow-wrap:anywhere]">{{ $user->isSystemAdministrator() ? 'All Areas' : ($user->area?->name ?? 'All Areas') }}</span></td>
                    <td data-label="Primary Branch"><span class="min-w-0 [overflow-wrap:anywhere]">{{ $user->isSystemAdministrator() ? 'All Branches' : ($user->branch?->name ?? 'Not set') }}</span></td>
                    <td data-label="Status">
                        <x-ui.badge :variant="$user->account_status === 'suspended' ? 'danger' : $user->account_status">
                            {{ ucfirst($user->account_status) }}
                        </x-ui.badge>
                    </td>
                    <td data-label="Password Setup">
                        @if ($user->must_change_password && $user->imported_default_password)
                            <x-ui.badge variant="danger">Reset required</x-ui.badge>
                        @elseif ($user->must_change_password)
                            Change required
                        @else
                            Completed
                        @endif
                    </td>
                    <td data-label="Actions">
                        <div class="flex min-w-0 flex-wrap items-center gap-1.5 max-sm:justify-end">
                            <x-ui.button :href="route('admin.users.show', ['user' => $user] + $directoryQuery)" variant="secondary" size="sm" icon-only
                                aria-label="View {{ $user->name }}" title="View User">
                                <x-slot:icon><x-icons.eye /></x-slot:icon>
                            </x-ui.button>
                            <x-ui.button :href="route('admin.users.edit', ['user' => $user] + $directoryQuery)" variant="secondary" size="sm" icon-only
                                aria-label="Edit {{ $user->name }}" title="Edit User">
                                <x-slot:icon><x-icons.pencil /></x-slot:icon>
                            </x-ui.button>

                            @include('admin.users.account-action-buttons', ['target' => $user, 'compact' => true])
                        </div>
                    </td>
                </tr>
            @endforeach

            @if ($users->isEmpty())
                <x-slot:empty>
                    <div class="grid justify-items-center gap-3">
                        @if ($filters || $users->total())
                            <p>{{ $users->total() ? 'No users on this page.' : 'No users match these filters.' }}</p>
                            <x-ui.button :href="route('admin.users.index')" variant="secondary">Clear filters</x-ui.button>
                        @else
                            <p>No user accounts yet.</p>
                            <x-ui.button type="button" data-dialog-open="createUserModal" aria-haspopup="dialog" aria-controls="createUserModal">
                                Create User
                            </x-ui.button>
                        @endif
                    </div>
                </x-slot:empty>
            @endif

            @if ($users->hasPages())
                <x-slot:pagination>{{ $users->links() }}</x-slot:pagination>
            @endif
        </x-ui.table>
        @endfragment
    </div>

    <x-ui.dialog id="createUserModal" title="Create User" :open="$createErrors->any()" class="user-drawer">
        <form method="POST" action="{{ route('admin.users.store', $directoryQuery) }}" data-user-form data-user-directory-action
            data-user-pending="Creating user…">
            @csrf

            @if ($createErrors->any())
                <x-ui.alert variant="error" title="Please correct the following" :messages="$createErrors->all()"
                    class="mb-4" tabindex="-1" data-validation-summary />
            @endif

            @include('admin.users.form-fields', ['errorBag' => 'createUser', 'autofocusName' => ! $createErrors->any()])

            <p class="ui-field-hint mt-4">The account will receive a temporary password that must be changed at first sign-in.</p>

            <div class="mt-5 flex flex-wrap justify-end gap-2">
                <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
                <x-ui.button>Create User</x-ui.button>
            </div>
        </form>
    </x-ui.dialog>

    <x-ui.dialog id="importUsersModal" title="Import CSV" :open="$importErrors->any()" class="user-drawer user-drawer-import">
        <form method="POST" action="{{ route('admin.users.import', $directoryQuery) }}" enctype="multipart/form-data"
            data-user-directory-action data-user-pending="Importing users…">
            @csrf

            <x-ui.button :href="route('admin.users.import-template')" variant="secondary" size="sm" class="mb-4">
                <x-slot:icon><x-icons.download /></x-slot:icon>
                Download Template
            </x-ui.button>
            <x-ui.field label="CSV Import File" for="import_file" error-bag="importUsers" required
                hint="Use the downloaded CSV template. Each account gets a unique temporary password.">
                <x-ui.file-input name="import_file" error-bag="importUsers" accept=".csv,.txt" required autofocus
                    :aria-describedby="$importErrors->has('import_file') ? 'import_file-hint import_file-error' : 'import_file-hint'" />
            </x-ui.field>

            <div class="mt-5 flex flex-wrap justify-end gap-2">
                <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
                <x-ui.button>Import CSV</x-ui.button>
            </div>
        </form>
    </x-ui.dialog>

    @include('admin.users.account-action-dialog')
</x-app-layout>
