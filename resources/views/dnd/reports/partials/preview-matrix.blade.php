<div x-data="{ get data() { return matrixData(section); } }">
    <template x-if="data.rows.length === 0">
        <div class="dnd-reports-empty">No dealership records match the current filters for this matrix.</div>
    </template>

    <template x-if="data.rows.length > 0">
        <div class="dnd-reports-table-wrap">
            <table class="dnd-reports-table">
                <thead>
                    <tr>
                        <th scope="col" x-text="fieldLabel(data.rowField)"></th>
                        <template x-for="colKey in data.columns" :key="colKey">
                            <th scope="col" class="is-numeric" x-text="colKey"></th>
                        </template>
                        <th scope="col" class="is-numeric is-total-col" x-show="data.colField !== 'none' && data.matrixValue !== 'checkmark'">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="row in data.rows" :key="row.key">
                        <tr>
                            <th scope="row" class="font-semibold text-[var(--ui-ink-strong)] whitespace-nowrap" x-text="row.label"></th>
                            <template x-for="cell in row.cells" :key="cell.colKey">
                                <td class="is-numeric">
                                    <button
                                        type="button"
                                        class="dnd-reports-cell-btn"
                                        :class="{
                                            'is-zero': (cell.value === 0 || cell.value === null || cell.value === false),
                                            'is-check': data.matrixValue === 'checkmark' && cell.value === true,
                                        }"
                                        :disabled="cell.count === 0"
                                        :aria-label="`${row.label}, ${cell.colKey}: ${formatMetric(cell.value, data.matrixValue)}. View ${cell.count} matching records`"
                                        @click="handleDataPointClick(section.title, `${row.label} · ${cell.colKey} (${cell.count} matching)`, cell.matchedRows)"
                                        x-text="formatMetric(cell.value, data.matrixValue)"
                                    ></button>
                                </td>
                            </template>
                            <td class="is-numeric is-total-col font-bold text-[var(--ui-ink-strong)]" x-show="data.colField !== 'none' && data.matrixValue !== 'checkmark'">
                                <button
                                    type="button"
                                    class="dnd-reports-cell-btn"
                                    :disabled="row.matchedRows.length === 0"
                                    @click="handleDataPointClick(section.title, `${row.label} · All (${row.matchedRows.length} matching)`, row.matchedRows)"
                                    x-text="formatMetric(row.total, data.matrixValue)"
                                ></button>
                            </td>
                        </tr>
                    </template>
                </tbody>
                <tfoot x-show="data.matrixValue !== 'checkmark'">
                    <tr>
                        <td x-text="'Total'"></td>
                        <template x-for="colTotal in data.colTotals" :key="colTotal.colKey">
                            <td class="is-numeric" x-text="formatMetric(colTotal.value, data.matrixValue)"></td>
                        </template>
                        <td class="is-numeric" x-show="data.colField !== 'none'" x-text="formatMetric(data.grandTotal, data.matrixValue)"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </template>
</div>
