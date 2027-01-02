<div x-data="{ get data() { return tabularData(section); } }">
    <template x-if="data.rowCount === 0">
        <div class="dnd-reports-empty">No dealership records match the current filters for this table.</div>
    </template>

    <template x-if="data.rowCount > 0">
        <div class="dnd-reports-table-wrap">
            <table class="dnd-reports-table">
                <thead>
                    <tr>
                        <template x-for="col in data.columns" :key="col.key">
                            <th scope="col" :class="{ 'is-numeric': col.numeric }" x-text="col.label"></th>
                        </template>
                    </tr>
                </thead>
                <template x-for="group in data.groups" :key="group.key">
                    <tbody>
                        <tr class="dnd-reports-group-row" x-show="data.groupBy !== 'none'">
                            <td :colspan="data.columns.length">
                                <div class="flex items-center justify-between gap-2">
                                    <span x-text="group.label"></span>
                                    <span
                                        class="text-[11px] font-semibold text-[var(--ui-ink-muted)] tabular-nums"
                                        x-text="`${group.subtotal.dealerCount} ${group.subtotal.dealerCount === 1 ? 'dealer' : 'dealers'}${group.subtotal.uniqueLeaseCount !== group.subtotal.dealerCount ? ` · ${group.subtotal.uniqueLeaseCount} unique ${group.subtotal.uniqueLeaseCount === 1 ? 'lease' : 'leases'}` : ''}`"
                                    ></span>
                                </div>
                            </td>
                        </tr>

                        <template x-for="row in group.rows" :key="row.id">
                            <tr>
                                <template x-for="col in data.columns" :key="col.key">
                                    <td :class="{ 'is-numeric': col.numeric }">
                                        <template x-if="col.key === 'dealer'">
                                            <a
                                                :href="row.dealerUrl"
                                                class="font-semibold text-[var(--ui-cobalt-700)] hover:underline whitespace-nowrap"
                                                x-text="row.dealer"
                                            ></a>
                                        </template>

                                        <template x-if="col.key === 'monthlyRent' || col.key === 'cumulativeRent'">
                                            <span x-text="formatCurrency(row[col.key])"></span>
                                        </template>

                                        <template x-if="col.key === 'avgValidityDays'">
                                            <span class="whitespace-nowrap" x-text="row.avgValidityDays !== null && row.avgValidityDays !== undefined ? `${row.avgValidityDays} d` : '—'"></span>
                                        </template>

                                        <template x-if="col.key === 'leaseExpiry'">
                                            <span class="whitespace-nowrap" x-text="row.ownership === 'Owned' ? 'N/A (Owned)' : formatDate(row.leaseExpiry)"></span>
                                        </template>

                                        <template x-if="col.key === 'remainingValidityDays'">
                                            <span class="whitespace-nowrap" x-text="row.remainingValidityDays !== null && row.remainingValidityDays !== undefined ? `${row.remainingValidityDays} d` : '—'"></span>
                                        </template>

                                        <template x-if="col.key === 'leaseStatus'">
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
                                        </template>

                                        <template x-if="col.key === 'applicationStatus'">
                                            <span
                                                class="ui-badge ui-badge-sm"
                                                :class="{
                                                    'ui-badge-resolved': row.applicationStatus === 'Completed',
                                                    'ui-badge-in-progress': row.applicationStatus === 'Pending',
                                                    'ui-badge-neutral': row.applicationStatus !== 'Completed' && row.applicationStatus !== 'Pending',
                                                }"
                                                x-text="row.applicationStatus"
                                            ></span>
                                        </template>

                                        <template x-if="!['dealer','monthlyRent','cumulativeRent','avgValidityDays','leaseExpiry','remainingValidityDays','leaseStatus','applicationStatus'].includes(col.key)">
                                            <span x-text="row[col.key] ?? '—'"></span>
                                        </template>
                                    </td>
                                </template>
                            </tr>
                        </template>

                    </tbody>
                </template>
                <tfoot x-show="data.showTotals">
                    <tr>
                        <template x-for="(col, cIdx) in data.columns" :key="`tot-${col.key}`">
                            <td :class="{ 'is-numeric': col.numeric }">
                                <span x-show="cIdx === 0" x-text="`Grand Total (${(data.totals || data.grandTotal).dealerCount})`"></span>
                                <span x-show="col.key === 'monthlyRent'" x-text="formatCurrency((data.totals || data.grandTotal).monthlyRent)"></span>
                                <span x-show="col.key === 'cumulativeRent'" x-text="formatCurrency((data.totals || data.grandTotal).cumulativeRent)"></span>
                            </td>
                        </template>
                    </tr>
                </tfoot>
            </table>
        </div>
    </template>
</div>
