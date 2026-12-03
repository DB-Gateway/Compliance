<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">Dealer Compliance</h1>
    </x-slot:topbar-header>

    <div class="pl-proto-page">
        <x-ui.panel>
            <form method="GET" action="{{ route('permits-licenses.dealer-compliance.index') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6" aria-label="Filter dealer compliance records">
                <x-ui.filter-search id="pl-dc-search" label="Search Dealerships" :value="$filters['search']" placeholder="Dealer name, reference, company, or city" class="sm:col-span-2" />
                <x-ui.filter-select id="pl-dc-company" name="company" label="Company" all-label="All companies" :options="$companies" :value="$filters['company']" />
                <x-ui.filter-select id="pl-dc-brand" name="brand" label="Brand" all-label="All brands" :options="$brands->mapWithKeys(fn ($v) => [$v => $v])" :value="$filters['brand']" />
                <x-ui.filter-select id="pl-dc-region" name="region" label="Region" all-label="All regions" :options="$regions->mapWithKeys(fn ($v) => [$v => $v])" :value="$filters['region']" />
                <x-ui.filter-select id="pl-dc-class" name="classification" label="Classification" all-label="All classifications" :options="$classifications->mapWithKeys(fn ($v) => [$v => $v])" :value="$filters['classification']" />
                <x-ui.filter-select id="pl-dc-permit" name="permit_type" label="Permit Type" all-label="All permit types" :options="$permitTypes" :value="$filters['permit_type']" class="sm:col-span-2" />
                @if ($filters['queue'])
                    <input type="hidden" name="queue" value="{{ $filters['queue'] }}">
                @endif
                <div class="flex flex-wrap items-end gap-2 sm:col-span-2 lg:col-span-4">
                    <x-ui.button type="submit">Apply filters</x-ui.button>
                    <x-ui.button :href="route('permits-licenses.dealer-compliance.index')" variant="secondary">Reset Filters</x-ui.button>
                    <span class="self-end text-xs text-[var(--ui-ink-muted)]">Showing {{ $rows->count() }} of {{ $total }} dealerships</span>
                </div>
            </form>
        </x-ui.panel>

        <x-ui.table caption="Dealership compliance status directory">
            <x-slot:toolbar>
                <div class="dd-table-header-bar">
                    <div class="dd-table-header-title-wrap">
                        <h2 class="dd-table-header-title">In-Scope Dealerships</h2>
                        <span class="dd-table-count-pill pl-proto-num">{{ $rows->count() }} {{ Str::plural('dealership', $rows->count()) }}</span>
                    </div>
                </div>
            </x-slot:toolbar>
            <x-slot:head>
                <tr>
                    <th scope="col">Dealership &amp; Ref</th>
                    <th scope="col">Prerequisites</th>
                    <th scope="col">Validity &amp; Attention</th>
                    <th scope="col" class="text-right">Action</th>
                </tr>
            </x-slot:head>
            @foreach ($rows as $row)
                @php
                    $site = $row['site'];
                    $evaluation = $row['evaluation'];
                    $url = route('permits-licenses.sites.show', $site);
                @endphp
                <tr class="cursor-pointer" data-row-href="{{ $url }}">
                    <td data-label="Dealership &amp; Ref">
                        <div class="font-bold text-[var(--ui-ink-strong)]">{{ $site->operating_name }}</div>
                        <span class="ui-table-ref">{{ $site->dealerApplication->reference_code }}</span>
                        <span class="text-xs text-[var(--ui-ink-muted)]">{{ $site->company?->legal_name ?? 'Company not yet selected' }}</span>
                    </td>
                    <td data-label="Prerequisites">
                        <x-ui.badge :variant="$evaluation['ready_for_business_permit'] ? 'success' : 'in-progress'" size="sm">{{ $evaluation['resolved_count'] }}/{{ $evaluation['total_count'] }} resolved</x-ui.badge>
                    </td>
                    <td data-label="Validity &amp; Attention">
                        @if ($row['expired'])
                            <x-ui.badge variant="danger" size="sm">{{ $row['expired'] }} expired</x-ui.badge>
                        @endif
                        @if ($row['expiring'])
                            <x-ui.badge variant="in-progress" size="sm">{{ $row['expiring'] }} expiring</x-ui.badge>
                        @endif
                        @if ($evaluation['address_pending_count'])
                            <x-ui.badge variant="info" size="sm">{{ $evaluation['address_pending_count'] }} pending address review</x-ui.badge>
                        @elseif (! $row['expired'] && ! $row['expiring'])
                            <span class="text-xs text-[var(--ui-ink-muted)]">No expiry or address alerts</span>
                        @endif
                    </td>
                    <td data-label="Action" class="text-right">
                        <x-ui.button :href="$url" variant="secondary" size="sm">View permits</x-ui.button>
                    </td>
                </tr>
            @endforeach
            @if ($rows->isEmpty())
                <x-slot:empty>
                    {{ $total ? 'No dealerships match your current filters.' : 'No dealers have been created in Dealer Development yet.' }}
                </x-slot:empty>
            @endif
        </x-ui.table>
    </div>
</x-app-layout>
