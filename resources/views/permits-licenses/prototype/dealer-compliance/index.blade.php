@php
    $filterQuery = array_filter($filters, fn ($value) => $value !== '');
    $activeFilters = [
        'Search' => $filters['search'],
        'Dealer' => $dealerOptions->get($filters['dealer']),
        'Company' => $companies->get($filters['company']),
        'Stage' => $stageOptions[$filters['stage']] ?? null,
        'Progress' => $statusOptions[$filters['status']] ?? null,
        'Document Request' => $requestOptions[$filters['document_request']] ?? null,
        ...collect($filterQuery)->except(['search', 'dealer', 'company', 'stage', 'status', 'document_request'])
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
                    submit-label="Apply"
                    aria-label="Filter permit records"
                    class="!flex-nowrap"
                >
                    <x-ui.sort-inputs :sort="$sort" />
                    @foreach (['queue', 'readiness', 'origin', 'classification', 'brand', 'region', 'permit_type'] as $key)
                        @if ($filters[$key] !== '')
                            <input type="hidden" name="{{ $key }}" value="{{ $filters[$key] }}">
                        @endif
                    @endforeach
                    <x-ui.filter-search
                        id="pl-filter-search"
                        label="Search"
                        :value="$filters['search']"
                        icon="search"
                        :class="$filters['search'] !== '' ? 'ui-filter-control-active' : null"
                        placeholder="Dealer or reference"
                    />

                    <x-ui.filter-select id="pl-filter-dealer" name="dealer" label="Dealer"
                        all-label="All dealers" :options="$dealerOptions" :value="$filters['dealer']"
                        :highlighted="$filters['dealer'] !== ''" />

                    <x-ui.filter-select
                        id="pl-filter-company"
                        name="company"
                        label="Company"
                        all-label="All companies"
                        :options="$companies"
                        :value="$filters['company']"
                        :highlighted="$filters['company'] !== ''"
                    />

                    <x-ui.filter-select
                        id="pl-filter-stage"
                        name="stage"
                        label="Stage"
                        all-label="All stages"
                        :options="$stageOptions"
                        :value="$filters['stage']"
                        :highlighted="$filters['stage'] !== ''"
                    />

                    <x-ui.filter-select
                        id="pl-filter-status"
                        name="status"
                        label="Progress"
                        all-label="Any progress"
                        :options="$statusOptions"
                        :value="$filters['status']"
                        :highlighted="$filters['status'] !== ''"
                    />
                    <x-ui.filter-select id="pl-filter-document-request" name="document_request" label="Document Request"
                        all-label="Any status" :options="$requestOptions" :value="$filters['document_request']"
                        :highlighted="$filters['document_request'] !== ''" />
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
            <x-ui.table caption="Existing permit records" class="dd-entries-table workflow-activity">
                <x-slot:toolbar>
                    <div class="dd-table-header-bar">
                        <div class="dd-table-header-title-wrap">
                            <h2 class="dd-table-header-title">In-Scope Dealerships</h2>
                            <span class="dd-table-count-pill">
                                {{ number_format($pagination->total()) }}
                                @if ($filterQuery)
                                    of {{ number_format($total) }}
                                @endif
                                {{ \Illuminate\Support\Str::plural('record', $pagination->total()) }}
                            </span>
                        </div>
                    </div>
                </x-slot:toolbar>

                <x-slot:head>
                    <tr>
                        <x-ui.sortable-column label="Reference" column="reference" :sort="$sort" />
                        <x-ui.sortable-column :label="'Dealer & Company'" column="dealer" :sort="$sort" />
                        <x-ui.sortable-column label="Received requests" column="received" :sort="$sort" />
                        <x-ui.sortable-column label="Sent Requests" column="sent" :sort="$sort" />
                        <x-ui.sortable-column label="Last Updated" column="updated" :sort="$sort" />
                        <x-ui.sortable-column label="Permits Progress" column="progress" :sort="$sort" class="branch-progress-column" />
                    </tr>
                </x-slot:head>

                @foreach ($rows as $row)
                    @php
                        $site = $row['site'];
                        $entry = $row['entry'];
                        $rowUrl = route('permits-licenses.sites.show', $site);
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

                        @php
                            $received = $row['documentRequests']['received'];
                            $ltoReceived = $row['documentRequests']['lto_received'];
                            $sent = $row['documentRequests']['sent'];
                        @endphp
                        <td data-label="Received requests">
                            @if ($received['documents'] !== [] || $ltoReceived['documents'] !== [])
                                <div data-request-preview-stack class="flex w-fit flex-col items-start gap-1">
                                    @if ($received['documents'] !== [])
                                        <x-ui.document-request-preview
                                            :id="'permits-received-request-'.$site->id"
                                            label="From DND"
                                            :count="$received['count']"
                                            variant="in-progress"
                                            :completed="\App\Services\PermitsLicenses\PermitDocumentRequests::completed($row['documentRequests'], ['received'])"
                                            :href="route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'supporting-documents']).'#supporting-other-docs-upload'"
                                            :documents="$received['documents']"
                                            empty-message="No applicable Dealer Development documents."
                                        />
                                    @endif
                                    @if ($ltoReceived['documents'] !== [])
                                        <x-ui.document-request-preview
                                            :id="'permits-lto-request-'.$site->id"
                                            label="From Sales Support"
                                            :count="$ltoReceived['count']"
                                            variant="in-progress"
                                            :completed="\App\Services\PermitsLicenses\PermitDocumentRequests::completed($row['documentRequests'], ['lto_received'])"
                                            :documents="$ltoReceived['documents']"
                                            empty-message="No applicable Business Permit for LTO documents."
                                        />
                                    @endif
                                </div>
                            @else
                                <span class="text-xs text-[var(--ui-ink-subtle)]">—</span>
                            @endif
                        </td>

                        <td data-label="Sent Requests">
                            @if ($sent['documents'] !== [])
                                <x-ui.document-request-preview
                                    :id="'permits-sent-request-'.$site->id"
                                    label="To DND"
                                    :count="$sent['count']"
                                    variant="info"
                                    :completed="\App\Services\PermitsLicenses\PermitDocumentRequests::completed($row['documentRequests'], ['sent'])"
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

                        <td data-label="Permits Progress" class="branch-progress-column">
                            <x-ui.branch-progress
                                :progress="$entry['progress']"
                                label="Permits Progress"
                                :pending-is-current="true"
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
                @if ($pagination->hasPages())
                    <x-slot:pagination>{{ $pagination->links() }}</x-slot:pagination>
                @endif
            </x-ui.table>
        </div>
    </div>
    @include('permits-licenses.sites.partials.onboard-site-dialog')
</x-app-layout>
