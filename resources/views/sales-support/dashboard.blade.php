<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title ui-page-header-title">{{ $pageTitle }}</h1>
    </x-slot:topbar-header>

    @if (session('success'))
        <x-ui.alert variant="success">{{ session('success') }}</x-ui.alert>
    @endif

    @if ($workspaceEnabled)
        @php
            $activityUrl = fn (string $key) => route('dashboard', $key === 'all' ? [] : ['activity' => $key]).'#recent-activity';
            $types = ['all' => 'All', 'applications' => 'New LTO Application', 'renewals' => 'LTO Renewal'];
        @endphp

        <div class="branch-dashboard workflow-dashboard">
            <x-ui.dashboard-cards :columns="4" aria-label="Sales Support workflow summary">
                <x-ui.dashboard-card title="All Activity" icon="inbox" tone="all"
                    :value="0" :href="$activityUrl('all')" :active="$filter === 'all'" />
                <x-ui.dashboard-card :title="$types['applications']" icon="file-text" tone="review"
                    :value="0" :href="$activityUrl('applications')" :active="$filter === 'applications'" />
                <x-ui.dashboard-card :title="$types['renewals']" icon="clipboard-list" tone="neutral"
                    :value="0" :href="$activityUrl('renewals')" :active="$filter === 'renewals'" />
                <x-ui.dashboard-card-stack>
                    <x-ui.dashboard-card title="Expiring Accreditations" icon="clock" tone="warning"
                        :value="0" :href="$activityUrl('expiring')" :active="$filter === 'expiring'" :small="true" />
                    <x-ui.dashboard-card title="Expired Accreditations" icon="calendar" tone="danger"
                        :value="0" :href="$activityUrl('expired')" :active="$filter === 'expired'" :small="true" />
                </x-ui.dashboard-card-stack>
            </x-ui.dashboard-cards>

            <x-ui.table id="recent-activity" caption="Recent Activity" class="workflow-activity">
                <x-slot:toolbar>
                    <div class="branch-activity-heading">
                        <div class="branch-activity-controls">
                            <h2>Recent Activity</h2>
                            <nav class="branch-filters" aria-label="Activity type">
                                @foreach ($types as $key => $label)
                                    <a @class(['req-tab-btn', 'is-active' => $filter === $key])
                                        href="{{ $activityUrl($key) }}"
                                        @if ($filter === $key) aria-current="page" @endif>{{ $label }} (0)</a>
                                @endforeach
                            </nav>
                        </div>
                    </div>
                </x-slot:toolbar>
                <x-slot:head>
                    <tr>
                        <th scope="col">Activity</th>
                        <th scope="col">Type</th>
                        <th scope="col" class="branch-progress-column">Activity Progress</th>
                    </tr>
                </x-slot:head>
                <x-slot:empty>{{ $emptyMessage }}</x-slot:empty>
            </x-ui.table>

            <div class="flex flex-wrap items-center gap-3">
                <x-ui.button :href="route('sales-support.applications.index')">View LTO Applications</x-ui.button>
                <x-ui.button :href="route('sales-support.renewals.index')" variant="secondary">View LTO Renewals</x-ui.button>
            </div>
        </div>
    @else
        <x-ui.alert title="LTO workspace unavailable">Notifications and My Profile are available in the account menu.</x-ui.alert>
    @endif
</x-app-layout>
