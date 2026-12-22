@php
    $windowValue = $initialFilters['window'] === 'all' ? '' : $initialFilters['window'];
    $statusValue = $initialFilters['renewal_status'] === 'all' ? '' : $initialFilters['renewal_status'];

    $windowOptions = [
        'expired' => 'Expired',
        '0_30' => '0â€“30 days',
        '31_90' => '31â€“90 days',
        '91_180' => '91â€“185 days',
    ];

    $permitTypeOptions = collect($prototypeData['requirement_catalog'] ?? [])
        ->filter(fn (array $meta): bool => ! empty($meta['has_expiry']))
        ->mapWithKeys(fn (array $meta, string $key): array => [$key => $meta['label']])
        ->all();

    $regions = $prototypeData['filter_options']['regions'] ?? [];
    $regionOptions = array_combine($regions, $regions) ?: [];

    $statusOptions = [
        'open' => 'Pending',
        'not_started' => 'Not started',
        'completed' => 'Completed',
    ];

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
        <h1 class="gateway-topbar-title">Renewals</h1>
    </x-slot:topbar-header>

    @fragment('filter-renewals')
    <div
        class="pl-proto-page"
        data-filter-region="permits-renewals-list"
        x-data="plRenewalsIndex(@js($protoConfig))"
    >
        {{-- Filters Panel --}}
        <x-ui.panel title="Renewal Candidates & Active Drafts">
            <x-ui.filter-toolbar
                :action="route('permits-licenses.renewals.index')"
                :reset-url="route('permits-licenses.renewals.index')"
                submit-label="Apply"
                aria-label="Filter renewals"
                class="[&_.ui-field-label]:sr-only"
            >
                <x-ui.filter-search
                    id="pl-rnw-search"
                    label="Search"
                    :value="$initialFilters['search']"
                    icon="search"
                    :class="$initialFilters['search'] !== '' ? 'ui-filter-control-active' : null"
                    placeholder="Dealer or permit"
                />

                <x-ui.filter-select
                    id="pl-rnw-type"
                    name="permit_type"
                    label="Permit"
                    all-label="All permits"
                    :options="$permitTypeOptions"
                    :value="$initialFilters['permit_type']"
                    :highlighted="$initialFilters['permit_type'] !== ''"
                    icon="file-text"
                />

                <x-ui.filter-select
                    id="pl-rnw-region"
                    name="region"
                    label="Region"
                    all-label="All regions"
                    :options="$regionOptions"
                    :value="$initialFilters['region']"
                    :highlighted="$initialFilters['region'] !== ''"
                    icon="map-pin"
                />

                <x-ui.filter-select
                    id="pl-rnw-window"
                    name="window"
                    label="Validity"
                    all-label="Any expiry"
                    :options="$windowOptions"
                    :value="$windowValue"
                    :highlighted="$windowValue !== ''"
                    icon="clock"
                />

                <x-ui.filter-select
                    id="pl-rnw-status"
                    name="renewal_status"
                    label="Status"
                    all-label="All statuses"
                    :options="$statusOptions"
                    :value="$statusValue"
                    :highlighted="$statusValue !== ''"
                    icon="filter"
                />
            </x-ui.filter-toolbar>
        </x-ui.panel>

        {{-- Responsive Renewals Table --}}
        <x-ui.table caption="Permits renewal queue">
            <x-slot:head>
                <tr>
                    <th scope="col">Dealership</th>
                    <th scope="col">Permit</th>
                    <th scope="col">Validity</th>
                    <th scope="col">Expiry Date</th>
                    <th scope="col">Status</th>
                </tr>
            </x-slot:head>

            <template x-for="row in filteredCandidates" :key="row.id">
                <tr class="cursor-pointer" :data-row-href="manageUrl(row)">
                    <td data-label="Dealership">
                        <div class="min-w-0 flex-1">
                            <div class="font-bold text-[var(--ui-ink-strong)]" x-text="row.dealer_name"></div>
                            <div class="text-xs text-[var(--ui-ink-muted)]" x-text="row.region"></div>
                        </div>
                    </td>

                    <td data-label="Permit">
                        <a
                            :href="manageUrl(row)"
                            class="font-semibold text-[var(--ui-ink-strong)] underline underline-offset-2"
                            :aria-label="`${row.permit_label} renewal for ${row.dealer_name}`"
                            x-text="row.permit_label"
                        ></a>
                    </td>

                    <td data-label="Validity">
                        <span
                            class="ui-badge ui-badge-sm pl-proto-num"
                            :class="{
                                'ui-badge-denied': row.validity.badgeVariant === 'danger',
                                'ui-badge-in-progress': row.validity.badgeVariant === 'in-progress',
                                'ui-badge-resolved': row.validity.badgeVariant === 'resolved',
                                'ui-badge-neutral': row.validity.badgeVariant === 'neutral',
                            }"
                            x-text="row.validity.label"
                        ></span>
                    </td>

                    <td data-label="Expiry Date">
                        <span class="text-xs font-semibold text-[var(--ui-ink)]" x-text="formatDate(row.validity_date)"></span>
                    </td>

                    <td data-label="Status">
                        <span
                            class="ui-badge ui-badge-sm"
                            :class="row.renewal_status === 'Completed' ? 'ui-badge-resolved' : (row.renewal_status === 'Pending' ? 'ui-badge-info' : 'ui-badge-pending')"
                        >
                            <span class="ui-badge-dot" aria-hidden="true"></span>
                            <span x-text="row.renewal_status"></span>
                        </span>
                    </td>
                </tr>
            </template>

            <x-slot:empty>
                <div x-show="filteredCandidates.length === 0" x-cloak class="py-4 text-center">
                    <p class="font-bold text-[var(--ui-ink-strong)]">No renewal items match the current filters.</p>
                    <p class="mt-1 text-xs text-[var(--ui-ink-muted)]">Try adjusting or resetting your filters.</p>
                    <div class="mt-3">
                        <x-ui.button :href="route('permits-licenses.renewals.index')" variant="secondary" size="sm">Reset Filters</x-ui.button>
                    </div>
                </div>
            </x-slot:empty>
        </x-ui.table>
    </div>
    @endfragment
</x-app-layout>
