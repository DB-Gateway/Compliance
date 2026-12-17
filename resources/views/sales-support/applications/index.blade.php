@php
    $indexUrl = route('sales-support.applications.index');
    $hasFilters = array_filter($filters, fn ($value) => $value !== '') !== [];
    $activeFilters = [
        'Search' => $filters['search'],
        'Dealer' => $options['dealer'][$filters['dealer']] ?? null,
        'Company' => $options['company'][$filters['company']] ?? null,
        'Stage' => $options['stage'][$filters['stage']] ?? null,
        'Status' => $options['status'][$filters['status']] ?? null,
        'Progress' => $options['progress'][$filters['progress']] ?? null,
    ];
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
            <x-ui.panel footer-class="ui-panel-footer-compact">
                <x-ui.filter-toolbar :action="$indexUrl" :reset-url="$indexUrl"
                    submit-label="Apply Filters" aria-label="Filter LTO applications">
                    <x-ui.sort-inputs :sort="$sort" />
                    <x-ui.filter-search id="lto-filter-search" label="Search Applications"
                        :value="$filters['search']" icon="search" placeholder="Search reference, dealer, or company"
                        :class="$filters['search'] !== '' ? 'ui-filter-control-active' : null" />

                    <x-ui.filter-select id="lto-filter-dealer" name="dealer" label="Dealer" all-label="All dealers"
                        :options="$options['dealer']" :value="$filters['dealer']"
                        :highlighted="$filters['dealer'] !== ''" icon="building-2" />

                    <x-ui.filter-select id="lto-filter-company" name="company" label="Company" all-label="All companies"
                        :options="$options['company']" :value="$filters['company']"
                        :highlighted="$filters['company'] !== ''" icon="building-2" />

                    <x-ui.filter-select id="lto-filter-stage" name="stage" label="Current Stage" all-label="All stages"
                        :options="$options['stage']" :value="$filters['stage']"
                        :highlighted="$filters['stage'] !== ''" icon="clipboard-list" />

                    <x-ui.filter-select id="lto-filter-status" name="status" label="Status" all-label="All statuses"
                        :options="$options['status']" :value="$filters['status']"
                        :highlighted="$filters['status'] !== ''" icon="filter" />

                    <x-ui.filter-select id="lto-filter-progress" name="progress" label="Progress" all-label="All progress"
                        :options="$options['progress']" :value="$filters['progress']"
                        :highlighted="$filters['progress'] !== ''" icon="filter" />
                </x-ui.filter-toolbar>

                @if ($hasFilters)
                    <x-slot:footer>
                        <div class="flex w-full min-w-0 flex-wrap items-center gap-x-3 gap-y-1.5">
                            <p class="shrink-0 text-xs font-medium text-[var(--ui-ink-subtle)]">
                                Showing {{ number_format($applications->count()) }} of {{ number_format($total) }} {{ Str::plural('entry', $total) }}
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

            <x-ui.table caption="LTO applications" class="dd-entries-table workflow-activity">
                <x-slot:toolbar>
                    <div class="dd-table-header-bar">
                        <div class="dd-table-header-title-wrap">
                            <h2 class="dd-table-header-title">Applications</h2>
                            <span class="dd-table-count-pill">
                                {{ number_format($pagination->total()) }}
                                @if ($hasFilters)
                                    of {{ number_format($total) }}
                                @endif
                                {{ Str::plural('record', $pagination->total()) }}
                            </span>
                        </div>
                    </div>
                </x-slot:toolbar>

                <x-slot:head>
                    <tr>
                        <x-ui.sortable-column label="Reference" column="reference" :sort="$sort" />
                        <x-ui.sortable-column :label="'Dealer & Company'" column="dealer" :sort="$sort" />
                        <x-ui.sortable-column label="Document Request" column="requests" :sort="$sort" />
                        <x-ui.sortable-column label="Last Updated" column="updated" :sort="$sort" />
                        <x-ui.sortable-column label="LTO Application Progress" column="progress" :sort="$sort" class="branch-progress-column" />
                    </tr>
                </x-slot:head>

                @forelse ($applications as $application)
                    @php
                        $draftUrl = route('sales-support.applications.create', ['dealer' => $application['reference_code']]);
                    @endphp
                    <tr class="dd-clickable-row" data-row-href="{{ $draftUrl }}">
                        <td data-label="Reference" class="dd-ref-col">
                            <a class="ui-table-ref" href="{{ $draftUrl }}">{{ $application['reference_code'] }}</a>
                        </td>
                        <td data-label="Dealer &amp; Company">
                            <div class="dd-dealer-cell">
                                <span class="dd-dealer-name">{{ $application['operating_name'] }}</span>
                                <span class="dd-dealer-company" title="{{ $application['legal_name'] }}">{{ $application['legal_name'] }}</span>
                            </div>
                        </td>
                        <td data-label="Document Request">
                            @if ($application['show_permit_request'] && ($application['document_request']['count'] > 0 || $application['has_lto_permit_request']))
                                <div class="flex flex-col items-start gap-1">
                                    <x-ui.document-request-preview
                                        :id="'lto-business-permit-request-'.Str::slug($application['reference_code'])"
                                        :label="$application['has_lto_permit_request'] ? 'Business Permit for LTO (Sent)' : 'Business Permit'"
                                        :count="$application['document_request']['count']"
                                        variant="in-progress"
                                        :completed="$application['has_lto_permit_request'] && $application['document_request']['count'] === 0"
                                        :documents="$application['document_request']['documents']"
                                        empty-message="No applicable Business Permit documents."
                                    />
                                </div>
                            @else
                                <span class="text-xs text-[var(--ui-ink-subtle)]">—</span>
                            @endif
                        </td>
                        <td data-label="Last Updated">
                            <div class="dd-updated-cell">
                                <time datetime="{{ $application['updated_at']->toAtomString() }}">{{ $application['updated_at']->format('M j, Y, g:i A') }}</time>
                            </div>
                        </td>
                        <td data-label="LTO Application Progress" class="branch-progress-column">
                            <x-ui.branch-progress
                                :progress="$application['progress']"
                                label="LTO Application Progress"
                            />
                        </td>
                    </tr>
                @empty
                    <x-slot:empty>
                        <div class="dd-empty-state">
                            <p class="dd-empty-title">{{ $hasApplications ? 'No applications match your filters.' : 'No LTO applications yet.' }}</p>
                            @unless ($hasApplications)
                                <p class="dd-empty-copy">Dealerships appear once DND uploads and confirms the Notice of Award.</p>
                            @endunless
                            @if ($hasFilters)
                                <div class="dd-empty-actions">
                                    <x-ui.button :href="$indexUrl" variant="secondary" size="sm">Reset Filters</x-ui.button>
                                </div>
                            @endif
                        </div>
                    </x-slot:empty>
                @endforelse
                @if ($pagination->hasPages())
                    <x-slot:pagination>{{ $pagination->links() }}</x-slot:pagination>
                @endif
            </x-ui.table>
        </div>
    </div>
</x-app-layout>
