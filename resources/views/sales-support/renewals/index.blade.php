@php
    $indexUrl = route('sales-support.renewals.index');
    $statuses = ['expiring' => 'Expiring', 'expired' => 'Expired'];
    $hasFilters = $filters['search'] !== '' || $filters['status'] !== '';
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">{{ $pageTitle }}</h1>
    </x-slot:topbar-header>

    <div class="dd-index-page grid min-w-0 gap-4">
        @if (session('success'))
            <x-ui.alert variant="success" dismissible>{{ session('success') }}</x-ui.alert>
        @endif

        <x-ui.panel>
            <x-ui.filter-toolbar :action="$indexUrl" :reset-url="$indexUrl"
                submit-label="Apply Filters" aria-label="Filter LTO renewals">
                <x-ui.filter-search id="lto-renewal-search" label="Search Renewals" icon="search"
                    :value="$filters['search']" placeholder="Search dealership, company, or accreditation"
                    :class="$filters['search'] !== '' ? 'ui-filter-control-active' : null" />
                <x-ui.filter-select id="lto-renewal-status" name="status" label="Status" all-label="All statuses"
                    :options="$statuses" :value="$filters['status']" :highlighted="$filters['status'] !== ''" icon="filter" />
            </x-ui.filter-toolbar>
        </x-ui.panel>

        <x-ui.table caption="LTO accreditations due for renewal" class="dd-entries-table">
            <x-slot:toolbar>
                <div class="grid gap-1">
                    <div class="dd-table-header-title-wrap">
                        <h2 class="dd-table-header-title">Accreditations Due for Renewal</h2>
                        <span class="dd-table-count-pill">{{ $rows->count() }} {{ Str::plural('record', $rows->count()) }}</span>
                    </div>
                    <p class="ui-field-hint">Expired accreditations and those expiring within 60 days.</p>
                </div>
            </x-slot:toolbar>

            <x-slot:head>
                <tr>
                    <th scope="col">Site Reference</th>
                    <th scope="col">Dealership &amp; Company</th>
                    <th scope="col">Accreditation Number</th>
                    <th scope="col">Expiry Date</th>
                    <th scope="col">Status</th>
                </tr>
            </x-slot:head>

            @forelse ($rows as $row)
                <tr>
                    <td data-label="Site Reference" class="dd-ref-col">
                        <a class="dd-ref-link" href="{{ route('sales-support.renewals.show', $row['id']) }}">{{ $row['reference_code'] }}</a>
                    </td>
                    <td data-label="Dealership &amp; Company">
                        <div class="dd-dealer-cell">
                            <span class="dd-dealer-name">{{ $row['operating_name'] }}</span>
                            <span class="dd-dealer-company" title="{{ $row['legal_name'] }}">{{ $row['legal_name'] }}</span>
                        </div>
                    </td>
                    <td data-label="Accreditation Number">{{ $row['accreditation_number'] ?? 'Not recorded' }}</td>
                    <td data-label="Expiry Date">
                        <time datetime="{{ $row['expires_on']->toDateString() }}">{{ $row['expires_on']->format('M j, Y') }}</time>
                    </td>
                    <td data-label="Status">
                        <x-ui.badge :variant="$row['status'] === 'expired' ? 'overdue' : 'in-progress'" size="sm" dot>
                            {{ $statuses[$row['status']] }}
                        </x-ui.badge>
                    </td>
                </tr>
            @empty
                <x-slot:empty>
                    <div class="dd-empty-state">
                        <p class="dd-empty-title">{{ $hasFilters ? 'No renewals match your filters.' : 'No LTO accreditations are due for renewal.' }}</p>
                    </div>
                </x-slot:empty>
            @endforelse
        </x-ui.table>
    </div>
</x-app-layout>
