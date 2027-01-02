@php
    $emptyMessages = [
        'all' => 'No leases recorded yet.',
        'active' => 'No active leases.',
        '3m' => 'No leases ending within 3 months.',
        '6m' => 'No leases ending within 6 months.',
        '12m' => 'No leases ending within 12 months.',
        'expired' => 'No expired leases.',
    ];
    $expiringOptions = [
        '3m' => '≤ 3 months',
        '6m' => '≤ 6 months',
        '12m' => '≤ 12 months',
    ];
    $leaseRowsMeta = collect($leaseSummary['rows'])->map(fn (array $row) => [
        'id' => $row['id'],
        'title' => $row['title'],
        'windows' => $row['windows'],
        'current_cumulative' => $row['current_cumulative_value'],
        'all_terms_cumulative' => $row['all_terms_cumulative_value'],
        'current_rent' => $row['current_rent_value'],
        'end_ts' => $row['end_timestamp'],
    ])->values()->all();
@endphp

<aside class="ui-panel dnd-leases-card" aria-labelledby="dnd-leases-card-title"
    x-data="{
        termMode: 'current',
        filterWindow: 'all',
        expiringOpen: false,
        sortDir: 'desc',
        page: 1,
        perPage: 5,
        rows: @js($leaseRowsMeta),
        buckets: @js($leaseSummary['buckets']),
        emptyMessages: @js($emptyMessages),
        expiringShort: { '3m': '≤ 3m', '6m': '≤ 6m', '12m': '≤ 12m' },
        get isExpiringFilter() {
            return ['3m', '6m', '12m'].includes(this.filterWindow);
        },
        get expiringLabel() {
            return this.isExpiringFilter ? this.expiringShort[this.filterWindow] : 'Expiring';
        },
        get expiringCount() {
            return this.isExpiringFilter ? this.buckets[this.filterWindow] : this.buckets['6m'];
        },
        get filteredRows() {
            const list = this.rows.filter((row) => row.windows.includes(this.filterWindow));
            const dir = this.sortDir === 'asc' ? 1 : -1;
            return [...list].sort((a, b) => {
                const aDated = a.end_ts !== null;
                const bDated = b.end_ts !== null;
                if (aDated !== bDated) return aDated ? -1 : 1;
                if ((a.end_ts ?? 0) !== (b.end_ts ?? 0)) return ((a.end_ts ?? 0) - (b.end_ts ?? 0)) * dir;
                const ar = a.current_rent ?? -1;
                const br = b.current_rent ?? -1;
                if (ar !== br) return br - ar;
                return a.title.localeCompare(b.title);
            });
        },
        get totalCurrentMonthly() {
            return this.filteredRows.reduce((sum, row) => sum + (row.current_rent ?? 0), 0);
        },
        get totalCumulativeMonthly() {
            const key = this.termMode === 'all' ? 'all_terms_cumulative' : 'current_cumulative';
            return this.filteredRows.reduce((sum, row) => sum + (row[key] ?? 0), 0);
        },
        formatCompactPeso(amount) {
            const abs = Math.abs(amount);
            const sign = amount < 0 ? '-' : '';
            if (abs >= 999500) {
                const scaled = (abs / 1000000).toFixed(2).replace(/\.?0+$/, '');
                return `${sign}₱${scaled}M`;
            }
            if (abs >= 1000) {
                return `${sign}₱${Math.round(abs / 1000).toLocaleString('en-US')}K`;
            }
            return `${sign}₱${Math.round(abs).toLocaleString('en-US')}`;
        },
        formatExactPeso(amount) {
            return `₱${Math.round(amount).toLocaleString('en-US')}`;
        },
        get totalPages() {
            return Math.max(1, Math.ceil(this.filteredRows.length / this.perPage));
        },
        get pagedIds() {
            const safePage = Math.min(this.page, this.totalPages);
            const start = (safePage - 1) * this.perPage;
            return this.filteredRows.slice(start, start + this.perPage).map((row) => row.id);
        },
        rowOrder(id) {
            const index = this.pagedIds.indexOf(id);
            return index === -1 ? 999 : index;
        },
        isVisible(id) {
            return this.pagedIds.includes(id);
        },
        isLastVisible(id) {
            const ids = this.pagedIds;
            return ids.length > 0 && ids[ids.length - 1] === id;
        },
        toggleFilter(key) {
            this.expiringOpen = false;
            this.filterWindow = this.filterWindow === key ? 'all' : key;
            this.page = 1;
        },
        selectExpiring(key) {
            this.filterWindow = this.filterWindow === key ? 'all' : key;
            this.expiringOpen = false;
            this.page = 1;
        },
        clearFilter() {
            this.expiringOpen = false;
            this.filterWindow = 'all';
            this.page = 1;
        },
        toggleSort() {
            this.sortDir = this.sortDir === 'desc' ? 'asc' : 'desc';
            this.page = 1;
        },
        pageRangeLabel() {
            const total = this.filteredRows.length;
            if (!total) return '';
            const safePage = Math.min(this.page, this.totalPages);
            const start = (safePage - 1) * this.perPage + 1;
            const end = Math.min(safePage * this.perPage, total);
            return `${start}–${end} of ${total}`;
        },
    }">
    <div class="dnd-leases-header">
        <h2 id="dnd-leases-card-title" class="dnd-leases-title">Lease</h2>
    </div>

    <div class="dnd-leases-metrics">
        <div class="dnd-leases-metric">
            <p class="dnd-leases-metric-label">Current monthly lease</p>
            <p class="dnd-leases-metric-value"
                title="{{ $leaseSummary['monthly_active_formatted'] }}"
                :title="formatExactPeso(totalCurrentMonthly)"
                x-text="formatCompactPeso(totalCurrentMonthly)">{{ $leaseSummary['monthly_active_compact'] }}</p>
        </div>
        <div class="dnd-leases-metric">
            <p class="dnd-leases-metric-label">Cumulative Lease</p>
            <p class="dnd-leases-metric-value"
                title="{{ $leaseSummary['current_cumulative_formatted'] }}"
                :title="formatExactPeso(totalCumulativeMonthly)"
                x-text="formatCompactPeso(totalCumulativeMonthly)">{{ $leaseSummary['current_cumulative_compact'] }}</p>
        </div>
    </div>

    <div class="dnd-leases-section">
        <div class="flex items-center justify-between gap-2">
            <div class="dnd-leases-filters min-w-0 flex-1" role="group" aria-label="Filter leases by status">
                <button type="button"
                    class="branch-substat state-completed dnd-leases-substat"
                    :class="{ 'is-active': filterWindow === 'active' }"
                    :aria-pressed="(filterWindow === 'active').toString()"
                    @click="toggleFilter('active')">
                    <span><x-icons.circle-check class="branch-substat-icon" width="13" height="13" aria-hidden="true" /><span>Active</span></span>
                    <strong>{{ $leaseSummary['buckets']['active'] }}</strong>
                </button>

                <div class="branch-substat-wrap branch-substat-click dnd-leases-expiring-wrap">
                    <button type="button" x-ref="expiringTrigger"
                        popovertarget="dnd-leases-expiring-menu"
                        class="branch-substat state-pending dnd-leases-substat"
                        :class="{ 'is-active': isExpiringFilter }">
                        <span><x-icons.clock class="branch-substat-icon" width="13" height="13" aria-hidden="true" /><span x-text="expiringLabel">Expiring</span><x-icons.chevron-down class="dnd-leases-chevron" width="12" height="12" aria-hidden="true" /></span>
                        <strong x-text="expiringCount">{{ $leaseSummary['buckets']['6m'] }}</strong>
                    </button>
                    <div id="dnd-leases-expiring-menu" popover="auto" data-ui-dropdown-panel class="ui-dropdown-panel ui-dropdown-align-end branch-substat-menu dnd-leases-expiring-menu" role="group" aria-label="Expiring lease window">
                        @foreach ($expiringOptions as $key => $label)
                            <button type="button" class="branch-substat-option"
                                :class="{ 'is-active': filterWindow === '{{ $key }}' }"
                                :aria-pressed="(filterWindow === '{{ $key }}').toString()"
                                @click="selectExpiring('{{ $key }}'); $el.closest('[popover]')?.hidePopover()">
                                <span>{{ $label }}</span>
                                <strong>{{ $leaseSummary['buckets'][$key] }}</strong>
                            </button>
                        @endforeach
                    </div>
                </div>

                <button type="button"
                    class="branch-substat state-danger dnd-leases-substat"
                    :class="{ 'is-active': filterWindow === 'expired' }"
                    :aria-pressed="(filterWindow === 'expired').toString()"
                    @click="toggleFilter('expired')">
                    <span><x-icons.triangle-alert class="branch-substat-icon" width="13" height="13" aria-hidden="true" /><span>Expired</span></span>
                    <strong>{{ $leaseSummary['buckets']['expired'] }}</strong>
                </button>
            </div>

            <div class="dnd-leases-controls shrink-0">
                <button type="button" class="dnd-leases-clear-btn" x-cloak x-show="filterWindow !== 'all'"
                    @click="clearFilter()">Clear</button>
                <button type="button" class="dnd-leases-sort-btn inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-[var(--ui-radius-sm)] text-[var(--ui-ink-muted)] transition-colors hover:bg-[var(--ui-surface-subtle)] hover:text-[var(--ui-ink-strong)] focus-visible:outline-2 focus-visible:outline-[var(--ui-focus-outline)]"
                    @click="toggleSort()"
                    aria-label="Sorted by lease end date, furthest first. Click for closest end date first."
                    :aria-label="sortDir === 'desc' ? 'Sorted by lease end date, furthest first. Click for closest end date first.' : 'Sorted by lease end date, closest first. Click for furthest end date first.'"
                    :title="sortDir === 'desc' ? 'End date: furthest first (click for closest)' : 'End date: closest first (click for furthest)'">
                    <span x-show="sortDir === 'desc'"><x-icons.arrow-down width="13" height="13" aria-hidden="true" /></span>
                    <span x-cloak x-show="sortDir === 'asc'"><x-icons.arrow-up width="13" height="13" aria-hidden="true" /></span>
                </button>
            </div>
        </div>

        @if ($leaseSummary['rows'] !== [])
            <ul class="dnd-leases-list" x-show="filteredRows.length > 0">
                @foreach ($leaseSummary['rows'] as $index => $item)
                    <li @if ($index >= 5) x-cloak @endif
                        x-show="isVisible({{ $item['id'] }})"
                        :style="{ order: rowOrder({{ $item['id'] }}) }"
                        :class="{ 'is-last': isLastVisible({{ $item['id'] }}) }">
                        <a class="dnd-leases-row" href="{{ $item['url'] }}">
                            <span class="dnd-leases-row-top">
                                <span class="dnd-leases-row-name">{{ $item['title'] }}</span>
                                <strong class="dnd-leases-row-amount" x-show="termMode === 'current'">{{ $item['current_cumulative_compact'] }}</strong>
                                <strong class="dnd-leases-row-amount" x-cloak x-show="termMode === 'all'">{{ $item['all_terms_cumulative_compact'] }}</strong>
                            </span>
                            <span class="dnd-leases-row-bottom">
                                <span @class(['dnd-leases-row-meta', 'is-urgent' => $item['is_urgent']])>
                                    @if ($item['time_left']){{ $item['time_left'] }} · @endif{{ $item['status_label'] }}@if ($item['dealer_count'] > 1) · {{ $item['dealer_count'] }} dealers @endif
                                </span>
                                <span class="dnd-leases-row-rent">{{ $item['current_rent_compact'] }}</span>
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
            <p class="dnd-leases-empty" x-cloak x-show="filteredRows.length === 0" x-text="emptyMessages[filterWindow]"></p>

            <div class="dnd-leases-pagination" x-cloak x-show="totalPages > 1">
                <span class="dnd-leases-page-info" x-text="pageRangeLabel()"></span>
                <div class="dnd-leases-page-actions">
                    <button type="button" class="dnd-leases-page-btn" @click="page = Math.max(1, page - 1)"
                        :disabled="page <= 1" aria-label="Previous leases page">
                        <x-icons.arrow-left width="13" height="13" aria-hidden="true" />
                    </button>
                    <span class="dnd-leases-page-num" x-text="page + ' / ' + totalPages"></span>
                    <button type="button" class="dnd-leases-page-btn" @click="page = Math.min(totalPages, page + 1)"
                        :disabled="page >= totalPages" aria-label="Next leases page">
                        <x-icons.arrow-right width="13" height="13" aria-hidden="true" />
                    </button>
                </div>
            </div>
        @else
            <p class="dnd-leases-empty">{{ $emptyMessages['all'] }}</p>
        @endif
    </div>

    <div class="dnd-leases-footer">
        <a class="dnd-leases-footer-link" href="{{ route('dnd.dealer-development.leases.index') }}">
            <span>Open Lease Directory</span>
            <x-icons.arrow-right width="14" height="14" aria-hidden="true" />
        </a>
    </div>
</aside>
