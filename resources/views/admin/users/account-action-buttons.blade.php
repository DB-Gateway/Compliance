@unless ($target->is(auth()->user()))
    @php
        $statusActions = ($statuses ?? true) ? match ($target->account_status) {
            \App\Models\User::STATUS_ACTIVE => [
                'suspended' => ['Suspend', 'Suspending account…', 'This temporarily blocks sign-in and ends all current sessions.'],
                'inactive' => ['Deactivate', 'Deactivating account…', 'This blocks sign-in and ends all current sessions. Ownership and history are kept.'],
            ],
            \App\Models\User::STATUS_SUSPENDED => [
                'active' => ['Reactivate', 'Reactivating account…', 'This restores access. The user must sign in again and any password setup requirement still applies.'],
                'inactive' => ['Deactivate', 'Deactivating account…', 'This keeps sign-in blocked. Ownership and history are kept.'],
            ],
            \App\Models\User::STATUS_INACTIVE => [
                'active' => ['Reactivate', 'Reactivating account…', 'This restores access. The user must sign in again and any password setup requirement still applies.'],
            ],
            default => [],
        } : [];
        $accountRoute = ['user' => $target] + $directoryQuery;
    @endphp

    <x-ui.button type="button" variant="secondary" :size="$compact ? 'sm' : 'md'" :icon-only="$compact"
        aria-label="Reset password for {{ $target->name }}" title="Reset Password" aria-haspopup="dialog" aria-controls="accountActionDialog"
        data-dialog-open="accountActionDialog" data-user-action-url="{{ route('admin.users.reset-password', $accountRoute) }}"
        data-user-action-title="Reset Password for {{ $target->name }}" data-user-action-label="Reset Password"
        data-user-action-pending="Resetting password…"
        data-user-action-message="This ends all current sessions and issues a temporary password the user must change at sign-in.">
        <x-slot:icon><x-icons.lock-keyhole /></x-slot:icon>
        @unless ($compact) Reset Password @endunless
    </x-ui.button>

    @foreach ($statusActions as $status => [$label, $pending, $message])
        <x-ui.button type="button" variant="secondary" size="sm" aria-haspopup="dialog" aria-controls="accountActionDialog"
            aria-label="{{ $label }} {{ $target->name }}" data-dialog-open="accountActionDialog"
            data-user-action-url="{{ route('admin.users.status', $accountRoute) }}" data-user-action-status="{{ $status }}"
            data-user-current-status="{{ $target->account_status }}" data-user-current-role="{{ $target->system_role }}"
            data-user-action-title="{{ $label }} {{ $target->name }}" data-user-action-label="{{ $label }}"
            data-user-action-pending="{{ $pending }}" data-user-action-message="{{ $message }}">
            {{ $label }}
        </x-ui.button>
    @endforeach
@endunless
