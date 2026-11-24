<x-app-layout :page-title="$pageTitle">
    <style>
        .user-actions { display: flex; align-items: center; gap: 6px; white-space: nowrap; }
        .user-action-button {
            display: inline-flex; width: 30px; height: 30px; align-items: center; justify-content: center;
            border: 1px solid #dbe3ed; border-radius: 6px; color: #41536a; background: #fff;
            font-size: 13px; font-weight: 800; text-decoration: none; cursor: pointer;
        }
        .user-action-button:hover { border-color: #246bfd; color: #246bfd; background: #eff6ff; }
        .user-action-reset:hover { border-color: #f59e0b; color: #9a6700; background: #fff8e8; }
        .user-action-delete:hover { border-color: #ef4444; color: #d61f36; background: #fff0f2; }
        .user-action-disabled { cursor: not-allowed; opacity: .35; }
        .success-notice { margin-bottom: 16px; border: 1px solid #b7e2c6; border-radius: 9px; padding: 12px 14px; color: #165d31; background: #effbf3; font-size: 13px; font-weight: 700; }
        .credential-notice { margin-bottom: 16px; border: 1px solid #b9d5ff; border-radius: 9px; padding: 14px 16px; color: #123e84; background: #eef6ff; font-size: 13px; line-height: 1.6; }
        .form-errors { margin-bottom: 16px; border: 1px solid #ffc6ce; border-radius: 9px; padding: 12px 16px; color: #ad1830; background: #fff0f2; font-size: 13px; }
        .create-user-modal { position: fixed; z-index: 1000; inset: 0; display: none; justify-content: flex-end; background: rgba(4, 15, 27, .52); }
        .create-user-modal.is-open { display: flex; }
        .create-user-drawer { width: min(100%, 650px); min-height: 100vh; overflow-y: auto; background: #fff; box-shadow: -18px 0 45px rgba(0, 0, 0, .22); }
        .drawer-header { display: flex; justify-content: space-between; gap: 16px; padding: 24px 26px 20px; border-bottom: 1px solid #e7edf4; }
        .drawer-eyebrow { margin: 0 0 6px; color: #f21f3a; font-size: 10px; font-weight: 800; letter-spacing: 1px; }
        .drawer-header h3 { margin: 0; color: #14213a; font-size: 21px; font-weight: 800; }
        .drawer-header p:not(.drawer-eyebrow) { margin: 7px 0 0; color: #718096; font-size: 13px; }
        .drawer-close { width: 34px; height: 34px; border: 1px solid #dbe3ed; border-radius: 7px; color: #41536a; background: #fff; font-size: 23px; line-height: 1; cursor: pointer; }
        .drawer-form { padding: 24px 26px; }
        .create-user-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
        .create-user-field label { display: block; margin-bottom: 6px; color: #41536a; font-size: 12px; font-weight: 800; }
        .create-user-field input, .create-user-field select { width: 100%; height: 42px; border: 1px solid #d7dee8; border-radius: 7px; padding: 0 11px; color: #23364d; background: #fff; outline: none; }
        .create-user-field select[multiple] { height: 112px; padding: 8px; }
        .drawer-security-note { margin-top: 18px; border: 1px solid #b9d5ff; border-radius: 8px; padding: 11px 12px; color: #155cc2; background: #eff6ff; font-size: 12px; line-height: 1.5; }
        .drawer-actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 24px; }
        .drawer-cancel { border: 1px solid #cbd5e1; border-radius: 8px; padding: 11px 18px; color: #334155; background: #fff; font-size: 13px; font-weight: 800; cursor: pointer; }
        .create-user-submit { border: 0; border-radius: 8px; padding: 11px 18px; color: #fff; background: #246bfd; font-size: 13px; font-weight: 800; cursor: pointer; }
        .user-page-header { display: flex; align-items: flex-start; justify-content: space-between; gap: 20px; margin-bottom: 24px; }
        .user-page-eyebrow { margin: 0 0 6px; color: #f21f3a; font-size: 11px; font-weight: 800; letter-spacing: 1.2px; }
        .user-page-title { margin: 0; color: #14213a; font-size: 28px; font-weight: 800; }
        .user-page-subtitle { margin: 8px 0 0; color: #718096; font-size: 14px; }
        .user-header-actions { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .header-tool-button { border: 1px solid #cbd5e1; border-radius: 8px; padding: 10px 14px; color: #334155; background: #fff; font-size: 13px; font-weight: 700; text-decoration: none; cursor: pointer; }
        .header-tool-button.export-button { border-color: #246bfd; color: #fff; background: #246bfd; }
        .create-user-button { border: 0; border-radius: 8px; padding: 10px 18px; color: #fff; background: #b42338; font-size: 13px; font-weight: 800; cursor: pointer; }
        .user-summary-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; margin-bottom: 24px; }
        .user-summary-card { padding: 18px 20px; border: 1px solid #dbe5f1; border-radius: 12px; background: #fff; }
        .user-summary-label { color: #64748b; font-size: 12px; font-weight: 700; }
        .user-summary-value { margin: 8px 0 0; color: #0b2447; font-size: 26px; font-weight: 800; }
        .user-panel { border: 1px solid #dbe5f1; border-radius: 12px; background: #fff; overflow: hidden; }
        .user-toolbar { display: flex; align-items: center; gap: 10px; padding: 14px 16px; border-bottom: 1px solid #e7edf5; flex-wrap: wrap; }
        .user-search { flex: 1; min-width: 220px; height: 40px; padding: 0 12px; border: 1px solid #cbd8e8; border-radius: 7px; font-size: 13px; }
        .user-table-wrap { overflow-x: auto; }
        .user-table { width: 100%; min-width: 820px; border-collapse: collapse; }
        .user-table th { padding: 12px 14px; background: #f8fafc; border-bottom: 1px solid #e7edf5; color: #657895; font-size: 11px; font-weight: 800; text-transform: uppercase; text-align: left; }
        .user-table td { padding: 14px; border-bottom: 1px solid #edf1f6; color: #2d3e56; font-size: 13px; vertical-align: middle; }
        .user-name { display: flex; align-items: center; gap: 10px; font-weight: 700; color: #12213d; }
        .user-avatar { width: 34px; height: 34px; display: grid; place-items: center; border-radius: 50%; background: #143352; color: #fff; font-size: 12px; font-weight: 800; flex-shrink: 0; }
        .role-badge { display: inline-flex; padding: 4px 9px; border-radius: 999px; font-size: 11px; font-weight: 800; }
        .role-admin { background: #fff1f2; color: #b42338; }
        .role-dnd { background: #e8f0ff; color: #174ea6; }
        .status-badge { display: inline-flex; padding: 4px 9px; border-radius: 999px; font-size: 11px; font-weight: 800; }
        @media (max-width: 960px) { .user-summary-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } .user-page-header { flex-direction: column; } }
        @media (max-width: 640px) { .user-summary-grid, .create-user-grid { grid-template-columns: 1fr; } }
    </style>

    <section class="user-page-header">
        <div>
            <p class="user-page-eyebrow">ADMINISTRATION</p>
            <h2 class="user-page-title">User Management</h2>
            <p class="user-page-subtitle">Manage System Administrator and DND (Dealers Network Development) accounts.</p>
        </div>

        <div class="user-header-actions">
            <a href="{{ route('admin.users.import-template') }}" class="header-tool-button">↓ Download Template</a>
            <button type="button" class="header-tool-button" id="openImportUsers">↑ Import Users</button>
            <a href="{{ route('admin.users.export-credentials') }}" class="header-tool-button export-button">⇩ Export Credentials</a>
            <button class="create-user-button" type="button" onclick="openCreateUserModal()">＋ Create User</button>
        </div>
    </section>

    @if (session('temporary_credentials'))
        <section class="credential-notice">
            <strong>Temporary credentials generated.</strong><br>
            Name: {{ session('temporary_credentials.name') }}<br>
            Username: {{ session('temporary_credentials.username') }}<br>
            Temporary Password: <strong>{{ session('temporary_credentials.password') }}</strong><br>
            The user must change this password on first login. Share it securely.
        </section>
    @endif

    @if (session('success'))
        <section class="success-notice">{{ session('success') }}</section>
    @endif

    @if (session('import_result'))
        <section class="success-notice">
            Import completed. Created: {{ session('import_result.imported') }} | Skipped: {{ session('import_result.skipped') }}
            @if (count(session('import_result.errors', [])))
                <ul style="margin:8px 0 0 18px; font-weight:400;">
                    @foreach (session('import_result.errors') as $importError)
                        <li>{{ $importError }}</li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    @if ($errors->any())
        <section class="form-errors">
            <strong>Please correct the following:</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="user-summary-grid">
        <article class="user-summary-card">
            <div class="user-summary-label">Active Users</div>
            <p class="user-summary-value">{{ $counts['active'] }}</p>
        </article>

        <article class="user-summary-card">
            <div class="user-summary-label">System Administrators</div>
            <p class="user-summary-value">{{ $counts['system_admins'] }}</p>
        </article>

        <article class="user-summary-card">
            <div class="user-summary-label">DND Accounts</div>
            <p class="user-summary-value">{{ $counts['dnd'] }}</p>
        </article>

        <article class="user-summary-card">
            <div class="user-summary-label">Pending Password Change</div>
            <p class="user-summary-value">{{ $counts['password_change_required'] }}</p>
        </article>
    </section>

    <div class="create-user-modal" id="createUserModal" data-has-errors="{{ $errors->any() && ! $errors->has('import_file') ? 'true' : 'false' }}">
        <div class="create-user-drawer">
            <div class="drawer-header">
                <div>
                    <p class="drawer-eyebrow">ADMINISTRATION</p>
                    <h3>Create New User</h3>
                    <p>Provision a System Administrator or DND account.</p>
                </div>
                <button class="drawer-close" type="button" onclick="closeCreateUserModal()">×</button>
            </div>

            <form method="POST" action="{{ route('admin.users.store') }}" class="drawer-form">
                @csrf

                <div class="create-user-grid">
                    <div class="create-user-field">
                        <label for="name">Full Name *</label>
                        <input id="name" name="name" value="{{ old('name') }}" required>
                    </div>
                    <div class="create-user-field">
                        <label for="username">Username *</label>
                        <input id="username" type="text" name="username" value="{{ old('username') }}" required>
                    </div>
                    <div class="create-user-field">
                        <label for="system_role">User Role *</label>
                        <select id="system_role" name="system_role" required>
                            <option value="" {{ old('system_role') ? '' : 'selected' }} disabled>Select role</option>
                            @foreach ($roles as $roleKey => $roleLabel)
                                <option value="{{ $roleKey }}" @selected(old('system_role') === $roleKey)>
                                    {{ $roleLabel }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="create-user-field">
                        <label for="department">Department</label>
                        <input id="department" name="department" list="departmentList" value="{{ old('department', 'Dealers Network Development') }}">
                        @if (isset($departments) && $departments->isNotEmpty())
                            <datalist id="departmentList">
                                @foreach ($departments as $dept)
                                    <option value="{{ $dept->name }}">{{ $dept->name }}</option>
                                @endforeach
                            </datalist>
                        @endif
                    </div>

                    <div class="create-user-field">
                        <label for="area_id">Assigned Area</label>
                        <select id="area_id" name="area_id">
                            <option value="">All Areas / Network-wide</option>
                            @foreach ($areas as $area)
                                <option value="{{ $area->id }}" @selected((string) old('area_id') === (string) $area->id)>
                                    {{ $area->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="create-user-field">
                        <label for="branch_id">Primary Branch (Optional)</label>
                        <select id="branch_id" name="branch_id">
                            <option value="">None / Network-wide</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}"
                                    data-area-id="{{ $branch->area_id }}"
                                    @selected((string) old('branch_id') === (string) $branch->id)>
                                    {{ $branch->name }}{{ $branch->area ? ' — '.$branch->area->name : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="drawer-security-note">
                    A 12-character temporary password will be generated automatically. The user must change it on first login.
                </div>

                <div class="drawer-actions">
                    <button class="drawer-cancel" type="button" onclick="closeCreateUserModal()">Cancel</button>
                    <button class="create-user-submit" type="submit">Create User &amp; Generate Password</button>
                </div>
            </form>
        </div>
    </div>

    <div class="create-user-modal" id="importUsersModal">
        <div class="create-user-drawer" style="width:min(100%, 560px);">
            <div class="drawer-header">
                <div>
                    <p class="drawer-eyebrow">BULK USER IMPORT</p>
                    <h3>Import Users</h3>
                    <p>Upload the completed CSV template to create multiple accounts.</p>
                </div>
                <button type="button" class="drawer-close" id="closeImportUsers">×</button>
            </div>
            <form method="POST" action="{{ route('admin.users.import') }}" enctype="multipart/form-data" class="drawer-form">
                @csrf
                <label style="display:block; margin-bottom:8px; font-size:13px; font-weight:800; color:#41536a;">CSV Import File *</label>
                <input type="file" name="import_file" accept=".csv,.txt" required
                    style="width:100%; border:1px solid #cfd9e7; border-radius:8px; padding:11px; font-size:13px;">
                @error('import_file')
                    <p style="margin:8px 0 0; color:#d61f36; font-size:12px;">{{ $message }}</p>
                @enderror
                <div class="drawer-security-note">
                    <strong>Default temporary password:</strong> Gateway@2026<br>
                    Every imported user must change this password on first login.<br><br>
                    Allowed roles: <code>system_admin</code>, <code>dnd</code>.
                </div>
                <div class="drawer-actions">
                    <button type="button" class="drawer-cancel" id="cancelImportUsers">Cancel</button>
                    <button type="submit" class="create-user-submit">Import Users</button>
                </div>
            </form>
        </div>
    </div>

    <section class="user-panel" data-filter-region="results">
        <form class="user-toolbar" method="GET" action="{{ route('admin.users.index') }}">
            <input class="user-search" type="search" name="search" value="{{ request('search') }}"
                placeholder="Search name, username, or role...">
            <x-ui.input name="month" type="month" aria-label="Account creation month" :value="$month" />
            <button class="create-user-submit" type="submit">Search</button>
            <x-ui.button :href="route('admin.users.index')" variant="secondary">Reset</x-ui.button>
        </form>

        <div class="user-table-wrap">
            <table class="user-table">
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Role</th>
                        <th>Area</th>
                        <th>Primary Branch</th>
                        <th>Status</th>
                        <th>Password Setup</th>
                        <th style="width: 145px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        @php
                            $roleClass = $user->isSystemAdministrator() ? 'role-admin' : 'role-dnd';
                        @endphp
                        <tr>
                            <td>
                                <div class="user-name">
                                    <span class="user-avatar">{{ strtoupper(substr($user->name, 0, 1)) }}</span>
                                    <span>
                                        {{ $user->name }}<br>
                                        <small style="color:#718096;font-weight:400;">{{ $user->username }}</small>
                                    </span>
                                </div>
                            </td>
                            <td>
                                <span class="role-badge {{ $roleClass }}">
                                    {{ $user->role_display_name }}
                                </span>
                                @if ($user->department)
                                    <small style="display:block; color:#718096; font-size:11px; margin-top:3px;">{{ $user->department }}</small>
                                @endif
                            </td>
                            <td>{{ $user->isSystemAdministrator() ? 'All Areas' : ($user->area?->name ?? 'All Areas / Not Set') }}</td>
                            <td>{{ $user->isSystemAdministrator() ? 'All Branches' : ($user->branch?->name ?? '—') }}</td>
                            <td>
                                <span class="status-badge {{ $user->account_status === 'active' ? 'status-active' : 'status-other' }}">
                                    {{ ucfirst($user->account_status) }}
                                </span>
                            </td>
                            <td>{{ $user->must_change_password ? 'Change required' : 'Completed' }}</td>

                            <td>
                                <div class="user-actions">
                                    <a class="user-action-button" href="{{ route('admin.users.show', $user) }}" title="View User">👁</a>
                                    <a class="user-action-button" href="{{ route('admin.users.edit', $user) }}" title="Edit User">✎</a>

                                    <form method="POST" action="{{ route('admin.users.reset-password', $user) }}"
                                        onsubmit="return confirm('Generate a new temporary password for {{ addslashes($user->name) }}?');">
                                        @csrf
                                        <button class="user-action-button user-action-reset" type="submit" title="Reset Password">↻</button>
                                    </form>

                                    @if (auth()->id() !== $user->id)
                                        <form method="POST" action="{{ route('admin.users.destroy', $user) }}"
                                            onsubmit="return confirm('Delete {{ addslashes($user->name) }}? This action cannot be undone.');">
                                            @csrf
                                            @method('DELETE')
                                            <button class="user-action-button user-action-delete" type="submit" title="Delete User">🗑</button>
                                        </form>
                                    @else
                                        <button class="user-action-button user-action-disabled" type="button" title="You cannot delete your own account" disabled>🗑</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" style="padding:36px;text-align:center;color:#8795a8;">No users found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <div style="margin-top:16px;" data-filter-region="pagination">
        {{ $users->links() }}
    </div>

    <script>
        function openCreateUserModal() {
            document.getElementById('createUserModal')?.classList.add('is-open');
        }
        function closeCreateUserModal() {
            document.getElementById('createUserModal')?.classList.remove('is-open');
        }
        document.addEventListener('DOMContentLoaded', () => {
            const createModal = document.getElementById('createUserModal');
            if (createModal?.dataset.hasErrors === 'true') {
                openCreateUserModal();
            }
            const importModal = document.getElementById('importUsersModal');
            document.getElementById('openImportUsers')?.addEventListener('click', () => importModal?.classList.add('is-open'));
            document.getElementById('closeImportUsers')?.addEventListener('click', () => importModal?.classList.remove('is-open'));
            document.getElementById('cancelImportUsers')?.addEventListener('click', () => importModal?.classList.remove('is-open'));
        });
    </script>
</x-app-layout>
