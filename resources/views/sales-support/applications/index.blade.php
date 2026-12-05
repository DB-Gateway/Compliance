@php
    $indexUrl = route('sales-support.applications.index');
    $activeFilters = array_filter($filters, fn ($value) => $value !== '');
    $createUrl = route('sales-support.applications.create', $activeFilters);
    $hasFilters = $activeFilters !== [];
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">{{ $pageTitle }}</h1>
    </x-slot:topbar-header>

    <div class="dd-index-page">
        @if (session('lto_create_blocked'))
            <x-ui.toast variant="warning" title="No eligible dealerships">
                No dealerships are available to start an LTO application.
            </x-ui.toast>
        @endif
        <div data-filter-region="lto-applications" class="grid min-w-0 gap-4">
            <x-ui.panel>
                <x-ui.filter-toolbar :action="$indexUrl" :reset-url="$indexUrl"
                    submit-label="Apply Filters" aria-label="Filter LTO applications">
                    <x-ui.filter-search id="lto-filter-search" label="Search Applications"
                        :value="$filters['search']" icon="search" placeholder="Search reference, dealer, or company"
                        :class="$filters['search'] !== '' ? 'ui-filter-control-active' : null" />

                    <x-ui.filter-select id="lto-filter-company" name="company" label="Company" all-label="All companies"
                        :options="$options['company']" :value="$filters['company']"
                        :highlighted="$filters['company'] !== ''" icon="building-2" />

                    <x-ui.filter-select id="lto-filter-stage" name="stage" label="Current Stage" all-label="All stages"
                        :options="$options['stage']" :value="$filters['stage']"
                        :highlighted="$filters['stage'] !== ''" icon="clipboard-list" />

                    <x-ui.filter-select id="lto-filter-status" name="status" label="Status" all-label="All statuses"
                        :options="$options['status']" :value="$filters['status']"
                        :highlighted="$filters['status'] !== ''" icon="filter" />
                </x-ui.filter-toolbar>
            </x-ui.panel>

            <x-ui.table caption="New LTO applications" class="dd-entries-table workflow-activity">
                <x-slot:toolbar>
                    <div class="dd-table-header-bar">
                        <div class="dd-table-header-title-wrap">
                            <h2 class="dd-table-header-title">Applications</h2>
                            <span class="dd-table-count-pill">
                                {{ $applications->count() }} {{ Str::plural('record', $applications->count()) }}
                            </span>
                        </div>
                        <div class="ml-auto">
                            <x-ui.button :href="$createUrl" variant="primary" size="sm">
                                <x-slot:icon><x-icons.plus width="14" height="14" /></x-slot:icon>
                                Create LTO Application
                            </x-ui.button>
                        </div>
                    </div>
                </x-slot:toolbar>

                <x-slot:head>
                    <tr>
                        <th scope="col">Reference</th>
                        <th scope="col">Dealership &amp; Company</th>
                        <th scope="col">Current Stage</th>
                        <th scope="col">Status</th>
                        <th scope="col">Requirements</th>
                        <th scope="col">Last Updated</th>
                    </tr>
                </x-slot:head>

                @forelse ($applications as $application)
                    @php
                        $percent = round(100 * $application['completed_sections'] / $application['total_sections']);
                        $draftUrl = route('sales-support.applications.create', ['dealer' => $application['reference_code']]);
                    @endphp
                    <tr class="dd-clickable-row" data-row-href="{{ $draftUrl }}">
                        <td data-label="Reference" class="dd-ref-col">
                            <a class="ui-table-ref" href="{{ $draftUrl }}">{{ $application['reference_code'] }}</a>
                        </td>
                        <td data-label="Dealership &amp; Company">
                            <div class="dd-dealer-cell">
                                <span class="dd-dealer-name">{{ $application['operating_name'] }}</span>
                                <span class="dd-dealer-company" title="{{ $application['legal_name'] }}">{{ $application['legal_name'] }}</span>
                            </div>
                        </td>
                        <td data-label="Current Stage">{{ $options['stage'][$application['stage']] ?? 'Requirements complete' }}</td>
                        <td data-label="Status">
                            <x-ui.badge :variant="match ($application['status']) {
                                'ready' => 'resolved',
                                'not-started' => 'neutral',
                                default => 'in-progress',
                            }" size="sm" dot>
                                {{ $options['status'][$application['status']] }}
                            </x-ui.badge>
                        </td>
                        <td data-label="Requirements">
                            <div class="dd-progress-cell">
                                <div class="dd-progress-row">
                                    <span class="dd-progress-pct">{{ $percent }}%</span>
                                    <span class="dd-progress-frac">{{ $application['completed_sections'] }}/{{ $application['total_sections'] }} sections</span>
                                </div>
                                <div class="dd-progress-track" aria-hidden="true">
                                    <div @class(['dd-progress-fill', 'is-complete' => $percent === 100, 'is-empty' => $percent === 0])
                                        style="width: {{ $percent }}%"></div>
                                </div>
                            </div>
                        </td>
                        <td data-label="Last Updated">
                            <time datetime="{{ $application['updated_at']->toIso8601String() }}">{{ $application['updated_at']->format('M j, Y') }}</time>
                        </td>
                    </tr>
                @empty
                    <x-slot:empty>
                        <div class="dd-empty-state">
                            <p class="dd-empty-title">{{ $hasApplications ? 'No applications match your filters.' : 'No LTO applications yet.' }}</p>
                            @unless ($hasApplications)
                                <p class="dd-empty-copy">Dealerships appear once DND has approved and uploaded the Business Plan.</p>
                            @endunless
                            @if ($hasFilters)
                                <div class="dd-empty-actions">
                                    <x-ui.button :href="$indexUrl" variant="secondary" size="sm">Reset Filters</x-ui.button>
                                </div>
                            @endif
                        </div>
                    </x-slot:empty>
                @endforelse
            </x-ui.table>
        </div>
    </div>
</x-app-layout>
