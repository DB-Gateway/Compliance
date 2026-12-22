@php
    $indexUrl = route('sales-support.renewals.index');
    $hasFilters = array_filter($filters, fn ($value) => $value !== '') !== [];
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">{{ $pageTitle }}</h1>
    </x-slot:topbar-header>

    @fragment('filter-lto-renewals')
    <div data-filter-region="lto-renewals" class="dd-index-page grid min-w-0 gap-4">
        @if (session('success'))
            <x-ui.alert variant="success" dismissible>{{ session('success') }}</x-ui.alert>
        @endif

        <x-ui.panel>
            <x-ui.filter-toolbar :action="$indexUrl" :reset-url="$indexUrl"
                submit-label="Apply Filters" aria-label="Filter LTO renewals">
                <x-ui.sort-inputs :sort="$sort" />
                <x-ui.filter-search id="lto-renewal-search" label="Search Renewals" icon="search"
                    :value="$filters['search']" placeholder="Search dealership, company, or accreditation"
                    :class="$filters['search'] !== '' ? 'ui-filter-control-active' : null" />
                <x-ui.filter-select id="lto-renewal-dealer" name="dealer" label="Dealer" all-label="All dealers"
                    :options="$dealers" :value="$filters['dealer']" :highlighted="$filters['dealer'] !== ''" icon="building-2" />
                <x-ui.filter-select id="lto-renewal-company" name="company" label="Company" all-label="All companies"
                    :options="$companies" :value="$filters['company']" :highlighted="$filters['company'] !== ''" icon="building-2" />
                <x-ui.filter-select id="lto-renewal-status" name="status" label="Status" all-label="All statuses"
                    :options="$statuses" :value="$filters['status']" :highlighted="$filters['status'] !== ''" icon="filter" />
                <x-ui.filter-select id="lto-renewal-progress" name="progress" label="Progress" all-label="All progress"
                    :options="$progressOptions" :value="$filters['progress']" :highlighted="$filters['progress'] !== ''" icon="filter" />
            </x-ui.filter-toolbar>
        </x-ui.panel>

        <x-ui.table caption="LTO accreditations" class="dd-entries-table workflow-activity" data-dealer-report x-data="dealerReport('lto-renewal-report')">
            <x-slot:toolbar>
                <div class="dd-table-header-bar">
                    <p class="shrink-0 text-xs font-medium text-[var(--ui-ink-subtle)]">
                        Showing {{ number_format($rows->count()) }} of {{ number_format($total) }} {{ Str::plural('entry', $total) }}
                    </p>
                    <x-ui.dealer-report-export />
                </div>
            </x-slot:toolbar>

            <x-slot:head>
                <tr>
                    <x-ui.dealer-report-select-all />
                    <x-ui.sortable-column label="Dealer Status" column="dealer_status" :sort="$sort" class="dd-dealer-status-column" />
                    <x-ui.sortable-column :label="'Dealership & Company'" column="dealer" :sort="$sort" />
                    <x-ui.sortable-column label="Accreditation Number" column="number" :sort="$sort" />
                    <x-ui.sortable-column label="Expiry Date" column="expiry" :sort="$sort" />
                    <x-ui.sortable-column label="Status" column="status" :sort="$sort" />
                    <x-ui.sortable-column label="LTO Renewal Progress" column="progress" :sort="$sort" class="branch-progress-column" />
                </tr>
            </x-slot:head>

            @forelse ($rows as $row)
                @php
                    $renewalUrl = route('sales-support.renewals.show', $row['id']);
                    $dealerStatus = $row['site']->isDealerClosed() ? 'Closed' : 'Active';
                    $report = [
                        'Reference' => $row['reference_code'],
                        'Dealer Status' => $dealerStatus,
                        'Dealer' => $row['operating_name'],
                        'Company' => $row['legal_name'],
                        'Accreditation Number' => $row['accreditation_number'],
                        'Expiry Date' => $row['expires_on']->toDateString(),
                        'Renewal Status' => $statuses[$row['status']],
                        ...$row['progress'],
                    ];
                @endphp
                <tr class="dd-clickable-row" data-row-href="{{ $renewalUrl }}" data-report-id="{{ $row['id'] }}" data-report-record="{{ json_encode($report) }}">
                    <x-ui.dealer-report-select-row :id="$row['id']" :label="$row['operating_name'].' ('.($row['accreditation_number'] ?? $row['reference_code']).')'" />
                    <x-ui.dealer-status-cell :status="$dealerStatus" />
                    <td data-label="Dealership &amp; Company">
                        <div class="dd-dealer-cell">
                            <a class="dd-dealer-name hover:underline" href="{{ $renewalUrl }}">{{ $row['operating_name'] }}</a>
                            <span class="dd-dealer-company" title="{{ $row['legal_name'] }}">{{ $row['legal_name'] }}</span>
                        </div>
                    </td>
                    <td data-label="Accreditation Number">{{ $row['accreditation_number'] ?? 'Not recorded' }}</td>
                    <td data-label="Expiry Date">
                        <time datetime="{{ $row['expires_on']->toDateString() }}">{{ $row['expires_on']->format('M j, Y') }}</time>
                    </td>
                    <td data-label="Status">
                        <x-ui.badge :variant="match ($row['status']) { 'expired' => 'overdue', 'expiring' => 'in-progress', default => 'resolved' }" size="sm" dot>
                            {{ $statuses[$row['status']] }}
                        </x-ui.badge>
                    </td>
                    <td data-label="LTO Renewal Progress" class="branch-progress-column">
                        <x-ui.branch-progress
                            :progress="$row['progress']"
                            label="LTO Renewal Progress"
                        />
                    </td>
                </tr>
            @empty
                <x-slot:empty>
                    <div class="dd-empty-state">
                        <p class="dd-empty-title">{{ $hasFilters ? 'No renewals match your filters.' : 'No LTO accreditations are recorded.' }}</p>
                    </div>
                </x-slot:empty>
            @endforelse
            @if ($pagination->hasPages())
                <x-slot:pagination>{{ $pagination->links() }}</x-slot:pagination>
            @endif
        </x-ui.table>
    </div>
    @endfragment
</x-app-layout>
