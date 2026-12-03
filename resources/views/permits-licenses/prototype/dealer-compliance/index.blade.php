@php
    $filterQuery = array_filter($filters, fn ($value) => $value !== '');
    $activeFilters = [
        'Search' => $filters['search'],
        'Company' => $companies->get($filters['company']),
        'Stage' => $stageOptions[$filters['stage']] ?? null,
        'Status' => $statusOptions[$filters['status']] ?? null,
        ...collect($filterQuery)->except(['search', 'company', 'stage', 'status'])
            ->mapWithKeys(fn ($value, $key) => [Str::headline($key) => Str::headline($value)])->all(),
    ];
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">Permits</h1>
    </x-slot:topbar-header>

    <div class="dd-index-page">
        <div data-filter-region="permits-directory" class="grid min-w-0 gap-4">
            {{-- Filter Panel --}}
            <x-ui.panel footer-class="ui-panel-footer-compact">
                <x-ui.filter-toolbar
                    :action="route('permits-licenses.dealer-compliance.index')"
                    :reset-url="route('permits-licenses.dealer-compliance.index')"
                    submit-label="Apply Filters"
                    aria-label="Filter permit records"
                >
                    @foreach (['queue', 'readiness', 'origin', 'classification', 'brand', 'region', 'permit_type'] as $key)
                        @if ($filters[$key] !== '')
                            <input type="hidden" name="{{ $key }}" value="{{ $filters[$key] }}">
                        @endif
                    @endforeach
                    <x-ui.filter-search
                        id="pl-filter-search"
                        label="Search Dealers"
                        :value="$filters['search']"
                        icon="search"
                        :class="$filters['search'] !== '' ? 'ui-filter-control-active' : null"
                        placeholder="Search ref, dealer, or company"
                    />

                    <x-ui.filter-select
                        id="pl-filter-company"
                        name="company"
                        label="Company"
                        all-label="All companies"
                        :options="$companies"
                        :value="$filters['company']"
                        :highlighted="$filters['company'] !== ''"
                        icon="building-2"
                    />

                    <x-ui.filter-select
                        id="pl-filter-stage"
                        name="stage"
                        label="Current Stage"
                        all-label="All stages"
                        :options="$stageOptions"
                        :value="$filters['stage']"
                        :highlighted="$filters['stage'] !== ''"
                        icon="clipboard-list"
                    />

                    <x-ui.filter-select
                        id="pl-filter-status"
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
                        <div class="flex w-full min-w-0 flex-wrap items-center gap-x-3 gap-y-1.5" data-pl-filter-summary>
                            <p class="shrink-0 text-xs font-medium text-[var(--ui-ink-subtle)]">
                                Showing {{ number_format($rows->count()) }} of {{ number_format($total) }} {{ \Illuminate\Support\Str::plural('entry', $total) }}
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
            <x-ui.table caption="Existing permit records" class="dd-entries-table workflow-activity">
                <x-slot:toolbar>
                    <div class="dd-table-header-bar">
                        <div class="dd-table-header-title-wrap">
                            <h2 class="dd-table-header-title">In-Scope Dealerships</h2>
                            <span class="dd-table-count-pill">
                                {{ number_format($rows->count()) }}
                                @if ($filterQuery)
                                    of {{ number_format($total) }}
                                @endif
                                {{ \Illuminate\Support\Str::plural('record', $rows->count()) }}
                            </span>
                        </div>
                    </div>
                </x-slot:toolbar>

                <x-slot:head>
                    <tr>
                        <th scope="col">Reference</th>
                        <th scope="col">Dealer &amp; Company</th>
                        <th scope="col">Completion</th>
                        <th scope="col">Last Updated</th>
                        <th scope="col" class="branch-progress-column">Permits Progress</th>
                    </tr>
                </x-slot:head>

                @foreach ($rows as $row)
                    @php
                        $site = $row['site'];
                        $entry = $row['entry'];
                        $rowUrl = route('permits-licenses.sites.show', $site);
                        $percent = $row['totalStages'] ? round(100 * $row['completed'] / $row['totalStages']) : 0;
                    @endphp
                    <tr class="dd-clickable-row" data-row-href="{{ $rowUrl }}">
                        <td data-label="Reference" class="dd-ref-col">
                            <a class="ui-table-ref" href="{{ $rowUrl }}">{{ $site->dealerApplication?->reference_code ?? $site->reference_code }}</a>
                        </td>

                        <td data-label="Dealer &amp; Company">
                            <div class="dd-dealer-cell">
                                <span class="dd-dealer-name">{{ $site->operating_name }}</span>
                                <span class="dd-dealer-company" title="{{ $site->company?->legal_name ?? 'Company not yet selected' }}">{{ $site->company?->legal_name ?? 'Company not yet selected' }}</span>
                            </div>
                        </td>

                        <td data-label="Completion">
                            <div class="dd-progress-cell">
                                <div class="dd-progress-row">
                                    <span class="dd-progress-pct">{{ $percent }}%</span>
                                    <span class="dd-progress-frac">{{ $row['completed'] }}/{{ $row['totalStages'] }}</span>
                                </div>
                                <div class="dd-progress-track" aria-hidden="true">
                                    <div
                                        class="dd-progress-fill {{ $percent >= 100 ? 'is-complete' : ($percent === 0 ? 'is-empty' : '') }}"
                                        style="width: {{ $percent }}%;"
                                    ></div>
                                </div>
                            </div>
                        </td>

                        <td data-label="Last Updated">
                            <div class="dd-updated-cell">
                                <time datetime="{{ $entry['updated']->toAtomString() }}">{{ $entry['updated']->timezone(config('compliance.sla.timezone', 'Asia/Manila'))->format('M j, Y, g:i A') }}</time>
                            </div>
                        </td>

                        <td data-label="Permits Progress" class="branch-progress-column">
                            <x-ui.branch-progress
                                :progress="$entry['progress']"
                                label="Permits Progress"
                            />
                        </td>
                    </tr>
                @endforeach

                @if ($rows->isEmpty())
                    <x-slot:empty>
                        <div class="dd-empty-state">
                            <p class="dd-empty-title">{{ $filterQuery ? 'No permit records match your current filters.' : 'No permit records yet.' }}</p>
                            @if ($filterQuery)
                                <div class="dd-empty-actions">
                                    <x-ui.button :href="route('permits-licenses.dealer-compliance.index')" variant="secondary" size="sm">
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
    @include('permits-licenses.sites.partials.onboard-site-dialog')
</x-app-layout>
