@php
    $user = $managedUser ?? null;
    $bag = $errors->getBag($errorBag);
    $selectedRole = old('system_role', $user?->system_role);
    $fallbackBranchIds = old('assigned_branches_present')
        ? []
        : ($user?->assignedBranches->modelKeys() ?? []);
    $selectedBranchIds = array_map('strval', array_filter((array) old('assigned_branch_ids', $fallbackBranchIds), 'is_scalar'));
    $assignmentError = $bag->first('assigned_branch_ids') ?: $bag->first('assigned_branch_ids.*');
@endphp

<div class="grid gap-4 sm:grid-cols-2">
    <x-ui.field label="Full Name" for="name" :error-bag="$errorBag" required>
        <x-ui.input name="name" :value="old('name', $user?->name)" :error-bag="$errorBag"
            :aria-describedby="$bag->has('name') ? 'name-error' : null" :autofocus="$autofocusName ?? false"
            required maxlength="255" autocomplete="off" />
    </x-ui.field>

    <x-ui.field label="Username" for="username" :error-bag="$errorBag" required>
        <x-ui.input name="username" :value="old('username', $user?->username)" :error-bag="$errorBag"
            :aria-describedby="$bag->has('username') ? 'username-error' : null" required maxlength="40" autocomplete="off" />
    </x-ui.field>

    <x-ui.field label="Email" for="email" :error-bag="$errorBag">
        <x-ui.input type="email" name="email" :value="old('email', $user?->recoveryEmail())" :error-bag="$errorBag"
            :aria-describedby="$bag->has('email') ? 'email-error' : null" maxlength="255" autocomplete="off" />
    </x-ui.field>

    <x-ui.field label="Department" for="department" :error-bag="$errorBag">
        <x-ui.input name="department" list="user-departments" :value="old('department', $user?->department)"
            :error-bag="$errorBag" :aria-describedby="$bag->has('department') ? 'department-error' : null" maxlength="100" />
        <datalist id="user-departments">
            @foreach ($departments as $department)
                <option value="{{ $department->name }}"></option>
            @endforeach
        </datalist>
    </x-ui.field>

    <x-ui.field label="User Role" for="system_role" :error-bag="$errorBag" required>
        <x-ui.select name="system_role" :error-bag="$errorBag"
            :aria-describedby="$bag->has('system_role') ? 'system_role-error' : null" required>
            <option value="" disabled @selected(! $selectedRole)>Select role</option>
            @foreach ($roles as $roleKey => $roleLabel)
                <option value="{{ $roleKey }}" @selected($selectedRole === $roleKey)>{{ $roleLabel }}</option>
            @endforeach
        </x-ui.select>
    </x-ui.field>

    @if ($user)
        <x-ui.field label="Account Status" for="account_status" :error-bag="$errorBag" required>
            <x-ui.select name="account_status" :error-bag="$errorBag"
                :aria-describedby="$bag->has('account_status') ? 'account_status-error' : null" required>
                @foreach (['active' => 'Active', 'inactive' => 'Inactive', 'suspended' => 'Suspended'] as $status => $label)
                    <option value="{{ $status }}" @selected(old('account_status', $user->account_status) === $status)>{{ $label }}</option>
                @endforeach
            </x-ui.select>
        </x-ui.field>
    @endif
</div>

<p data-full-access hidden class="ui-field-hint mt-4">System Administrators have access to all areas and branches.</p>

<fieldset data-user-scope class="mt-5 border-t border-[var(--ui-border)] pt-4">
    <div class="grid gap-4 sm:grid-cols-2">
        <x-ui.field label="Assigned Area" for="area_id" :error-bag="$errorBag">
            <x-ui.select name="area_id" :error-bag="$errorBag" :aria-describedby="$bag->has('area_id') ? 'area_id-error' : null">
                <option value="">All Areas / Network-wide</option>
                @foreach ($areas as $area)
                    <option value="{{ $area->id }}" @selected((string) old('area_id', $user?->area_id) === (string) $area->id)>
                        {{ $area->name }}{{ $area->is_active ? '' : ' (Inactive)' }}
                    </option>
                @endforeach
            </x-ui.select>
        </x-ui.field>

        <x-ui.field label="Primary Branch" for="branch_id" :error-bag="$errorBag">
            <x-ui.select name="branch_id" :error-bag="$errorBag"
                :aria-describedby="$bag->has('branch_id') ? 'branch_id-error' : null">
                <option value="">No primary branch</option>
                @foreach ($branches as $branch)
                    <option value="{{ $branch->id }}" data-area-id="{{ $branch->area_id }}"
                        @selected((string) old('branch_id', $user?->branch_id) === (string) $branch->id)>
                        {{ $branch->name }}{{ $branch->area ? ' — '.$branch->area->name : '' }}{{ $branch->is_active ? '' : ' (Inactive)' }}
                    </option>
                @endforeach
            </x-ui.select>
        </x-ui.field>
    </div>

    <div class="mt-4">
        @if ($user)
            <input type="hidden" name="assigned_branches_present" value="1">
        @endif
        @include('admin.users.additional-branch-picker')
    </div>
</fieldset>

@include('admin.users.branch-options-script')
