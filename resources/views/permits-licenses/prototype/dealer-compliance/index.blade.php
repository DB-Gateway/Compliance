@php
    $filterQuery = array_filter($filters, fn ($value) => $value !== '');
    $activeFilters = [
        'Search' => $filters['search'],
        'Dealer' => $dealerOptions->get($filters['dealer']),
        'Company' => $companies->get($filters['company']),
        'Stage' => $stageOptions[$filters['stage']] ?? null,
        'Progress' => $statusOptions[$filters['status']] ?? null,
        'Documents to Submit or Receive' => $requestOptions[$filters['document_request']] ?? null,
        ...collect($filterQuery)->except(['search', 'dealer', 'company', 'stage', 'status', 'document_request'])
            ->mapWithKeys(fn ($value, $key) => [Str::headline($key) => Str::headline($value)])->all(),
    ];
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">Compliance</h1>
    </x-slot:topbar-header>

    <div class="dd-index-page">
        @fragment('filter-permits')
        <div data-filter-region="permits-directory" class="grid min-w-0 gap-4">
            {{-- Filter Panel --}}
            <x-ui.panel footer-class="ui-panel-footer-compact">
                <x-ui.filter-toolbar
                    :action="route('permits-licenses.dealer-compliance.index')"
                    :reset-url="route('permits-licenses.dealer-compliance.index')"
                    submit-label="Apply"
                    aria-label="Filter permit records"
                    class="dd-directory-filters"
                >
                    <x-ui.sort-inputs :sort="$sort" />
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
                        placeholder="Dealer or reference"
                    />

                    @if ($filters['dealer'] !== '')<input type="hidden" name="dealer" value="{{ $filters['dealer'] }}">@endif
                    @if ($filters['stage'] !== '')<input type="hidden" name="stage" value="{{ $filters['stage'] }}">@endif

                    <x-ui.filter-select
                        id="pl-filter-company"
                        name="company"
                        label="Company"
                        icon="building-2" all-label="All"
                        :options="$companies"
                        :value="$filters['company']"
                        :highlighted="$filters['company'] !== ''"
                    />

                    @foreach (['submit_documents' => 'Submit Documents', 'receive_documents' => 'Receive Documents'] as $key => $label)
                        <x-ui.filter-select :id="'pl-filter-'.str_replace('_', '-', $key)" :name="$key" :label="$label"
                            :icon="$key === 'submit_documents' ? 'upload' : 'download'" all-label="All"
                            :options="['pending' => 'Pending', 'completed' => 'Completed']" :value="$filters[$key]"
                            :highlighted="$filters[$key] !== ''" />
                    @endforeach
                    <x-ui.filter-select id="pl-filter-status" name="status" label="Progress" icon="filter" all-label="All"
                        :options="$statusOptions" :value="$filters['status']" :highlighted="$filters['status'] !== ''" />
                    <x-ui.date-range-filter
                        id="pl-filter-updated"
                        name="updated"
                        label="Last Updated"
                        all-label="Any time"
                        :options="$updatedOptions"
                        :value="$filters['updated']"
                        :from="$filters['updated_from']"
                        :to="$filters['updated_to']"
                        :highlighted="$filters['updated'] !== ''"
                        dialog-id="pl-updated-range"
                    />
                    @if ($filters['document_request'] !== '')
                        <input type="hidden" name="document_request" value="{{ $filters['document_request'] }}">
                    @endif
                </x-ui.filter-toolbar>

                @if ($filterQuery)
                    <x-slot:footer>
                        <div class="flex w-full min-w-0 flex-wrap items-center gap-x-3 gap-y-1.5" data-pl-filter-summary>
                            <p class="shrink-0 text-xs font-medium text-[var(--ui-ink-subtle)]">
                                {{ number_format($pagination->total()) }} of {{ number_format($total) }} {{ \Illuminate\Support\Str::plural('entry', $total) }} match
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
            <x-ui.table caption="Existing permit records" class="dd-entries-table workflow-activity" data-dealer-report x-data="dealerReport('permits-report')">
                <x-slot:toolbar>
                    <div class="dd-table-header-bar">
                        <p class="shrink-0 text-xs font-medium text-[var(--ui-ink-subtle)]">
                            @if ($pagination->hasPages())
                                Showing {{ $pagination->firstItem() }}–{{ $pagination->lastItem() }} of {{ number_format($pagination->total()) }} matching entries
                            @else
                                Showing {{ number_format($pagination->count()) }} of {{ number_format($total) }} {{ \Illuminate\Support\Str::plural('entry', $total) }}
                            @endif
                        </p>
                        <x-ui.dealer-report-export />
                    </div>
                </x-slot:toolbar>

                <x-slot:head>
                    <tr>
                        <x-ui.dealer-report-select-all />
                        <x-ui.sortable-column label="Dealer Status" column="dealer_status" :sort="$sort" class="dd-dealer-status-column" />
                        <x-ui.sortable-column :label="'Dealer & Company'" column="dealer" :sort="$sort" />
                        <x-ui.sortable-column label="Submit Documents" column="received" :sort="$sort" />
                        <x-ui.sortable-column label="Receive Documents" column="sent" :sort="$sort" />
                        <x-ui.sortable-column label="Last Updated" column="updated" :sort="$sort" />
                        <x-ui.sortable-column label="Compliance Progress" column="progress" :sort="$sort" class="branch-progress-column" />
                    </tr>
                </x-slot:head>

                @foreach ($rows as $row)
                    @php
                        $site = $row['site'];
                        $entry = $row['entry'];
                        $rowUrl = route('permits-licenses.sites.show', $site);
                        $reference = $site->dealerApplication?->reference_code ?? $site->reference_code;
                        $dealerStatus = $site->isDealerClosed() ? 'Closed' : 'Active';
                        $companyName = $site->company?->legal_name ?? 'Company not yet selected';
                        $received = $row['documentRequests']['received'];
                        $ltoReceived = $row['documentRequests']['lto_received'];
                        $sent = $row['documentRequests']['sent'];
                        $report = [
                            'Reference' => $reference,
                            'Dealer Status' => $dealerStatus,
                            'Dealer' => $site->operating_name,
                            'Company' => $companyName,
                            'Files to Submit to DND' => $received['count'],
                            'Files to Submit to Sales Support' => $ltoReceived['count'],
                            'Files Awaited from DND' => $sent['count'],
                            'Last Updated' => $entry['updated']->timezone(config('compliance.sla.timezone', 'Asia/Manila'))->toIso8601String(),
                            ...$entry['progress'],
                        ];
                    @endphp
                    <tr class="dd-clickable-row" data-row-href="{{ $rowUrl }}" data-report-id="{{ $site->id }}" data-report-record="{{ json_encode($report) }}">
                        <x-ui.dealer-report-select-row :id="$site->id" :label="$site->operating_name.' ('.$reference.')'" />
                        <x-ui.dealer-status-cell :status="$dealerStatus" />

                        <td data-label="Dealer &amp; Company">
                            <div class="dd-dealer-cell">
                                <a class="dd-dealer-name hover:underline" href="{{ $rowUrl }}">{{ $site->operating_name }}</a>
                                <span class="dd-dealer-company" title="{{ $companyName }}">{{ $companyName }}</span>
                            </div>
                        </td>

                        <td data-label="Submit Documents" @class(['dd-request-highlight-'.$filters['submit_documents'] => $filters['submit_documents'] !== ''])>
                            @php
                                $submitDocuments = array_merge($received['documents'], $ltoReceived['documents']);
                                $submitGroups = array_filter([
                                    'To DND' => $received['documents'],
                                    'To Sales Support' => $ltoReceived['documents'],
                                ]);
                            @endphp
                            @if ($submitDocuments !== [])
                                <x-ui.document-request-preview
                                    :id="'permits-received-request-'.$site->id"
                                    label="Submit Documents"
                                    :href="$received['documents'] !== [] ? route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'supporting-documents']).'#supporting-other-docs-upload' : null"
                                    :documents="$submitDocuments"
                                    :document-groups="$submitGroups"
                                    empty-message="No applicable document requests."
                                />
                            @else
                                <span class="text-xs text-[var(--ui-ink-subtle)]">—</span>
                            @endif
                        </td>

                        <td data-label="Receive Documents" @class(['dd-request-highlight-'.$filters['receive_documents'] => $filters['receive_documents'] !== ''])>
                            @if ($sent['documents'] !== [])
                                <x-ui.document-request-preview
                                    :id="'permits-sent-request-'.$site->id"
                                    label="From DND"
                                    :documents="array_map(fn ($item) => $item + ['url' => route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']).'#rail-doc-'.$item['key']], $sent['documents'])"
                                    empty-message="No applicable Business Permit documents."
                                />
                            @else
                                <span class="text-xs text-[var(--ui-ink-subtle)]">—</span>
                            @endif
                        </td>

                        <td data-label="Last Updated">
                            <div class="dd-updated-cell">
                                <time datetime="{{ $entry['updated']->toAtomString() }}">{{ $entry['updated']->timezone(config('compliance.sla.timezone', 'Asia/Manila'))->format('F j, Y, g:i A') }}</time>
                            </div>
                        </td>

                        <td data-label="Compliance Progress" class="branch-progress-column">
                            <x-ui.branch-progress
                                :progress="$entry['progress']"
                                label="Compliance Progress"
                                :pending-is-current="true"
                            />
                        </td>
                    </tr>
                @endforeach

                @if ($rows->isEmpty())
                    <x-slot:empty>
                        <x-ui.empty-state :title="$filterQuery ? 'No permit records match your current filters.' : 'No permit records yet.'">
                            @if ($filterQuery)
                                <x-slot:actions>
                                    <x-ui.button :href="route('permits-licenses.dealer-compliance.index')" variant="secondary" size="sm">
                                        Reset Filters
                                    </x-ui.button>
                                </x-slot:actions>
                            @endif
                        </x-ui.empty-state>
                    </x-slot:empty>
                @endif
                @if ($pagination->hasPages())
                    <x-slot:pagination>{{ $pagination->links() }}</x-slot:pagination>
                @endif
            </x-ui.table>
        </div>
        @endfragment
    </div>
    @include('permits-licenses.sites.partials.onboard-site-dialog')
</x-app-layout>
