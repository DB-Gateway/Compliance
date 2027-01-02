<x-ui.dialog
    id="dnd-reports-bulk-add-dialog"
    size="lg"
    class="dnd-reports-dialog dnd-reports-dialog-lg"
    title="Bulk Add Sections"
    description="Stage Matrix, Tabular, and Bar Chart sections in one batch."
>
    <div class="grid gap-5">
        {{-- Quick Packs (Built-in + Saved Custom Packs) --}}
        <div>
            <p class="dnd-reports-control-label mb-2">Quick Packs</p>
            <div class="flex flex-wrap gap-1.5">
                <template x-for="pack in builtInBulkPacks" :key="pack.id">
                    <button
                        type="button"
                        class="dnd-reports-pack-chip"
                        @click="loadBulkPackIntoQueue(pack)"
                    >
                        <x-icons.plus width="12" height="12" aria-hidden="true" />
                        <span x-text="pack.name"></span>
                    </button>
                </template>
                <template x-for="pack in bulkPacks" :key="pack.id">
                    <button
                        type="button"
                        class="dnd-reports-pack-chip is-custom"
                        @click="loadBulkPackIntoQueue(pack)"
                    >
                        <x-icons.plus width="12" height="12" aria-hidden="true" />
                        <span x-text="pack.name"></span>
                    </button>
                </template>
            </div>
        </div>

        {{-- 3-Tab Selector --}}
        <div class="grid grid-cols-3 gap-1.5 rounded-lg bg-[var(--ui-surface-subtle)] p-1 border border-[var(--ui-divider)] text-xs font-bold">
            <button
                type="button"
                class="inline-flex items-center justify-center gap-1.5 rounded-md py-2 transition-colors"
                x-bind:class="bulkAddState.activeTab === 'matrix' ? 'bg-[var(--ui-surface)] text-[var(--ui-cobalt-700)] border border-[var(--ui-border)]' : 'text-[var(--ui-ink-muted)] hover:text-[var(--ui-ink-strong)]'"
                @click="bulkAddState.activeTab = 'matrix'"
            >
                <x-icons.layout-grid width="13" height="13" aria-hidden="true" />
                <span>Matrix</span>
            </button>
            <button
                type="button"
                class="inline-flex items-center justify-center gap-1.5 rounded-md py-2 transition-colors"
                x-bind:class="bulkAddState.activeTab === 'tabular' ? 'bg-[var(--ui-surface)] text-[var(--ui-status-done)] border border-[var(--ui-border)]' : 'text-[var(--ui-ink-muted)] hover:text-[var(--ui-ink-strong)]'"
                @click="bulkAddState.activeTab = 'tabular'"
            >
                <x-icons.list width="13" height="13" aria-hidden="true" />
                <span>Tabular</span>
            </button>
            <button
                type="button"
                class="inline-flex items-center justify-center gap-1.5 rounded-md py-2 transition-colors"
                x-bind:class="bulkAddState.activeTab === 'bar' ? 'bg-[var(--ui-surface)] text-[var(--ui-status-current)] border border-[var(--ui-border)]' : 'text-[var(--ui-ink-muted)] hover:text-[var(--ui-ink-strong)]'"
                @click="bulkAddState.activeTab = 'bar'"
            >
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 3v18h18" />
                    <path d="M8 17v-6" />
                    <path d="M13 17V7" />
                    <path d="M18 17v-4" />
                </svg>
                <span>Bar Chart</span>
            </button>
        </div>

        {{-- TAB 1: MATRIX --}}
        <template x-if="bulkAddState.activeTab === 'matrix'">
            <div class="grid gap-4">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="dnd-reports-control-label" for="bulk-mx-row">Rows (Anchor)</label>
                        <select
                            id="bulk-mx-row"
                            class="dnd-reports-select"
                            x-model="bulkAddState.matrixRow"
                            @change="if (bulkAddState.matrixValue === 'checkmark' && bulkAddState.matrixRow !== 'dealer') bulkAddState.matrixValue = 'count'"
                        >
                            <template x-for="group in catalog.rowGroups" :key="group.label">
                                <optgroup x-bind:label="group.label">
                                    <template x-for="opt in group.options" :key="opt.key">
                                        <option x-bind:value="opt.key" x-text="opt.label"></option>
                                    </template>
                                </optgroup>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="dnd-reports-control-label" for="bulk-mx-val">Default Value</label>
                        <select id="bulk-mx-val" class="dnd-reports-select" x-model="bulkAddState.matrixValue">
                            <template x-for="opt in matrixValueOptions" :key="opt.key">
                                <option
                                    x-bind:value="opt.key"
                                    x-bind:disabled="opt.dealerRowsOnly && bulkAddState.matrixRow !== 'dealer'"
                                    x-text="opt.label"
                                ></option>
                            </template>
                        </select>
                    </div>
                </div>

                <div>
                    <p class="dnd-reports-control-label mb-2">Compare Against (Columns)</p>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        <template x-for="col in catalog.colOptions.filter(c => c.key === 'none' || c.key !== bulkAddState.matrixRow)" :key="col.key">
                            <button
                                type="button"
                                class="dnd-reports-bulk-opt"
                                x-bind:disabled="bulkItemExists({ viewType: 'matrix', rowField: bulkAddState.matrixRow, colField: col.key, matrixValue: bulkAddState.matrixValue })"
                                x-bind:class="{
                                    'is-exists': bulkItemExists({ viewType: 'matrix', rowField: bulkAddState.matrixRow, colField: col.key, matrixValue: bulkAddState.matrixValue }),
                                    'is-staged-matrix': bulkItemStaged({ viewType: 'matrix', rowField: bulkAddState.matrixRow, colField: col.key, matrixValue: bulkAddState.matrixValue }),
                                }"
                                @click="toggleBulkStagedItem({ viewType: 'matrix', rowField: bulkAddState.matrixRow, colField: col.key, matrixValue: bulkAddState.matrixValue })"
                            >
                                <span class="truncate" x-text="col.label"></span>
                                <span class="shrink-0 text-[10px]" x-show="bulkItemExists({ viewType: 'matrix', rowField: bulkAddState.matrixRow, colField: col.key, matrixValue: bulkAddState.matrixValue })">Added</span>
                                <template x-if="!bulkItemExists({ viewType: 'matrix', rowField: bulkAddState.matrixRow, colField: col.key, matrixValue: bulkAddState.matrixValue }) && bulkItemStaged({ viewType: 'matrix', rowField: bulkAddState.matrixRow, colField: col.key, matrixValue: bulkAddState.matrixValue })">
                                    <x-icons.check width="13" height="13" class="shrink-0" aria-hidden="true" />
                                </template>
                            </button>
                        </template>
                    </div>
                </div>
            </div>
        </template>

        {{-- TAB 2: TABULAR --}}
        <template x-if="bulkAddState.activeTab === 'tabular'">
            <div class="grid gap-4">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div class="flex-1 min-w-[200px]">
                        <label class="dnd-reports-control-label" for="bulk-tb-preset">Column Preset</label>
                        <select id="bulk-tb-preset" class="dnd-reports-select" x-model="bulkAddState.tabColPreset">
                            <template x-for="p in tabularColumnPresets" :key="p.key">
                                <option x-bind:value="p.key" x-text="p.label"></option>
                            </template>
                        </select>
                    </div>
                    <label class="inline-flex h-[34px] cursor-pointer items-center gap-2 rounded-md border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] px-3 text-xs font-semibold text-[var(--ui-ink)]">
                        <input type="checkbox" class="h-3.5 w-3.5 rounded text-[var(--ui-cobalt-700)]" x-model="bulkAddState.tabShowTotals" />
                        <span>Include Totals Row</span>
                    </label>
                </div>

                <div>
                    <p class="dnd-reports-control-label mb-2">Group By Variations</p>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        <template x-for="grp in catalog.groupOptions" :key="grp.key">
                            <button
                                type="button"
                                class="dnd-reports-bulk-opt"
                                x-bind:disabled="bulkItemExists({ viewType: 'tabular', groupBy: grp.key, columnPreset: bulkAddState.tabColPreset, showTotals: bulkAddState.tabShowTotals })"
                                x-bind:class="{
                                    'is-exists': bulkItemExists({ viewType: 'tabular', groupBy: grp.key, columnPreset: bulkAddState.tabColPreset, showTotals: bulkAddState.tabShowTotals }),
                                    'is-staged-tabular': bulkItemStaged({ viewType: 'tabular', groupBy: grp.key, columnPreset: bulkAddState.tabColPreset, showTotals: bulkAddState.tabShowTotals }),
                                }"
                                @click="toggleBulkStagedItem({ viewType: 'tabular', groupBy: grp.key, columnPreset: bulkAddState.tabColPreset, showTotals: bulkAddState.tabShowTotals })"
                            >
                                <span class="truncate" x-text="grp.label"></span>
                                <span class="shrink-0 text-[10px]" x-show="bulkItemExists({ viewType: 'tabular', groupBy: grp.key, columnPreset: bulkAddState.tabColPreset, showTotals: bulkAddState.tabShowTotals })">Added</span>
                                <template x-if="!bulkItemExists({ viewType: 'tabular', groupBy: grp.key, columnPreset: bulkAddState.tabColPreset, showTotals: bulkAddState.tabShowTotals }) && bulkItemStaged({ viewType: 'tabular', groupBy: grp.key, columnPreset: bulkAddState.tabColPreset, showTotals: bulkAddState.tabShowTotals })">
                                    <x-icons.check width="13" height="13" class="shrink-0" aria-hidden="true" />
                                </template>
                            </button>
                        </template>
                    </div>
                </div>
            </div>
        </template>

        {{-- TAB 3: BAR CHART --}}
        <template x-if="bulkAddState.activeTab === 'bar'">
            <div class="grid gap-4">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="dnd-reports-control-label" for="bulk-bar-met">Metric</label>
                        <select id="bulk-bar-met" class="dnd-reports-select" x-model="bulkAddState.barMetric">
                            <template x-for="opt in barMetricOptions" :key="opt.key">
                                <option x-bind:value="opt.key" x-text="opt.label"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <span class="dnd-reports-control-label">Orientation</span>
                        <div class="dnd-reports-segmented w-full grid grid-cols-2 h-[34px]">
                            <button
                                type="button"
                                class="dnd-reports-segmented-btn"
                                x-bind:class="{ 'is-active': bulkAddState.barOrientation === 'horizontal' }"
                                @click="bulkAddState.barOrientation = 'horizontal'"
                            >Horizontal</button>
                            <button
                                type="button"
                                class="dnd-reports-segmented-btn"
                                x-bind:class="{ 'is-active': bulkAddState.barOrientation === 'vertical' }"
                                @click="bulkAddState.barOrientation = 'vertical'"
                            >Vertical</button>
                        </div>
                    </div>
                </div>

                <div>
                    <p class="dnd-reports-control-label mb-2">Categories</p>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        <template x-for="cat in catalog.rowGroups.flatMap(g => g.options)" :key="cat.key">
                            <button
                                type="button"
                                class="dnd-reports-bulk-opt"
                                x-bind:disabled="bulkItemExists({ viewType: 'bar', barCategory: cat.key, barMetric: bulkAddState.barMetric, barOrientation: bulkAddState.barOrientation })"
                                x-bind:class="{
                                    'is-exists': bulkItemExists({ viewType: 'bar', barCategory: cat.key, barMetric: bulkAddState.barMetric, barOrientation: bulkAddState.barOrientation }),
                                    'is-staged-bar': bulkItemStaged({ viewType: 'bar', barCategory: cat.key, barMetric: bulkAddState.barMetric, barOrientation: bulkAddState.barOrientation }),
                                }"
                                @click="toggleBulkStagedItem({ viewType: 'bar', barCategory: cat.key, barMetric: bulkAddState.barMetric, barOrientation: bulkAddState.barOrientation })"
                            >
                                <span class="truncate" x-text="cat.label"></span>
                                <span class="shrink-0 text-[10px]" x-show="bulkItemExists({ viewType: 'bar', barCategory: cat.key, barMetric: bulkAddState.barMetric, barOrientation: bulkAddState.barOrientation })">Added</span>
                                <template x-if="!bulkItemExists({ viewType: 'bar', barCategory: cat.key, barMetric: bulkAddState.barMetric, barOrientation: bulkAddState.barOrientation }) && bulkItemStaged({ viewType: 'bar', barCategory: cat.key, barMetric: bulkAddState.barMetric, barOrientation: bulkAddState.barOrientation })">
                                    <x-icons.check width="13" height="13" class="shrink-0" aria-hidden="true" />
                                </template>
                            </button>
                        </template>
                    </div>
                </div>
            </div>
        </template>

        {{-- Unified Staged Queue Tray --}}
        <template x-if="bulkAddState.stagedQueue.length > 0">
            <div class="rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-3.5 space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs font-bold text-[var(--ui-ink-strong)]" x-text="`Queued (${bulkAddState.stagedQueue.length})`"></span>
                    <div class="flex flex-wrap items-center gap-3">
                        <template x-if="!bulkAddState.savingPack">
                            <button
                                type="button"
                                class="text-xs font-semibold text-[var(--ui-cobalt-700)] hover:underline"
                                @click="bulkAddState.savingPack = true; bulkAddState.packError = ''"
                            >Save as Pack</button>
                        </template>
                        <template x-if="bulkAddState.savingPack">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <input
                                    type="text"
                                    class="h-7 rounded border border-[var(--ui-input-border)] bg-[var(--ui-surface)] px-2 text-xs text-[var(--ui-ink-strong)]"
                                    placeholder="Pack name…"
                                    x-model="bulkAddState.packName"
                                />
                                @if ($canManageSharedPresets)
                                    <select
                                        class="h-7 rounded border border-[var(--ui-input-border)] bg-[var(--ui-surface)] px-1.5 text-xs"
                                        x-model="bulkAddState.packScope"
                                    >
                                        <option value="personal">Personal</option>
                                        <option value="shared">Shared</option>
                                    </select>
                                @endif
                                <button
                                    type="button"
                                    class="h-7 rounded bg-[var(--ui-cobalt-700)] px-2.5 text-xs font-bold text-white"
                                    x-bind:disabled="bulkAddState.saving"
                                    @click="submitSaveStagedPack()"
                                >Save</button>
                            </div>
                        </template>
                        <button
                            type="button"
                            class="text-xs text-[var(--ui-ink-muted)] hover:text-[var(--ui-crimson-600)]"
                            @click="bulkAddState.stagedQueue = []"
                        >Clear</button>
                    </div>
                </div>

                <template x-if="bulkAddState.packError">
                    <p role="alert" class="text-xs font-semibold text-[var(--ui-crimson-700)]" x-text="bulkAddState.packError"></p>
                </template>

                <div class="flex flex-wrap gap-1.5">
                    <template x-for="item in bulkAddState.stagedQueue" :key="bulkSignature(item)">
                        <span class="dnd-reports-type-badge" x-bind:class="sectionTypeBadgeClass(item.viewType || item.type)">
                            <span x-text="getBulkQueuedLabel(item)"></span>
                            <button
                                type="button"
                                class="ml-0.5 opacity-75 hover:opacity-100"
                                aria-label="Remove queued item"
                                @click="toggleBulkStagedItem(item)"
                            >
                                <x-icons.x width="11" height="11" aria-hidden="true" />
                            </button>
                        </span>
                    </template>
                </div>
            </div>
        </template>
    </div>

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" size="sm" data-dialog-close>Cancel</x-ui.button>
        <x-ui.button
            type="button"
            variant="primary"
            size="sm"
            x-bind:disabled="bulkAddState.stagedQueue.length === 0"
            @click="commitBulkAddQueue()"
        >
            <x-slot:icon><x-icons.plus width="14" height="14" /></x-slot:icon>
            <span x-text="`Add ${bulkAddState.stagedQueue.length} ${bulkAddState.stagedQueue.length === 1 ? 'Section' : 'Sections'}`"></span>
        </x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
