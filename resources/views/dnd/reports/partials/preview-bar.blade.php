<div x-data="{ get data() { return barData(section); } }">
    <template x-if="data.items.length === 0">
        <div class="dnd-reports-empty">No dealership records match the current filters for this chart.</div>
    </template>

    <template x-if="data.items.length > 0 && data.barOrientation === 'horizontal'">
        <div class="dnd-reports-bar-list" role="list" :aria-label="section.title">
            <template x-for="item in data.items" :key="item.key">
                <button
                    type="button"
                    class="dnd-reports-bar-row"
                    :aria-label="`${item.label}: ${formatMetric(item.value, data.barMetric)}. View ${item.count} matching records`"
                    @click="handleDataPointClick(section.title, `${item.label} (${item.count} matching)`, item.matchedRows)"
                >
                    <span class="dnd-reports-bar-label" :title="item.label" x-text="item.label"></span>
                    <span class="dnd-reports-bar-track" aria-hidden="true">
                        <span class="dnd-reports-bar-fill block" :style="`width: ${item.pct}%`"></span>
                    </span>
                    <span class="dnd-reports-bar-value" x-text="formatMetric(item.value, data.barMetric)"></span>
                </button>
            </template>
        </div>
    </template>

    <template x-if="data.items.length > 0 && data.barOrientation === 'vertical'">
        <div class="dnd-reports-bar-vertical-grid" role="list" :aria-label="section.title">
            <template x-for="item in data.items" :key="item.key">
                <button
                    type="button"
                    class="dnd-reports-bar-col-btn"
                    :aria-label="`${item.label}: ${formatMetric(item.value, data.barMetric)}. View ${item.count} matching records`"
                    @click="handleDataPointClick(section.title, `${item.label} (${item.count} matching)`, item.matchedRows)"
                >
                    <span class="dnd-reports-bar-col-value" x-text="formatMetric(item.value, data.barMetric)"></span>
                    <span class="dnd-reports-bar-col-track" aria-hidden="true">
                        <span class="dnd-reports-bar-col-fill" :style="`height: ${Math.max(item.pct, item.value ? 4 : 0)}%`"></span>
                    </span>
                    <span class="dnd-reports-bar-col-label" :title="item.label" x-text="item.label"></span>
                </button>
            </template>
        </div>
    </template>

    <div class="flex flex-wrap items-center justify-between gap-2 mt-2 text-xs text-[var(--ui-ink-muted)]" x-show="data.items.length > 0">
        <span x-text="`${data.items.length} categories · ${data.rowCount} matched rows`"></span>
        <span>
            Overall <strong x-text="formatMetric(data.total, data.barMetric)"></strong>
            <span x-show="['sum_rent','avg_rent','lease_count'].includes(data.barMetric)"> (deduplicated by lease)</span>
        </span>
    </div>
</div>
