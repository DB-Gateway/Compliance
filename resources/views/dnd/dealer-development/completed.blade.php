@php
    $header = $dossier['header'];
    $dealerInfo = $dossier['dealerInfo'];
    $documents = $dossier['documents'];
    $lease = $dossier['lease'];
    $project = $dossier['project'];
@endphp

<x-app-layout :page-title="$dossier['pageTitle']">
    <x-slot:topbar-header>
        <span class="gateway-topbar-title">Dealer Development</span>
    </x-slot:topbar-header>

    <div
        class="dd-completed-page"
        x-data="dealerDevelopmentCompleted()"
        @keydown.escape.window="closeDownloadMenu()"
    >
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

        {{-- Sticky Horizontal Pill-Style Stepper & Jump Navigation --}}
        <div class="dd-completed-stepper" role="region" aria-label="Section navigation">
            <nav aria-label="Dossier sections" class="dd-completed-stepper-nav">
                <button
                    type="button"
                    data-step-target="section-dealer-info"
                    class="dd-completed-pill"
                    :class="{ 'is-active': activeSection === 'section-dealer-info' }"
                    @click="jumpToSection('section-dealer-info')"
                >
                    <x-icons.circle-check width="16" height="16" class="dd-completed-pill-icon" aria-hidden="true" />
                    <span>Dealer Information</span>
                </button>

                <div class="dd-completed-stepper-line" aria-hidden="true"></div>

                <button
                    type="button"
                    data-step-target="section-documents"
                    class="dd-completed-pill"
                    :class="{ 'is-active': activeSection === 'section-documents' }"
                    @click="jumpToSection('section-documents')"
                >
                    <x-icons.circle-check width="16" height="16" class="dd-completed-pill-icon" aria-hidden="true" />
                    <span>Documents</span>
                </button>

                <div class="dd-completed-stepper-line" aria-hidden="true"></div>

                <button
                    type="button"
                    data-step-target="section-lease"
                    class="dd-completed-pill"
                    :class="{ 'is-active': activeSection === 'section-lease' }"
                    @click="jumpToSection('section-lease')"
                >
                    <x-icons.circle-check width="16" height="16" class="dd-completed-pill-icon" aria-hidden="true" />
                    <span>Lease Details</span>
                </button>

                <div class="dd-completed-stepper-line" aria-hidden="true"></div>

                <button
                    type="button"
                    data-step-target="section-project"
                    class="dd-completed-pill"
                    :class="{ 'is-active': activeSection === 'section-project' }"
                    @click="jumpToSection('section-project')"
                >
                    <x-icons.circle-check width="16" height="16" class="dd-completed-pill-icon" aria-hidden="true" />
                    <span>Project Plan &amp; Billing</span>
                </button>
            </nav>

            <button
                id="toggle-all-btn"
                type="button"
                class="dd-completed-toggle-all"
                @click="toggleAllSections()"
            >
                <svg
                    width="16"
                    height="16"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <path d="m7 15 5 5 5-5" x-show="!allOpen" />
                    <path d="m7 9 5-5 5 5" x-show="!allOpen" />
                    <path d="m7 20 5-5 5 5" x-show="allOpen" />
                    <path d="m7 4 5 5 5-5" x-show="allOpen" />
                </svg>
                <span id="toggle-all-label" x-text="allOpen ? 'Collapse All' : 'Expand All'">Collapse All</span>
            </button>
        </div>

        {{-- Collapsible Accordion Group --}}
        <div class="dd-completed-sections">
            {{-- SECTION 1: Dealer Information --}}
            <details
                id="section-dealer-info"
                open
                class="dd-completed-section dossier-section"
                @toggle="syncAllOpenState()"
            >
                <summary class="dd-completed-section-summary">
                    <div class="dd-completed-section-heading">
                        <span class="dd-completed-section-icon" aria-hidden="true">
                            <x-icons.building-2 width="20" height="20" />
                        </span>
                        <h2 class="dd-completed-section-title">Dealer Information</h2>
                        <span class="dd-completed-badge dd-completed-badge-success dd-completed-badge-compact">
                            Verified
                        </span>
                    </div>
                    <span class="dd-completed-chevron" aria-hidden="true">
                        <x-icons.chevron-down width="20" height="20" />
                    </span>
                </summary>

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
                            <dt>Proposed Location</dt>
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
                        @if (filled($dealerInfo['remarks']))
                            <div class="dd-completed-dl-item">
                                <dt>Remarks</dt>
                                <dd>{{ $dealerInfo['remarks'] }}</dd>
                            </div>
                        @endif
                    </dl>
                </div>
            </details>

            {{-- SECTION 2: Documents --}}
            <details
                id="section-documents"
                open
                class="dd-completed-section dossier-section"
                @toggle="syncAllOpenState()"
            >
                <summary class="dd-completed-section-summary">
                    <div class="dd-completed-section-heading">
                        <span class="dd-completed-section-icon" aria-hidden="true">
                            <x-icons.folder-open width="20" height="20" />
                        </span>
                        <h2 class="dd-completed-section-title">Documents</h2>
                        <span class="dd-completed-badge dd-completed-badge-success dd-completed-badge-compact dd-completed-tabular">
                            {{ $documents['badge_label'] }}
                        </span>
                    </div>
                    <span class="dd-completed-chevron" aria-hidden="true">
                        <x-icons.chevron-down width="20" height="20" />
                    </span>
                </summary>

                <div class="dd-completed-section-body">
                    <div class="dd-completed-table-wrap">
                        <table class="dd-completed-table">
                            <thead>
                                <tr>
                                    <th scope="col" class="dd-completed-col-doc">Document</th>
                                    <th scope="col">Status &amp; Date</th>
                                    <th scope="col">File</th>
                                    <th scope="col" class="dd-completed-col-actions">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($documents['rows'] as $row)
                                    <tr>
                                        <td class="dd-completed-cell-title">{{ $row['title'] }}</td>
                                        <td class="dd-completed-cell-status dd-completed-tabular">{{ $row['status_date'] }}</td>
                                        <td class="dd-completed-cell-file">{{ $row['display_file'] }}</td>
                                        <td class="dd-completed-cell-actions">
                                            @if ($row['can_access'])
                                                @php $primaryFile = $row['files'][0]; @endphp
                                                <button
                                                    type="button"
                                                    class="dd-completed-action-link dd-completed-action-view"
                                                    @click='openFileGroup(@json($row["title"]), @json($row["files"]))'
                                                >
                                                    <x-icons.eye width="15" height="15" aria-hidden="true" />
                                                    <span>View</span>
                                                </button>
                                                <a
                                                    href="{{ $primaryFile['download_url'] }}"
                                                    download="{{ $primaryFile['name'] }}"
                                                    class="dd-completed-action-link"
                                                >
                                                    <x-icons.download width="15" height="15" aria-hidden="true" />
                                                    <span>Download</span>
                                                </a>
                                            @else
                                                <span class="dd-completed-action-muted">Unavailable</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </details>

            {{-- SECTION 3: Lease Details --}}
            <details
                id="section-lease"
                open
                class="dd-completed-section dossier-section"
                @toggle="syncAllOpenState()"
            >
                <summary class="dd-completed-section-summary">
                    <div class="dd-completed-section-heading">
                        <span class="dd-completed-section-icon" aria-hidden="true">
                            <x-icons.map-pin width="20" height="20" />
                        </span>
                        <h2 class="dd-completed-section-title">Lease Details</h2>
                        <span class="dd-completed-badge dd-completed-badge-neutral dd-completed-badge-compact dd-completed-tabular">
                            {{ $lease['badge_label'] }}
                        </span>
                    </div>
                    <span class="dd-completed-chevron" aria-hidden="true">
                        <x-icons.chevron-down width="20" height="20" />
                    </span>
                </summary>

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

                    {{-- Rent Schedule Table --}}
                    @if ($lease['schedule_rows'] !== [])
                        <div class="dd-completed-subgroup">
                            <div class="dd-completed-subgroup-head">
                                <h3 class="dd-completed-subgroup-title">Lease Term &amp; Annual Rent Schedule</h3>
                                @if ($lease['schedule_summary'] !== '')
                                    <span class="dd-completed-subgroup-meta dd-completed-tabular">
                                        {{ $lease['schedule_summary'] }}
                                    </span>
                                @endif
                            </div>

                            <div class="dd-completed-table-wrap">
                                <table class="dd-completed-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Year</th>
                                            <th scope="col">Period</th>
                                            <th scope="col">Escalation</th>
                                            <th scope="col" class="dd-completed-col-num">Monthly Rent</th>
                                            <th scope="col" class="dd-completed-col-num">Annual Rent</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($lease['schedule_rows'] as $scheduleRow)
                                            <tr>
                                                <td class="dd-completed-cell-title">{{ $scheduleRow['year'] }}</td>
                                                <td class="dd-completed-cell-status dd-completed-tabular">{{ $scheduleRow['period'] }}</td>
                                                <td class="dd-completed-cell-status dd-completed-tabular">{{ $scheduleRow['escalation'] }}</td>
                                                <td class="dd-completed-cell-amount dd-completed-tabular">{{ $scheduleRow['monthly_rent'] }}</td>
                                                <td class="dd-completed-cell-amount dd-completed-tabular">{{ $scheduleRow['annual_rent'] }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif

                    {{-- Property & Site Files --}}
                    <div class="dd-completed-subgroup">
                        <h3 class="dd-completed-subgroup-title">Property &amp; Site Files</h3>
                        <div class="dd-completed-table-wrap">
                            <table class="dd-completed-table">
                                <tbody>
                                    @foreach ($lease['files'] as $fileRow)
                                        <tr>
                                            <td class="dd-completed-cell-title dd-completed-col-doc">{{ $fileRow['title'] }}</td>
                                            <td class="dd-completed-cell-file">{{ $fileRow['display_file'] }}</td>
                                            <td class="dd-completed-cell-actions">
                                                @if ($fileRow['can_access'])
                                                    @php $primaryFile = $fileRow['files'][0]; @endphp
                                                    <button
                                                        type="button"
                                                        class="dd-completed-action-link dd-completed-action-view"
                                                        @click='openFileGroup(@json($fileRow["title"]), @json($fileRow["files"]))'
                                                    >
                                                        <x-icons.eye width="15" height="15" aria-hidden="true" />
                                                        <span>View</span>
                                                    </button>
                                                    <a
                                                        href="{{ $primaryFile['download_url'] }}"
                                                        download="{{ $primaryFile['name'] }}"
                                                        class="dd-completed-action-link"
                                                    >
                                                        <x-icons.download width="15" height="15" aria-hidden="true" />
                                                        <span>Download</span>
                                                    </a>
                                                @else
                                                    <span class="dd-completed-action-muted">Unavailable</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </details>

            {{-- SECTION 4: Project Plan & Billing --}}
            <details
                id="section-project"
                open
                class="dd-completed-section dossier-section"
                @toggle="syncAllOpenState()"
            >
                <summary class="dd-completed-section-summary">
                    <div class="dd-completed-section-heading">
                        <span class="dd-completed-section-icon" aria-hidden="true">
                            <x-icons.briefcase width="20" height="20" />
                        </span>
                        <h2 class="dd-completed-section-title">Project Plan &amp; Billing</h2>
                        <span class="dd-completed-badge {{ $project['gateway_accepted'] ? 'dd-completed-badge-success' : 'dd-completed-badge-neutral' }} dd-completed-badge-compact dd-completed-tabular">
                            {{ $project['badge_label'] }}
                        </span>
                    </div>
                    <span class="dd-completed-chevron" aria-hidden="true">
                        <x-icons.chevron-down width="20" height="20" />
                    </span>
                </summary>

                <div class="dd-completed-section-body dd-completed-section-stack">
                    {{-- 3-Column Project Metadata --}}
                    <dl class="dd-completed-dl dd-completed-dl-3">
                        <div class="dd-completed-dl-item">
                            <dt>Project Type</dt>
                            <dd>{{ $project['project_type_label'] }}</dd>
                        </div>
                        <div class="dd-completed-dl-item">
                            <dt>Project Dates</dt>
                            <dd class="dd-completed-tabular">{{ $project['project_dates_label'] }}</dd>
                        </div>
                        <div class="dd-completed-dl-item">
                            <dt>Turnover Date</dt>
                            <dd class="dd-completed-tabular">{{ $project['turnover_date_label'] }}</dd>
                        </div>
                        <div class="dd-completed-dl-item">
                            <dt>Awarded Contractor</dt>
                            <dd>{{ $project['awarded_contractor'] }}</dd>
                        </div>
                        <div class="dd-completed-dl-item">
                            <dt>Building Permit</dt>
                            <dd class="dd-completed-mono dd-completed-tabular">{{ $project['building_permit_label'] }}</dd>
                        </div>
                        <div class="dd-completed-dl-item">
                            <dt>Gateway Acceptance</dt>
                            <dd class="dd-completed-acceptance {{ $project['gateway_accepted'] ? 'is-accepted' : '' }}">
                                @if ($project['gateway_accepted'])
                                    <x-icons.circle-check width="16" height="16" aria-hidden="true" />
                                @endif
                                <span>{{ $project['gateway_acceptance_label'] }}</span>
                            </dd>
                        </div>
                        @if ($project['occupancy_permit_label'] !== '—')
                            <div class="dd-completed-dl-item">
                                <dt>Occupancy Permit</dt>
                                <dd class="dd-completed-mono dd-completed-tabular">{{ $project['occupancy_permit_label'] }}</dd>
                            </div>
                        @endif
                    </dl>

                    {{-- Project & Permit Files --}}
                    <div class="dd-completed-subgroup">
                        <h3 class="dd-completed-subgroup-title">Project &amp; Permit Files</h3>
                        <div class="dd-completed-table-wrap">
                            <table class="dd-completed-table">
                                <tbody>
                                    @foreach ($project['files'] as $rowIndex => $fileRow)
                                        @php
                                            $accessibleFiles = array_values(array_filter($fileRow['files'], fn (array $f): bool => ! empty($f['available'])));
                                            $isMultiFile = count($accessibleFiles) > 1;
                                            $menuKey = 'project-file-'.$rowIndex;
                                        @endphp
                                        <tr>
                                            <td class="dd-completed-cell-title dd-completed-col-doc">{{ $fileRow['title'] }}</td>
                                            <td class="dd-completed-cell-file">{{ $fileRow['display_file'] }}</td>
                                            <td class="dd-completed-cell-actions">
                                                @if ($fileRow['can_access'])
                                                    <button
                                                        type="button"
                                                        class="dd-completed-action-link dd-completed-action-view"
                                                        @click='openFileGroup(@json($fileRow["title"]), @json($accessibleFiles))'
                                                    >
                                                        <x-icons.eye width="15" height="15" aria-hidden="true" />
                                                        <span>View</span>
                                                    </button>

                                                    @if ($isMultiFile)
                                                        <button
                                                            type="button"
                                                            class="dd-completed-action-link"
                                                            aria-haspopup="menu"
                                                            :aria-expanded="downloadMenu.key === '{{ $menuKey }}' && downloadMenu.open ? 'true' : 'false'"
                                                            @click.stop='toggleDownloadMenu("{{ $menuKey }}", @json($accessibleFiles), $event.currentTarget)'
                                                        >
                                                            <x-icons.download width="15" height="15" aria-hidden="true" />
                                                            <span>Download</span>
                                                        </button>
                                                    @else
                                                        <a
                                                            href="{{ $accessibleFiles[0]['download_url'] }}"
                                                            download="{{ $accessibleFiles[0]['name'] }}"
                                                            class="dd-completed-action-link"
                                                        >
                                                            <x-icons.download width="15" height="15" aria-hidden="true" />
                                                            <span>Download</span>
                                                        </a>
                                                    @endif
                                                @else
                                                    <span class="dd-completed-action-muted">Unavailable</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </details>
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
</x-app-layout>
