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
                    :value="0" :href="$statusUrl('all')" :active="$filter === 'all'" />
                <x-ui.dashboard-card title="Pending Tasks" icon="clock" tone="warning"
                    :value="0" :href="$statusUrl('pending')" :active="$filter === 'pending'" />
                <x-ui.dashboard-card title="Completed Tasks" icon="check-circle-2" tone="approved"
                    :value="0" :href="$statusUrl('completed')" :active="$filter === 'completed'" />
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
                                        @if ($filter === $key) aria-current="page" @endif>{{ $label }} (0)</a>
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
                <x-slot:empty>{{ $emptyMessage }}</x-slot:empty>
            </x-ui.table>
        </div>
    @else
        <x-ui.alert title="Inventory workspace unavailable">Notifications and My Profile are available in the account menu.</x-ui.alert>
    @endif
</x-app-layout>
