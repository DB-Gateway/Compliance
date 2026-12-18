@php
    $types = ['all' => 'All', 'permits' => 'Permits', 'renewals' => 'Permits Renewals'];
    $dashboardRoute = request()->routeIs('permits-licenses.dashboard') ? 'permits-licenses.dashboard' : 'dashboard';
    $activityUrl = fn (array $query = []) => route($dashboardRoute, array_filter($query, fn ($value) => $value !== '')).'#recent-activity';
@endphp

<x-ui.filter-toolbar :action="$activityUrl()" :reset-url="$activityUrl()" submit-label="Filter"
    aria-label="Activity filters" class="permits-dashboard-filters">
    <x-ui.filter-search id="activity-filter-search" label="" :value="$activity['search']" icon="search"
        aria-label="Search activity" placeholder="Search activity" :class="$activity['search'] !== '' ? 'ui-filter-control-active' : null" />
    <x-ui.filter-select id="activity-filter-company" name="company" :label="null" all-label="All companies"
        :options="$activity['companies']" :value="$activity['company']" :highlighted="$activity['company'] !== ''" icon="building-2" select-aria-label="Company" />
    <x-ui.filter-select id="activity-filter-region" name="region" :label="null" all-label="All regions"
        :options="$activity['regions']->mapWithKeys(fn ($region) => [$region => $region])->all()" :value="$activity['region']"
        :highlighted="$activity['region'] !== ''" icon="map-pin" select-aria-label="Region" />
    <x-ui.filter-select id="activity-filter-type" name="activity" :label="null" all-label="All types"
        :options="['permits' => 'Permits', 'renewals' => 'Permits Renewals']" :value="$activity['filter'] === 'all' ? '' : $activity['filter']"
        :highlighted="$activity['filter'] !== 'all'" icon="filter" select-aria-label="Activity type" />
    <div class="ui-field permits-dashboard-date">
        <div class="relative">
            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-[var(--ui-ink-subtle)]" aria-hidden="true"><x-icons.calendar width="15" height="15" /></span>
            <x-ui.input id="activity-filter-date" name="date" type="date" aria-label="Activity date" title="Activity date" :value="$activity['date']"
                :class="trim('!pl-9 '.($activity['date'] !== '' ? 'ui-filter-control-active' : ''))" />
        </div>
    </div>
</x-ui.filter-toolbar>

<x-ui.table id="recent-activity" caption="Recent Activity" class="workflow-activity scroll-mt-16">
    <x-slot:toolbar>
        <div class="branch-activity-heading">
            <div class="branch-activity-controls">
                <h2>Recent Activity</h2>
                <nav class="branch-filters" aria-label="Activity type">
                    @foreach ($types as $key => $label)
                        <a @class(['req-tab-btn', 'is-active' => $activity['filter'] === $key])
                            href="{{ $activityUrl(['activity' => $key, 'search' => $activity['search'], 'region' => $activity['region'], 'company' => $activity['company'], 'date' => $activity['date']]) }}"
                            @if ($activity['filter'] === $key) aria-current="page" @endif>{{ $label }} ({{ $activity['counts'][$key] }})</a>
                    @endforeach
                </nav>
            </div>
            <a class="branch-view-all" href="{{ $activityUrl() }}">View All Activity</a>
        </div>
    </x-slot:toolbar>
    <x-slot:head>
        <tr>
            <th scope="col">Activity</th>
            <th scope="col">Type</th>
            <th scope="col" class="branch-progress-column">Activity Progress</th>
        </tr>
    </x-slot:head>
    @foreach ($activity['rows'] as $row)
        <tr class="dd-clickable-row" data-row-href="{{ $row['url'] }}">
            <td data-label="Activity">
                <div>
                    <a class="ui-table-ref" href="{{ $row['url'] }}">{{ $row['reference'] }}</a>
                    <p class="branch-subject">@if ($row['subject']){{ $row['subject'] }} · @endif{{ $row['site'] }}</p>
                    <p class="branch-meta">
                        @if ($row['region']){{ $row['region'] }} · @endif
                        <time datetime="{{ $row['updated']->toAtomString() }}">{{ $row['updated']->timezone(config('compliance.sla.timezone', 'Asia/Manila'))->format('F j, Y, g:i A') }}</time>
                    </p>
                </div>
            </td>
            <td data-label="Type" class="branch-type">
                <x-ui.badge :variant="$row['type'] === 'renewals' ? 'in-progress' : 'info'">{{ $types[$row['type']] }}</x-ui.badge>
            </td>
            <td data-label="Activity Progress" class="branch-progress-column">
                <x-ui.branch-progress :progress="$row['progress']" label="Activity progress" :pending-is-current="$row['type'] === 'permits'" />
            </td>
        </tr>
    @endforeach
    @if ($activity['rows']->isEmpty())
        <x-slot:empty>No activity matches these filters. <a class="ui-table-ref" href="{{ $activityUrl() }}">Show all activity</a></x-slot:empty>
    @endif
    @if ($activity['pagination']->hasPages())
        <x-slot:pagination>{{ $activity['pagination']->links() }}</x-slot:pagination>
    @endif
</x-ui.table>
