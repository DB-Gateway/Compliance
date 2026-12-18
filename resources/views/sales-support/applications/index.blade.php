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
        'Receive Documents' => ucfirst($filters['receive_documents']),
        'Last Updated' => $updatedOptions[$filters['updated']] ?? null,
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
                <div x-data="{ period: @js($filters['updated']), from: @js($filters['updated_from']), to: @js($filters['updated_to']), start: '', end: '', formatDealerDate(value, month = 'long') { return value ? new Date(value + 'T00:00:00').toLocaleDateString('en-US', { month, day: 'numeric', year: 'numeric' }) : '' }, openRange() { this.start = this.from; this.end = this.to; this.$refs.range.showModal() } }">
                <x-ui.filter-toolbar :action="$indexUrl" :reset-url="$indexUrl" class="dd-directory-filters"
                    submit-label="Apply" aria-label="Filter LTO applications">
                    <x-ui.sort-inputs :sort="$sort" />
                    <x-ui.filter-search id="lto-filter-search" label="Search Dealers"
                        :value="$filters['search']" icon="search" placeholder="Search reference, dealer, or company"
                        :class="$filters['search'] !== '' ? 'ui-filter-control-active' : null" />

                    @foreach (['dealer', 'stage', 'status'] as $key)
                        @if ($filters[$key] !== '')<input type="hidden" name="{{ $key }}" value="{{ $filters[$key] }}">@endif
                    @endforeach

                    <x-ui.filter-select id="lto-filter-company" name="company" label="Company" all-label="All"
                        :options="$options['company']" :value="$filters['company']"
                        :highlighted="$filters['company'] !== ''" icon="building-2" />

                    <x-ui.filter-select id="lto-filter-receive-documents" name="receive_documents" label="Receive Documents" all-label="All"
                        :options="['pending' => 'Pending', 'completed' => 'Completed']" :value="$filters['receive_documents']"
                        :highlighted="$filters['receive_documents'] !== ''" icon="download" />

                    <x-ui.filter-select id="lto-filter-progress" name="progress" label="Progress" all-label="All"
                        :options="$options['progress']" :value="$filters['progress']"
                        :highlighted="$filters['progress'] !== ''" icon="filter" />
                    <div class="relative min-w-0" @change="if ($event.target.value === 'custom') openRange(); else period = $event.target.value">
                        <x-ui.filter-select id="lto-filter-updated" name="updated" label="Last Updated" icon="calendar" all-label="Any time" :options="$updatedOptions" :value="$filters['updated']" :highlighted="$filters['updated'] !== ''" />
                        <button type="button" x-cloak x-show="period === 'custom'" @click="openRange()" class="absolute top-0 right-0 text-xs font-semibold text-blue-700 underline">Edit</button>
                    </div>
                    <input type="hidden" name="updated_from" :value="from" :disabled="period !== 'custom'">
                    <input type="hidden" name="updated_to" :value="to" :disabled="period !== 'custom'">
                </x-ui.filter-toolbar>
                <x-ui.dialog id="lto-updated-range" title="Last Updated" x-ref="range" @close="document.getElementById('lto-filter-updated').value = period">
                    <form id="lto-range-form" class="grid grid-cols-2 gap-4" @submit.prevent="from = start; to = end; period = 'custom'; $refs.range.close()">
                        <x-ui.field label="Start date" for="lto-range-start" required><x-ui.dnd-date-input id="lto-range-start" model="start" short-month required autofocus /></x-ui.field>
                        <x-ui.field label="End date" for="lto-range-end" required><x-ui.dnd-date-input id="lto-range-end" model="end" short-month required x-bind:min="start" /></x-ui.field>
                    </form>
                    <x-slot:footer><x-ui.button type="button" variant="secondary" @click="$refs.range.close()">Cancel</x-ui.button><x-ui.button type="submit" form="lto-range-form">Set range</x-ui.button></x-slot:footer>
                </x-ui.dialog>
                </div>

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

            <x-ui.table caption="LTO applications" class="dd-entries-table workflow-activity" data-dealer-report x-data="dealerReport('lto-application-report')">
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
                        <x-ui.dealer-report-export />
                    </div>
                </x-slot:toolbar>

                <x-slot:head>
                    <tr>
                        <x-ui.dealer-report-select-all />
                        <x-ui.sortable-column label="Dealer Status" column="dealer_status" :sort="$sort" class="dd-dealer-status-column" />
                        <x-ui.sortable-column :label="'Dealer & Company'" column="dealer" :sort="$sort" />
                        <x-ui.sortable-column label="Receive Documents" column="requests" :sort="$sort" />
                        <x-ui.sortable-column label="Last Updated" column="updated" :sort="$sort" />
                        <x-ui.sortable-column label="LTO Application Progress" column="progress" :sort="$sort" class="branch-progress-column" />
                    </tr>
                </x-slot:head>

                @forelse ($applications as $application)
                    @php
                        $draftUrl = route('sales-support.applications.create', ['dealer' => $application['reference_code']]);
                        $dealerStatus = $application['dealer_status'] ?? '—';
                        $report = [
                            'Reference' => $application['reference_code'],
                            'Dealer Status' => $dealerStatus,
                            'Dealer' => $application['operating_name'],
                            'Company' => $application['legal_name'],
                            'Files Awaited' => $application['show_permit_request'] ? $application['document_request']['count'] : null,
                            'Last Updated' => $application['updated_at']->toIso8601String(),
                            ...$application['progress'],
                        ];
                    @endphp
                    <tr class="dd-clickable-row" data-row-href="{{ $draftUrl }}" data-report-id="{{ $application['reference_code'] }}" data-report-record="{{ json_encode($report) }}">
                        <x-ui.dealer-report-select-row :id="$application['reference_code']" :label="$application['operating_name'].' ('.$application['reference_code'].')'" />
                        <x-ui.dealer-status-cell :status="$dealerStatus" />
                        <td data-label="Dealer &amp; Company">
                            <div class="dd-dealer-cell">
                                <a class="dd-dealer-name hover:underline" href="{{ $draftUrl }}">{{ $application['operating_name'] }}</a>
                                <span class="dd-dealer-company" title="{{ $application['legal_name'] }}">{{ $application['legal_name'] }}</span>
                            </div>
                        </td>
                        <td data-label="Receive Documents" @class(['dd-request-highlight-'.$filters['receive_documents'] => $filters['receive_documents'] !== ''])>
                            @if ($application['show_permit_request'] && ($application['document_request']['count'] > 0 || $application['has_lto_permit_request']))
                                <div class="flex flex-col items-start gap-1">
                                    <x-ui.document-request-preview
                                        :id="'lto-business-permit-request-'.Str::slug($application['reference_code'])"
                                        completion-text="All files received"
                                    show-received-count
                                        :label="$application['has_lto_permit_request'] ? 'Business Permit for LTO' : 'Business Permit'"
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
