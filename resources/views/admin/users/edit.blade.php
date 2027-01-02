<x-app-layout :page-title="$pageTitle">
    @php
        $directoryQuery = request()->only(['search', 'month', 'role', 'status', 'page']);
        $accountRoute = ['user' => $managedUser] + $directoryQuery;
        $editErrors = $errors->getBag('default');
        $stale = $editErrors->hasAny(['expected_system_role', 'expected_account_status']);
        $expectedRole = old('expected_system_role', $managedUser->system_role);
        $expectedStatus = old('expected_account_status', $managedUser->account_status);
    @endphp

    <x-ui.page-header title="Edit User">
        <x-slot:actions>
            @include('admin.users.account-action-buttons', ['target' => $managedUser, 'compact' => false, 'statuses' => false])
            <x-ui.button :href="route('admin.users.index', $directoryQuery)" variant="secondary">Back to Users</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.panel class="mt-4">
        @if ($editErrors->any())
            <x-ui.alert variant="error" title="Changes Could Not Be Saved" class="mb-4" tabindex="-1" data-validation-summary>
                <ul class="mt-1 list-disc pl-4">
                    @foreach ($editErrors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        <form id="edit-user-form" method="POST" action="{{ route('admin.users.update', $accountRoute) }}"
            data-user-form data-user-role-confirm data-user-pending="Saving changes…"
            data-user-current-area="{{ $managedUser->area_id }}" data-user-current-branch="{{ $managedUser->branch_id }}"
            data-user-current-area-label="{{ $managedUser->area?->name }}" data-user-current-branch-label="{{ $managedUser->branch?->name }}"
            data-user-current-department="{{ $managedUser->department }}"
            data-user-current-additional="{{ implode(',', $managedUser->assignedBranches->modelKeys()) }}">
            @csrf
            @method('PUT')
            <input type="hidden" name="expected_system_role" value="{{ is_string($expectedRole) ? $expectedRole : '' }}">
            <input type="hidden" name="expected_account_status" value="{{ is_string($expectedStatus) ? $expectedStatus : '' }}">

            @include('admin.users.form-fields', ['errorBag' => 'default'])

            <div class="ui-sticky-section-actions mt-5">
                <x-ui.button :href="route('admin.users.index', $directoryQuery)" variant="secondary" size="sm">Cancel</x-ui.button>
                @if ($stale)
                    <x-ui.button :href="route('admin.users.edit', $accountRoute)" variant="secondary" size="sm">Reload User</x-ui.button>
                @endif
                <x-ui.button size="sm" :disabled="$stale">Save Changes</x-ui.button>
            </div>
        </form>
    </x-ui.panel>

    <x-ui.dialog id="userRoleChangeDialog" title="Confirm Role Change" size="sm" aria-describedby="user-role-impact">
        <p class="font-semibold break-words">{{ $managedUser->name }}</p>
        <p class="mt-2 break-words"><span>{{ $managedUser->role_display_name }}</span> → <strong data-new-role-label></strong></p>
        <ul class="mt-3 space-y-1 break-words" data-assignment-changes></ul>
        <p id="user-role-impact" class="mt-3">This ends all current sessions. The user must sign in again with the new role.</p>

        <x-slot:footer>
            <x-ui.button type="button" variant="secondary" data-dialog-close autofocus>Cancel</x-ui.button>
            <x-ui.button form="edit-user-form" data-role-confirm-submit>Change Role</x-ui.button>
        </x-slot:footer>
    </x-ui.dialog>

    @include('admin.users.account-action-dialog')
</x-app-layout>
