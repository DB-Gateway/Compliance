@php
    $types = ['all' => 'All', 'permits' => 'Permits', 'renewals' => 'Permits Renewals'];
    $dashboardRoute = request()->routeIs('permits-licenses.dashboard') ? 'permits-licenses.dashboard' : 'dashboard';
    $activityUrl = fn (array $query = []) => route($dashboardRoute, array_filter($query, fn ($value) => $value !== '')).'#recent-activity';
@endphp

<div x-data="{ period: @js($activity['updated']), from: @js($activity['updated_from']), to: @js($activity['updated_to']), start: '', end: '', openRange() { this.start = this.from; this.end = this.to; this.$refs.range.showModal() } }">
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
    <div class="relative min-w-0" @change="if ($event.target.value === 'custom') openRange(); else period = $event.target.value">
        <x-ui.filter-select id="activity-filter-updated" name="updated" :label="null" all-label="Any time" :options="$activity['updated_options']" :value="$activity['updated']" :highlighted="$activity['updated'] !== ''" icon="calendar" select-aria-label="Last updated" />
        <button type="button" x-cloak x-show="period === 'custom'" @click="openRange()" class="absolute right-0 top-0 text-xs font-semibold text-blue-700 underline">Edit</button>
    </div>
    <input type="hidden" name="updated_from" :value="from" :disabled="period !== 'custom'">
    <input type="hidden" name="updated_to" :value="to" :disabled="period !== 'custom'">
</x-ui.filter-toolbar>
<x-ui.dialog id="activity-updated-range" title="Last Updated" x-ref="range" @close="document.getElementById('activity-filter-updated').value = period">
    <form id="activity-range-form" class="grid grid-cols-2 gap-4" @submit.prevent="from = start; to = end; period = 'custom'; $refs.range.close()">
        <x-ui.field label="Start date" for="activity-range-start" required><x-ui.dnd-date-input id="activity-range-start" model="start" short-month required autofocus /></x-ui.field>
        <x-ui.field label="End date" for="activity-range-end" required><x-ui.dnd-date-input id="activity-range-end" model="end" short-month required x-bind:min="start" /></x-ui.field>
    </form>
    <x-slot:footer><x-ui.button type="button" variant="secondary" @click="$refs.range.close()">Cancel</x-ui.button><x-ui.button type="submit" form="activity-range-form">Set range</x-ui.button></x-slot:footer>
</x-ui.dialog>
</div>

<x-ui.table id="recent-activity" caption="Recent Activity" class="workflow-activity scroll-mt-16">
    <x-slot:toolbar>
        <div class="branch-activity-heading">
            <div class="branch-activity-controls">
                <h2>Recent Activity</h2>
                <nav class="branch-filters" aria-label="Activity type">
                    @foreach ($types as $key => $label)
                        <a @class(['req-tab-btn', 'is-active' => $activity['filter'] === $key])
                            href="{{ $activityUrl(['activity' => $key, 'search' => $activity['search'], 'region' => $activity['region'], 'company' => $activity['company'], 'updated' => $activity['updated'], 'updated_from' => $activity['updated_from'], 'updated_to' => $activity['updated_to']]) }}"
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
            <th scope="col" class="branch-updated-column">Last Updated</th>
            <th scope="col" class="branch-progress-column">Activity Progress</th>
        </tr>
    </x-slot:head>
    @foreach ($activity['rows'] as $row)
        <tr class="dd-clickable-row" data-row-href="{{ $row['url'] }}">
            <td data-label="Activity">
                <div>
                    <a class="ui-table-ref" href="{{ $row['url'] }}">{{ $row['reference'] }}</a>
                    <p class="branch-subject">@if ($row['subject']){{ $row['subject'] }} · @endif{{ $row['site'] }}</p>
                    @if ($row['type'] === 'permits')
                        <p class="branch-meta">{{ ucfirst($row['dealer_status']) }}</p>
                    @endif
                </div>
            </td>
            <td data-label="Type" class="branch-type">
                <span class="branch-type-label">{{ $types[$row['type']] }}</span>
            </td>
            <td data-label="Last Updated" class="branch-updated-column">
                @if ($row['updated'])
                    <time class="branch-updated-time" datetime="{{ $row['updated']->toAtomString() }}">{{ $row['updated']->copy()->timezone(config('compliance.sla.timezone', 'Asia/Manila'))->format('M j, Y, g:i A') }}</time>
                @endif
            </td>
            <td data-label="Activity Progress" class="branch-progress-column">
                @if ($row['type'] === 'permits')
                    <x-ui.branch-progress :progress="$row['progress']" label="Activity progress" />
                @endif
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
