@php
    $isBirDashboard = ($dashboardRole ?? null) === 'bir';
    $activityUrl = fn (string $key) => route('dashboard', $key === 'all' ? [] : ['activity' => $key]).'#recent-activity';
    $groups = ['business' => 'For Business Permit', 'lease' => 'Lease Details', 'project' => 'Project Plan'];
    $lacking = [];
    foreach ($groups as $key => $label) {
        $lacking[] = ['label' => $label, 'count' => $counts[$key], 'href' => $activityUrl($key), 'active' => $filter === $key, 'state' => 'neutral'];
    }
    $filterLabels = ['incomplete' => 'Incomplete applications', 'completed' => 'Completed applications', 'missing' => 'Lacking documents',
        'business' => 'Lacking documents for business permit', 'lease' => 'Lacking lease documents', 'project' => 'Lacking project documents',
        'expiring' => 'Expiring documents', 'expired' => 'Expired documents'];
@endphp

<div class="branch-dashboard workflow-dashboard">
    <x-ui.dashboard-cards :columns="4" :aria-label="$isBirDashboard ? 'BIR workflow summary' : 'DND workflow summary'">
        <x-ui.dashboard-card title="All Activity" icon="inbox" tone="all" :value="$counts['all']" :href="$activityUrl('all')" />
        <x-ui.dashboard-card title="Dealer Development" icon="building-2" tone="review"
            :value="$counts['applications']" :href="$activityUrl('applications')" :active="$filter === 'applications'"
            :pending="['label' => 'Incomplete', 'count' => $counts['incomplete'], 'href' => $activityUrl('incomplete'), 'active' => $filter === 'incomplete']"
            :completed="['count' => $counts['completed'], 'href' => $activityUrl('completed'), 'active' => $filter === 'completed']" />
        <x-ui.dashboard-card title="Lacking Documents" icon="clipboard-list" tone="neutral"
            :value="$counts['missing']" :substats="$lacking" :href="$activityUrl('missing')" :active="$filter === 'missing'"
            hint="Shared documents count once in the total." />
        <x-ui.dashboard-card-stack>
            <x-ui.dashboard-card title="Expiring Documents" icon="clock" tone="warning"
                :value="$counts['expiring']" :href="$activityUrl('expiring')" :active="$filter === 'expiring'"
                :small="true" />
            <x-ui.dashboard-card title="Expired Documents" icon="calendar" tone="danger"
                :value="$counts['expired']" :href="$activityUrl('expired')" :active="$filter === 'expired'"
                :small="true" />
        </x-ui.dashboard-card-stack>
    </x-ui.dashboard-cards>

    <form class="ui-queue-filters" method="GET" action="{{ route('dashboard') }}#recent-activity" aria-label="Activity filters">
        <x-ui.input type="search" name="search" :value="$search" aria-label="Search activity" placeholder="Search reference or title" />
        <x-ui.select name="region" aria-label="Region">
            <option value="">All regions</option>
            @foreach ($regions as $option)<option @selected($region === $option)>{{ $option }}</option>@endforeach
        </x-ui.select>
        <x-ui.select name="activity" aria-label="Activity type">
            @foreach (['all' => 'All types', 'applications' => 'Dealer Application', 'renewals' => 'Renewal'] as $key => $label)
                <option value="{{ $key }}" @selected($filter === $key)>{{ $label }}</option>
            @endforeach
            @isset($filterLabels[$filter])<option value="{{ $filter }}" selected>{{ $filterLabels[$filter] }}</option>@endisset
        </x-ui.select>
        <x-ui.button type="submit" variant="navy">Filter</x-ui.button>
        <x-ui.button :href="$activityUrl('all')" variant="secondary">Reset</x-ui.button>
    </form>

    <x-ui.table id="recent-activity" caption="Recent Activity" class="workflow-activity">
        <x-slot:toolbar>
            <div class="branch-activity-heading">
                <div class="branch-activity-controls">
                    <h2>Recent Activity</h2>
                    <nav class="branch-filters" aria-label="Activity type">
                        @foreach (['all' => 'All', 'applications' => 'Dealer Application', 'renewals' => 'Renewal'] as $key => $label)
                            <a @class(['req-tab-btn', 'is-active' => $filter === $key])
                                href="{{ route('dashboard', array_filter(['activity' => $key, 'search' => $search, 'region' => $region], fn ($value) => $value !== '')) }}#recent-activity"
                                @if ($filter === $key) aria-current="page" @endif>{{ $label }} ({{ $typeCounts[$key] }})</a>
                        @endforeach
                    </nav>
                </div>
                <a class="branch-view-all" href="{{ $activityUrl('all') }}">View All Activity</a>
            </div>
            @isset($filterLabels[$filter])<p class="branch-meta mt-2">{{ $filterLabels[$filter] }}</p>@endisset
        </x-slot:toolbar>
        <x-slot:head>
            <tr><th scope="col">Activity</th><th scope="col">Type</th><th scope="col" class="branch-progress-column">Activity Progress</th></tr>
        </x-slot:head>
        @foreach ($rows as $row)
            <tr>
                <td data-label="Activity"><div>
                    <a class="ui-table-ref" href="{{ $row['url'] }}">{{ $row['reference'] }}</a>
                    <p class="branch-subject">@if ($row['type'] === 'Renewal'){{ $row['subject'] }} · @endif{{ $row['dealer'] }}</p>
                    <p class="branch-meta">{{ $row['region'] }} · @if ($row['updated'])<time datetime="{{ $row['updated']->toAtomString() }}">{{ $row['updated']->format('M j, Y, g:i A') }}</time>@else Update time unavailable @endif</p>
                </div></td>
                <td data-label="Type" class="branch-type"><x-ui.badge :variant="$row['type'] === 'Renewal' ? 'in-progress' : 'info'">{{ $row['type'] }}</x-ui.badge></td>
                <td data-label="Activity Progress" class="branch-progress-column">
                    <div class="branch-progress" aria-label="Activity progress">
                        @foreach ($row['progress'] as $label => $state)
                            <div @class(['branch-progress-step', 'is-done' => $state === 'Completed', 'is-current' => in_array($state, ['Current', 'In Progress'], true)])>
                                <span class="branch-progress-label"><i aria-hidden="true"></i>{{ $label }}</span>
                                <span class="branch-progress-state">{{ $state }}</span>
                            </div>
                        @endforeach
                    </div>
                    @if ($row['validity'] || !empty($row['missing_files']))
                        <details class="mt-2 text-xs">
                            <summary class="cursor-pointer">{{ $row['validity'] ? 'Renewal details' : 'Missing documents' }}</summary>
                            @if ($row['validity'])
                                <p>{{ $row['validity']['status'] }} · {{ $row['validity']['date']->format('M j, Y') }}</p>
                                @foreach ($row['prerequisites'] as $label => $done)<p>{{ $label }} · {{ $done ? 'Recorded' : 'Pending' }}</p>@endforeach
                            @else
                                {{ implode(', ', $row['missing_files']) }}
                            @endif
                        </details>
                    @endif
                </td>
            </tr>
        @endforeach
        @if ($rows->isEmpty())
            <x-slot:empty>No activity matches these filters. <a class="ui-table-ref" href="{{ $activityUrl('all') }}">Show all activity</a></x-slot:empty>
        @endif
    </x-ui.table>
    <div class="flex flex-wrap items-center gap-3">
        @if ($isBirDashboard)
            <x-ui.button :href="route('bir.supporting-documents.index')">View Supporting Documents</x-ui.button>
        @else
            <x-ui.button :href="route('dnd.dealer-development.create')">{{ $hasDealerDraft ? 'Resume Draft' : 'Create New Dealer' }}</x-ui.button>
            <x-ui.button :href="route('dnd.dealer-development.index')" variant="secondary">View Dealer Entries</x-ui.button>
        @endif
    </div>
</div>
