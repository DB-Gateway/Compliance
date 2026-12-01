<x-app-layout :page-title="$pageTitle">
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

    <x-ui.page-header eyebrow="ADMINISTRATION" title="User Management">
        <x-slot:actions>
            <x-ui.button :href="route('admin.users.import-template')" variant="secondary">
                <x-slot:icon><x-icons.download /></x-slot:icon>
                Download Template
            </x-ui.button>
            <x-ui.import-button id="openImportUsers" size="md" data-dialog-open="importUsersModal"
                aria-haspopup="dialog" aria-controls="importUsersModal">
                Import Users
            </x-ui.import-button>
            <x-ui.export-button :href="route('admin.users.export-credentials')" size="md">
                Export Users
            </x-ui.export-button>
            <x-ui.button id="openCreateUser" type="button" data-dialog-open="createUserModal"
                aria-haspopup="dialog" aria-controls="createUserModal">
                <x-slot:icon><x-icons.plus /></x-slot:icon>
                Create User
            </x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mt-4 grid gap-4">
        @if (session('temporary_credentials'))
            <x-ui.alert title="Temporary Credentials Generated">
                <dl class="my-2 grid gap-1">
                    <div><dt class="inline font-semibold">Name</dt> <dd class="inline">{{ session('temporary_credentials.name') }}</dd></div>
                    <div><dt class="inline font-semibold">Username</dt> <dd class="inline">{{ session('temporary_credentials.username') }}</dd></div>
                    <div><dt class="inline font-semibold">Temporary Password</dt> <dd class="inline font-mono">{{ session('temporary_credentials.password') }}</dd></div>
                </dl>
                <p>Share the password securely. The user must change it at first sign-in.</p>
            </x-ui.alert>
        @endif

        @if (session('success'))
            <x-ui.alert variant="success">{{ session('success') }}</x-ui.alert>
        @endif

        @if ($importResult)
            <x-ui.alert :variant="($importResult['credentials_unavailable'] ?? false) || $importResult['skipped'] ? 'warning' : 'success'"
                title="Import Complete">
                <p>{{ $importResult['imported'] }} created · {{ $importResult['skipped'] }} skipped</p>
                @if (! empty($importResult['errors']))
                    <ul class="ui-alert-list">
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

        <dl class="grid gap-3 sm:grid-cols-2 xl:grid-cols-6">
            @foreach ([
                'active' => 'Active Users',
                'system_admins' => 'System Administrators',
                'dnd' => 'DND Accounts',
                'permits_licenses' => 'Permits & Licenses',
                'bir' => 'BIR Team',
                'password_change_required' => 'Pending Password Change',
            ] as $key => $label)
                <div class="rounded-xl border border-[var(--ui-border)] bg-white px-4 py-3">
                    <dt class="text-xs font-semibold text-[var(--ui-ink-muted)]">{{ $label }}</dt>
                    <dd class="mt-1 text-2xl font-bold text-[var(--ui-ink-strong)]">{{ $counts[$key] }}</dd>
                </div>
            @endforeach
        </dl>

        <x-ui.table caption="User accounts" data-filter-region="results">
            <x-slot:toolbar>
                <x-ui.filter-toolbar :action="route('admin.users.index')" :reset-url="route('admin.users.index')"
                    aria-label="Filter user accounts">
                    <x-ui.filter-search id="user-search" label="Search Users" :value="request('search')"
                        placeholder="Search by name, username, or role" />
                    <x-ui.field label="Account Creation Month" for="user-month">
                        <x-ui.input id="user-month" name="month" type="month" :value="$month" />
                    </x-ui.field>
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
                            <span class="min-w-0 break-words">
                                <span class="block font-semibold">{{ $user->name }}</span>
                                <span class="text-xs text-[var(--ui-ink-muted)]">{{ $user->username }}</span>
                            </span>
                        </div>
                    </td>
                    <td data-label="Role">
                        <div class="min-w-0">
                            <x-ui.badge :variant="$user->isSystemAdministrator() ? 'brand' : ($user->isPermitsLicenses() ? 'resolved' : 'info')">
                                {{ $user->role_display_name }}
                            </x-ui.badge>
                            @if ($user->department)
                                <span class="mt-1 block text-xs text-[var(--ui-ink-muted)]">{{ $user->department }}</span>
                            @endif
                        </div>
                    </td>
                    <td data-label="Area">{{ $user->isSystemAdministrator() ? 'All Areas' : ($user->area?->name ?? 'All Areas') }}</td>
                    <td data-label="Primary Branch">{{ $user->isSystemAdministrator() ? 'All Branches' : ($user->branch?->name ?? 'Not set') }}</td>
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
                        <div class="flex flex-wrap items-center gap-1.5">
                            <x-ui.button :href="route('admin.users.show', $user)" variant="secondary" size="sm" icon-only
                                aria-label="View {{ $user->name }}" title="View User">
                                <x-slot:icon><x-icons.eye /></x-slot:icon>
                            </x-ui.button>
                            <x-ui.button :href="route('admin.users.edit', $user)" variant="secondary" size="sm" icon-only
                                aria-label="Edit {{ $user->name }}" title="Edit User">
                                <x-slot:icon><x-icons.pencil /></x-slot:icon>
                            </x-ui.button>

                            @unless ($user->is(auth()->user()))
                                <form method="POST" action="{{ route('admin.users.reset-password', $user) }}"
                                    data-confirm-message="Generate a new temporary password for {{ $user->name }}?"
                                    onsubmit="return confirm(this.dataset.confirmMessage)">
                                    @csrf
                                    <x-ui.button variant="secondary" size="sm" icon-only
                                        aria-label="Reset password for {{ $user->name }}" title="Reset Password">
                                        <x-slot:icon><x-icons.lock-keyhole /></x-slot:icon>
                                    </x-ui.button>
                                </form>
                                <form method="POST" action="{{ route('admin.users.destroy', $user) }}"
                                    data-confirm-message="Delete {{ $user->name }}? This action cannot be undone."
                                    onsubmit="return confirm(this.dataset.confirmMessage)">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.button variant="soft-danger" size="sm" title="Delete User"
                                        aria-label="Delete {{ $user->name }}">Delete</x-ui.button>
                                </form>
                            @endunless
                        </div>
                    </td>
                </tr>
            @endforeach

            @if ($users->isEmpty())
                <x-slot:empty>No users found.</x-slot:empty>
            @endif

            @if ($users->hasPages())
                <x-slot:pagination>{{ $users->links() }}</x-slot:pagination>
            @endif
        </x-ui.table>
    </div>

    <x-ui.dialog id="createUserModal" title="Create New User" :open="$createErrors->any()" class="user-drawer">
        <form method="POST" action="{{ route('admin.users.store') }}" data-user-form>
            @csrf

            @if ($createErrors->any())
                <x-ui.alert variant="error" title="Please correct the following" :messages="$createErrors->all()"
                    class="mb-4" tabindex="-1" autofocus />
            @endif

            @include('admin.users.form-fields', ['errorBag' => 'createUser', 'autofocusName' => ! $createErrors->any()])

            <p class="ui-field-hint mt-4">The account will receive a temporary password that must be changed at first sign-in.</p>

            <div class="mt-5 flex flex-wrap justify-end gap-2">
                <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
                <x-ui.button>Create User &amp; Generate Password</x-ui.button>
            </div>
        </form>
    </x-ui.dialog>

    <x-ui.dialog id="importUsersModal" title="Import Users" :open="$importErrors->any()" class="user-drawer user-drawer-import">
        <form method="POST" action="{{ route('admin.users.import') }}" enctype="multipart/form-data">
            @csrf

            <x-ui.field label="CSV Import File" for="import_file" error-bag="importUsers" required
                hint="Use the downloaded CSV template. Each account gets a unique temporary password.">
                <x-ui.file-input name="import_file" error-bag="importUsers" accept=".csv,.txt" required autofocus
                    :aria-describedby="$importErrors->has('import_file') ? 'import_file-hint import_file-error' : 'import_file-hint'" />
            </x-ui.field>

            <div class="mt-5 flex flex-wrap justify-end gap-2">
                <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
                <x-ui.button>Import Users</x-ui.button>
            </div>
        </form>
    </x-ui.dialog>

    <script>
        for (const [drawer, opener] of [
            ['createUserModal', 'openCreateUser'],
            ['importUsersModal', 'openImportUsers'],
        ]) {
            document.getElementById(drawer).addEventListener('close', () => {
                document.getElementById(opener)?.focus();
            });
        }
    </script>
</x-app-layout>
