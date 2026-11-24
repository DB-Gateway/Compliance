<x-app-layout :page-title="$pageTitle">
    <style>
        .edit-header { display: flex; align-items: flex-start; justify-content: space-between; gap: 18px; margin-bottom: 20px; }
        .edit-header-actions { display: flex; align-items: center; gap: 10px; }
        .edit-eyebrow { margin: 0 0 6px; color: #f21f3a; font-size: 11px; font-weight: 800; letter-spacing: 1px; }
        .edit-title { margin: 0; color: #14213a; font-size: 25px; font-weight: 800; }
        .edit-subtitle { margin: 8px 0 0; color: #718096; font-size: 14px; }
        .edit-reset-button { border: 1px solid #f2c66d; border-radius: 8px; padding: 10px 14px; color: #8a5b00; background: #fff8e8; font-size: 13px; font-weight: 800; cursor: pointer; }
        .edit-card { border: 1px solid #e3eaf2; border-radius: 12px; background: #fff; }
        .edit-form { padding: 24px; }
        .edit-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 17px; }
        .edit-field label { display: block; margin-bottom: 7px; color: #41536a; font-size: 12px; font-weight: 800; }
        .edit-field input, .edit-field select { width: 100%; height: 42px; border: 1px solid #d7dee8; border-radius: 7px; padding: 0 11px; color: #23364d; background: #fff; outline: none; }
        .edit-note { margin-top: 19px; border: 1px solid #b9d5ff; border-radius: 8px; padding: 12px; color: #155cc2; background: #eff6ff; font-size: 12px; line-height: 1.5; }
        .edit-actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 22px; }
        .edit-button { border: 1px solid #d7dee8; border-radius: 8px; padding: 11px 16px; color: #41536a; background: #fff; font-size: 13px; font-weight: 800; text-decoration: none; cursor: pointer; }
        .edit-save { border-color: #246bfd; color: #fff; background: #246bfd; }
        .edit-errors { margin-bottom: 18px; border: 1px solid #ffc6ce; border-radius: 10px; padding: 14px 16px; color: #ad1830; background: #fff0f2; font-size: 13px; }
        @media (max-width: 760px) { .edit-header { flex-direction: column; } .edit-grid { grid-template-columns: 1fr; } }
    </style>

    <section class="edit-header">
        <div>
            <p class="edit-eyebrow">USER MANAGEMENT</p>
            <h2 class="edit-title">Edit User</h2>
            <p class="edit-subtitle">Update account role, access scope, and account status.</p>
        </div>

        <div class="edit-header-actions">
            <form method="POST" action="{{ route('admin.users.reset-password', $managedUser) }}"
                onsubmit="return confirm('Generate a new temporary password for {{ addslashes($managedUser->name) }}?');">
                @csrf
                <button class="edit-reset-button" type="submit">↻ Reset Password</button>
            </form>

            <a class="edit-button" href="{{ route('admin.users.index') }}">← Back to Users</a>
        </div>
    </section>

    @if ($errors->any())
        <section class="edit-errors">
            <strong>Please correct the following:</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="edit-card">
        <form class="edit-form" method="POST" action="{{ route('admin.users.update', $managedUser) }}">
            @csrf
            @method('PUT')

            <div class="edit-grid">
                <div class="edit-field">
                    <label for="name">Full Name *</label>
                    <input id="name" name="name" value="{{ old('name', $managedUser->name) }}" required>
                </div>

                <div class="edit-field">
                    <label for="username">Username *</label>
                    <input id="username" type="text" name="username" value="{{ old('username', $managedUser->username) }}" required>
                </div>

                <div class="edit-field">
                    <label for="system_role">User Role *</label>
                    <select id="system_role" name="system_role" required>
                        @foreach ($roles as $roleKey => $roleLabel)
                            <option value="{{ $roleKey }}" @selected(old('system_role', $managedUser->system_role) === $roleKey)>
                                {{ $roleLabel }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="edit-field">
                    <label for="department">Department</label>
                    <input id="department" name="department" list="editDepartmentList"
                        value="{{ old('department', $managedUser->department) }}">
                    @if (isset($departments) && $departments->isNotEmpty())
                        <datalist id="editDepartmentList">
                            @foreach ($departments as $dept)
                                <option value="{{ $dept->name }}">{{ $dept->name }}</option>
                            @endforeach
                        </datalist>
                    @endif
                </div>

                <div class="edit-field">
                    <label for="area_id">Assigned Area</label>
                    <select id="area_id" name="area_id">
                        <option value="">All Areas / Network-wide</option>
                        @foreach ($areas as $area)
                            <option value="{{ $area->id }}" @selected((string) old('area_id', $managedUser->area_id) === (string) $area->id)>
                                {{ $area->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="edit-field">
                    <label for="branch_id">Primary Branch</label>
                    <select id="branch_id" name="branch_id">
                        <option value="">None / Network-wide</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected((string) old('branch_id', $managedUser->branch_id) === (string) $branch->id)>
                                {{ $branch->name }}{{ $branch->area ? ' — '.$branch->area->name : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="edit-field">
                    <label for="account_status">Account Status *</label>
                    <select id="account_status" name="account_status" required>
                        <option value="active" @selected(old('account_status', $managedUser->account_status) === 'active')>Active</option>
                        <option value="inactive" @selected(old('account_status', $managedUser->account_status) === 'inactive')>Inactive</option>
                        <option value="suspended" @selected(old('account_status', $managedUser->account_status) === 'suspended')>Suspended</option>
                    </select>
                </div>
            </div>

            <div class="edit-note">
                System Administrators automatically receive full access across all areas and branches.
                DND accounts can be left network-wide or scoped to an assigned area.
            </div>

            <div class="edit-actions">
                <a class="edit-button" href="{{ route('admin.users.index') }}">Cancel</a>
                <button class="edit-button edit-save" type="submit">Save Changes</button>
            </div>
        </form>
    </section>
</x-app-layout>
