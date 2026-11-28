@php
    $protoConfig = [
        'dataset' => $prototypeData,
        'initialFilters' => $initialFilters,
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
        <h1 class="gateway-topbar-title">Company Documents</h1>
    </x-slot:topbar-header>

    <div
        class="pl-proto-page"
        x-data="plCompanyDocsIndex(@js($protoConfig))"
    >
        @include('permits-licenses.prototype.partials.prototype-shell')

        {{-- Filters & Scope Panel (No Create Company button Ã¢â‚¬â€ DND owns legal company registry) --}}
        <x-ui.panel
            title="Registered Legal Companies"
            subtitle="Maintain VAT Registration (2303), SEC Registration, and General Information Sheet (GIS) for authorized DND downloads. Companies are registered by DND."
            footer-class="ui-panel-footer-compact"
        >
            <x-slot:icon><x-icons.scroll-text width="17" height="17" /></x-slot:icon>
            <x-slot:actions>
                <div class="pl-proto-tabs" role="tablist" aria-label="Company registry scope">
                    <button
                        type="button"
                        role="tab"
                        class="pl-proto-tab"
                        :class="{ 'is-active': scope === 'active' }"
                        :aria-selected="scope === 'active'"
                        @click="setScope('active')"
                    >
                        <span>Active Companies</span>
                        <span class="pl-proto-tab-count" x-text="activeCount"></span>
                    </button>
                    <button
                        type="button"
                        role="tab"
                        class="pl-proto-tab"
                        :class="{ 'is-active': scope === 'archived' }"
                        :aria-selected="scope === 'archived'"
                        @click="setScope('archived')"
                    >
                        <span>Archived (Read-Only)</span>
                        <span class="pl-proto-tab-count" x-text="archivedCount"></span>
                    </button>
                </div>
            </x-slot:actions>

            <form @submit.prevent class="flex w-full flex-wrap items-end gap-3" aria-label="Filter company documents">
                <x-ui.field label="Search Companies" for="pl-co-search" class="min-w-0 flex-[1_1_16rem]">
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-[var(--ui-ink-subtle)]" aria-hidden="true">
                            <x-icons.search width="15" height="15" />
                        </span>
                        <x-ui.input
                            id="pl-co-search"
                            type="search"
                            x-model="search"
                            @input="page = 1"
                            placeholder="Legal company name, code, or address"
                            class="!pl-9"
                            x-bind:class="search.trim() !== '' ? 'ui-filter-control-active' : ''"
                        />
                    </div>
                </x-ui.field>

                <x-ui.field label="Document Type" for="pl-co-doc-type" class="min-w-0 flex-[1_1_13rem]">
                    <x-ui.select
                        id="pl-co-doc-type"
                        x-model="documentType"
                        @change="page = 1"
                        x-bind:class="documentType !== '' ? 'ui-filter-control-active' : ''"
                    >
                        <option value="">All corporate documents (3)</option>
                        <option value="vat_2303">VAT Registration (Form 2303)</option>
                        <option value="sec_registration">SEC Registration</option>
                        <option value="gis">General Information Sheet (GIS)</option>
                    </x-ui.select>
                </x-ui.field>

                <x-ui.field label="Requirement Status" for="pl-co-status" class="min-w-0 flex-[1_1_11rem]">
                    <x-ui.select
                        id="pl-co-status"
                        x-model="status"
                        @change="page = 1"
                        x-bind:class="status !== '' ? 'ui-filter-control-active' : ''"
                    >
                        <option value="">All statuses</option>
                        <option value="Pending">Pending</option>
                        <option value="Completed">Completed</option>
                    </x-ui.select>
                </x-ui.field>

                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.button type="button" variant="secondary" @click="resetFilters()" x-bind:disabled="!hasActiveFilters">
                        Reset
                    </x-ui.button>
                </div>
            </form>

            <x-slot:footer>
                <div class="flex w-full flex-wrap items-center justify-between gap-2 text-xs text-[var(--ui-ink-muted)]">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="pl-proto-num">
                            Showing <strong x-text="filteredCompanies.length"></strong> of <strong x-text="scopedCompanies.length"></strong>
                            <span x-text="scope === 'archived' ? 'archived companies' : 'active companies'"></span>
                        </span>
                        <template x-if="search.trim() !== ''">
                            <x-ui.badge variant="info" size="sm">
                                Search Ã‚Â· <span x-text="search.trim()"></span>
                            </x-ui.badge>
                        </template>
                        <template x-if="documentType !== ''">
                            <x-ui.badge variant="info" size="sm">
                                Type Ã‚Â· <span x-text="docTypes[documentType]?.short_label || documentType"></span>
                            </x-ui.badge>
                        </template>
                        <template x-if="status !== ''">
                            <x-ui.badge variant="info" size="sm">
                                Status Ã‚Â· <span x-text="status"></span>
                            </x-ui.badge>
                        </template>
                    </div>

                    <label class="inline-flex cursor-pointer items-center gap-1.5 text-[11.5px] font-semibold text-[var(--ui-ink-subtle)]">
                        <input type="checkbox" x-model="simulateEmptyRegistry" class="rounded border-slate-400">
                        <span>Preview empty registry state</span>
                    </label>
                </div>
            </x-slot:footer>
        </x-ui.panel>

        {{-- Responsive Company Documents Table --}}
        <x-ui.table caption="Registered legal companies and corporate document availability">
            <x-slot:toolbar>
                <div class="dd-table-header-bar">
                    <div class="dd-table-header-title-wrap">
                        <h2 class="dd-table-header-title" x-text="scope === 'archived' ? 'Archived Legal Companies (Read-Only)' : 'Company Document Repository'"></h2>
                        <span class="dd-table-count-pill pl-proto-num" x-text="`${filteredCompanies.length} ${filteredCompanies.length === 1 ? 'company' : 'companies'}`"></span>
                    </div>
                    <span class="text-xs text-[var(--ui-ink-subtle)]">
                        Master records owned by DND Ã‚Â· Corporate files shared read-only with DND
                    </span>
                </div>
            </x-slot:toolbar>

            <x-slot:head>
                <tr>
                    <th scope="col">Code</th>
                    <th scope="col">Legal Company &amp; Head Office</th>
                    <th scope="col">VAT 2303</th>
                    <th scope="col">SEC Reg</th>
                    <th scope="col">GIS</th>
                    <th scope="col">Overall</th>
                    <th scope="col" class="text-right">Action</th>
                </tr>
            </x-slot:head>

            <template x-for="company in paginatedCompanies" :key="company.key">
                <tr>
                    <td data-label="Code" class="whitespace-nowrap">
                        <span class="ui-table-ref" x-text="company.code"></span>
                        <div class="mt-1" x-show="!company.is_active" x-cloak>
                            <x-ui.badge variant="closed" size="sm">Archived</x-ui.badge>
                        </div>
                    </td>

                    <td data-label="Legal Company &amp; Head Office">
                        <div class="min-w-0 flex-1">
                            <div class="font-bold text-[var(--ui-ink-strong)]" x-text="company.legal_name"></div>
                            <div class="mt-0.5 text-xs text-[var(--ui-ink-muted)]" x-text="company.legal_address"></div>
                            <div class="mt-1 flex flex-wrap items-center justify-end gap-1.5 text-[11px] text-[var(--ui-ink-subtle)] sm:justify-start">
                                <span x-text="company.linked_dealers_count === 1 ? '1 linked dealership' : `${company.linked_dealers_count} linked dealerships`"></span>
                                <template x-if="companyHasUnavailableFile(company)">
                                    <x-ui.badge variant="danger" size="sm">File unavailable</x-ui.badge>
                                </template>
                            </div>
                        </div>
                    </td>

                    <td data-label="VAT 2303">
                        <div class="flex flex-col items-start gap-1">
                            <span
                                class="ui-badge ui-badge-sm"
                                :class="company.documents.vat_2303.status === 'Completed' ? 'ui-badge-resolved' : 'ui-badge-pending'"
                            >
                                <span class="ui-badge-dot" aria-hidden="true"></span>
                                <span x-text="company.documents.vat_2303.status"></span>
                            </span>
                            <span
                                class="text-[11px] text-[var(--ui-ink-subtle)] pl-proto-num"
                                x-show="company.documents.vat_2303.current_version > 0"
                                x-text="`v${company.documents.vat_2303.current_version}`"
                            ></span>
                        </div>
                    </td>

                    <td data-label="SEC Reg">
                        <div class="flex flex-col items-start gap-1">
                            <span
                                class="ui-badge ui-badge-sm"
                                :class="company.documents.sec_registration.status === 'Completed' ? 'ui-badge-resolved' : 'ui-badge-pending'"
                            >
                                <span class="ui-badge-dot" aria-hidden="true"></span>
                                <span x-text="company.documents.sec_registration.status"></span>
                            </span>
                            <span
                                class="text-[11px] font-semibold text-[var(--ui-crimson-600)]"
                                x-show="company.documents.sec_registration.status === 'Completed' && company.documents.sec_registration.file_available === false"
                            >File unavailable</span>
                            <span
                                class="text-[11px] text-[var(--ui-ink-subtle)] pl-proto-num"
                                x-show="company.documents.sec_registration.current_version > 0 && company.documents.sec_registration.file_available !== false"
                                x-text="`v${company.documents.sec_registration.current_version}`"
                            ></span>
                        </div>
                    </td>

                    <td data-label="GIS">
                        <div class="flex flex-col items-start gap-1">
                            <span
                                class="ui-badge ui-badge-sm"
                                :class="company.documents.gis.status === 'Completed' ? 'ui-badge-resolved' : 'ui-badge-pending'"
                            >
                                <span class="ui-badge-dot" aria-hidden="true"></span>
                                <span x-text="company.documents.gis.status"></span>
                            </span>
                            <span
                                class="text-[11px] text-[var(--ui-ink-subtle)] pl-proto-num"
                                x-show="company.documents.gis.current_version > 0"
                                x-text="`v${company.documents.gis.current_version}`"
                            ></span>
                        </div>
                    </td>

                    <td data-label="Overall">
                        <div class="flex flex-col items-start gap-1">
                            <span
                                class="ui-badge ui-badge-sm"
                                :class="companyCompletedCount(company) === 3 ? 'ui-badge-resolved' : 'ui-badge-in-progress'"
                                x-text="`${companyCompletedCount(company)}/3 Completed`"
                            ></span>
                        </div>
                    </td>

                    <td data-label="Action" class="text-right">
                        <a
                            :href="manageUrl(company)"
                            class="ui-btn ui-btn-sm"
                            :class="companyCompletedCount(company) < 3 && company.is_active ? 'ui-btn-primary' : 'ui-btn-secondary'"
                        >
                            <span class="ui-btn-label" x-text="company.is_active ? 'Manage Documents' : 'View Archive'"></span>
                        </a>
                    </td>
                </tr>
            </template>

            <x-slot:empty>
                <div x-show="filteredCompanies.length === 0" x-cloak class="py-4 text-center">
                    <template x-if="simulateEmptyRegistry">
                        <div>
                            <p class="font-bold text-[var(--ui-ink-strong)]">No legal companies registered yet.</p>
                            <p class="mt-1 text-xs text-[var(--ui-ink-muted)]">Legal company master records are created by DND in Dealer Development. Once registered, they appear here automatically.</p>
                        </div>
                    </template>
                    <template x-if="!simulateEmptyRegistry && scope === 'archived' && scopedCompanies.length === 0">
                        <div>
                            <p class="font-bold text-[var(--ui-ink-strong)]">No archived companies.</p>
                            <p class="mt-1 text-xs text-[var(--ui-ink-muted)]">Inactive companies moved to archive will remain accessible here in read-only mode.</p>
                        </div>
                    </template>
                    <template x-if="!simulateEmptyRegistry && scopedCompanies.length > 0">
                        <div>
                            <p class="font-bold text-[var(--ui-ink-strong)]">No companies match your current filters.</p>
                            <p class="mt-1 text-xs text-[var(--ui-ink-muted)]">Try clearing your search term or switching the status/document type filter.</p>
                            <div class="mt-3">
                                <x-ui.button type="button" variant="secondary" size="sm" @click="resetFilters()">Reset Filters</x-ui.button>
                            </div>
                        </div>
                    </template>
                </div>
            </x-slot:empty>

            <x-slot:pagination>
                <div class="pl-proto-pagination" x-show="filteredCompanies.length > 0">
                    <span class="pl-proto-num">
                        Page <strong x-text="Math.min(page, totalPages)"></strong> of <strong x-text="totalPages"></strong>
                    </span>
                    <div class="flex items-center gap-2">
                        <x-ui.button type="button" variant="secondary" size="sm" @click="page = Math.max(1, page - 1)" x-bind:disabled="page <= 1">
                            Previous
                        </x-ui.button>
                        <x-ui.button type="button" variant="secondary" size="sm" @click="page = Math.min(totalPages, page + 1)" x-bind:disabled="page >= totalPages">
                            Next
                        </x-ui.button>
                    </div>
                </div>
            </x-slot:pagination>
        </x-ui.table>
    </div>
</x-app-layout>
