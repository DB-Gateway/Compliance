@php
    $dealerLocation = collect([$dealer['city'], $dealer['region']])->filter()->implode(', ');
    $steps = \App\Support\PermitsLicensesPrototype\PrototypeFixtures::PERMIT_STEPS;

    $requirementSections = [
        [
            'id' => 'bfp',
            'title' => 'BFP',
            'icon' => 'shield',
            'items' => [
                [
                    'key' => 'bfp_fsic',
                    'title' => 'BFP / FSIC (Fire Safety Inspection Certificate)',
                    'document' => 'BFP / FSIC',
                    'optionalizable' => false,
                ],
            ],
        ],
        [
            'id' => 'sanitary',
            'title' => 'Sanitary',
            'icon' => 'droplets',
            'items' => [
                [
                    'key' => 'sanitary_permit',
                    'title' => 'Sanitary Permit',
                    'document' => 'Sanitary Permit',
                    'optionalizable' => true,
                ],
            ],
        ],
        [
            'id' => 'building-inspection',
            'title' => 'Building Inspection',
            'icon' => 'building-2',
            'items' => [
                [
                    'key' => 'building_inspection',
                    'title' => 'Building Inspection Certificate',
                    'document' => 'Building Inspection Certificate',
                    'optionalizable' => true,
                ],
            ],
        ],
        [
            'id' => 'dti',
            'title' => 'DTI',
            'icon' => 'clipboard-check',
            'items' => [
                [
                    'key' => 'dti_permit',
                    'title' => 'DTI Permit & Accreditation Rating',
                    'document' => 'DTI Permit',
                    'optionalizable' => true,
                ],
            ],
        ],
        [
            'id' => 'insurance',
            'title' => 'Insurance',
            'icon' => 'shield',
            'items' => [
                [
                    'key' => 'cgli',
                    'title' => 'Comprehensive General Liability Insurance (CGLI)',
                    'document' => 'CGLI Policy',
                    'optionalizable' => true,
                ],
                [
                    'key' => 'performance_bond',
                    'title' => 'Performance Bond',
                    'document' => 'Performance Bond',
                    'optionalizable' => true,
                ],
            ],
        ],
        [
            'id' => 'bir',
            'title' => 'BIR',
            'icon' => 'landmark',
            'items' => [
                [
                    'key' => 'bir_ocn',
                    'title' => 'BIR OCN / COR',
                    'document' => 'BIR Certificate of Registration',
                    'optionalizable' => true,
                ],
                ['key' => 'bir_tin', 'title' => 'Branch TIN No.', 'optionalizable' => true],
            ],
        ],
        [
            'id' => 'denr',
            'title' => 'DENR',
            'icon' => 'compass',
            'items' => [
                [
                    'key' => 'dealer_denr',
                    'title' => 'Dealer DENR Certificate',
                    'document' => 'Dealer DENR Certificate',
                    'optionalizable' => true,
                    'icon' => 'award',
                ],
                [
                    'key' => 'pco_denr_coa',
                    'title' => 'PCO DENR Certificate of Accreditation (COA)',
                    'document' => 'PCO DENR COA',
                    'optionalizable' => true,
                    'icon' => 'award',
                ],
                [
                    'key' => 'dealer_denr_hwgr',
                    'title' => 'Dealer DENR Hazardous Waste Generator Registration (HWGR)',
                    'document' => 'DENR HWGR Certificate',
                    'optionalizable' => true,
                ],
            ],
        ],
    ];

    $protoConfig = [
        'dataset' => $prototypeData,
        'dealerKey' => $dealerKey,
        'fallbackDealer' => $dealer,
        'initialTab' => $initialTab,
        'steps' => $steps,
        'routes' => [
            'dashboard' => route('permits-licenses.dashboard'),
            'companyIndex' => route('permits-licenses.company-documents.index'),
            'companyShowBase' => url('/permits-licenses/company-documents'),
            'dealerIndex' => route('permits-licenses.dealer-compliance.index'),
            'dealerShowBase' => url('/permits-licenses/dealer-compliance'),
            'renewalIndex' => route('permits-licenses.renewals.index'),
            'renewalShowBase' => url('/permits-licenses/renewals'),
        ],
    ];
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">{{ $dealer['dealer_name'] }}</h1>
    </x-slot:topbar-header>

    <div
        class="pl-permit-page"
        x-data="plDealerComplianceShow(@js($protoConfig))"
    >
        @include('permits-licenses.prototype.partials.prototype-shell')

        @if ($initialTab === 'permits')
            <div class="pl-permits-view" @keydown.escape.window="openPrereqKey = null">
                {{-- Dealership Identity Header Card --}}
                <header class="dr-overview">
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="dr-site-icon" aria-hidden="true"><x-icons.building-2 width="20" height="20" /></span>
                            <div class="min-w-0">
                                <h1>{{ $dealer['dealer_name'] }}</h1>
                                <p>{{ $dealer['company_name'] ?: 'Company not recorded' }}</p>
                            </div>
                        </div>
                        <div class="flex min-w-0 flex-wrap items-center gap-1.5">
                            @if ($dealer['reference_id'])
                                <span class="dr-site-chip bg-[var(--ui-navy-900)] font-mono font-bold text-white">
                                    <x-icons.tag width="12" height="12" aria-hidden="true" /> {{ $dealer['reference_id'] }}
                                </span>
                            @endif
                            @if ($dealer['classification'])
                                <span class="dr-site-chip bg-[var(--ui-cobalt-soft)] text-[var(--ui-cobalt-700)]">
                                    {{ $dealer['classification'] }}{{ in_array($dealer['classification'], ['1S', '2S', '3S'], true) ? ' Dealership' : '' }}
                                </span>
                            @endif
                            @if ($dealerLocation !== '')
                                <span class="dr-site-chip bg-[var(--ui-surface-subtle)]">
                                    <x-icons.map-pin width="12" height="12" aria-hidden="true" /> {{ $dealerLocation }}
                                </span>
                            @endif
                        </div>
                    </div>
                    <dl class="dr-site-address">
                        <dt><x-icons.map-pin width="14" height="14" aria-hidden="true" /> Lease Reference Address</dt>
                        <dd>{{ ($dealer['site_address'] ?? null) ?: 'Address not recorded' }}</dd>
                    </dl>
                </header>

                {{-- Main Collapsible Applicable Permits Panel --}}
                <section class="pl-permits-panel" aria-labelledby="applicable-permits-heading">
                    <div class="pl-permits-panel-head">
                        <h2 id="applicable-permits-heading" class="pl-permits-panel-title">Applicable permits</h2>

                        <div class="pl-permits-toolbar">
                            <div class="pl-permits-filters" role="tablist" aria-label="Filter applicable permits">
                                <button
                                    type="button"
                                    role="tab"
                                    class="pl-permits-filter-pill"
                                    :class="{ 'is-active': permitFilter === 'all' }"
                                    :aria-selected="permitFilter === 'all'"
                                    @click="permitFilter = 'all'"
                                >
                                    <span>All</span>
                                    <span x-text="permitSummary.total"></span>
                                </button>
                                <button
                                    type="button"
                                    role="tab"
                                    class="pl-permits-filter-pill"
                                    :class="{ 'is-active': permitFilter === 'pending' }"
                                    :aria-selected="permitFilter === 'pending'"
                                    @click="permitFilter = 'pending'"
                                >
                                    <span>Pending</span>
                                    <span x-text="permitSummary.pending"></span>
                                </button>
                                <button
                                    type="button"
                                    role="tab"
                                    class="pl-permits-filter-pill"
                                    :class="{ 'is-active': permitFilter === 'incomplete' }"
                                    :aria-selected="permitFilter === 'incomplete'"
                                    @click="permitFilter = 'incomplete'"
                                >
                                    <span>Incomplete</span>
                                    <span x-text="permitSummary.incomplete"></span>
                                </button>
                                <button
                                    type="button"
                                    role="tab"
                                    class="pl-permits-filter-pill"
                                    :class="{ 'is-active': permitFilter === 'completed' }"
                                    :aria-selected="permitFilter === 'completed'"
                                    @click="permitFilter = 'completed'"
                                >
                                    <span>Completed</span>
                                    <span x-text="permitSummary.completed"></span>
                                </button>
                                <button
                                    type="button"
                                    role="tab"
                                    class="pl-permits-filter-pill"
                                    :class="{ 'is-active': permitFilter === 'attention' }"
                                    :aria-selected="permitFilter === 'attention'"
                                    @click="permitFilter = 'attention'"
                                >
                                    <span>Expiring / Expired</span>
                                    <span x-text="permitSummary.attention"></span>
                                </button>
                            </div>

                            <div class="pl-permits-search">
                                <span class="pl-permits-search-icon" aria-hidden="true">
                                    <x-icons.search width="14" height="14" />
                                </span>
                                <input
                                    type="search"
                                    class="pl-permits-search-input"
                                    x-model="permitSearch"
                                    placeholder="Search permits..."
                                    aria-label="Search applicable permits"
                                >
                            </div>
                        </div>
                    </div>

                    <div class="pl-permits-table-head" aria-hidden="true">
                        <span>Permit</span>
                        <span>Status &amp; Validity</span>
                        <span class="pl-permits-table-head-actions">Actions</span>
                    </div>

                    <div class="pl-permits-list" role="list" aria-label="Applicable permits">
                        <template x-for="permit in filteredApplicablePermits" :key="permit.key">
                            <div
                                class="pl-permit-row"
                                :class="{ 'is-expanded': isPermitExpanded(permit.key) }"
                                role="listitem"
                            >
                                {{-- Collapsible Row Header (Badges appear ONLY here, never inside drawer) --}}
                                <div class="pl-permit-row-head">
                                    <div class="pl-permit-row-main">
                                        <button
                                            type="button"
                                            class="pl-permit-toggle"
                                            :aria-expanded="isPermitExpanded(permit.key) ? 'true' : 'false'"
                                            :aria-controls="`permit-drawer-${permit.key}`"
                                            @click="togglePermitRow(permit.key)"
                                        >
                                            <span class="pl-permit-chevron" aria-hidden="true">
                                                <span x-show="!isPermitExpanded(permit.key)">
                                                    <x-icons.chevron-right width="15" height="15" />
                                                </span>
                                                <span x-show="isPermitExpanded(permit.key)" x-cloak>
                                                    <x-icons.chevron-down width="15" height="15" />
                                                </span>
                                            </span>
                                            <span x-text="permit.label"></span>
                                        </button>

                                        {{-- Prerequisite Icon Badge with Hover / Focus Popover --}}
                                        <template x-if="permit.prereqTotalCount > 0">
                                            <div
                                                class="pl-prereq-wrap"
                                                @mouseenter="openPrereqKey = permit.key"
                                                @mouseleave="if (openPrereqKey === permit.key) openPrereqKey = null"
                                                @focusin="openPrereqKey = permit.key"
                                                @focusout="if (!$el.contains($event.relatedTarget) && openPrereqKey === permit.key) openPrereqKey = null"
                                            >
                                                <button
                                                    type="button"
                                                    class="pl-prereq-btn"
                                                    :aria-label="`Prerequisites for ${permit.label} (${permit.prereqReadyCount} of ${permit.prereqTotalCount} ready)`"
                                                    :aria-expanded="openPrereqKey === permit.key ? 'true' : 'false'"
                                                    @click.stop="openPrereqKey = openPrereqKey === permit.key ? null : permit.key"
                                                >
                                                    <x-icons.clipboard-list width="13" height="13" aria-hidden="true" />
                                                </button>

                                                <div
                                                    class="pl-prereq-popover"
                                                    role="tooltip"
                                                    x-show="openPrereqKey === permit.key"
                                                    x-transition.opacity.duration.150ms
                                                    x-cloak
                                                >
                                                    <div class="pl-prereq-popover-head">
                                                        <span class="pl-prereq-popover-title">Prerequisites Required</span>
                                                        <span
                                                            class="pl-prereq-popover-count"
                                                            x-text="`${permit.prereqReadyCount} of ${permit.prereqTotalCount} ready`"
                                                        ></span>
                                                    </div>

                                                    <ul class="pl-prereq-list">
                                                        <template x-for="prereq in permit.prerequisites" :key="prereq.key">
                                                            <li class="pl-prereq-item">
                                                                <span class="pl-prereq-item-label">
                                                                    <span
                                                                        class="pl-prereq-item-icon"
                                                                        :class="`is-${prereq.stateTone}`"
                                                                        aria-hidden="true"
                                                                    >
                                                                        <template x-if="prereq.stateTone === 'ready'">
                                                                            <x-icons.circle-check width="14" height="14" />
                                                                        </template>
                                                                        <template x-if="prereq.stateTone === 'expired'">
                                                                            <x-icons.triangle-alert width="14" height="14" />
                                                                        </template>
                                                                        <template x-if="prereq.stateTone === 'incomplete'">
                                                                            <x-icons.circle-dot width="14" height="14" />
                                                                        </template>
                                                                        <template x-if="prereq.stateTone === 'pending' || prereq.stateTone === 'optional'">
                                                                            <x-icons.circle width="14" height="14" />
                                                                        </template>
                                                                    </span>
                                                                    <span class="truncate" x-text="prereq.label"></span>
                                                                </span>
                                                                <span
                                                                    class="pl-prereq-item-state"
                                                                    :class="`is-${prereq.stateTone}`"
                                                                    x-text="prereq.stateLabel"
                                                                ></span>
                                                            </li>
                                                        </template>
                                                    </ul>
                                                </div>
                                            </div>
                                        </template>
                                    </div>

                                    {{-- Status & Separate Validity Badges (Row Header ONLY) --}}
                                    <div class="pl-permit-row-badges">
                                        <template x-if="permit.workflowStatus === 'Completed'">
                                            <span class="ui-badge ui-badge-resolved ui-badge-sm">
                                                <span class="ui-badge-dot" aria-hidden="true"></span>
                                                <span>Completed</span>
                                            </span>
                                        </template>
                                        <template x-if="permit.workflowStatus === 'Incomplete'">
                                            <span class="ui-badge ui-badge-in-progress ui-badge-sm">
                                                <span class="ui-badge-dot" aria-hidden="true"></span>
                                                <span>Incomplete</span>
                                            </span>
                                        </template>
                                        <template x-if="permit.workflowStatus === 'Pending'">
                                            <span class="ui-badge ui-badge-cancelled ui-badge-sm">
                                                <span class="ui-badge-dot" aria-hidden="true"></span>
                                                <span>Pending</span>
                                            </span>
                                        </template>
                                        <template x-if="permit.workflowStatus === 'Optional'">
                                            <span class="pl-badge-optional">Optional</span>
                                        </template>

                                        {{-- Separate Expiring / Expired Validity Badge --}}
                                        <template x-if="permit.validityBadge && permit.validityBadge.code === 'expiring'">
                                            <span class="pl-badge-expiring" :title="permit.validityBadge.hint">
                                                <x-icons.clock width="12" height="12" aria-hidden="true" />
                                                <span x-text="permit.validityBadge.label"></span>
                                            </span>
                                        </template>
                                        <template x-if="permit.validityBadge && permit.validityBadge.code === 'expired'">
                                            <span class="pl-badge-expired" :title="permit.validityBadge.hint">
                                                <x-icons.triangle-alert width="12" height="12" aria-hidden="true" />
                                                <span x-text="permit.validityBadge.label"></span>
                                            </span>
                                        </template>
                                    </div>

                                    {{-- Row Actions --}}
                                    <div class="pl-permit-row-actions">
                                        <template x-if="permit.isOptional">
                                            <button
                                                type="button"
                                                class="pl-restore-btn"
                                                @click="toggleBpOptional(permit.key)"
                                            >
                                                Set Required
                                            </button>
                                        </template>

                                        <template x-if="!permit.isOptional && permit.optionalizable">
                                            <button
                                                type="button"
                                                class="pl-optional-btn"
                                                @click="toggleBpOptional(permit.key)"
                                            >
                                                Optional
                                            </button>
                                        </template>

                                        <template x-if="!permit.isOptional && permit.workflowStatus === 'Pending'">
                                            <div class="inline-flex">
                                                <template x-if="permit.key === 'business_permit'">
                                                    <x-ui.button
                                                        variant="primary"
                                                        size="sm"
                                                        :href="route('permits-licenses.dealer-compliance.show', ['dealerKey' => $dealerKey, 'tab' => 'business_permit_package', 'back' => $backUrl])"
                                                    >
                                                        <x-slot:icon><x-icons.plus width="13" height="13" /></x-slot:icon>
                                                        Create
                                                    </x-ui.button>
                                                </template>
                                                <template x-if="permit.key !== 'business_permit'">
                                                    <x-ui.button
                                                        type="button"
                                                        variant="primary"
                                                        size="sm"
                                                        @click="openRequirementForm(permit.key)"
                                                    >
                                                        <x-slot:icon><x-icons.plus width="13" height="13" /></x-slot:icon>
                                                        Create
                                                    </x-ui.button>
                                                </template>
                                            </div>
                                        </template>

                                        <template x-if="!permit.isOptional && permit.workflowStatus === 'Incomplete'">
                                            <div class="inline-flex">
                                                <template x-if="permit.key === 'business_permit'">
                                                    <x-ui.button
                                                        variant="secondary"
                                                        size="sm"
                                                        :href="route('permits-licenses.dealer-compliance.show', ['dealerKey' => $dealerKey, 'tab' => 'business_permit_package', 'back' => $backUrl])"
                                                    >
                                                        Continue
                                                    </x-ui.button>
                                                </template>
                                                <template x-if="permit.key !== 'business_permit'">
                                                    <x-ui.button
                                                        type="button"
                                                        variant="secondary"
                                                        size="sm"
                                                        @click="openRequirementForm(permit.key)"
                                                    >
                                                        Continue
                                                    </x-ui.button>
                                                </template>
                                            </div>
                                        </template>

                                        <template x-if="!permit.isOptional && permit.workflowStatus === 'Completed' && permit.validityBadge?.code === 'expired'">
                                            <a class="ui-btn ui-btn-navy ui-btn-sm" :href="renewalUrlFor(permit.key)">
                                                <span class="ui-btn-label">Renew</span>
                                            </a>
                                        </template>

                                        <template x-if="!permit.isOptional && permit.workflowStatus === 'Completed' && permit.validityBadge?.code !== 'expired'">
                                            <div class="inline-flex">
                                                <template x-if="permit.key === 'business_permit'">
                                                    <x-ui.button
                                                        variant="secondary"
                                                        size="sm"
                                                        :href="route('permits-licenses.dealer-compliance.show', ['dealerKey' => $dealerKey, 'tab' => 'business_permit_package', 'back' => $backUrl])"
                                                    >
                                                        Edit
                                                    </x-ui.button>
                                                </template>
                                                <template x-if="permit.key !== 'business_permit'">
                                                    <x-ui.button
                                                        type="button"
                                                        variant="secondary"
                                                        size="sm"
                                                        @click="openRequirementForm(permit.key)"
                                                    >
                                                        Edit
                                                    </x-ui.button>
                                                </template>
                                            </div>
                                        </template>
                                    </div>
                                </div>

                                {{-- Collapsible Expanded Drawer (Plain Info + Attached Docs, STRICTLY NO BADGES INSIDE) --}}
                                <div
                                    class="pl-permit-drawer"
                                    :id="`permit-drawer-${permit.key}`"
                                    x-show="isPermitExpanded(permit.key)"
                                    x-cloak
                                >
                                    <dl class="pl-permit-info-grid">
                                        <template x-for="field in permit.infoFields" :key="field.label">
                                            <div class="pl-permit-info-item">
                                                <dt x-text="field.label"></dt>
                                                <dd :class="{ 'is-muted': field.muted }" x-text="field.value"></dd>
                                            </div>
                                        </template>
                                    </dl>

                                    <div>
                                        <p class="pl-permit-docs-heading">
                                            <span x-text="permit.documents.length > 1 ? 'Documents & Requirements' : 'Attached Documents'"></span>
                                            <span x-text="`(${permit.documents.length})`"></span>
                                        </p>

                                        <div class="pl-permit-doc-list">
                                            <template x-for="doc in permit.documents" :key="doc.id">
                                                <div class="pl-permit-doc-row">
                                                    <div class="pl-permit-doc-main">
                                                        <div
                                                            class="pl-permit-doc-icon"
                                                            :class="doc.hasFile ? 'is-attached' : (!doc.isOptional && !doc.isInfoOnly ? 'is-missing' : '')"
                                                            aria-hidden="true"
                                                        >
                                                            <x-icons.file-text width="16" height="16" />
                                                        </div>
                                                        <div class="min-w-0 flex-1">
                                                            <div class="pl-permit-doc-title" x-text="doc.label"></div>
                                                            <div
                                                                class="pl-permit-doc-sub"
                                                                :class="{ 'is-missing': !doc.hasFile && !doc.isOptional && !doc.isInfoOnly }"
                                                                x-text="doc.subtitle"
                                                            ></div>
                                                        </div>
                                                    </div>

                                                    <div class="pl-permit-doc-actions">
                                                        <template x-if="doc.hasFile">
                                                            <div class="inline-flex flex-wrap items-center gap-2">
                                                                <button
                                                                    type="button"
                                                                    class="pl-doc-link"
                                                                    @click="previewEvidence(doc.label, doc.fileName)"
                                                                >
                                                                    View
                                                                </button>
                                                                <span class="text-[var(--ui-border-strong)]" aria-hidden="true">&middot;</span>
                                                                <button
                                                                    type="button"
                                                                    class="pl-doc-link is-muted"
                                                                    @click="previewEvidence(doc.label, doc.fileName)"
                                                                >
                                                                    Download
                                                                </button>
                                                                <span class="text-[var(--ui-border-strong)]" aria-hidden="true">&middot;</span>
                                                                <label class="pl-doc-link is-muted relative cursor-pointer">
                                                                    <span>Replace</span>
                                                                    <input
                                                                        type="file"
                                                                        accept=".pdf,.jpg,.jpeg,.png"
                                                                        class="sr-only"
                                                                        @change="handleRowQuickUpload($event, doc.reqKey)"
                                                                    >
                                                                </label>
                                                            </div>
                                                        </template>

                                                        <template x-if="!doc.hasFile">
                                                            <div class="inline-flex flex-wrap items-center gap-2">
                                                                <template x-if="doc.optionalizable && !doc.isOptional">
                                                                    <button
                                                                        type="button"
                                                                        class="pl-optional-btn"
                                                                        @click="toggleBpOptional(doc.reqKey)"
                                                                    >
                                                                        Optional
                                                                    </button>
                                                                </template>
                                                                <template x-if="doc.optionalizable && doc.isOptional">
                                                                    <button
                                                                        type="button"
                                                                        class="pl-restore-btn"
                                                                        @click="toggleBpOptional(doc.reqKey)"
                                                                    >
                                                                        Set Required
                                                                    </button>
                                                                </template>
                                                                <template x-if="!doc.isInfoOnly && !doc.isOptional">
                                                                    <label class="pl-doc-upload-trigger">
                                                                        <x-icons.upload width="13" height="13" aria-hidden="true" />
                                                                        <span>+ Upload File</span>
                                                                        <input
                                                                            type="file"
                                                                            accept=".pdf,.jpg,.jpeg,.png"
                                                                            @change="handleRowQuickUpload($event, doc.reqKey)"
                                                                        >
                                                                    </label>
                                                                </template>
                                                                <template x-if="doc.isInfoOnly && !doc.isOptional">
                                                                    <button
                                                                        type="button"
                                                                        class="pl-optional-btn"
                                                                        @click="openRequirementForm(doc.reqKey)"
                                                                    >
                                                                        Encode TIN
                                                                    </button>
                                                                </template>
                                                            </div>
                                                        </template>
                                                    </div>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <div class="pl-permits-empty" x-show="filteredApplicablePermits.length === 0" x-cloak>
                            <p class="m-0" x-show="applicablePermits.length === 0">No permits are marked applicable for this dealership.</p>
                            <p class="m-0" x-show="applicablePermits.length > 0">
                                No applicable permits match the current filter or search.
                                <button
                                    type="button"
                                    class="pl-restore-btn ml-1"
                                    @click="permitFilter = 'all'; permitSearch = ''"
                                >
                                    Reset filters
                                </button>
                            </p>
                        </div>
                    </div>

                    <div class="pl-permits-panel-footer">
                        <span class="pl-proto-num" x-text="`Showing ${filteredApplicablePermits.length} of ${applicablePermits.length} applicable permits for ${dealer.dealer_name}`"></span>
                        <button
                            type="button"
                            class="pl-restore-btn"
                            x-show="permitFilter !== 'all' || permitSearch.trim() !== ''"
                            @click="permitFilter = 'all'; permitSearch = ''"
                            x-cloak
                        >
                            Clear filters
                        </button>
                    </div>
                </section>
            </div>
        @else
        <x-ui.sticky-stepper
            class="permit-stepper"
            heading="Business Permit Requirements"
            :show-percentage="true"
            :steps="$steps"
            :initial-completion="0"
            :initial-completed-count="0"
            initial-active-id="prerequisites"
            aria-label="Business Permit compliance sections"
        >
            <x-slot:action>
                <x-ui.button type="button" size="sm" @click="saveAndContinue()" x-bind:disabled="!changedSectionKeys.length" disabled>
                    <x-slot:icon><x-icons.save width="16" height="16" /></x-slot:icon>
                    <span x-text="nextStep ? 'Save and Continue' : 'Save changes'">Save and Continue</span>
                </x-ui.button>
            </x-slot:action>
        </x-ui.sticky-stepper>

        <div class="dd-sections">
            {{-- Dealership Business Permit Header Panel --}}
            <x-ui.panel
                :title="$dealer['dealer_name']"
                :subtitle="'Business Permit Compliance · '.$dealer['company_name'].' · '.$dealer['reference_id']"
            >
                <x-slot:icon><x-icons.building-2 width="18" height="18" /></x-slot:icon>
            </x-ui.panel>

            {{-- Section 1: Prerequisites (DND Source Documents) --}}
            <x-ui.panel
                id="section-prerequisites"
                data-dd-section="prerequisites"
                @focusin="activeStepId = 'prerequisites'"
                @click="activeStepId = 'prerequisites'"
                disclosure="prerequisites"
                class="dd-section-anchor dd-section-panel"
                x-bind:class="sectionPanelClasses('prerequisites')"
                title="Prerequisites"
                title-id="prerequisites-heading"
            >
                <x-slot:icon>
                    <x-icons.file-text width="18" height="18" />
                </x-slot:icon>

                <x-slot:actions>
                    <span x-show="getStepStatus('prerequisites') === 'completed'" x-cloak>
                        <x-ui.badge variant="resolved" size="sm" :dot="true">Completed</x-ui.badge>
                    </span>
                    <span x-show="getStepStatus('prerequisites') === 'incomplete'" x-cloak>
                        <x-ui.badge variant="in-progress" size="sm" :dot="true">Needs Attention</x-ui.badge>
                    </span>
                    <span x-show="getStepStatus('prerequisites') !== 'completed' && getStepStatus('prerequisites') !== 'incomplete'" x-cloak>
                        <x-ui.badge variant="pending" size="sm" :dot="true">Pending</x-ui.badge>
                    </span>
                </x-slot:actions>

                <div class="dd-repo-list" role="list" aria-label="DND prerequisite documents">
                    <template x-for="doc in (dealer.dnd_documents || [])" :key="`prereq-${doc.key}`">
                        <div class="dd-repo-row" role="listitem">
                            <div class="dd-repo-row-main">
                                <span
                                    class="dd-repo-check"
                                    :class="doc.status !== 'Available' ? 'bg-[var(--ui-surface-subtle)] text-[var(--ui-ink-subtle)]' : ''"
                                    aria-hidden="true"
                                >
                                    <template x-if="doc.status === 'Available'">
                                        <x-icons.circle-check width="15" height="15" />
                                    </template>
                                    <template x-if="doc.status !== 'Available'">
                                        <x-icons.clock width="15" height="15" />
                                    </template>
                                </span>
                                <div style="min-width: 0;">
                                    <span class="dd-repo-title" x-text="doc.label"></span>
                                    <span
                                        class="dd-repo-sub"
                                        x-text="doc.status === 'Available'
                                            ? `Maintained by DND · ${doc.file_name || 'On file'}${doc.uploaded_at ? ` · Uploaded ${doc.uploaded_at}` : ''}`
                                            : 'Maintained by DND · Waiting for upload'"
                                    ></span>
                                </div>
                            </div>

                            <div class="dd-repo-row-actions">
                                <template x-if="doc.status === 'Available'">
                                    <button
                                        type="button"
                                        class="dd-view-pdf-btn"
                                        @click="previewDndDoc(doc)"
                                    >
                                        <x-icons.download width="13" height="13" />
                                        <span>View PDF</span>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </x-ui.panel>

            {{-- Sections 2 to 8: BFP, Sanitary, Building Inspection, DTI, Insurance, BIR, DENR --}}
            @foreach ($requirementSections as $section)
                @php
                    $multipleItems = count($section['items']) > 1;
                @endphp
                <x-ui.panel
                    id="section-{{ $section['id'] }}"
                    data-dd-section="{{ $section['id'] }}"
                    @focusin="activeStepId = '{{ $section['id'] }}'"
                    @click="activeStepId = '{{ $section['id'] }}'"
                    :disclosure="$section['id']"
                    class="dd-section-anchor dd-section-panel"
                    x-bind:class="sectionPanelClasses('{{ $section['id'] }}')"
                    :title="$multipleItems ? $section['title'] : $section['items'][0]['title']"
                    title-id="{{ $section['id'] }}-heading"
                >
                    <x-slot:icon>
                        @include('components.icons.'.$section['icon'], ['attributes' => new \Illuminate\View\ComponentAttributeBag(['width' => 18, 'height' => 18])])
                    </x-slot:icon>

                    <x-slot:actions>
                        <span x-show="getStepStatus('{{ $section['id'] }}') === 'completed'" x-cloak>
                            <x-ui.badge variant="resolved" size="sm" :dot="true">Completed</x-ui.badge>
                        </span>
                        <span x-show="getStepStatus('{{ $section['id'] }}') === 'incomplete'" x-cloak>
                            <x-ui.badge variant="in-progress" size="sm" :dot="true">Needs Attention</x-ui.badge>
                        </span>
                        <span x-show="getStepStatus('{{ $section['id'] }}') !== 'completed' && getStepStatus('{{ $section['id'] }}') !== 'incomplete'" x-cloak>
                            <x-ui.badge variant="pending" size="sm" :dot="true">Pending</x-ui.badge>
                        </span>
                    </x-slot:actions>

                    <div class="dd-parts-stack">
                        @foreach ($section['items'] as $item)
                            @php
                                $reqKey = $item['key'];
                                $requirement = $prototypeData['requirement_catalog'][$reqKey];
                                $numberId = 'permit-number-'.$reqKey;
                                $validityId = 'permit-validity-'.$reqKey;
                                $fileId = 'permit-document-'.$reqKey;
                            @endphp
                            <section class="dd-part" @if ($multipleItems) aria-label="{{ $item['title'] }}" @else aria-labelledby="{{ $section['id'] }}-heading" @endif>
                                <template x-if="inlineRequirements['{{ $reqKey }}']">
                                    <form
                                        class="grid gap-4"
                                        x-data="{ get draft() { return inlineRequirements['{{ $reqKey }}']; } }"
                                        @submit.prevent="saveAndContinue()"
                                    >
                                        <div class="dd-form-grid">
                                            <div class="ui-field">
                                                <label for="{{ $numberId }}" class="ui-field-label">
                                                    {{ $requirement['number_label'] ?? 'Reference / Permit Number' }}
                                                </label>
                                                <x-ui.input
                                                    :id="$numberId"
                                                    maxlength="120"
                                                    x-model="draft.number"
                                                    x-bind:aria-invalid="Boolean(draft.errors.number)"
                                                    aria-describedby="{{ $numberId }}-error"
                                                    @input="delete draft.errors.number"
                                                />
                                                <p id="{{ $numberId }}-error" class="ui-field-error" role="alert" x-show="draft.errors.number" x-text="draft.errors.number" x-cloak></p>
                                            </div>

                                            @if ($requirement['has_expiry'])
                                                <div class="ui-field">
                                                    <label for="{{ $validityId }}" class="ui-field-label">Validity / Expiry Date</label>
                                                    <x-ui.input
                                                        :id="$validityId"
                                                        type="date"
                                                        x-model="draft.validityDate"
                                                        x-bind:aria-invalid="Boolean(draft.errors.validityDate)"
                                                        aria-describedby="{{ $validityId }}-error"
                                                        @input="delete draft.errors.validityDate"
                                                    />
                                                    <p id="{{ $validityId }}-error" class="ui-field-error" role="alert" x-show="draft.errors.validityDate" x-text="draft.errors.validityDate" x-cloak></p>
                                                </div>
                                            @else
                                                <div class="ui-field">
                                                    <span class="ui-field-label">Validity</span>
                                                    <div class="ui-readonly">No expiry</div>
                                                </div>
                                            @endif

                                            @isset($item['document'])
                                                <x-ui.file-dropzone
                                                    class="permit-document-upload"
                                                    :id="$fileId"
                                                    :title="'Upload '.$item['document']"
                                                    model="draft.fileName"
                                                    accept=".pdf,.jpg,.jpeg,.png"
                                                    formats="PDF, JPG, PNG up to 10 MB"
                                                    :compact="true"
                                                    :on-preview="'previewSupportingDocument('.\Illuminate\Support\Js::from($reqKey).')'"
                                                    file-error="draft.errors.file"
                                                    on-change="handleReqFile($event, draft)"
                                                    :on-remove="'clearReqFile('.\Illuminate\Support\Js::from($fileId).', draft)'"
                                                >
                                                    <x-slot:icon>
                                                        <x-dynamic-component :component="'icons.'.($item['icon'] ?? $section['icon'])" width="20" height="20" />
                                                    </x-slot:icon>
                                                </x-ui.file-dropzone>
                                            @endisset
                                        </div>

                                        <p class="ui-field-error" role="alert" x-show="draft.generalError" x-text="draft.generalError" x-cloak></p>
                                        <div class="flex flex-wrap items-center justify-end gap-2">
                                            @if ($item['optionalizable'])
                                                <x-ui.button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    @click="toggleBpOptional('{{ $reqKey }}')"
                                                >
                                                    <span x-text="isBpOptional('{{ $reqKey }}') ? 'Set Required' : 'Mark Optional'"></span>
                                                </x-ui.button>
                                            @endif
                                            <x-ui.button type="button" variant="secondary" size="sm" @click="openRequirementForm('{{ $reqKey }}')">
                                                Requirement details
                                            </x-ui.button>
                                        </div>
                                    </form>
                                </template>
                            </section>
                        @endforeach
                    </div>
                </x-ui.panel>
            @endforeach
        </div>

        @endif
        @include('permits-licenses.prototype.dealer-compliance.partials.requirement-dialogs')

        <x-ui.dialog
            id="plSupportingDocumentPreviewDialog"
            size="xl"
            variant="info"
            class="dd-file-preview-dialog"
            aria-labelledby="plSupportingDocumentPreviewTitle"
            @close="clearSupportingDocumentPreview()"
        >
            <x-slot:icon><x-icons.eye width="19" height="19" /></x-slot:icon>
            <x-slot:header>
                <h2
                    id="plSupportingDocumentPreviewTitle"
                    class="ui-dialog-title dd-preview-header-filename"
                    x-text="supportingDocumentPreview?.name"
                >Supporting document preview</h2>
            </x-slot:header>

            <div class="dd-file-preview-stage">
                <template x-if="supportingDocumentPreview?.isPdf">
                    <iframe
                        :src="supportingDocumentPreview.url"
                        :title="supportingDocumentPreview.name"
                        class="dd-file-preview-frame"
                    ></iframe>
                </template>

                <template x-if="supportingDocumentPreview && !supportingDocumentPreview.isPdf">
                    <div class="dd-file-preview-image-wrap">
                        <img
                            :src="supportingDocumentPreview.url"
                            :alt="supportingDocumentPreview.name"
                            class="dd-file-preview-image"
                        >
                    </div>
                </template>
            </div>

            <x-slot:footer>
                <x-ui.button type="button" variant="secondary" data-dialog-close>Close</x-ui.button>
            </x-slot:footer>
        </x-ui.dialog>
    </div>
</x-app-layout>
