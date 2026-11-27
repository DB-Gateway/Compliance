@php
    $filterQuery = array_filter($filters, fn ($value) => $value !== '');
    $activeFilters = [
        'Search' => $filters['search'],
        'Company' => $filters['company'],
        'Stage' => $stageOptions[$filters['stage']] ?? null,
        'Status' => $statusOptions[$filters['status']] ?? null,
    ];

    $statusBadgeVariant = [
        'draft' => 'in-progress',
        'in_progress' => 'info',
        'under_review' => 'under-review',
        'completed' => 'resolved',
    ];
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">Dealer Development</h1>
    </x-slot:topbar-header>

    <div class="dd-index-page">
        @if (session('dealer_development_status'))
            <x-ui.alert variant="success" :dismissible="true">
                {{ session('dealer_development_status') }}
            </x-ui.alert>
        @endif

        <div data-filter-region="dealer-development-list" class="grid min-w-0 gap-4">
            {{-- Filter Panel --}}
            <x-ui.panel title="Filters" footer-class="ui-panel-footer-compact">
                <x-slot:actions>
                    <x-ui.button :href="route('dnd.dealer-development.create')" variant="primary" size="sm">
                        <x-slot:icon><x-icons.plus width="14" height="14" /></x-slot:icon>
                        <span>Create New Dealer</span>
                    </x-ui.button>
                </x-slot:actions>
                <x-ui.filter-toolbar
                    :action="route('dnd.dealer-development.index')"
                    :reset-url="route('dnd.dealer-development.index')"
                    submit-label="Apply Filters"
                    aria-label="Filter dealer development records"
                >
                    <x-ui.filter-search
                        id="dd-filter-search"
                        label="Search Dealers"
                        :value="$filters['search']"
                        icon="search"
                        :class="$filters['search'] !== '' ? 'ui-filter-control-active' : null"
                        placeholder="Search ref, dealer, or company"
                    />

                    <x-ui.filter-select
                        id="dd-filter-company"
                        name="company"
                        label="Company"
                        all-label="All companies"
                        :options="$companyOptions"
                        :value="$filters['company']"
                        :highlighted="$filters['company'] !== ''"
                        icon="building-2"
                    />

                    <x-ui.filter-select
                        id="dd-filter-stage"
                        name="stage"
                        label="Current Stage"
                        all-label="All stages"
                        :options="$stageOptions"
                        :value="$filters['stage']"
                        :highlighted="$filters['stage'] !== ''"
                        icon="clipboard-list"
                    />

                    <x-ui.filter-select
                        id="dd-filter-status"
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
                        <div class="flex w-full min-w-0 flex-wrap items-center gap-x-3 gap-y-1.5" data-dd-filter-summary>
                            <p class="shrink-0 text-xs font-medium text-[var(--ui-ink-subtle)]">
                                Showing {{ number_format($entries->count()) }} of {{ number_format($totalCount) }} {{ \Illuminate\Support\Str::plural('entry', $totalCount) }}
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

            {{-- Existing Dealer Development Table --}}
            <x-ui.table caption="Existing dealer development records" class="dd-entries-table">
                <x-slot:toolbar>
                    <div class="dd-table-header-bar">
                        <div class="dd-table-header-title-wrap">
                            <h2 class="dd-table-header-title">Dealer Development Entries</h2>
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
                    @endphp
                    <tr>
                        <td data-label="Reference" class="dd-ref-col">
                            <span class="ui-table-ref">{{ $entry['reference'] }}</span>
                            @if ($entry['is_session_draft'])
                                <span class="dd-session-tag">Current Draft</span>
                            @endif
                        </td>

                        <td data-label="Dealer &amp; Company">
                            <div class="dd-dealer-cell">
                                <span class="dd-dealer-name">{{ $entry['dealer_name'] }}</span>
                                <span class="dd-dealer-company" title="{{ $entry['company_name'] }}">{{ $entry['company_name'] }}</span>
                                @if ($entry['company_address'] !== '')
                                    <span class="dd-dealer-address" title="{{ $entry['company_address'] }}">{{ $entry['company_address'] }}</span>
                                @endif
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
                            <x-ui.button
                                :href="route('dnd.dealer-development.create')"
                                variant="{{ $entry['is_session_draft'] ? 'primary' : 'secondary' }}"
                                size="sm"
                            >
                                {{ $entry['is_session_draft'] ? 'Resume Draft' : ($entry['status'] === 'completed' ? 'View' : 'Continue') }}
                            </x-ui.button>
                        </td>
                    </tr>
                @endforeach

                @if ($entries->isEmpty())
                    <x-slot:empty>
                        <div class="dd-empty-state">
                            <p class="dd-empty-title">No dealer development records match your current filters.</p>
                            <p class="dd-empty-copy">Try adjusting your search or filter criteria, or start a new dealer development entry.</p>
                            <div class="dd-empty-actions">
                                @if ($filterQuery)
                                    <x-ui.button :href="route('dnd.dealer-development.index')" variant="secondary" size="sm">
                                        Reset Filters
                                    </x-ui.button>
                                @endif
                                <x-ui.button :href="route('dnd.dealer-development.create')" variant="primary" size="sm">
                                    <x-slot:icon><x-icons.plus width="14" height="14" /></x-slot:icon>
                                    <span>Create New Dealer</span>
                                </x-ui.button>
                            </div>
                        </div>
                    </x-slot:empty>
                @endif
            </x-ui.table>
        </div>
    </div>
</x-app-layout>
