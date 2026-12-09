@php
    $statusBadgeVariant = [
        'not_started' => 'neutral',
        'pending' => 'in-progress',
        'completed' => 'resolved',
    ];
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">{{ $pageTitle }}</h1>
    </x-slot:topbar-header>

    <div class="dd-index-page">
        <div data-filter-region="bir-supporting-documents-list" class="grid min-w-0 gap-4">
            <x-ui.panel>
                <x-ui.filter-toolbar
                    :action="route('bir.supporting-documents.index')"
                    :reset-url="route('bir.supporting-documents.index')"
                    submit-label="Apply Filters"
                    aria-label="Filter DND documents"
                    class="!flex-wrap lg:[&>.ui-field]:!basis-36"
                >
                    <x-ui.filter-search
                        id="bir-filter-search"
                        label="Search Dealers"
                        :value="$filters['search']"
                        icon="search"
                        :class="$filters['search'] !== '' ? 'ui-filter-control-active' : null"
                        placeholder="Reference or name"
                    />

                    <x-ui.filter-select
                        id="bir-filter-company"
                        name="company"
                        label="Company"
                        all-label="All companies"
                        :options="$companyOptions"
                        :value="$filters['company']"
                        :highlighted="$filters['company'] !== ''"
                        icon="building-2"
                    />

                    <x-ui.filter-select
                        id="bir-filter-status"
                        name="status"
                        label="Status"
                        all-label="All statuses"
                        :options="$statusOptions"
                        :value="$filters['status']"
                        :highlighted="$filters['status'] !== ''"
                        icon="filter"
                    />

                    <x-ui.filter-select
                        id="bir-filter-region"
                        name="region"
                        label="Region"
                        all-label="All regions"
                        :options="$regionOptions"
                        :value="$filters['region']"
                        :highlighted="$filters['region'] !== ''"
                        icon="map-pin"
                    />
                </x-ui.filter-toolbar>
            </x-ui.panel>

            <x-ui.table caption="DND supporting documents by dealer" class="dd-entries-table">
                <x-slot:toolbar>
                    <div class="dd-table-header-bar">
                        <p class="shrink-0 text-xs font-medium text-[var(--ui-ink-subtle)]">
                            Showing {{ number_format($entries->count()) }} of {{ number_format($totalCount) }} {{ \Illuminate\Support\Str::plural('entry', $totalCount) }}
                        </p>
                    </div>
                </x-slot:toolbar>

                <x-slot:head>
                    <tr>
                        <th scope="col">Reference</th>
                        <th scope="col">Dealer &amp; Company</th>
                        <th scope="col">Document</th>
                        <th scope="col">Last Updated / Status</th>
                    </tr>
                </x-slot:head>

                @foreach ($entries as $entry)
                    <tr class="dd-clickable-row" data-row-href="{{ $entry['edit_url'] }}">
                        <td data-label="Reference" class="dd-ref-col">
                            <a class="ui-table-ref" href="{{ $entry['edit_url'] }}">{{ $entry['reference'] }}</a>
                        </td>

                        <td data-label="Dealer &amp; Company">
                            <div class="dd-dealer-cell">
                                <span class="dd-dealer-name">{{ $entry['dealer_name'] }}</span>
                                <span class="dd-dealer-company" title="{{ $entry['company_name'] }}">{{ $entry['company_name'] ?: 'Company not yet selected' }}</span>
                            </div>
                        </td>

                        <td data-label="Document">
                            <div class="dd-dealer-cell">
                                <span class="dd-dealer-name">{{ $documentLabel }}</span>
                                @if ($entry['file_name'])
                                    <span class="dd-dealer-company" title="{{ $entry['file_name'] }}">{{ $entry['file_name'] }}</span>
                                @endif
                            </div>
                        </td>

                        <td data-label="Last Updated / Status">
                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                                <div class="dd-updated-cell">
                                    <span>{{ $entry['updated_at'] }}</span>
                                    @if ($entry['updated_by'])
                                        <small>{{ $entry['updated_by'] }}</small>
                                    @endif
                                </div>
                                <x-ui.badge :variant="$statusBadgeVariant[$entry['status']]" size="sm" :dot="true">
                                    {{ $statusOptions[$entry['status']] }}
                                </x-ui.badge>
                            </div>
                        </td>
                    </tr>
                @endforeach

                @if ($entries->isEmpty())
                    <x-slot:empty>
                        <div class="dd-empty-state">
                            @if ($totalCount === 0)
                                <p class="dd-empty-title">No dealers have been created in Dealer Development yet.</p>
                            @else
                                <p class="dd-empty-title">No supporting document records match your current filters.</p>
                                <div class="dd-empty-actions">
                                    <x-ui.button :href="route('bir.supporting-documents.index')" variant="secondary" size="sm">
                                        Reset Filters
                                    </x-ui.button>
                                </div>
                            @endif
                        </div>
                    </x-slot:empty>
                @endif
            </x-ui.table>
        </div>
    </div>
</x-app-layout>
