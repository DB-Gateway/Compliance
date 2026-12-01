@php
    $filterQuery = array_filter($filters, fn ($value) => $value !== '');
    $activeFilters = [
        'Search' => $filters['search'],
        'Company' => $filters['company'],
        'Stage' => $stageOptions[$filters['stage']] ?? null,
        'Status' => $statusOptions[$filters['status']] ?? null,
    ];

    $statusBadgeVariant = [
        'incomplete' => 'in-progress',
        'completed' => 'resolved',
    ];
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">Supporting Documents</h1>
    </x-slot:topbar-header>

    <div class="dd-index-page">
        <div data-filter-region="bir-supporting-documents-list" class="grid min-w-0 gap-4">
            {{-- Filter Panel --}}
            <x-ui.panel footer-class="ui-panel-footer-compact">
                <x-ui.filter-toolbar
                    :action="route('bir.supporting-documents.index')"
                    :reset-url="route('bir.supporting-documents.index')"
                    submit-label="Apply Filters"
                    aria-label="Filter supporting documents by synced DND dealers"
                >
                    <x-ui.filter-search
                        id="bir-filter-search"
                        label="Search Dealers"
                        :value="$filters['search']"
                        icon="search"
                        :class="$filters['search'] !== '' ? 'ui-filter-control-active' : null"
                        placeholder="Search ref, dealer, or company"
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
                        id="bir-filter-stage"
                        name="stage"
                        label="Current Stage"
                        all-label="All stages"
                        :options="$stageOptions"
                        :value="$filters['stage']"
                        :highlighted="$filters['stage'] !== ''"
                        icon="clipboard-list"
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
                </x-ui.filter-toolbar>

                @if ($filterQuery)
                    <x-slot:footer>
                        <div class="flex w-full min-w-0 flex-wrap items-center gap-x-3 gap-y-1.5" data-bir-filter-summary>
                            <p class="shrink-0 text-xs font-medium text-[var(--ui-ink-subtle)]">
                                Showing {{ number_format($entries->count()) }} of {{ number_format($totalCount) }} {{ \Illuminate\Support\Str::plural('dealer', $totalCount) }}
                            </p>
                            <ul class="flex min-w-0 flex-wrap gap-1.5" aria-label="Active filters">
                                @foreach ($activeFilters as $label => $value)
                                    @continue($value === null || $value === '')
                                    <li class="min-w-0 max-w-full">
                                        <x-ui.badge variant="info" size="sm" class="max-w-full whitespace-normal [overflow-wrap:anywhere]">
                                            <span class="font-normal">{{ $label }}</span> · {{ $value }}
                                        </x-ui.badge>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </x-slot:footer>
                @endif
            </x-ui.panel>

            {{-- Synced DND Dealers Supporting Documents Table --}}
            <x-ui.table caption="Supporting documents synced with DND dealers" class="dd-entries-table">
                <x-slot:toolbar>
                    <div class="dd-table-header-bar">
                        <div class="dd-table-header-title-wrap">
                            <h2 class="dd-table-header-title">Synced DND Dealers</h2>
                            <span class="dd-table-count-pill">
                                {{ number_format($entries->count()) }}
                                @if ($filterQuery)
                                    of {{ number_format($totalCount) }}
                                @endif
                                {{ \Illuminate\Support\Str::plural('record', $entries->count()) }}
                            </span>
                        </div>
                    </div>
                </x-slot:toolbar>

                <x-slot:head>
                    <tr>
                        <th scope="col">Reference</th>
                        <th scope="col">Dealer &amp; Company</th>
                        <th scope="col">Current Stage</th>
                        <th scope="col">Completion</th>
                        <th scope="col">Status</th>
                        <th scope="col">Last Updated</th>
                        <th scope="col" class="dd-col-actions">Actions</th>
                    </tr>
                </x-slot:head>

                @foreach ($entries as $entry)
                    @php
                        $badgeVariant = $statusBadgeVariant[$entry['status']] ?? 'neutral';
                        $statusLabel = $statusOptions[$entry['status']] ?? ucfirst(str_replace('_', ' ', $entry['status']));
                        $rowUrl = $entry['edit_url'];
                    @endphp
                    <tr class="dd-clickable-row" data-row-href="{{ $rowUrl }}" tabindex="0">
                        <td data-label="Reference" class="dd-ref-col">
                            <span class="ui-table-ref">{{ $entry['reference'] }}</span>
                        </td>

                        <td data-label="Dealer &amp; Company">
                            <div class="dd-dealer-cell">
                                <span class="dd-dealer-name">{{ $entry['dealer_name'] }}</span>
                                <span class="dd-dealer-company" title="{{ $entry['company_name'] }}">{{ $entry['company_name'] }}</span>
                            </div>
                        </td>

                        <td data-label="Current Stage">
                            <span class="dd-stage-label">{{ $entry['stage_label'] }}</span>
                        </td>

                        <td data-label="Completion">
                            <div class="dd-progress-cell">
                                <div class="dd-progress-row">
                                    <span class="dd-progress-pct">{{ $entry['completion_percent'] }}%</span>
                                    <span class="dd-progress-frac">{{ $entry['completed_sections'] }}/{{ $entry['total_sections'] }}</span>
                                </div>
                                <div class="dd-progress-track" aria-hidden="true">
                                    <div
                                        class="dd-progress-fill {{ $entry['completion_percent'] >= 100 ? 'is-complete' : ($entry['completion_percent'] === 0 ? 'is-empty' : '') }}"
                                        style="width: {{ $entry['completion_percent'] }}%;"
                                    ></div>
                                </div>
                            </div>
                        </td>

                        <td data-label="Status">
                            <x-ui.badge :variant="$badgeVariant" size="sm" :dot="true">
                                {{ $statusLabel }}
                            </x-ui.badge>
                        </td>

                        <td data-label="Last Updated">
                            <div class="dd-updated-cell">
                                <span>{{ $entry['updated_at'] }}</span>
                                <small>{{ $entry['updated_by'] }}</small>
                            </div>
                        </td>

                        <td data-label="Actions" class="dd-col-actions">
                            <x-ui.button :href="$rowUrl" variant="secondary" size="sm">
                                View
                            </x-ui.button>
                        </td>
                    </tr>
                @endforeach

                @if ($entries->isEmpty())
                    <x-slot:empty>
                        <div class="dd-empty-state">
                            @if ($totalCount === 0)
                                <p class="dd-empty-title">No dealers have been created in Dealer Development yet.</p>
                                <p class="dd-empty-copy">Dealers created by DND will automatically appear here for BIR supporting document review.</p>
                            @else
                                <p class="dd-empty-title">No supporting document records match your current filters.</p>
                                <p class="dd-empty-copy">Try adjusting your search or filter criteria to see synced DND dealers.</p>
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
