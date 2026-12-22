<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title ui-page-header-title">{{ $pageTitle }}</h1>
    </x-slot:topbar-header>

    @php
        $url = fn ($status) => route('dashboard', $status === 'all' ? [] : ['activity' => $status]).'#recent-activity';
        $statusOptions = ['pending' => 'Pending', 'completed' => 'Completed'];
        $activityTabs = ['all' => 'All', ...$statusOptions];
        $activityCounts = ['all' => $total, 'pending' => $pending, 'completed' => $completed];
        $documentsUrl = route('bir.supporting-documents.index');
        $documentSubstats = collect($statusOptions)->map(fn ($label, $status) => [
            'label' => $label,
            'count' => $activityCounts[$status],
            'state' => $status,
            'click_menu' => true,
            'children' => [[
                'label' => $label.' documents',
                'href' => route('bir.supporting-documents.index', ['status' => $status]),
            ]],
        ])->values()->all();
    @endphp

    <div class="branch-dashboard workflow-dashboard">
        <x-ui.dashboard-cards :columns="2" aria-label="BIR workflow summary">
            <x-ui.dashboard-card title="Submit Documents" icon="send" tone="current"
                :href="$documentsUrl" :substats="$documentSubstats" />
            <x-ui.dashboard-card title="All Activity" icon="file-text" tone="review" :value="$total"
                :href="$url('all')" :active="$activity === 'all'" />
        </x-ui.dashboard-cards>

        <x-ui.table id="recent-activity" caption="Recent Activity" class="workflow-activity">
            <x-slot:toolbar>
                <div class="branch-activity-heading">
                    <div class="branch-activity-controls">
                        <h2>Recent Activity</h2>
                        <nav class="branch-filters" aria-label="Activity status">
                            @foreach ($activityTabs as $key => $label)
                                <a @class(['req-tab-btn', 'is-active' => $activity === $key])
                                    href="{{ $url($key) }}"
                                    @if ($activity === $key) aria-current="page" @endif>{{ $label }} ({{ $activityCounts[$key] }})</a>
                            @endforeach
                        </nav>
                    </div>
                    <a class="branch-view-all" href="{{ $url('all') }}">View All Activity</a>
                </div>
            </x-slot:toolbar>
            <x-slot:head>
                <tr>
                    <th scope="col">Activity</th>
                    <th scope="col">Type</th>
                    <th scope="col" class="branch-progress-column">Activity Progress</th>
                </tr>
            </x-slot:head>
            @foreach ($entries as $entry)
                <tr class="cursor-pointer" data-row-href="{{ $entry['edit_url'] }}">
                    <td data-label="Activity">
                        <a class="ui-table-ref" href="{{ $entry['edit_url'] }}">{{ $entry['reference'] }}</a>
                        <p class="branch-subject">{{ $entry['dealer_name'] }}</p>
                        <p class="branch-meta">
                            {{ $entry['updated_at'] }}
                            @if ($entry['updated_by']) · {{ $entry['updated_by'] }} @endif
                        </p>
                    </td>
                    <td data-label="Type" class="branch-type">
                        <x-ui.badge variant="info">Received Request</x-ui.badge>
                    </td>
                    <td data-label="Activity Progress" class="branch-progress-column">
                        <x-ui.branch-progress :progress="['Financial Statement' => $statusOptions[$entry['status']]]"
                            label="Activity progress" :pending-is-current="true" />
                    </td>
                </tr>
            @endforeach
            @if ($entries->isEmpty())
                <x-slot:empty>
                    No matching Financial Statement requests.
                    @if ($activity !== 'all')
                        <a class="ui-table-ref" href="{{ $url('all') }}">Show all activity</a>
                    @endif
                </x-slot:empty>
            @endif
            @if ($entries->hasPages())
                <x-slot:pagination>{{ $entries->links() }}</x-slot:pagination>
            @endif
        </x-ui.table>
    </div>
</x-app-layout>
