<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title ui-page-header-title">{{ $pageTitle }}</h1>
    </x-slot:topbar-header>

    <x-ui.flash-alerts />

    @if ($workspaceEnabled)
        @php
            $activityUrl = fn (string $key) => route('dashboard', $key === 'all' ? [] : ['activity' => $key]).'#recent-activity';
            $types = ['all' => 'All', 'applications' => 'LTO Application', 'renewals' => 'LTO Renewal'];
            $workflowStat = fn (string $type, string $progress) => [
                'count' => $workflowCounts[$type][$progress],
                'href' => route('sales-support.'.$type.'.index', ['progress' => $progress]),
            ];
        @endphp

        <div class="branch-dashboard workflow-dashboard">
            <x-ui.dashboard-cards :columns="3" aria-label="Sales Support workflow summary">
                <x-ui.dashboard-card :title="$types['applications']" icon="file-text" tone="review"
                    :href="route('sales-support.applications.index')"
                    :pending="$workflowStat('applications', 'pending')" :completed="$workflowStat('applications', 'completed')" />
                <x-ui.dashboard-card :title="$types['renewals']" icon="clipboard-list" tone="neutral"
                    :href="route('sales-support.renewals.index')"
                    :pending="$workflowStat('renewals', 'pending')" :completed="$workflowStat('renewals', 'completed')" />
                <x-ui.dashboard-card title="Receive Documents" icon="send" tone="request"
                    :substats="[
                        ['label' => 'Pending', 'count' => $sentRequestCounts['permits'] + $sentRequestCounts['inventory'], 'href' => $activityUrl('request_pending'), 'state' => 'pending'],
                        ['label' => 'Completed', 'count' => $sentRequestCounts['completed'], 'href' => $activityUrl('request_completed'), 'state' => 'completed'],
                    ]" />
            </x-ui.dashboard-cards>

            <x-ui.table id="recent-activity" caption="Recent Activity" class="workflow-activity">
                <x-slot:toolbar>
                    <x-ui.activity-toolbar :tabs="collect($types)->map(fn ($label, $key) => [
                        'label' => $label,
                        'href' => $activityUrl($key),
                        'active' => $filter === $key,
                        'count' => $activityCounts[$key],
                    ])->all()">
                        @if (str_starts_with($filter, 'request_'))
                            <x-slot:subtitle>
                                <span class="text-sm text-[var(--ui-ink-muted)]">{{ match ($filter) { 'request_permits' => 'Documents from Permits & Licenses', 'request_inventory' => 'Documents from Inventory', 'request_pending' => 'Pending documents', default => 'Documents received' } }}</span>
                            </x-slot:subtitle>
                        @endif
                    </x-ui.activity-toolbar>
                </x-slot:toolbar>
                <x-slot:head>
                    <tr>
                        <th scope="col">Activity</th>
                        <th scope="col">Type</th>
                        <th scope="col" class="branch-progress-column">Activity Progress</th>
                    </tr>
                </x-slot:head>
                @forelse ($activityRows as $row)
                    <tr class="dd-clickable-row" data-row-href="{{ $row['url'] }}">
                        <td data-label="Activity">
                            <a class="ui-table-ref" href="{{ $row['url'] }}">{{ $row['reference_code'] }}</a>
                            <p class="branch-subject">{{ $row['operating_name'] }}</p>
                            <p class="branch-meta">{{ $row['legal_name'] }}</p>
                        </td>
                        <td data-label="Type" class="branch-type">
                            <x-ui.badge :variant="$row['type'] === 'renewals' ? 'in-progress' : 'info'">{{ $types[$row['type']] }}</x-ui.badge>
                        </td>
                        <td data-label="Activity Progress" class="branch-progress-column">
                            <x-ui.branch-progress :progress="$row['progress']" label="Activity progress" />
                        </td>
                    </tr>
                @empty
                    <x-slot:empty>{{ $emptyMessage }}</x-slot:empty>
                @endforelse
                @if ($pagination->hasPages())
                    <x-slot:pagination>{{ $pagination->links() }}</x-slot:pagination>
                @endif
            </x-ui.table>
        </div>
    @else
        <x-ui.alert title="LTO workspace unavailable">Notifications and My Profile are available in the account menu.</x-ui.alert>
    @endif
</x-app-layout>
