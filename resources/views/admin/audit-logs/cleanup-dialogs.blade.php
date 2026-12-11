@php
    $cleanupErrors = $errors->getBag('auditCleanup');
    $cleanupMode = request()->query('cleanup');
    $cleanupReview = session('audit_cleanup');
    $reviewOpen = $cleanupMode === 'review' && $cleanupReview
        && $cleanupReview['user_id'] === auth()->id() && $cleanupReview['expires'] > now()->timestamp;
    $months = old('months', $cleanupReview['months'] ?? '');
    $allOption = \App\Http\Controllers\Admin\AuditLogCleanupController::ALL;
@endphp

<x-ui.dialog id="auditCleanupDialog" title="Clear audit logs"
    description="Choose which entries to clear, then verify your administrator password."
    :open="! $reviewOpen && ($cleanupErrors->any() || in_array($cleanupMode, ['start', 'review'], true))"
    x-data x-on:close="$refs.password.value = ''">
    <form id="audit-cleanup-review-form" method="POST" action="{{ route('admin.audit-logs.cleanup.review') }}" class="grid gap-4">
        @csrf
        <x-ui.field label="Logs to clear" for="audit-cleanup-months" name="months" error-bag="auditCleanup" required>
            <x-ui.select id="audit-cleanup-months" name="months" error-bag="auditCleanup"
                :aria-describedby="$cleanupErrors->has('months') ? 'audit-cleanup-months-error' : null" required>
                <option value="">Choose a cleanup option</option>
                <option value="{{ $allOption }}" @selected($months === $allOption)>All eligible logs</option>
                @foreach ($cleanupMonths as $option)
                    <option value="{{ $option }}" @selected((string) $option === $months || $option === $months)>
                        Older than {{ $option }} {{ \Illuminate\Support\Str::plural('month', $option) }}
                    </option>
                @endforeach
            </x-ui.select>
        </x-ui.field>

        <p class="ui-field-hint">This applies across all modules. Database reset and audit cleanup records are kept.</p>

        <x-ui.field label="Administrator password" for="audit-cleanup-password" name="password" error-bag="auditCleanup" required>
            <x-ui.input id="audit-cleanup-password" name="password" type="password" autocomplete="current-password"
                x-ref="password" error-bag="auditCleanup"
                :aria-describedby="$cleanupErrors->has('password') ? 'audit-cleanup-password-error' : null" required />
        </x-ui.field>
    </form>

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
        <x-ui.button form="audit-cleanup-review-form">Review cleanup</x-ui.button>
    </x-slot:footer>
</x-ui.dialog>

@if ($reviewOpen)
    @php
        $cleanupDescription = 'All eligible entries, including recent and undated logs.';
        if ($cleanupReview['months'] !== $allOption) {
            $beforeDate = \Illuminate\Support\Carbon::parse($cleanupReview['before_date'], $cleanupReview['timezone'])->format('M j, Y');
            $cleanupDescription = 'Entries before '.$beforeDate.' at 12:00 AM ('.$cleanupReview['timezone'].')';
        }
        $entryCount = $cleanupReview['count'];
    @endphp
    <x-ui.dialog id="auditCleanupConfirmDialog" title="Review audit log cleanup" :description="$cleanupDescription"
        variant="danger" :open="true">
        <p><strong>{{ number_format($entryCount) }} matching {{ \Illuminate\Support\Str::plural('entry', $entryCount) }}</strong></p>
        @if ($entryCount > 0)
            <p class="mt-2">Confirm to permanently delete these entries. This action cannot be undone.</p>
        @else
            <p class="mt-2">There are no eligible entries to clear for this period.</p>
        @endif

        <x-slot:footer>
            <x-ui.button :href="route('admin.audit-logs.index', ['cleanup' => 'start'])" variant="ghost" class="mr-auto">Change selection</x-ui.button>
            <x-ui.button :href="route('admin.audit-logs.index')" variant="secondary" autofocus>{{ $entryCount > 0 ? 'Cancel' : 'Close' }}</x-ui.button>
            @if ($entryCount > 0)
                <form method="POST" action="{{ route('admin.audit-logs.cleanup.destroy') }}">
                    @csrf
                    <input type="hidden" name="confirmation" value="{{ $cleanupReview['token'] }}">
                    <x-ui.button variant="danger">Clear audit logs</x-ui.button>
                </form>
            @endif
        </x-slot:footer>
    </x-ui.dialog>
@endif
