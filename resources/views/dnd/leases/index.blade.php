<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header><h1 class="gateway-topbar-title">Lease Directory</h1></x-slot:topbar-header>
    @fragment('filter-leases')
    <div data-filter-region="leases" class="dd-index-page grid min-w-0 gap-4" style="grid-template-columns:minmax(0,1fr)">
        <x-ui.panel>
            <x-ui.filter-toolbar :action="route('dnd.dealer-development.leases.index')" :reset-url="route('dnd.dealer-development.leases.index')" submit-label="Apply" aria-label="Filter leases">
                <x-ui.filter-search id="lease-search" label="Address or dealer" :value="$filters['search']" icon="search" placeholder="Search" />
                <x-ui.filter-select id="lease-dealer" name="dealer" label="Dealer" all-label="All" icon="building-2" :options="$dealers" :value="$filters['dealer']" />
                <x-ui.filter-select id="lease-term" name="term" label="Lease Term" all-label="All" icon="calendar" :options="['under_1' => 'Under 1 year', '1_to_3' => '1 to under 3 years', '3_to_5' => '3 to under 5 years', '5_plus' => '5 years or more', 'undated' => 'Incomplete dates']" :value="$filters['term']" />
                <x-ui.filter-select id="lease-status" name="status" label="Lease Status" all-label="All" icon="circle-dot" :options="collect(\App\Services\Dnd\LeaseDirectory::FILTER_STATUSES)->keyBy(fn ($status) => $status)->all()" :value="$filters['status']" />
                <x-ui.filter-select id="lease-progress" name="progress" label="Lease Progress" all-label="All" icon="filter" :options="['Completed' => 'Completed', 'Pending' => 'Pending']" :value="$filters['progress']" />
            </x-ui.filter-toolbar>
        </x-ui.panel>
        <x-ui.table caption="Lease Directory" class="workflow-activity dd-lease-directory">
            <x-slot:toolbar>
                <p class="shrink-0 text-xs font-medium text-[var(--ui-ink-subtle)]">
                    @if ($rows->hasPages())
                        Showing {{ $rows->firstItem() }}–{{ $rows->lastItem() }} of {{ number_format($rows->total()) }} leases
                    @else
                        Showing {{ number_format($rows->count()) }} of {{ number_format($rows->total()) }} leases
                    @endif
                </p>
            </x-slot:toolbar>
            <x-slot:head>
                <tr>
                    <th class="dd-lease-dealer-column">Dealer/s</th>
                    <th class="dd-lease-address-column">Site Address</th>
                    <th class="dd-lease-term-column">Lease Term</th>
                    <th class="dd-lease-amount-column">Current Monthly Lease</th>
                    <th class="dd-lease-amount-column">Cumulative Lease Amount</th>
                    <th class="dd-lease-status-column">Lease Status</th>
                    <th>Lease Progress</th>
                </tr>
            </x-slot:head>
            @foreach ($rows as $row)
                <tr class="dd-clickable-row" tabindex="0" data-row-href="{{ route('dnd.dealer-development.leases.show', $row['id']) }}">
                    <td data-label="Dealer/s"><div class="dd-lease-directory-dealers">@foreach ($row['sites'] as $site)<div class="dd-dealer-cell"><a class="dd-dealer-name hover:underline" href="{{ route('dnd.dealer-development.leases.show', $row['id']) }}">{{ $site->operating_name }}</a></div>@endforeach</div></td>
                    <td data-label="Site Address" class="dd-lease-directory-address">
                        {{ $row['address'] }}
                        <span class="dd-lease-directory-detail">{{ $row['hub'] ?: 'Hub not recorded' }}</span>
                    </td>
                    <td data-label="Lease Term"><div class="dd-lease-directory-term"><strong @class(['dd-lease-validity-expiring' => $row['status'] === 'Expiring', 'dd-lease-validity-expired' => $row['status'] === 'Expired'])>{{ $row['validity'] ?? '—' }}</strong>
                        @if ($row['start'] || $row['end'])
                            <span>{{ $row['start']?->format('M j, Y') ?? '—' }} – {{ $row['end']?->format('M j, Y') ?? '—' }}</span>
                            <span class="dd-lease-directory-detail">{{ $row['term_type'] }}</span>
                        @endif
                    </div></td>
                    <td data-label="Current Monthly Lease" class="dd-lease-amount">{{ $row['current_rent'] !== null ? '₱'.number_format($row['current_rent'], 2) : '—' }}</td>
                    <td data-label="Cumulative Lease Amount" class="dd-lease-amount">{{ $row['cumulative_rent'] !== null ? '₱'.number_format($row['cumulative_rent'], 2) : '—' }}</td>
                    <td data-label="Lease Status" class="dd-lease-status-column">
                        @if ($row['status'] === 'Not available')
                            —
                        @else
                            <x-ui.badge :variant="match ($row['status']) { 'Active' => 'active', 'Expiring' => 'in-progress', 'Expired' => 'danger', default => 'neutral' }" class="dd-directory-status-badge">{{ $row['status'] }}</x-ui.badge>
                        @endif
                    </td>
                    <td data-label="Lease Progress" class="dd-lease-directory-progress"><x-ui.branch-progress :progress="$row['progress']" label="Lease progress" /></td>
                </tr>
            @endforeach
            @if ($rows->isEmpty())
                <x-slot:empty>No leases match your filters.</x-slot:empty>
            @endif
            @if ($rows->hasPages())
                <x-slot:pagination>{{ $rows->links() }}</x-slot:pagination>
            @endif
        </x-ui.table>
    </div>
    @endfragment
</x-app-layout>
