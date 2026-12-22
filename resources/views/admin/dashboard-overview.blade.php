@php
    $activity = $recentActivity;
    $activityUrl = fn (array $query = []) => route('admin.dashboard', array_filter(
        $query,
        fn ($value) => $value !== '' && $value !== null && $value !== 'all'
    ));
    $hasActivityFilters = $activity['search'] !== ''
        || $activity['filter'] !== 'all'
        || $activity['status'] !== ''
        || $activity['dealer'] !== '';
@endphp

<div class="branch-dashboard workflow-dashboard">
    <h1 class="sr-only">System Admin Dashboard</h1>
    <x-ui.dashboard-cards :columns="5" aria-label="System administration overview">
        <x-ui.dashboard-card title="Dealer Development" icon="building-2" tone="review"
            :href="route('dnd.dealer-development.index')" :substats="[
                ['label' => 'Pending', 'count' => $dashboardCards['dealer_development']['pending'], 'href' => route('dnd.dealer-development.index', ['status' => 'incomplete']), 'state' => 'pending'],
                ['label' => 'Completed', 'count' => $dashboardCards['dealer_development']['completed'], 'href' => route('dnd.dealer-development.index', ['status' => 'completed']), 'state' => 'completed'],
            ]" />
        <x-ui.dashboard-card title="Business Permit" icon="shield" tone="all"
            :href="route('permits-licenses.dealer-compliance.index')" :substats="[
                ['label' => 'Pending', 'count' => $dashboardCards['business_permit']['pending'], 'state' => 'pending'],
                ['label' => 'Completed', 'count' => $dashboardCards['business_permit']['completed'], 'state' => 'completed'],
            ]" />
        <x-ui.dashboard-card title="Permits Renewal" icon="clock" tone="warning"
            :href="route('permits-licenses.renewals.index')" :substats="[
                ['label' => 'Pending', 'count' => $dashboardCards['permits_renewal']['pending'], 'state' => 'pending'],
                ['label' => 'Completed', 'count' => $dashboardCards['permits_renewal']['completed'], 'state' => 'completed'],
            ]" />
        <x-ui.dashboard-card title="LTO Accreditation" icon="file-text" tone="neutral"
            :href="$activityUrl(['activity' => 'lto'])" :substats="[
                ['label' => 'Application', 'count' => $dashboardCards['lto_accreditation']['application'], 'state' => 'pending'],
                ['label' => 'Renewal', 'count' => $dashboardCards['lto_accreditation']['renewal'], 'state' => 'in_progress'],
            ]" />
        <x-ui.dashboard-card-stack>
            <x-ui.dashboard-card title="Users" icon="users" tone="review"
                :value="$userCount" :href="route('admin.users.index')" :small="true" />
            <x-ui.dashboard-card title="Dealers / Branches" icon="map-pin" tone="resolved"
                :value="$branchCount" :href="route('admin.areas-branches.index')" :small="true" />
        </x-ui.dashboard-card-stack>
    </x-ui.dashboard-cards>

    @fragment('filter-admin-activity')
    <div data-filter-region="admin-recent-activity" class="grid min-w-0 gap-4">
        <x-ui.panel>
            <x-ui.filter-toolbar
                :action="route('admin.dashboard')"
                :reset-url="route('admin.dashboard')"
                submit-label="Apply Filters"
                aria-label="Filter recent user activity"
                class="!flex-wrap lg:[&>.ui-field]:!basis-36"
            >
                <x-ui.filter-search
                    id="admin-activity-search"
                    label="Search Activity"
                    :value="$activity['search']"
                    icon="search"
                    :class="$activity['search'] !== '' ? 'ui-filter-control-active' : null"
                    placeholder="Search ref, dealer, document, or user"
                />

                <x-ui.filter-select
                    id="admin-activity-type"
                    name="activity"
                    label="Type"
                    all-label="All types"
                    :options="$activity['type_options']"
                    :value="$activity['filter'] === 'all' ? '' : $activity['filter']"
                    :highlighted="$activity['filter'] !== 'all'"
                    icon="clipboard-list"
                />

                <x-ui.filter-select
                    id="admin-activity-status"
                    name="status"
                    label="Status"
                    all-label="All statuses"
                    :options="$activity['status_options']"
                    :value="$activity['status']"
                    :highlighted="$activity['status'] !== ''"
                    icon="filter"
                />

                <x-ui.filter-select
                    id="admin-activity-dealer"
                    name="dealer"
                    label="Dealer / Branch"
                    all-label="All dealers / branches"
                    :options="$activity['dealer_options']"
                    :value="$activity['dealer']"
                    :highlighted="$activity['dealer'] !== ''"
                    icon="building-2"
                />
            </x-ui.filter-toolbar>
        </x-ui.panel>

        <x-ui.table id="recent-admin-activity" caption="Recent User Activity" class="workflow-activity">
            <x-slot:toolbar>
                <div class="branch-activity-heading">
                    <h2>Recent Activity</h2>
                    @if ($hasActivityFilters)
                        <a class="branch-view-all" href="{{ route('admin.dashboard') }}">Show All Activity</a>
                    @endif
                </div>
            </x-slot:toolbar>

            <x-slot:head>
                <tr>
                    <th scope="col">Category</th>
                    <th scope="col">Record &amp; Dealership</th>
                    <th scope="col">Activity</th>
                    <th scope="col">Status</th>
                    <th scope="col">User / Team</th>
                    <th scope="col">Date &amp; Time ({{ $activity['timezone'] }})</th>
                </tr>
            </x-slot:head>

            @foreach ($activity['rows'] as $row)
                @php($ts = $row['timestamp']->copy()->timezone($activity['timezone']))
                <tr @if ($row['url']) class="dd-clickable-row" data-row-href="{{ $row['url'] }}" @endif>
                    <td data-label="Category" class="whitespace-nowrap">
                        <x-ui.badge :variant="$row['category_variant']" dot>
                            {{ $row['category_label'] }}
                        </x-ui.badge>
                    </td>

                    <td data-label="Record &amp; Dealership">
                        <div class="min-w-0">
                            @if ($row['url'])
                                <a class="ui-table-ref" href="{{ $row['url'] }}">{{ $row['reference'] }}</a>
                            @else
                                <span class="font-mono text-xs font-bold text-[var(--ui-ink-strong)]">{{ $row['reference'] }}</span>
                            @endif
                            <p class="m-0 mt-0.5 font-semibold text-[var(--ui-ink-strong)]">{{ $row['entity_name'] }}</p>
                            @if ($row['entity_meta'] !== '')
                                <p class="branch-meta">{{ $row['entity_meta'] }}</p>
                            @endif
                        </div>
                    </td>

                    <td data-label="Activity">
                        <div class="min-w-0 max-w-md">
                            <p class="m-0 font-semibold text-[var(--ui-ink-strong)]">{{ $row['activity_title'] }}</p>
                            @if ($row['activity_detail'] !== '')
                                <p class="branch-meta break-words">{{ $row['activity_detail'] }}</p>
                            @endif
                        </div>
                    </td>

                    <td data-label="Status" class="whitespace-nowrap">
                        <x-ui.badge :variant="$row['status_variant']">
                            {{ $row['status_label'] }}
                        </x-ui.badge>
                    </td>

                    <td data-label="User / Team">
                        <div class="flex min-w-0 items-center gap-2">
                            <span aria-hidden="true" class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-[var(--ui-navy-700)] text-[11px] font-bold text-white">
                                {{ Str::upper(Str::substr($row['actor_name'], 0, 1)) }}
                            </span>
                            <div class="min-w-0">
                                <span class="block font-semibold text-[var(--ui-ink-strong)]">{{ $row['actor_name'] }}</span>
                                <span class="block text-[11px] text-[var(--ui-ink-muted)]">{{ $row['actor_role'] }}</span>
                            </div>
                        </div>
                    </td>

                    <td data-label="Date &amp; Time">
                        <div class="min-w-0 whitespace-nowrap">
                            <time datetime="{{ $ts->toAtomString() }}" class="block font-semibold tabular-nums text-[var(--ui-ink-strong)]">
                                {{ $ts->format('M j, Y') }}
                            </time>
                            <span class="block text-[11px] tabular-nums text-[var(--ui-ink-muted)]">
                                {{ $ts->format('g:i A') }}
                            </span>
                        </div>
                    </td>
                </tr>
            @endforeach

            @if ($activity['rows']->isEmpty())
                <x-slot:empty>
                    @if ($hasActivityFilters)
                        No user activity matches the selected filters.
                        <a class="ui-table-ref" href="{{ route('admin.dashboard') }}">Show all activity</a>
                    @else
                        No operational user activity recorded yet across Dealer Development, Permits, Documents, or Renewals.
                    @endif
                </x-slot:empty>
            @endif
            @if ($activity['rows']->hasPages())
                <x-slot:pagination>{{ $activity['rows']->links() }}</x-slot:pagination>
            @endif
        </x-ui.table>
    </div>
    @endfragment

    <div class="flex flex-wrap items-center gap-3">
        <x-ui.button :href="route('admin.users.index')">Manage Users</x-ui.button>
        <x-ui.button :href="route('admin.roles.index')" variant="secondary">Access Roles</x-ui.button>
        <x-ui.button :href="route('admin.settings.index')" variant="secondary">System Settings</x-ui.button>
    </div>
</div>
