<x-ui.dialog
    id="dnd-reports-drilldown-dialog"
    size="xl"
    class="dnd-reports-dialog dnd-reports-dialog-xl"
    title="Matching Dealerships"
    description="Inspect dealer and lease records included in this cell."
>
    <div class="grid gap-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="min-w-0">
                <p class="text-sm font-bold text-[var(--ui-ink-strong)]" x-text="drilldown.title"></p>
                <p class="text-xs text-[var(--ui-ink-muted)]" x-text="drilldown.subtitle"></p>
            </div>

            <div class="relative min-w-[220px]">
                <label for="dnd-drilldown-search" class="sr-only">Search matching dealerships</label>
                <input
                    id="dnd-drilldown-search"
                    type="search"
                    class="ui-input"
                    style="min-height: 34px; padding-left: 32px; font-size: 13px;"
                    placeholder="Filter records…"
                    x-model="drilldown.search"
                />
                <x-icons.search width="14" height="14" class="absolute left-2.5 top-1/2 -translate-y-1/2 text-[var(--ui-ink-subtle)]" aria-hidden="true" />
            </div>
        </div>

        <template x-if="filteredDrilldownRows.length === 0">
            <div class="dnd-reports-empty">No records match your search.</div>
        </template>

        <template x-if="filteredDrilldownRows.length > 0">
            <div class="dnd-reports-table-wrap" style="max-height: 55vh; overflow-y: auto;">
                <table class="dnd-reports-table">
                    <thead>
                        <tr>
                            <th scope="col">Dealer</th>
                            <th scope="col">Region / City</th>
                            <th scope="col">Facility</th>
                            <th scope="col">Lease Status</th>
                            <th scope="col" class="is-numeric">Monthly Rent</th>
                            <th scope="col">Links</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="row in filteredDrilldownRows" :key="row.id">
                            <tr>
                                <td>
                                    <a :href="row.dealerUrl" class="font-semibold text-[var(--ui-cobalt-700)] hover:underline" x-text="row.dealer"></a>
                                    <div class="text-xs text-[var(--ui-ink-muted)]" x-text="row.referenceCode"></div>
                                </td>
                                <td>
                                    <div x-text="row.region"></div>
                                    <div class="text-xs text-[var(--ui-ink-muted)]" x-text="row.city"></div>
                                </td>
                                <td>
                                    <div x-text="row.facilityClass"></div>
                                    <div class="text-xs text-[var(--ui-ink-muted)]" x-text="row.ownership"></div>
                                </td>
                                <td>
                                    <span
                                        class="ui-badge ui-badge-sm"
                                        :class="{
                                            'ui-badge-resolved': row.leaseStatus === 'Active',
                                            'ui-badge-in-progress': row.leaseStatus === 'Expiring',
                                            'ui-badge-denied': row.leaseStatus === 'Expired',
                                            'ui-badge-neutral': row.leaseStatus === 'Not available',
                                        }"
                                        x-text="row.leaseStatus"
                                    ></span>
                                </td>
                                <td class="is-numeric" x-text="formatCurrency(row.monthlyRent)"></td>
                                <td>
                                    <div class="flex flex-wrap items-center gap-2 text-xs font-semibold">
                                        <a :href="row.dealerUrl" class="inline-flex items-center gap-1 text-[var(--ui-cobalt-700)] hover:underline">
                                            Dealer
                                            <x-icons.external-link width="11" height="11" aria-hidden="true" />
                                        </a>
                                        <template x-if="row.leaseUrl">
                                            <a :href="row.leaseUrl" class="inline-flex items-center gap-1 text-[var(--ui-cobalt-700)] hover:underline">
                                                Lease
                                                <x-icons.external-link width="11" height="11" aria-hidden="true" />
                                            </a>
                                        </template>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </template>
    </div>

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" size="sm" data-dialog-close>Close</x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
