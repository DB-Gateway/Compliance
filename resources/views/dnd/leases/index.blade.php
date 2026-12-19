<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header><h1 class="gateway-topbar-title">Leases</h1></x-slot:topbar-header>
    <div class="dd-index-page grid min-w-0 gap-4" style="grid-template-columns:minmax(0,1fr)">
        <x-ui.panel>
            <x-ui.filter-toolbar :action="route('dnd.dealer-development.leases.index')" :reset-url="route('dnd.dealer-development.leases.index')" submit-label="Apply" aria-label="Filter leases">
                <x-ui.filter-search id="lease-search" label="Search" :value="$filters['search']" icon="search" placeholder="Search address or dealer" />
                <x-ui.filter-select id="lease-dealer" name="dealer" label="Dealer" all-label="All dealers" icon="building-2" :options="$dealers" :value="$filters['dealer']" />
                <x-ui.filter-select id="lease-term" name="term" label="Lease Term" all-label="All terms" icon="calendar" :options="['under_1' => 'Under 1 year', '1_to_3' => '1 to under 3 years', '3_to_5' => '3 to under 5 years', '5_plus' => '5 years or more', 'undated' => 'Incomplete dates']" :value="$filters['term']" />
                <x-ui.filter-select id="lease-status" name="status" label="Lease Status" all-label="All statuses" icon="circle-dot" :options="array_combine(['Upcoming','Active','Expiring','Expired','Not available'], ['Upcoming','Active','Expiring','Expired','Not available'])" :value="$filters['status']" />
                <x-ui.filter-select id="lease-progress" name="progress" label="Lease Progress" all-label="All progress" icon="filter" :options="['Completed' => 'Completed', 'Pending' => 'Pending']" :value="$filters['progress']" />
            </x-ui.filter-toolbar>
        </x-ui.panel>
        <x-ui.table caption="Leases" class="workflow-activity dd-lease-directory">
            <x-slot:toolbar>
                <p class="shrink-0 text-xs font-medium text-[var(--ui-ink-subtle)]">
                    @if ($rows->hasPages())
                        Showing {{ $rows->firstItem() }}–{{ $rows->lastItem() }} of {{ number_format($rows->total()) }} leases
                    @else
                        Showing {{ number_format($rows->count()) }} of {{ number_format($rows->total()) }} leases
                    @endif
                </p>
            </x-slot:toolbar>
            <x-slot:head><tr><th>Dealer/s</th><th>Site Address</th><th>Lease Term</th><th>Lease Status</th><th>Lease Progress</th></tr></x-slot:head>
            @foreach ($rows as $row)
                <tr class="dd-clickable-row" tabindex="0" data-row-href="{{ route('dnd.dealer-development.leases.show', $row['id']) }}">
                    <td data-label="Dealer/s"><div class="dd-lease-directory-dealers">@foreach ($row['sites'] as $site)<div class="dd-dealer-cell"><a class="dd-dealer-name hover:underline" href="{{ route('dnd.dealer-development.leases.show', $row['id']) }}">{{ $site->operating_name }}</a></div>@endforeach</div></td>
                    <td data-label="Site Address" class="dd-lease-directory-address">{{ $row['address'] }}</td>
                    <td data-label="Lease Term"><div class="dd-lease-directory-term"><strong @class(['dd-lease-validity-expiring' => $row['status'] === 'Expiring', 'dd-lease-validity-expired' => $row['status'] === 'Expired'])>{{ $row['validity'] ?? '—' }}</strong>
                        @if ($row['start'] || $row['end'])
                            <span>{{ $row['start']?->format('M j, Y') ?? '—' }} – {{ $row['end']?->format('M j, Y') ?? '—' }}</span>
                        @endif
                    </div></td>
                    <td data-label="Lease Status">
                        @if ($row['status'] === 'Not available')
                            —
                        @else
                            <x-ui.badge :variant="match ($row['status']) { 'Active' => 'active', 'Expiring' => 'in-progress', 'Expired' => 'danger', 'Upcoming' => 'info', default => 'neutral' }" class="dd-directory-status-badge">{{ $row['status'] }}</x-ui.badge>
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
</x-app-layout>
