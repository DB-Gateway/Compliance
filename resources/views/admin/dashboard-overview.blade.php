<div class="branch-dashboard workflow-dashboard">
    <h1 class="sr-only">System Admin Dashboard</h1>
    <x-ui.dashboard-cards :columns="4" aria-label="System administration overview">
        <x-ui.dashboard-card title="User Accounts" icon="users" tone="all" :value="$accountCounts->sum()"
            :href="route('admin.users.index')" :substats="[
                ['label' => 'Active', 'count' => $accountCounts->get('active', 0), 'state' => 'completed'],
                ['label' => 'Inactive', 'count' => $accountCounts->get('inactive', 0), 'state' => 'neutral'],
                ['label' => 'Suspended', 'count' => $accountCounts->get('suspended', 0), 'state' => 'pending'],
            ]" />
        <x-ui.dashboard-card title="Access Roles" icon="shield" tone="review" :value="$roleCount"
            :href="route('admin.roles.index')" hint="Configured system roles" />
        <x-ui.dashboard-card title="Areas &amp; Branches" icon="building-2" tone="neutral"
            :href="route('admin.areas-branches.index')" :substats="[
                ['label' => 'Areas', 'count' => $areaCount, 'state' => 'neutral'],
                ['label' => 'Branches', 'count' => $branchCount, 'state' => 'neutral'],
            ]" />
        <x-ui.dashboard-card title="Audit Events Today" icon="clipboard-list" tone="all" :value="$todayEvents"
            href="#recent-admin-activity" />
    </x-ui.dashboard-cards>

    <x-ui.table id="recent-admin-activity" caption="Recent Audit Activity" class="workflow-activity">
        <x-slot:toolbar>
            <div class="branch-activity-heading">
                <h2>Recent Audit Activity</h2>
                <a class="branch-view-all" href="{{ route('admin.audit-logs.index') }}">View Audit Logs</a>
            </div>
        </x-slot:toolbar>
        <x-slot:head>
            <tr><th scope="col">Activity</th><th scope="col">Performed by</th><th scope="col">Date &amp; time</th></tr>
        </x-slot:head>
        @foreach ($recentEvents as $event)
            @php($eventUrl = route('admin.audit-logs.index', ['event' => $event->id]))
            <tr class="dd-clickable-row" data-row-href="{{ $eventUrl }}">
                <td data-label="Activity">
                    <a class="ui-table-ref" href="{{ $eventUrl }}">{{ $event->description ?: str($event->action)->headline() }}</a>
                    <p class="branch-meta">{{ $event->module }}</p>
                </td>
                <td data-label="Performed by">{{ $event->user?->name ?? 'System / Unknown User' }}</td>
                <td data-label="Date & time"><time datetime="{{ $event->created_at->toAtomString() }}">{{ $event->created_at->timezone($auditTimezone)->format('M j, Y, g:i A') }}</time></td>
            </tr>
        @endforeach
        @if ($recentEvents->isEmpty())
            <x-slot:empty>No audit activity recorded yet.</x-slot:empty>
        @endif
    </x-ui.table>

    <div class="flex flex-wrap items-center gap-3">
        <x-ui.button :href="route('admin.users.index')">Manage Users</x-ui.button>
        <x-ui.button :href="route('admin.settings.index')" variant="secondary">System Settings</x-ui.button>
    </div>
</div>
