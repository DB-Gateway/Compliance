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
        <h1 class="gateway-topbar-title">Dealer Compliance</h1>
    </x-slot:topbar-header>

    <div
        class="pl-proto-page"
        x-data="plDealerComplianceIndex(@js($protoConfig))"
    >
        @include('permits-licenses.prototype.partials.prototype-shell')

        {{-- Filters Panel (No Create Dealer button Ã¢â‚¬â€ DND owns dealership master records) --}}
        <x-ui.panel
            title="Dealership Compliance Directory"
            subtitle="Locate authorized dealerships across all areas, inspect applicable permit obligations, and resolve expiring or pending requirements. Master records are maintained by DND."
            footer-class="ui-panel-footer-compact"
        >
            <x-slot:icon><x-icons.shield width="17" height="17" /></x-slot:icon>
            <x-slot:actions>
                <div class="pl-proto-tabs" role="tablist" aria-label="Compliance status queues">
                    <button type="button" role="tab" class="pl-proto-tab" :class="{ 'is-active': queue === 'all' }" :aria-selected="queue === 'all'" @click="setQueue('all')">
                        <span>All</span>
                        <span class="pl-proto-tab-count" x-text="queueCounts.all"></span>
                    </button>
                    <button type="button" role="tab" class="pl-proto-tab" :class="{ 'is-active': queue === 'pending' }" :aria-selected="queue === 'pending'" @click="setQueue('pending')">
                        <span>Pending</span>
                        <span class="pl-proto-tab-count" x-text="queueCounts.pending"></span>
                    </button>
                    <button type="button" role="tab" class="pl-proto-tab" :class="{ 'is-active': queue === 'expiring' }" :aria-selected="queue === 'expiring'" @click="setQueue('expiring')">
                        <span>Expiring</span>
                        <span class="pl-proto-tab-count" x-text="queueCounts.expiring"></span>
                    </button>
                    <button type="button" role="tab" class="pl-proto-tab" :class="{ 'is-active': queue === 'expired' }" :aria-selected="queue === 'expired'" @click="setQueue('expired')">
                        <span>Expired</span>
                        <span class="pl-proto-tab-count" x-text="queueCounts.expired"></span>
                    </button>
                </div>
            </x-slot:actions>

            <form @submit.prevent class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6" aria-label="Filter dealer compliance records">
                <x-ui.field label="Search Dealerships" for="pl-dc-search" class="sm:col-span-2">
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-[var(--ui-ink-subtle)]" aria-hidden="true">
                            <x-icons.search width="15" height="15" />
                        </span>
                        <x-ui.input
                            id="pl-dc-search"
                            type="search"
                            x-model="search"
                            placeholder="Dealer name, facility ref, company, or city"
                            class="!pl-9"
                            x-bind:class="search.trim() !== '' ? 'ui-filter-control-active' : ''"
                        />
                    </div>
                </x-ui.field>

                <x-ui.field label="Company" for="pl-dc-company">
                    <x-ui.select id="pl-dc-company" x-model="company" x-bind:class="company !== '' ? 'ui-filter-control-active' : ''">
                        <option value="">All companies</option>
                        <template x-for="c in companyOptions" :key="c.key">
                            <option :value="c.key" x-text="c.legal_name"></option>
                        </template>
                    </x-ui.select>
                </x-ui.field>

                <x-ui.field label="Brand" for="pl-dc-brand">
                    <x-ui.select id="pl-dc-brand" x-model="brand" x-bind:class="brand !== '' ? 'ui-filter-control-active' : ''">
                        <option value="">All brands</option>
                        @foreach ($prototypeData['filter_options']['brands'] as $b)
                            <option value="{{ $b }}">{{ $b }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>

                <x-ui.field label="Region" for="pl-dc-region">
                    <x-ui.select id="pl-dc-region" x-model="region" x-bind:class="region !== '' ? 'ui-filter-control-active' : ''">
                        <option value="">All regions</option>
                        @foreach ($prototypeData['filter_options']['regions'] as $r)
                            <option value="{{ $r }}">{{ $r }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>

                <x-ui.field label="Classification" for="pl-dc-class">
                    <x-ui.select id="pl-dc-class" x-model="classification" x-bind:class="classification !== '' ? 'ui-filter-control-active' : ''">
                        <option value="">All classifications</option>
                        @foreach ($prototypeData['filter_options']['classifications'] as $cl)
                            <option value="{{ $cl }}">{{ $cl }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>

                <x-ui.field label="Permit Type" for="pl-dc-permit" class="sm:col-span-2">
                    <x-ui.select id="pl-dc-permit" x-model="permitType" x-bind:class="permitType !== '' ? 'ui-filter-control-active' : ''">
                        <option value="">All permit types</option>
                        @foreach ($prototypeData['filter_options']['permit_types'] as $pKey => $pLabel)
                            <option value="{{ $pKey }}">{{ $pLabel }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>

                <div class="flex items-end gap-2 sm:col-span-2 lg:col-span-4">
                    <x-ui.button type="button" variant="secondary" @click="resetFilters()" x-bind:disabled="!hasActiveFilters">
                        Reset Filters
                    </x-ui.button>
                    <span class="text-xs text-[var(--ui-ink-subtle)] pl-proto-num">
                        Showing <strong x-text="filteredDealers.length"></strong> of <strong x-text="enrichedDealers.length"></strong> dealerships (actionable records first)
                    </span>
                </div>
            </form>
        </x-ui.panel>

        {{-- Responsive Dealer Compliance Table --}}
        <x-ui.table caption="Dealership compliance status directory">
            <x-slot:toolbar>
                <div class="dd-table-header-bar">
                    <div class="dd-table-header-title-wrap">
                        <h2 class="dd-table-header-title">In-Scope Dealerships</h2>
                        <span class="dd-table-count-pill pl-proto-num" x-text="`${filteredDealers.length} ${filteredDealers.length === 1 ? 'dealership' : 'dealerships'}`"></span>
                    </div>
                    <span class="text-xs text-[var(--ui-ink-subtle)]">
                        Expiring and expired counts shown independently Ã‚Â· Unknown applicability flagged explicitly
                    </span>
                </div>
            </x-slot:toolbar>

            <x-slot:head>
                <tr>
                    <th scope="col">Dealership &amp; Ref</th>
                    <th scope="col">Owned Requirements</th>
                    <th scope="col">Validity &amp; Attention</th>
                    <th scope="col" class="text-right">Action</th>
                </tr>
            </x-slot:head>

            <template x-for="dealer in filteredDealers" :key="dealer.key">
                <tr>
                    <td data-label="Dealership &amp; Ref">
                        <div class="min-w-0 flex-1">
                            <div class="font-bold text-[var(--ui-ink-strong)]" x-text="dealer.dealer_name"></div>
                            <div class="mt-0.5 flex flex-wrap items-center justify-end gap-1.5 text-xs text-[var(--ui-ink-muted)] sm:justify-start">
                                <span class="ui-table-ref" x-text="dealer.reference_id"></span>
                                <span>&middot;</span>
                                <span x-text="dealer.brand"></span>
                            </div>
                        </div>
                    </td>

                    <td data-label="Owned Requirements">
                        <div class="flex flex-col items-start gap-1">
                            <span
                                class="ui-badge ui-badge-sm pl-proto-num"
                                :class="dealer.metrics.applicableTotal > 0 && dealer.metrics.applicableCompleted === dealer.metrics.applicableTotal && dealer.metrics.undeterminedCount === 0 ? 'ui-badge-resolved' : 'ui-badge-pending'"
                                x-text="dealer.metrics.applicableTotal > 0 ? `${dealer.metrics.applicableCompleted}/${dealer.metrics.applicableTotal} Completed` : 'Not assessed'"
                            ></span>
                            <template x-if="dealer.metrics.undeterminedCount > 0">
                                <span class="text-[11px] font-semibold text-[var(--ui-status-current)] pl-proto-num" x-text="`${dealer.metrics.undeterminedCount} need applicability check`"></span>
                            </template>
                            <template x-if="dealer.metrics.missingDndCount > 0">
                                <span class="text-[11px] text-[var(--ui-ink-subtle)] pl-proto-num" x-text="`${dealer.metrics.missingDndCount} Waiting for DND`"></span>
                            </template>
                        </div>
                    </td>

                    <td data-label="Validity &amp; Attention">
                        <div class="flex flex-wrap gap-1">
                            <template x-if="dealer.metrics.expiredCount > 0">
                                <span class="ui-badge ui-badge-denied ui-badge-sm pl-proto-num" x-text="`${dealer.metrics.expiredCount} Expired`"></span>
                            </template>
                            <template x-if="dealer.metrics.expiringCount > 0">
                                <span class="ui-badge ui-badge-in-progress ui-badge-sm pl-proto-num" x-text="`${dealer.metrics.expiringCount} Expiring`"></span>
                            </template>
                            <template x-if="dealer.business_permit_package?.address_status === 'Mismatch'">
                                <span class="ui-badge ui-badge-in-progress ui-badge-sm">Addr Mismatch</span>
                            </template>
                            <template x-if="dealer.requirements?.business_permit?.status === 'Completed' && dealer.requirements?.business_permit_ctc?.status !== 'Completed'">
                                <span class="ui-badge ui-badge-info ui-badge-sm">CTC Pending</span>
                            </template>
                            <template x-if="dealer.metrics.expiredCount === 0 && dealer.metrics.expiringCount === 0 && dealer.metrics.pendingCount === 0">
                                <span class="ui-badge ui-badge-resolved ui-badge-sm">No Urgent Alerts</span>
                            </template>
                        </div>
                    </td>

                    <td data-label="Action" class="text-right">
                        <a
                            :href="detailUrl(dealer)"
                            class="ui-btn ui-btn-sm"
                            :class="dealer.metrics.expiredCount > 0 ? 'ui-btn-primary' : 'ui-btn-secondary'"
                        >
                            <span class="ui-btn-label">View Compliance</span>
                        </a>
                    </td>
                </tr>
            </template>

            <x-slot:empty>
                <div x-show="filteredDealers.length === 0" x-cloak class="py-4 text-center">
                    <p class="font-bold text-[var(--ui-ink-strong)]">No dealerships match your current filters.</p>
                    <p class="mt-1 text-xs text-[var(--ui-ink-muted)]">Adjust your search query or reset filters to see all authorized dealerships.</p>
                    <div class="mt-3">
                        <x-ui.button type="button" variant="secondary" size="sm" @click="resetFilters()">Reset Filters</x-ui.button>
                    </div>
                </div>
            </x-slot:empty>
        </x-ui.table>
    </div>
</x-app-layout>
