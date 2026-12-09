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
            <x-ui.dashboard-cards :columns="3" aria-label="Inventory renewal queue summary">
                <x-ui.dashboard-card title="All Tasks" icon="inbox" tone="all"
                    :value="$counts['all']" :href="$statusUrl('all')" :active="$filter === 'all'" />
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
                    @php($taskUrl = route('inventory.tasks.show', $row['id']))
                    <tr class="cursor-pointer" data-row-href="{{ $taskUrl }}">
                        <td>
                            <a class="dd-dealer-name underline underline-offset-2" href="{{ $taskUrl }}">{{ $row['operating_name'] }}</a>
                            <span class="dd-dealer-company">{{ $row['reference_code'] }} · {{ $row['legal_name'] }}</span>
                        </td>
                        <td>{{ $row['unit_count'] }} {{ Str::plural('vehicle', $row['unit_count']) }}</td>
                        <td><x-ui.badge :variant="$row['status'] === 'completed' ? 'approved' : 'in-progress'" size="sm" dot>{{ ucfirst($row['status']) }}</x-ui.badge></td>
                    </tr>
                @empty
                    <x-slot:empty>{{ $emptyMessage }}</x-slot:empty>
                @endforelse
            </x-ui.table>
        </div>
    @else
        <x-ui.alert title="Inventory workspace unavailable">Notifications and My Profile are available in the account menu.</x-ui.alert>
    @endif
</x-app-layout>
