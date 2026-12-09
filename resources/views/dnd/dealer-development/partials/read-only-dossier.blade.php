@php
    $embeddedForPermits = $embeddedForPermits ?? false;
    $unavailableLabel = $embeddedForPermits ? 'Pending' : 'Unavailable';
    $missingValue = $embeddedForPermits ? 'Pending' : '—';
    $header = $dossier['header'];
    $dealerInfo = $dossier['dealerInfo'];
    $documents = $dossier['documents'];
    $lease = $dossier['lease'];
    $project = $dossier['project'];
    $completedConfig = [
        'lease' => [
            'start_date' => $lease['start_date'] ?? '',
            'end_date' => $lease['end_date'] ?? '',
            'monthly_rent' => $lease['monthly_rent'] ?? '',
            'annual_escalation' => $lease['annual_escalation'] ?? '',
            'escalation_start_date' => $lease['escalation_start_date'] ?? '',
        ],
        'missingValue' => $missingValue,
        'todayDate' => $lease['today_date'] ?? now(config('compliance.sla.timezone', 'Asia/Manila'))->toDateString(),
    ];
@endphp

    <div
        class="dd-completed-page"
        x-data="dealerDevelopmentCompleted(@js($completedConfig))"
        @keydown.escape.window="closeDownloadMenu()"
    >
        @unless ($embeddedForPermits)
        {{-- Dossier Title Header --}}
        <section class="dd-completed-header-card" aria-labelledby="completed-dealer-title">
            <div class="dd-completed-header-row">
                <div class="dd-completed-header-copy">
                    <div class="dd-completed-title-row">
                        <h1 id="completed-dealer-title" class="dd-completed-title">
                            {{ $header['dealer_name'] }}
                        </h1>
                        <span class="dd-completed-badge dd-completed-badge-success" role="status">
                            <x-icons.circle-check width="14" height="14" aria-hidden="true" />
                            <span>Completed</span>
                        </span>
                    </div>
                    <p class="dd-completed-subtitle">
                        {{ $header['company_name'] }} &middot; {{ $header['reference_code'] }} &middot; Completed {{ $header['completed_date'] }}
                    </p>
                </div>

                <div class="dd-completed-header-actions">
                    <a href="{{ $header['edit_url'] }}" class="dd-completed-btn dd-completed-btn-secondary">
                        <x-icons.pencil width="16" height="16" aria-hidden="true" />
                        <span>Edit</span>
                    </a>
                    <button
                        type="button"
                        class="dd-completed-btn dd-completed-btn-primary"
                        @click="exportPdf()"
                    >
                        <x-icons.file-down width="16" height="16" aria-hidden="true" />
                        <span>Export PDF</span>
                    </button>
                </div>
            </div>
        </section>

        @endunless

        {{-- Collapsible Accordion Group --}}
        <div class="dd-completed-sections">
            {{-- SECTION 1: Dealer Information --}}
            <section
                id="section-dealer-info"
                class="dd-completed-section dossier-section"
            >
                <div class="dd-completed-section-summary dossier-panel-static">
                    <div class="dd-completed-section-heading">
                        <span class="dd-completed-section-icon" aria-hidden="true">
                            <x-icons.building-2 width="20" height="20" />
                        </span>
                        <h2 class="dd-completed-section-title">Dealer Information</h2>
                        <span class="dd-completed-badge {{ $embeddedForPermits && $dealerApplication->status !== 'completed' ? 'dd-completed-badge-neutral' : 'dd-completed-badge-success' }} dd-completed-badge-compact">
                            {{ $embeddedForPermits && $dealerApplication->status !== 'completed' ? 'Pending' : 'Verified' }}
                        </span>
                    </div>
                </div>

                <div class="dd-completed-section-body">
                    <dl class="dd-completed-dl dd-completed-dl-2">
                        <div class="dd-completed-dl-item">
                            <dt>Company Name</dt>
                            <dd>{{ $dealerInfo['company_name'] }}</dd>
                        </div>
                        <div class="dd-completed-dl-item">
                            <dt>Dealer Name</dt>
                            <dd>{{ $dealerInfo['dealer_name'] }}</dd>
                        </div>
                        <div class="dd-completed-dl-item">
                            <dt>Location</dt>
                            <dd>{{ $dealerInfo['proposed_location'] }}</dd>
                        </div>
                        <div class="dd-completed-dl-item">
                            <dt>Facility Classification</dt>
                            <dd>{{ $dealerInfo['facility_classification'] }}</dd>
                        </div>
                        <div class="dd-completed-dl-item">
                            <dt>Facility Type</dt>
                            <dd>{{ $dealerInfo['facility_type'] }}</dd>
                        </div>
                        @if ($embeddedForPermits || filled($dealerInfo['remarks']))
                            <div class="dd-completed-dl-item">
                                <dt>Remarks</dt>
                                <dd>{{ $dealerInfo['remarks'] ?: $missingValue }}</dd>
                            </div>
                        @endif
                    </dl>
                </div>
            </section>

            {{-- SECTION 2: Dealer Documents --}}
            <section
                id="section-documents"
                class="dd-completed-section dossier-section"
            >
                <div class="dd-completed-section-summary dossier-panel-static">
                    <div class="dd-completed-section-heading">
                        <span class="dd-completed-section-icon" aria-hidden="true">
                            <x-icons.folder-open width="20" height="20" />
                        </span>
                        <h2 class="dd-completed-section-title">Dealer Documents</h2>
                        <span class="dd-completed-badge dd-completed-badge-success dd-completed-badge-compact dd-completed-tabular">
                            {{ $documents['dealer_badge_label'] }}
                        </span>
                    </div>
                </div>

                <div class="dd-completed-section-body dd-completed-section-stack">
                    {{-- Dealer Application Documents (Parts A–D) --}}
                    <div class="dd-completed-subgroup">
                        <div class="dd-completed-subgroup-head">
                            <h3 class="dd-completed-subgroup-title">Dealer Application Documents</h3>
                            <span class="dd-completed-subgroup-meta">Parts A – D</span>
                        </div>

                        <div class="dd-doc-list" role="list">
                            @foreach ($documents['dealer_rows'] as $row)
                                <div class="dd-doc-row {{ $row['can_access'] ? 'dd-row-clickable' : '' }}" role="listitem"
                                    @if ($row['can_access']) @click='openFileGroup(@json($row["title"]), @json($row["files"]))' @endif>
                                    <div class="dd-doc-row-main">
                                        <span class="dd-doc-icon {{ $row['can_access'] ? 'is-ready' : '' }}" aria-hidden="true">
                                            <x-icons.file-text width="18" height="18" />
                                        </span>
                                        <div class="dd-doc-info">
                                            <div class="dd-doc-title-line">
                                                @if (! empty($row['part']))
                                                    <span class="dd-doc-part-tag">{{ $row['part'] }}</span>
                                                @endif
                                                <span class="dd-doc-title">{{ $row['title'] }}</span>
                                                <span class="dd-doc-status-pill {{ $row['is_complete'] ? 'is-complete' : 'is-pending' }}">
                                                    @if ($row['is_complete'])
                                                        <x-icons.circle-check width="12" height="12" aria-hidden="true" />
                                                    @endif
                                                    <span>{{ $row['status_label'] }}</span>
                                                </span>
                                            </div>
                                            <div class="dd-doc-meta-line">
                                                @if (! empty($row['date_label']))
                                                    <span class="dd-doc-meta-item dd-completed-tabular">
                                                        <x-icons.calendar width="13" height="13" aria-hidden="true" />
                                                        <span>{{ $row['date_label'] }}</span>
                                                    </span>
                                                @endif
                                                @if (! empty($row['signatory']))
                                                    <span class="dd-doc-meta-item">
                                                        <x-icons.user-round width="13" height="13" aria-hidden="true" />
                                                        <span>{{ $row['signatory'] }}</span>
                                                    </span>
                                                @endif
                                                <span class="dd-doc-filename" title="{{ $row['display_file'] }}">
                                                    <x-icons.paperclip width="13" height="13" aria-hidden="true" />
                                                    <span>{{ $row['display_file'] }}</span>
                                                </span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="dd-doc-row-actions">
                                        @if ($row['can_access'])
                                            @php $primaryFile = $row['files'][0]; @endphp
                                            <button
                                                type="button"
                                                class="dd-doc-action-btn dd-doc-action-view"
                                                @click.stop='openFileGroup(@json($row["title"]), @json($row["files"]))'
                                            >
                                                <x-icons.eye width="14" height="14" aria-hidden="true" />
                                                <span>View</span>
                                            </button>
                                            <a
                                                href="{{ $primaryFile['download_url'] }}"
                                                download="{{ $primaryFile['name'] }}"
                                                class="dd-doc-action-btn"
                                                @click.stop
                                            >
                                                <x-icons.download width="14" height="14" aria-hidden="true" />
                                                <span>Download</span>
                                            </a>
                                        @else
                                            <span class="dd-completed-action-muted">{{ $unavailableLabel }}</span>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- Part E. Dispatch to Distributor --}}
                    <div class="dd-dispatch-summary-bar">
                        <div class="dd-doc-subgroup-title-wrap">
                            <span class="dd-doc-part-tag">Part E</span>
                            <span class="dd-dispatch-summary-label">Dispatch to Distributor</span>
                        </div>
                        <span class="dd-doc-status-pill {{ $documents['dispatched'] ? 'is-complete' : 'is-pending' }} dd-completed-tabular">
                            @if ($documents['dispatched'])
                                <x-icons.circle-check width="12" height="12" aria-hidden="true" />
                            @endif
                            <span>{{ $documents['dispatch_label'] }}</span>
                        </span>
                    </div>
                </div>
            </section>

            @if ($embeddedForPermits)
                @include('permits-licenses.sites.partials.supporting-documents-tab')
            @else
            {{-- SECTION 3: Documents from Other Dept. --}}
            <section
                id="section-corporate-documents"
                class="dd-completed-section dossier-section"
            >
                <div class="dd-completed-section-summary dossier-panel-static">
                    <div class="dd-completed-section-heading">
                        <span class="dd-completed-section-icon" aria-hidden="true">
                            <x-icons.file-text width="20" height="20" />
                        </span>
                        <h2 class="dd-completed-section-title">Documents from Other Dept.</h2>
                        <span class="dd-completed-badge dd-completed-badge-success dd-completed-badge-compact dd-completed-tabular">
                            {{ $documents['corporate_badge_label'] }}
                        </span>
                    </div>
                </div>

                <div class="dd-completed-section-body">
                    <div class="dd-file-grid" role="list">
                        @foreach ($documents['corporate_rows'] as $row)
                            <div class="dd-file-card {{ $row['can_access'] ? 'dd-row-clickable' : '' }}" role="listitem"
                                @if ($row['can_access']) @click='openFileGroup(@json($row["title"]), @json($row["files"]))' @endif>
                                <div class="dd-file-card-main">
                                    <span class="dd-doc-icon {{ $row['can_access'] ? 'is-ready' : '' }}" aria-hidden="true">
                                        <x-icons.file-text width="18" height="18" />
                                    </span>
                                    <div class="dd-file-card-copy">
                                        <span class="dd-doc-title">{{ $row['title'] }}</span>
                                        <span class="dd-file-card-name" title="{{ $row['display_file'] }}">{{ $row['display_file'] }}</span>
                                    </div>
                                </div>

                                <div class="dd-file-card-actions">
                                    @if ($row['can_access'])
                                        @php $primaryFile = $row['files'][0]; @endphp
                                        <button
                                            type="button"
                                            class="dd-doc-action-btn dd-doc-action-view"
                                            @click.stop='openFileGroup(@json($row["title"]), @json($row["files"]))'
                                        >
                                            <x-icons.eye width="14" height="14" aria-hidden="true" />
                                            <span>View</span>
                                        </button>
                                        <a
                                            href="{{ $primaryFile['download_url'] }}"
                                            download="{{ $primaryFile['name'] }}"
                                            class="dd-doc-action-btn"
                                            @click.stop
                                        >
                                            <x-icons.download width="14" height="14" aria-hidden="true" />
                                            <span>Download</span>
                                        </a>
                                    @else
                                        <span class="dd-completed-action-muted">{{ $unavailableLabel }}</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>
            @endif

            {{-- SECTION 4: Lease Details --}}
            <section
                id="section-lease"
                class="dd-completed-section dossier-section"
            >
                <div class="dd-completed-section-summary dossier-panel-static">
                    <div class="dd-completed-section-heading">
                        <span class="dd-completed-section-icon" aria-hidden="true">
                            <x-icons.map-pin width="20" height="20" />
                        </span>
                        <h2 class="dd-completed-section-title">Lease Details</h2>
                        <span class="dd-completed-badge dd-completed-badge-neutral dd-completed-badge-compact dd-completed-tabular">
                            {{ $lease['badge_label'] }}
                        </span>
                    </div>
                </div>

                <div class="dd-completed-section-body dd-completed-section-stack">
                    {{-- Site Info Grid --}}
                    <dl class="dd-completed-dl dd-completed-dl-3">
                        <div class="dd-completed-dl-item dd-completed-dl-span-2">
                            <dt>Site Address</dt>
                            <dd>{{ $lease['site_address'] }}</dd>
                        </div>
                        <div class="dd-completed-dl-item">
                            <dt>Lot Area</dt>
                            <dd class="dd-completed-tabular">{{ $lease['lot_area_label'] }}</dd>
                        </div>
                        <div class="dd-completed-dl-item">
                            <dt>City / Region</dt>
                            <dd>{{ $lease['city_region_label'] }}</dd>
                        </div>
                    </dl>

                    {{-- Lease Term (Exact Read-Only Mirror of Entry Form Layout) --}}
                    <section class="dd-part dd-completed-lease-term" aria-labelledby="completed-lease-term-heading">
                        <div class="dd-part-head">
                            <h3 id="completed-lease-term-heading" class="dd-part-title">Lease Term</h3>
                        </div>

                        <div class="dd-part-box">
                            <div class="dd-form-grid dd-lease-terms-grid">
                                <div class="ui-field">
                                    <span class="ui-field-label">Lease Start Date</span>
                                    <x-ui.readonly class="dd-completed-tabular">{{ $lease['start_date_label'] }}</x-ui.readonly>
                                </div>

                                <div class="ui-field">
                                    <span class="ui-field-label">Lease End Date</span>
                                    <x-ui.readonly class="dd-completed-tabular">{{ $lease['end_date_label'] }}</x-ui.readonly>
                                </div>

                                <div class="ui-field">
                                    <span class="ui-field-label">Starting Monthly Rent (PHP)</span>
                                    <x-ui.readonly class="dd-completed-tabular">{{ $lease['monthly_rent_label'] }}</x-ui.readonly>
                                </div>

                                <div class="ui-field">
                                    <span class="ui-field-label">Annual Escalation (%)</span>
                                    <x-ui.readonly class="dd-completed-tabular">{{ $lease['annual_escalation_label'] }}</x-ui.readonly>
                                </div>

                                <div class="ui-field">
                                    <span class="ui-field-label">Escalation Start Date</span>
                                    <x-ui.readonly class="dd-completed-tabular">{{ $lease['escalation_start_date_label'] }}</x-ui.readonly>
                                </div>
                            </div>

                            <div class="dd-lease-results">
                                <p class="dd-lease-results-label">Calculated automatically</p>
                                <div class="dd-lease-summary-grid" aria-live="polite">
                                    <div class="dd-lease-stat is-term">
                                        <div class="dd-lease-stat-copy">
                                            <span class="dd-lease-stat-label">Total Agreed Term</span>
                                            <strong class="dd-lease-stat-value dd-completed-tabular" x-text="leaseAgreedTermLabel">{{ $missingValue }}</strong>
                                        </div>
                                        <span class="dd-lease-stat-icon" aria-hidden="true">
                                            <x-icons.calendar width="22" height="22" />
                                        </span>
                                    </div>

                                    <div
                                        class="dd-lease-stat"
                                        :class="leaseRemainingPeriodTone"
                                    >
                                        <div class="dd-lease-stat-copy">
                                            <span class="dd-lease-stat-label">Remaining Period</span>
                                            <strong class="dd-lease-stat-value dd-completed-tabular" x-text="leaseRemainingPeriodLabel">{{ $missingValue }}</strong>
                                        </div>
                                        <span class="dd-lease-stat-icon" aria-hidden="true">
                                            <x-icons.hourglass width="22" height="22" />
                                        </span>
                                    </div>
                                </div>

                                {{-- Rent Escalation Forecast Table (Exact 5 Columns) --}}
                                <div
                                    class="dd-escalation-card"
                                    x-show="leaseEscalationForecast.ready"
                                    x-transition.opacity.duration.160ms
                                    x-cloak
                                    aria-live="polite"
                                >
                                    <div class="dd-escalation-header">
                                        <div class="dd-escalation-heading">
                                            <span class="dd-escalation-header-icon" aria-hidden="true">
                                                <x-icons.calculator width="17" height="17" />
                                            </span>
                                            <h4
                                                class="dd-escalation-title"
                                                x-text="`Rent Escalation Forecast (${leaseEscalationForecast.rateLabel} Yearly)`"
                                            >Rent Escalation Forecast</h4>
                                        </div>

                                        <button
                                            type="button"
                                            class="dd-escalation-toggle"
                                            aria-expanded="true"
                                            :aria-expanded="leaseEscalationTableOpen ? 'true' : 'false'"
                                            aria-controls="completed-lease-escalation-table-wrap"
                                            @click="leaseEscalationTableOpen = !leaseEscalationTableOpen"
                                        >
                                            <span x-text="leaseEscalationTableOpen ? 'Hide Table' : 'Show Table'">Hide Table</span>
                                            <x-icons.chevron-down class="ui-disclosure-chevron" width="15" height="15" />
                                        </button>
                                    </div>

                                    <x-ui.disclosure-body
                                        id="completed-lease-escalation-table-wrap"
                                        body-class="dd-escalation-table-wrap"
                                        expanded="leaseEscalationTableOpen"
                                        :initially-open="true"
                                    >
                                        <table class="dd-escalation-table dd-lease-schedule">
                                            <caption class="sr-only">Projected lease payments by date range</caption>
                                            <thead>
                                                <tr>
                                                    <th scope="col">Year</th>
                                                    <th scope="col">Months</th>
                                                    <th scope="col" class="dd-escalation-cell-amount">Lease per month</th>
                                                    <th scope="col">Escalation rate</th>
                                                    <th scope="col" class="dd-escalation-cell-amount">Total Lease</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <template x-for="row in leaseEscalationForecast.rows" :key="row.periodStartIso">
                                                    <tr :class="{ 'is-current-row': row.status === 'current' }"
                                                        :aria-current="row.status === 'current' ? 'date' : null">
                                                        <td data-label="Year" class="dd-escalation-cell-period dd-completed-tabular" x-text="row.yearLabel"></td>
                                                        <td data-label="Months" class="dd-completed-tabular" x-text="row.monthsLabel"></td>
                                                        <td data-label="Lease per month" class="dd-escalation-cell-amount dd-completed-tabular" x-text="row.monthlyRentLabel"></td>
                                                        <td data-label="Escalation rate" class="dd-completed-tabular" x-text="row.escalationRateLabel"></td>
                                                        <td data-label="Total Lease" class="dd-escalation-cell-amount dd-completed-tabular" x-text="row.spanTotalLabel"></td>
                                                    </tr>
                                                </template>
                                            </tbody>
                                            <tfoot>
                                                <tr>
                                                    <th scope="row" colspan="4" x-text="leaseEscalationForecast.truncated ? 'Total for shown years' : 'Total Lease'">Total Lease</th>
                                                    <td class="dd-escalation-cell-amount dd-completed-tabular" x-text="leaseEscalationForecast.totalContractRentLabel"></td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </x-ui.disclosure-body>
                                </div>
                            </div>
                        </div>
                    </section>

                    {{-- Property & Site Files --}}
                    <div class="dd-completed-subgroup">
                        <div class="dd-completed-subgroup-head">
                            <h3 class="dd-completed-subgroup-title">Property &amp; Site Files</h3>
                            <span class="dd-completed-subgroup-meta dd-completed-tabular">{{ count($lease['files']) }} Documents</span>
                        </div>
                        <div class="dd-file-grid" role="list">
                            @foreach ($lease['files'] as $fileRow)
                                <div class="dd-file-card {{ $fileRow['can_access'] ? 'dd-row-clickable' : '' }}" role="listitem"
                                    @if ($fileRow['can_access']) @click='openFileGroup(@json($fileRow["title"]), @json($fileRow["files"]))' @endif>
                                    <div class="dd-file-card-main">
                                        <span class="dd-doc-icon {{ $fileRow['can_access'] ? 'is-ready' : '' }}" aria-hidden="true">
                                            <x-icons.file-text width="18" height="18" />
                                        </span>
                                        <div class="dd-file-card-copy">
                                            <span class="dd-doc-title">{{ $fileRow['title'] }}</span>
                                            <span class="dd-file-card-name" title="{{ $fileRow['display_file'] }}">{{ $fileRow['display_file'] }}</span>
                                        </div>
                                    </div>

                                    <div class="dd-file-card-actions">
                                        @if ($fileRow['can_access'])
                                            @php $primaryFile = $fileRow['files'][0]; @endphp
                                            <button
                                                type="button"
                                                class="dd-doc-action-btn dd-doc-action-view"
                                                @click.stop='openFileGroup(@json($fileRow["title"]), @json($fileRow["files"]))'
                                            >
                                                <x-icons.eye width="14" height="14" aria-hidden="true" />
                                                <span>View</span>
                                            </button>
                                            <a
                                                href="{{ $primaryFile['download_url'] }}"
                                                download="{{ $primaryFile['name'] }}"
                                                class="dd-doc-action-btn"
                                                @click.stop
                                            >
                                                <x-icons.download width="14" height="14" aria-hidden="true" />
                                                <span>Download</span>
                                            </a>
                                        @else
                                            <span class="dd-completed-action-muted">{{ $unavailableLabel }}</span>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </section>

            {{-- SECTION 5: Project Plan & Billing --}}
            <section
                id="section-project"
                class="dd-completed-section dossier-section"
            >
                <div class="dd-completed-section-summary dossier-panel-static">
                    <div class="dd-completed-section-heading">
                        <span class="dd-completed-section-icon" aria-hidden="true">
                            <x-icons.briefcase width="20" height="20" />
                        </span>
                        <h2 class="dd-completed-section-title">Project Plan &amp; Billing</h2>
                        <span class="dd-completed-badge {{ $project['gateway_accepted'] ? 'dd-completed-badge-success' : 'dd-completed-badge-neutral' }} dd-completed-badge-compact dd-completed-tabular">
                            {{ $project['badge_label'] }}
                        </span>
                    </div>
                </div>

                <div class="dd-completed-section-body dd-completed-section-stack">
                    {{-- 1. Project Timeline & Overview --}}
                    <dl class="dd-completed-dl dd-completed-dl-3">
                        <div class="dd-completed-dl-item">
                            <dt>Project Type</dt>
                            <dd>{{ $project['project_type_label'] }}</dd>
                        </div>
                        <div class="dd-completed-dl-item">
                            <dt>Project Dates</dt>
                            <dd class="dd-completed-tabular dd-project-date-dd">
                                <span>{{ $project['project_dates_label'] }}</span>
                                <span class="dd-doc-status-pill is-{{ $project['project_date_status']['tone'] }}">
                                    @if ($project['project_date_status']['tone'] === 'complete')
                                        <x-icons.circle-check width="12" height="12" aria-hidden="true" />
                                    @endif
                                    <span>{{ $project['project_date_status']['label'] }}</span>
                                </span>
                            </dd>
                        </div>
                        <div class="dd-completed-dl-item">
                            <dt>Turnover Date</dt>
                            <dd class="dd-completed-tabular">{{ $project['turnover_date_label'] }}</dd>
                        </div>
                    </dl>

                    {{-- 2. Permits with Expiration (Building Permit & Occupancy Permit) --}}
                    <div class="dd-completed-subgroup">
                        <div class="dd-escalation-table-wrap dd-completed-table-wrap">
                            <table class="dd-escalation-table dd-completed-permits-table" aria-label="Permits with expiration">
                                <thead>
                                    <tr>
                                        <th scope="col">Document</th>
                                        <th scope="col">Identification Number</th>
                                        <th scope="col">Status</th>
                                        <th scope="col">Expiry Date</th>
                                        <th scope="col" class="text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($project['permits'] as $permit)
                                        <tr class="{{ $permit['can_access'] ? 'dd-row-clickable' : '' }}"
                                            @if ($permit['can_access']) @click='openFileGroup(@json($permit["title"]), @json($permit["files"]))' @endif>
                                            <td data-label="Document">
                                                <div class="dd-doc-row-main">
                                                    <span class="dd-doc-icon {{ $permit['can_access'] ? 'is-ready' : '' }}" aria-hidden="true">
                                                        <x-icons.file-text width="18" height="18" />
                                                    </span>
                                                    <div class="dd-doc-info">
                                                        <div class="dd-doc-title-line">
                                                            <span class="dd-doc-title">{{ $permit['title'] }}</span>
                                                        </div>
                                                        <div class="dd-doc-meta-line">
                                                            <span class="dd-doc-filename" title="{{ $permit['display_file'] }}">
                                                                <x-icons.paperclip width="13" height="13" aria-hidden="true" />
                                                                <span>{{ $permit['display_file'] }}</span>
                                                            </span>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td data-label="Identification Number" class="dd-completed-mono dd-completed-tabular">
                                                {{ $permit['permit_number'] }}
                                            </td>
                                            <td data-label="Status">
                                                <div class="dd-expiry-status-cell">
                                                    <span class="dd-doc-status-pill is-{{ $permit['status']['tone'] }}">
                                                        @if ($permit['status']['tone'] === 'complete')
                                                            <x-icons.circle-check width="12" height="12" aria-hidden="true" />
                                                        @endif
                                                        <span>{{ $permit['status']['label'] }}</span>
                                                    </span>
                                                    @if ($permit['status']['remaining_label'] !== '')
                                                        <span class="dd-expiry-remaining dd-completed-tabular">{{ $permit['status']['remaining_label'] }}</span>
                                                    @endif
                                                </div>
                                            </td>
                                            <td data-label="Expiry Date" class="dd-completed-tabular">
                                                {{ $permit['expiry_date_label'] }}
                                            </td>
                                            <td data-label="Actions" class="text-right">
                                                <div class="dd-doc-row-actions justify-end">
                                                    @if ($permit['can_access'])
                                                        @php $permitFile = $permit['files'][0]; @endphp
                                                        <button
                                                            type="button"
                                                            class="dd-doc-action-btn dd-doc-action-view"
                                                            @click.stop='openFileGroup(@json($permit["title"]), @json($permit["files"]))'
                                                        >
                                                            <x-icons.eye width="14" height="14" aria-hidden="true" />
                                                            <span>View</span>
                                                        </button>
                                                        <a
                                                            href="{{ $permitFile['download_url'] }}"
                                                            download="{{ $permitFile['name'] }}"
                                                            class="dd-doc-action-btn"
                                                            @click.stop
                                                        >
                                                            <x-icons.download width="14" height="14" aria-hidden="true" />
                                                            <span>Download</span>
                                                        </a>
                                                    @else
                                                        <span class="dd-completed-action-muted">{{ $unavailableLabel }}</span>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- 3. SOA (Read-Only, matching creation layout) --}}
                    <section class="dd-escalation-card" aria-labelledby="completed-pp-soas-heading">
                        <div class="dd-escalation-header">
                            <h3 id="completed-pp-soas-heading" class="dd-completed-subgroup-title">SOA</h3>
                            <span class="dd-completed-subgroup-meta dd-completed-tabular">{{ count($project['soas']) }} {{ \Illuminate\Support\Str::plural('Entry', count($project['soas'])) }}</span>
                        </div>
                        <div class="dd-escalation-table-wrap">
                            <table class="dd-escalation-table dd-bidding-table dd-soa-table dd-completed-readonly-table" aria-labelledby="completed-pp-soas-heading">
                                <thead>
                                    <tr>
                                        <th scope="col">SOA</th>
                                        <th scope="col">Date</th>
                                        <th scope="col">Amount</th>
                                        <th scope="col">Paid</th>
                                        <th scope="col">Outstanding</th>
                                        <th scope="col">Check Voucher / Payment</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($project['soas'] as $soa)
                                        <tr class="{{ $soa['can_access_voucher'] ? 'dd-row-clickable' : '' }}"
                                            @if ($soa['can_access_voucher']) @click='openFileGroup(@json($soa["voucher"]["label"]), @json([$soa["voucher"]]))' @endif>
                                            <td data-label="SOA"><span class="whitespace-nowrap font-semibold">{{ $soa['label'] }}</span></td>
                                            <td data-label="Date" class="dd-completed-tabular">{{ $soa['date_label'] }}</td>
                                            <td data-label="Amount" class="dd-completed-tabular">{{ $soa['amount_label'] }}</td>
                                            <td data-label="Paid" class="dd-completed-tabular">{{ $soa['paid_label'] }}</td>
                                            <td data-label="Outstanding" class="dd-completed-tabular">{{ $soa['outstanding_label'] }}</td>
                                            <td data-label="Check Voucher / Payment">
                                                @if ($soa['can_access_voucher'])
                                                    <span class="dd-doc-filename underline underline-offset-2" title="{{ $soa['voucher']['name'] }}">
                                                        <x-icons.paperclip width="13" height="13" aria-hidden="true" />
                                                        <span>{{ $soa['voucher']['name'] }}</span>
                                                    </span>
                                                @else
                                                    <span class="dd-completed-action-muted">{{ $soa['voucher']['name'] ?? $missingValue }}</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="dd-completed-action-muted text-center">{{ $embeddedForPermits ? 'Pending' : 'No SOA entries recorded.' }}</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                                @if ($project['soas'] !== [])
                                    <tfoot class="dd-soa-totals tabular-nums">
                                        <tr>
                                            <td colspan="3"></td>
                                            <td>
                                                <span>Total paid</span>
                                                <strong>{{ $project['soa_totals']['paid_label'] }}</strong>
                                            </td>
                                            <td>
                                                <span>Total outstanding</span>
                                                <strong>{{ $project['soa_totals']['outstanding_label'] }}</strong>
                                            </td>
                                            <td></td>
                                        </tr>
                                    </tfoot>
                                @endif
                            </table>
                        </div>
                    </section>

                    {{-- 4. Contractors & Bidding (Read-Only, matching creation layout + Bid Award) --}}
                    <div class="dd-completed-subgroup dd-completed-contractors-group">
                        <section class="dd-escalation-card" aria-labelledby="completed-pp-contractors-heading">
                            <div class="dd-escalation-header">
                                <h3 id="completed-pp-contractors-heading" class="dd-completed-subgroup-title">Contractors &amp; Bidding</h3>
                                <span class="dd-completed-subgroup-meta dd-completed-tabular">{{ count($project['contractors']) }} {{ \Illuminate\Support\Str::plural('Contractor', count($project['contractors'])) }}</span>
                            </div>
                            <div class="dd-escalation-table-wrap">
                                <table class="dd-escalation-table dd-bidding-table dd-contractors-table dd-completed-readonly-table" aria-labelledby="completed-pp-contractors-heading">
                                    <thead>
                                        <tr>
                                            <th scope="col">Contractor</th>
                                            <th scope="col">Site Ocular Report</th>
                                            <th scope="col">Bid Proposal</th>
                                            <th scope="col">Bid Comparison</th>
                                            <th scope="col">Awarded</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($project['contractors'] as $contractor)
                                            @php
                                                $contractorFiles = array_values(array_filter([
                                                    $contractor['inspection_file'],
                                                    $contractor['proposal_file'],
                                                    $contractor['comparison_file'],
                                                ], fn (?array $f): bool => $f !== null && ! empty($f['available'])));
                                            @endphp
                                            <tr class="{{ $contractorFiles !== [] ? 'dd-row-clickable' : '' }}"
                                                @if ($contractorFiles !== []) @click='openFileGroup(@json($contractor["name"]), @json($contractorFiles))' @endif>
                                                <td data-label="Contractor" class="font-semibold">{{ $contractor['name'] }}</td>
                                                @foreach (['inspection_file' => 'Site Ocular Report', 'proposal_file' => 'Bid Proposal', 'comparison_file' => 'Bid Comparison'] as $fileKey => $colLabel)
                                                    @php $cFile = $contractor[$fileKey]; @endphp
                                                    <td data-label="{{ $colLabel }}">
                                                        @if ($cFile && ! empty($cFile['available']))
                                                            <button type="button"
                                                                class="dd-doc-filename text-left underline underline-offset-2 hover:text-[var(--ui-cobalt-700)]"
                                                                title="{{ $cFile['name'] }}"
                                                                @click.stop='openFileGroup(@json($cFile["label"]), @json([$cFile]))'>
                                                                <x-icons.paperclip width="13" height="13" aria-hidden="true" />
                                                                <span>{{ $cFile['name'] }}</span>
                                                            </button>
                                                        @else
                                                            <span class="dd-completed-action-muted">{{ $cFile['name'] ?? $missingValue }}</span>
                                                        @endif
                                                    </td>
                                                @endforeach
                                                <td data-label="Awarded">
                                                    @if ($contractor['awarded'])
                                                        <span class="dd-doc-status-pill is-complete">
                                                            <x-icons.circle-check width="12" height="12" aria-hidden="true" />
                                                            <span>Awarded</span>
                                                        </span>
                                                    @else
                                                        <span class="dd-completed-action-muted">{{ $missingValue }}</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="5" class="dd-completed-action-muted text-center">{{ $embeddedForPermits ? 'Pending' : 'No contractors recorded.' }}</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </section>

                        <div class="dd-escalation-card">
                            <div class="dd-escalation-header">
                                <h4 class="dd-escalation-title">Bid Award</h4>
                            </div>
                            <dl class="dd-completed-dl dd-completed-dl-2 p-4">
                                <div class="dd-completed-dl-item">
                                    <dt>Contractor Name</dt>
                                    <dd>{{ $project['bid_award']['contractor_name'] }}</dd>
                                </div>
                                <div class="dd-completed-dl-item">
                                    <dt>Reason for Award</dt>
                                    <dd>{{ $project['bid_award']['reason'] }}</dd>
                                </div>
                            </dl>
                        </div>

                        @if ($project['bid_comparison_file'])
                            @php $bcFile = $project['bid_comparison_file']; @endphp
                            <div class="dd-doc-list dd-doc-list-compact" role="list">
                                <div class="dd-doc-row {{ ! empty($bcFile['available']) ? 'dd-row-clickable' : '' }}" role="listitem"
                                    @if (! empty($bcFile['available'])) @click='openFileGroup("Bid Comparison Sheet", @json([$bcFile]))' @endif>
                                    <div class="dd-doc-row-main">
                                        <span class="dd-doc-icon {{ ! empty($bcFile['available']) ? 'is-ready' : '' }}" aria-hidden="true">
                                            <x-icons.file-text width="18" height="18" />
                                        </span>
                                        <div class="dd-doc-info">
                                            <div class="dd-doc-title-line">
                                                <span class="dd-doc-title">Bid Comparison Sheet</span>
                                            </div>
                                            <div class="dd-doc-meta-line">
                                                <span class="dd-doc-filename" title="{{ $bcFile['name'] }}">
                                                    <x-icons.paperclip width="13" height="13" aria-hidden="true" />
                                                    <span>{{ $bcFile['name'] }}</span>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="dd-doc-row-actions">
                                        @if (! empty($bcFile['available']))
                                            <button type="button" class="dd-doc-action-btn dd-doc-action-view"
                                                @click.stop='openFileGroup("Bid Comparison Sheet", @json([$bcFile]))'>
                                                <x-icons.eye width="14" height="14" aria-hidden="true" />
                                                <span>View</span>
                                            </button>
                                            <a href="{{ $bcFile['download_url'] }}" download="{{ $bcFile['name'] }}" class="dd-doc-action-btn" @click.stop>
                                                <x-icons.download width="14" height="14" aria-hidden="true" />
                                                <span>Download</span>
                                            </a>
                                        @else
                                            <span class="dd-completed-action-muted">{{ $unavailableLabel }}</span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>

                    {{-- 5. Engineering Plans (Site Ocular + Architectural Plans + 5 Engineering Disciplines) --}}
                    <div class="dd-completed-subgroup">
                        <div class="dd-completed-subgroup-head">
                            <h3 class="dd-completed-subgroup-title">Engineering Plans</h3>
                            <span class="dd-completed-subgroup-meta dd-completed-tabular">{{ count($project['engineering_plans']) }} Documents</span>
                        </div>
                        <div class="dd-doc-list dd-doc-list-compact" role="list">
                            @foreach ($project['engineering_plans'] as $planRow)
                                <div class="dd-doc-row {{ $planRow['can_access'] ? 'dd-row-clickable' : '' }}" role="listitem"
                                    @if ($planRow['can_access']) @click='openFileGroup(@json($planRow["title"]), @json($planRow["files"]))' @endif>
                                    <div class="dd-doc-row-main">
                                        <span class="dd-doc-icon {{ $planRow['can_access'] ? 'is-ready' : '' }}" aria-hidden="true">
                                            <x-icons.file-text width="18" height="18" />
                                        </span>
                                        <div class="dd-doc-info">
                                            <div class="dd-doc-title-line">
                                                <span class="dd-doc-title">{{ $planRow['title'] }}</span>
                                                <span class="dd-doc-status-pill {{ $planRow['is_complete'] ? 'is-complete' : 'is-pending' }}">
                                                    @if ($planRow['is_complete'])
                                                        <x-icons.circle-check width="12" height="12" aria-hidden="true" />
                                                    @endif
                                                    <span>{{ $planRow['status_label'] }}</span>
                                                </span>
                                            </div>
                                            <div class="dd-doc-meta-line">
                                                <span class="dd-doc-filename" title="{{ $planRow['display_file'] }}">
                                                    <x-icons.paperclip width="13" height="13" aria-hidden="true" />
                                                    <span>{{ $planRow['display_file'] }}</span>
                                                </span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="dd-doc-row-actions">
                                        @if ($planRow['can_access'])
                                            @php $planFile = $planRow['files'][0]; @endphp
                                            <button
                                                type="button"
                                                class="dd-doc-action-btn dd-doc-action-view"
                                                @click.stop='openFileGroup(@json($planRow["title"]), @json($planRow["files"]))'
                                            >
                                                <x-icons.eye width="14" height="14" aria-hidden="true" />
                                                <span>View</span>
                                            </button>
                                            <a
                                                href="{{ $planFile['download_url'] }}"
                                                download="{{ $planFile['name'] }}"
                                                class="dd-doc-action-btn"
                                                @click.stop
                                            >
                                                <x-icons.download width="14" height="14" aria-hidden="true" />
                                                <span>Download</span>
                                            </a>
                                        @else
                                            <span class="dd-completed-action-muted">{{ $planRow['is_na'] ? 'N/A' : $unavailableLabel }}</span>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- 6. Certificate of Completion & Gateway Acceptance --}}
                    <div class="dd-completed-subgroup">
                        <div class="dd-completed-subgroup-head">
                            <h3 class="dd-completed-subgroup-title">Certificate of Completion</h3>
                        </div>

                        <div class="dd-dispatch-summary-bar">
                            <div class="dd-doc-subgroup-title-wrap">
                                <span class="dd-dispatch-summary-label">Gateway Acceptance</span>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="dd-doc-status-pill {{ $project['gateway_accepted'] ? 'is-complete' : 'is-pending' }} dd-completed-tabular">
                                    @if ($project['gateway_accepted'])
                                        <x-icons.circle-check width="14" height="14" aria-hidden="true" />
                                    @endif
                                    <span>{{ $project['gateway_acceptance_label'] }}</span>
                                </span>
                                @if ($project['punch_list_resolved'])
                                    <span class="dd-doc-status-pill is-complete">
                                        <x-icons.circle-check width="14" height="14" aria-hidden="true" />
                                        <span>Punch List Resolved</span>
                                    </span>
                                @endif
                            </div>
                        </div>

                        @php $cocRow = $project['completion_certificate']; @endphp
                        <div class="dd-doc-list dd-doc-list-compact" role="list">
                            <div class="dd-doc-row {{ $cocRow['can_access'] ? 'dd-row-clickable' : '' }}" role="listitem"
                                @if ($cocRow['can_access']) @click='openFileGroup(@json($cocRow["title"]), @json($cocRow["files"]))' @endif>
                                <div class="dd-doc-row-main">
                                    <span class="dd-doc-icon {{ $cocRow['can_access'] ? 'is-ready' : '' }}" aria-hidden="true">
                                        <x-icons.file-text width="18" height="18" />
                                    </span>
                                    <div class="dd-doc-info">
                                        <div class="dd-doc-title-line">
                                            <span class="dd-doc-title">{{ $cocRow['title'] }}</span>
                                        </div>
                                        <div class="dd-doc-meta-line">
                                            <span class="dd-doc-filename" title="{{ $cocRow['display_file'] }}">
                                                <x-icons.paperclip width="13" height="13" aria-hidden="true" />
                                                <span>{{ $cocRow['display_file'] }}</span>
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <div class="dd-doc-row-actions">
                                    @if ($cocRow['can_access'])
                                        @php $cocFile = $cocRow['files'][0]; @endphp
                                        <button
                                            type="button"
                                            class="dd-doc-action-btn dd-doc-action-view"
                                            @click.stop='openFileGroup(@json($cocRow["title"]), @json($cocRow["files"]))'
                                        >
                                            <x-icons.eye width="14" height="14" aria-hidden="true" />
                                            <span>View</span>
                                        </button>
                                        <a
                                            href="{{ $cocFile['download_url'] }}"
                                            download="{{ $cocFile['name'] }}"
                                            class="dd-doc-action-btn"
                                            @click.stop
                                        >
                                            <x-icons.download width="14" height="14" aria-hidden="true" />
                                            <span>Download</span>
                                        </a>
                                    @else
                                        <span class="dd-completed-action-muted">{{ $unavailableLabel }}</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        {{-- Floating Multi-File Download Menu (never clipped by table overflow) --}}
        <div
            class="dd-completed-download-menu"
            role="menu"
            aria-label="Download files"
            x-show="downloadMenu.open"
            x-transition.opacity.duration.120ms
            :style="downloadMenu.style"
            @click.outside="closeDownloadMenu()"
            x-cloak
        >
            <template x-for="(item, idx) in downloadMenu.files" :key="`${item.download_url}-${idx}`">
                <a
                    :href="item.download_url"
                    :download="item.name"
                    role="menuitem"
                    class="dd-completed-download-menu-item"
                    @click="closeDownloadMenu()"
                >
                    <span class="dd-completed-download-menu-label" x-text="item.label"></span>
                    <span class="dd-completed-download-menu-file" x-text="item.name"></span>
                </a>
            </template>
        </div>

        {{-- Reusable Uploaded File Preview Modal (supports single & multi-file groups) --}}
        <x-ui.file-preview-dialog>
            <div
                class="dd-completed-preview-tabs"
                role="tablist"
                aria-label="Files in group"
                x-show="previewGroupFiles.length > 1"
                x-cloak
            >
                <template x-for="(file, idx) in previewGroupFiles" :key="`${file.preview_url}-${idx}`">
                    <button
                        type="button"
                        role="tab"
                        class="dd-completed-preview-tab"
                        :class="{ 'is-active': previewGroupIndex === idx }"
                        :aria-selected="previewGroupIndex === idx ? 'true' : 'false'"
                        @click="selectPreviewGroupFile(idx)"
                    >
                        <span x-text="file.label || file.name"></span>
                    </button>
                </template>
            </div>
        </x-ui.file-preview-dialog>
    </div>
