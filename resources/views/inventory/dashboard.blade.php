<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title ui-page-header-title">{{ $pageTitle }}</h1>
    </x-slot:topbar-header>

    @if (session('success'))
        <x-ui.alert variant="success">{{ session('success') }}</x-ui.alert>
    @endif

    @if ($workspaceEnabled)
        @php
            $statusUrl = fn (string $key) => route('dashboard', $key === 'all' ? [] : ['status' => $key]).'#renewal-tasks';
            $statuses = ['all' => 'All', 'pending' => 'Pending', 'completed' => 'Completed'];
        @endphp

        <div class="branch-dashboard workflow-dashboard">
            <x-ui.dashboard-cards :columns="2" aria-label="Inventory renewal queue summary">
                <x-ui.dashboard-card title="Pending Tasks" icon="clock" tone="warning"
                    :value="$counts['pending']" :href="$statusUrl('pending')" :active="$filter === 'pending'" />
                <x-ui.dashboard-card title="Completed Tasks" icon="check-circle-2" tone="approved"
                    :value="$counts['completed']" :href="$statusUrl('completed')" :active="$filter === 'completed'" />
            </x-ui.dashboard-cards>

            <x-ui.table id="renewal-tasks" caption="Shared Renewal Unsold-Unit Queue" class="workflow-activity">
                <x-slot:toolbar>
                    <div class="branch-activity-heading">
                        <div class="branch-activity-controls">
                            <h2>Shared Renewal Queue</h2>
                            <nav class="branch-filters" aria-label="Task status">
                                @foreach ($statuses as $key => $label)
                                    <a @class(['req-tab-btn', 'is-active' => $filter === $key])
                                        href="{{ $statusUrl($key) }}"
                                        @if ($filter === $key) aria-current="page" @endif>{{ $label }} ({{ $counts[$key] }})</a>
                                @endforeach
                            </nav>
                        </div>
                    </div>
                </x-slot:toolbar>
                <x-slot:head>
                    <tr>
                        <th scope="col">Site &amp; Applicant Company</th>
                        <th scope="col">Unsold-Unit List</th>
                        <th scope="col" class="branch-progress-column">Task Status</th>
                    </tr>
                </x-slot:head>
                @forelse ($rows as $row)
                    @php($taskUrl = $row['url'])
                    <tr class="cursor-pointer" data-row-href="{{ $taskUrl }}">
                        <td>
                            <a class="dd-dealer-name underline underline-offset-2" href="{{ $taskUrl }}">{{ $row['operating_name'] }}</a>
                            <span class="dd-dealer-company">{{ $row['reference_code'] }} · {{ $row['legal_name'] }}</span>
                        </td>
                        <td>{{ $row['unit_count'] }} {{ Str::plural('vehicle', $row['unit_count']) }}</td>
                        <td>
                            <x-ui.single-document-request :id="'inventory-request-'.$loop->index" recipient="Sales Support"
                                document="Signed Unsold-Unit List" :status="$row['status']" :href="$taskUrl" />
                        </td>
                    </tr>
                @empty
                    <x-slot:empty>{{ $emptyMessage }}</x-slot:empty>
                @endforelse
                @if ($rows->hasPages())
                    <x-slot:pagination>{{ $rows->links() }}</x-slot:pagination>
                @endif
            </x-ui.table>
        </div>
    @else
        <x-ui.alert title="Inventory workspace unavailable">Notifications and My Profile are available in the account menu.</x-ui.alert>
    @endif
</x-app-layout>
