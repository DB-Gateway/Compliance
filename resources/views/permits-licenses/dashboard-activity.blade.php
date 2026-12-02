@php
    $types = ['all' => 'All', 'permits' => 'Permits', 'renewals' => 'Renewals'];
    $dashboardRoute = request()->routeIs('permits-licenses.dashboard') ? 'permits-licenses.dashboard' : 'dashboard';
    $activityUrl = fn (array $query = []) => route($dashboardRoute, array_filter($query, fn ($value) => $value !== '')).'#recent-activity';
@endphp

<form class="ui-queue-filters" method="GET" action="{{ $activityUrl() }}" aria-label="Activity filters">
    <x-ui.input type="search" name="search" :value="$activity['search']" aria-label="Search activity" placeholder="Search reference, site, or permit" />
    <x-ui.select name="region" aria-label="Region">
        <option value="">All regions</option>
        @foreach ($activity['regions'] as $region)
            <option @selected($activity['region'] === $region)>{{ $region }}</option>
        @endforeach
    </x-ui.select>
    <x-ui.select name="activity" aria-label="Activity type">
        @foreach ($types as $key => $label)
            <option value="{{ $key }}" @selected($activity['filter'] === $key)>{{ $key === 'all' ? 'All types' : $label }}</option>
        @endforeach
    </x-ui.select>
    <x-ui.button type="submit" variant="navy">Filter</x-ui.button>
    <x-ui.button :href="$activityUrl()" variant="secondary">Reset</x-ui.button>
</form>

<x-ui.table id="recent-activity" caption="Recent Activity" class="workflow-activity scroll-mt-16">
    <x-slot:toolbar>
        <div class="branch-activity-heading">
            <div class="branch-activity-controls">
                <h2>Recent Activity</h2>
                <nav class="branch-filters" aria-label="Activity type">
                    @foreach ($types as $key => $label)
                        <a @class(['req-tab-btn', 'is-active' => $activity['filter'] === $key])
                            href="{{ $activityUrl(['activity' => $key, 'search' => $activity['search'], 'region' => $activity['region']]) }}"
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
        <tr>
            <td data-label="Activity">
                <div>
                    <a class="ui-table-ref" href="{{ $row['url'] }}">{{ $row['reference'] }}</a>
                    <p class="branch-subject">@if ($row['subject']){{ $row['subject'] }} · @endif{{ $row['site'] }}</p>
                    <p class="branch-meta">
                        @if ($row['region']){{ $row['region'] }} · @endif
                        <time datetime="{{ $row['updated']->toAtomString() }}">{{ $row['updated']->timezone(config('compliance.sla.timezone', 'Asia/Manila'))->format('M j, Y, g:i A') }}</time>
                    </p>
                </div>
            </td>
            <td data-label="Type" class="branch-type">
                <x-ui.badge :variant="$row['type'] === 'renewals' ? 'in-progress' : 'info'">{{ $types[$row['type']] }}</x-ui.badge>
            </td>
            <td data-label="Activity Progress" class="branch-progress-column">
                <div class="branch-progress" aria-label="Activity progress">
                    @foreach ($row['progress'] as $label => $state)
                        <div @class(['branch-progress-step', 'is-done' => $state === 'Completed', 'is-current' => in_array($state, ['Current', 'In Progress'], true)])>
                            <span class="branch-progress-label"><i aria-hidden="true"></i>{{ $label }}</span>
                            <span class="branch-progress-state">{{ $state }}</span>
                        </div>
                    @endforeach
                </div>
            </td>
        </tr>
    @endforeach
    @if ($activity['rows']->isEmpty())
        <x-slot:empty>No activity matches these filters. <a class="ui-table-ref" href="{{ $activityUrl() }}">Show all activity</a></x-slot:empty>
    @endif
</x-ui.table>
