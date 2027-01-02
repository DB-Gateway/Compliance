<article class="dnd-reports-section" x-bind:aria-label="section.title">
    {{-- Single-Row Section Header --}}
    <header class="dnd-reports-section-header">
        <div class="dnd-reports-section-identity">
            <span class="font-mono text-[11px] font-semibold text-[var(--ui-ink-subtle)] tabular-nums shrink-0" x-text="String(sectionIndex + 1).padStart(2, '0')"></span>

            <span class="dnd-reports-type-badge shrink-0" x-bind:class="sectionTypeBadgeClass(section.type)">
                <template x-if="section.type === 'matrix'">
                    <x-icons.layout-grid width="12" height="12" aria-hidden="true" />
                </template>
                <template x-if="section.type === 'tabular'">
                    <x-icons.list width="12" height="12" aria-hidden="true" />
                </template>
                <template x-if="section.type === 'bar'">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M3 3v18h18" />
                        <path d="M8 17v-6" />
                        <path d="M13 17V7" />
                        <path d="M18 17v-4" />
                    </svg>
                </template>
                <span x-text="sectionTypeLabel(section.type)"></span>
            </span>

            <label x-bind:for="`section-title-${section.id}`" class="sr-only">Section title</label>
            <input
                x-bind:id="`section-title-${section.id}`"
                type="text"
                x-model="section.title"
                @input="section.customTitle = $event.target.value.trim() !== ''"
                maxlength="120"
                class="dnd-reports-section-title-input"
            />
        </div>

        <div class="dnd-reports-section-actions">
            <button
                type="button"
                class="dnd-reports-icon-btn"
                title="Move up"
                x-bind:aria-label="`Move ${section.title} up`"
                x-bind:disabled="sectionIndex === 0"
                @click="moveSection(sectionIndex, -1)"
            >
                <x-icons.arrow-up width="14" height="14" aria-hidden="true" />
            </button>

            <button
                type="button"
                class="dnd-reports-icon-btn"
                title="Move down"
                x-bind:aria-label="`Move ${section.title} down`"
                x-bind:disabled="sectionIndex === sections.length - 1"
                @click="moveSection(sectionIndex, 1)"
            >
                <x-icons.arrow-down width="14" height="14" aria-hidden="true" />
            </button>

            <button
                type="button"
                class="dnd-reports-icon-btn"
                title="Duplicate section"
                x-bind:aria-label="`Duplicate ${section.title}`"
                @click="duplicateSection(sectionIndex)"
            >
                <x-icons.copy width="14" height="14" aria-hidden="true" />
            </button>

            <button
                type="button"
                class="dnd-reports-icon-btn dnd-reports-icon-btn-danger"
                title="Remove section"
                x-bind:aria-label="`Remove ${section.title}`"
                @click="removeSection(sectionIndex)"
            >
                <x-icons.trash-2 width="14" height="14" aria-hidden="true" />
            </button>
        </div>
    </header>

    {{-- Compact Single-Row Controls + Inline Actions --}}
    <div class="px-3 py-2.5 space-y-2.5">
        {{-- MATRIX --}}
        <template x-if="section.type === 'matrix'">
            <div class="grid grid-cols-1 items-end gap-2.5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)_auto]">
                <div>
                    <label class="dnd-reports-control-label" x-bind:for="`mx-row-${section.id}`">Rows</label>
                    <select
                        x-bind:id="`mx-row-${section.id}`"
                        class="dnd-reports-select"
                        x-model="section.rowField"
                        @change="onMatrixRowChange(section)"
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
                    <label class="dnd-reports-control-label" x-bind:for="`mx-col-${section.id}`">Columns</label>
                    <select x-bind:id="`mx-col-${section.id}`" class="dnd-reports-select" x-model="section.colField" @change="pruneSectionFilters(section); syncAutoSectionTitle(section)">
                        <template x-for="opt in catalog.colOptions" :key="opt.key">
                            <option
                                x-bind:value="opt.key"
                                x-bind:disabled="opt.key !== 'none' && opt.key === section.rowField"
                                x-text="(opt.key !== 'none' && opt.key === section.rowField) ? `${opt.label} (in Rows)` : opt.label"
                            ></option>
                        </template>
                    </select>
                </div>

                <div>
                    <label class="dnd-reports-control-label" x-bind:for="`mx-val-${section.id}`">Values</label>
                    <select x-bind:id="`mx-val-${section.id}`" class="dnd-reports-select" x-model="section.matrixValue" @change="pruneSectionFilters(section); syncAutoSectionTitle(section)">
                        <optgroup label="Counts">
                            <template x-for="opt in availableMatrixValueOptions(section, 'Counts')" :key="opt.key">
                                <option x-bind:value="opt.key" x-text="opt.label"></option>
                            </template>
                        </optgroup>
                        <optgroup label="Lease">
                            <template x-for="opt in availableMatrixValueOptions(section, 'Lease')" :key="opt.key">
                                <option x-bind:value="opt.key" x-text="opt.label"></option>
                            </template>
                        </optgroup>
                    </select>
                </div>

                <div class="flex shrink-0 items-center gap-1.5 pb-0.5">
                    <button
                        type="button"
                        class="dnd-reports-footer-filter-btn"
                        x-bind:class="{ 'is-active': (section.filters || []).length > 0 || section.filtersOpen }"
                        x-bind:aria-expanded="section.filtersOpen ? 'true' : 'false'"
                        @click="toggleSectionFilters(section)"
                    >
                        <x-icons.filter width="12" height="12" aria-hidden="true" />
                        <span>Filters</span>
                        <span x-show="(section.filters || []).length > 0" class="rounded-full bg-[var(--ui-cobalt-700)] px-1.5 text-[10px] font-bold text-white tabular-nums" x-text="(section.filters || []).length"></span>
                        <x-icons.chevron-down width="11" height="11" class="transition-transform" x-bind:class="{ 'rotate-180': section.filtersOpen }" aria-hidden="true" />
                    </button>
                    <span class="px-1 text-[11px] font-medium text-[var(--ui-ink-muted)] tabular-nums" x-text="`${sectionRows(section).length}/${rows.length}`"></span>
                    <button type="button" class="dnd-reports-preview-btn" @click="openSectionPreview(section)">
                        <x-icons.eye width="13" height="13" aria-hidden="true" />
                        <span>Preview</span>
                    </button>
                </div>
            </div>
        </template>

        {{-- TABULAR --}}
        <template x-if="section.type === 'tabular'">
            <div class="grid grid-cols-1 items-end gap-2.5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1.25fr)_auto]">
                <div>
                    <label class="dnd-reports-control-label" x-bind:for="`tb-primary-${section.id}`">Primary Field</label>
                    <select x-bind:id="`tb-primary-${section.id}`" class="dnd-reports-select" x-model="section.primaryField" @change="onTabularPrimaryFieldChange(section)">
                        <option value="dealer">Dealer</option>
                        <option value="region">Region</option>
                        <option value="company">Company</option>
                        <option value="facilityClass">Facility Class</option>
                        <option value="facilityType">Facility Type</option>
                        <option value="ownership">Ownership</option>
                        <option value="leaseStatus">Lease Status</option>
                    </select>
                </div>

                {{-- Compact Column Multi-Select Combobox (Primary Field locked as Col 1) --}}
                <div class="relative" @click.outside="if (openColumnPickerId === section.id) openColumnPickerId = null">
                    <span class="dnd-reports-control-label">Columns</span>
                    <button
                        type="button"
                        class="dnd-reports-combobox-btn"
                        @click="openColumnPickerId = (openColumnPickerId === section.id ? null : section.id)"
                        x-bind:aria-expanded="openColumnPickerId === section.id ? 'true' : 'false'"
                    >
                        <span class="truncate" x-text="`${(section.tabularColumns || []).length} of ${availableTabularColumns(section).length} columns`"></span>
                        <x-icons.chevron-down width="13" height="13" class="shrink-0 text-[var(--ui-ink-subtle)]" aria-hidden="true" />
                    </button>

                    <div
                        x-show="openColumnPickerId === section.id"
                        x-transition
                        class="dnd-reports-combobox-popover"
                    >
                        <div class="mb-1.5 flex items-center justify-between px-1 text-[11px]">
                            <span class="font-semibold text-[var(--ui-ink-muted)]">Select Columns</span>
                            <button
                                type="button"
                                class="font-semibold text-[var(--ui-cobalt-700)] hover:underline"
                                @click="section.tabularColumns = availableTabularColumns(section).map(c => c.key)"
                            >
                                All
                            </button>
                        </div>
                        <div class="max-h-56 overflow-y-auto space-y-0.5">
                            <template x-for="col in availableTabularColumns(section)" :key="col.key">
                                <label
                                    class="flex items-center justify-between gap-2 rounded-md px-2 py-1.5 text-xs"
                                    x-bind:class="col.key === (section.primaryField || 'dealer') ? 'cursor-not-allowed bg-[var(--ui-surface-subtle)] text-[var(--ui-ink-muted)]' : 'cursor-pointer text-[var(--ui-ink)] hover:bg-[var(--ui-surface-subtle)]'"
                                >
                                    <span class="flex items-center gap-2 min-w-0">
                                        <input
                                            type="checkbox"
                                            class="h-3.5 w-3.5 rounded border-[var(--ui-input-border)] text-[var(--ui-cobalt-700)] focus:ring-[var(--ui-cobalt-600)]"
                                            x-bind:checked="isTabularColumnSelected(section, col.key)"
                                            x-bind:disabled="col.key === (section.primaryField || 'dealer')"
                                            @change="toggleTabularColumn(section, col.key)"
                                        />
                                        <span class="truncate" x-text="col.label"></span>
                                    </span>
                                    <template x-if="col.key === (section.primaryField || 'dealer')">
                                        <x-icons.lock-keyhole width="12" height="12" class="shrink-0 text-[var(--ui-ink-subtle)]" aria-hidden="true" />
                                    </template>
                                </label>
                            </template>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="dnd-reports-control-label" x-bind:for="`tb-grp-${section.id}`">Group By</label>
                    <select x-bind:id="`tb-grp-${section.id}`" class="dnd-reports-select" x-model="section.groupBy" @change="pruneSectionFilters(section); syncAutoSectionTitle(section)">
                        <template x-for="opt in availableGroupOptions(section)" :key="opt.key">
                            <option x-bind:value="opt.key" x-text="opt.label"></option>
                        </template>
                    </select>
                </div>

                <div>
                    <label class="dnd-reports-control-label" x-bind:for="`tb-sort-${section.id}`">Sort By</label>
                    <div class="flex items-center gap-1.5">
                        <select x-bind:id="`tb-sort-${section.id}`" class="dnd-reports-select min-w-0 flex-1" x-model="section.sortBy">
                            <template x-for="opt in availableSortOptions(section)" :key="opt.key">
                                <option x-bind:value="opt.key" x-text="opt.label"></option>
                            </template>
                        </select>
                        <button
                            type="button"
                            class="dnd-reports-sort-dir-btn"
                            title="Toggle sort direction"
                            @click="section.sortDir = (section.sortDir === 'asc' ? 'desc' : 'asc')"
                        >
                            <template x-if="section.sortDir === 'asc'">
                                <span class="inline-flex items-center gap-1">
                                    <x-icons.arrow-up width="13" height="13" class="text-[var(--ui-cobalt-700)]" aria-hidden="true" />
                                    <span>Asc</span>
                                </span>
                            </template>
                            <template x-if="section.sortDir !== 'asc'">
                                <span class="inline-flex items-center gap-1">
                                    <x-icons.arrow-down width="13" height="13" class="text-[var(--ui-cobalt-700)]" aria-hidden="true" />
                                    <span>Desc</span>
                                </span>
                            </template>
                        </button>
                    </div>
                </div>
                <div class="flex shrink-0 items-center gap-1.5 pb-0.5">
                    <button
                        type="button"
                        class="dnd-reports-footer-filter-btn"
                        x-bind:class="{ 'is-active': (section.filters || []).length > 0 || section.filtersOpen }"
                        x-bind:aria-expanded="section.filtersOpen ? 'true' : 'false'"
                        @click="toggleSectionFilters(section)"
                    >
                        <x-icons.filter width="12" height="12" aria-hidden="true" />
                        <span>Filters</span>
                        <span x-show="(section.filters || []).length > 0" class="rounded-full bg-[var(--ui-cobalt-700)] px-1.5 text-[10px] font-bold text-white tabular-nums" x-text="(section.filters || []).length"></span>
                        <x-icons.chevron-down width="11" height="11" class="transition-transform" x-bind:class="{ 'rotate-180': section.filtersOpen }" aria-hidden="true" />
                    </button>
                    <span class="px-1 text-[11px] font-medium text-[var(--ui-ink-muted)] tabular-nums" x-text="`${sectionRows(section).length}/${rows.length}`"></span>
                    <button type="button" class="dnd-reports-preview-btn" @click="openSectionPreview(section)">
                        <x-icons.eye width="13" height="13" aria-hidden="true" />
                        <span>Preview</span>
                    </button>
                </div>
            </div>
        </template>

        {{-- BAR CHART --}}
        <template x-if="section.type === 'bar'">
            <div class="grid grid-cols-1 items-end gap-2.5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)_auto]">
                <div>
                    <label class="dnd-reports-control-label" x-bind:for="`bar-cat-${section.id}`">Category</label>
                    <select x-bind:id="`bar-cat-${section.id}`" class="dnd-reports-select" x-model="section.barCategory" @change="syncAutoSectionTitle(section)">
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
                    <label class="dnd-reports-control-label" x-bind:for="`bar-met-${section.id}`">Metric</label>
                    <select x-bind:id="`bar-met-${section.id}`" class="dnd-reports-select" x-model="section.barMetric" @change="syncAutoSectionTitle(section)">
                        <optgroup label="Counts">
                            <template x-for="opt in barMetricOptions.filter(o => o.group === 'Counts')" :key="opt.key">
                                <option x-bind:value="opt.key" x-text="opt.label"></option>
                            </template>
                        </optgroup>
                        <optgroup label="Lease">
                            <template x-for="opt in barMetricOptions.filter(o => o.group === 'Lease')" :key="opt.key">
                                <option x-bind:value="opt.key" x-text="opt.label"></option>
                            </template>
                        </optgroup>
                    </select>
                </div>

                <div>
                    <label class="dnd-reports-control-label" x-bind:for="`bar-sort-${section.id}`">Sort By</label>
                    <div class="flex items-center gap-1.5">
                        <select x-bind:id="`bar-sort-${section.id}`" class="dnd-reports-select min-w-0 flex-1" x-model="section.barSortBy">
                            <template x-for="opt in barSortOptions" :key="opt.key">
                                <option x-bind:value="opt.key" x-text="opt.label"></option>
                            </template>
                        </select>
                        <button
                            type="button"
                            class="dnd-reports-sort-dir-btn"
                            title="Toggle sort direction"
                            @click="section.barSortDir = ((section.barSortDir || 'desc') === 'asc' ? 'desc' : 'asc')"
                        >
                            <template x-if="(section.barSortDir || 'desc') === 'asc'">
                                <span class="inline-flex items-center gap-1">
                                    <x-icons.arrow-up width="13" height="13" class="text-[var(--ui-cobalt-700)]" aria-hidden="true" />
                                    <span>Asc</span>
                                </span>
                            </template>
                            <template x-if="(section.barSortDir || 'desc') !== 'asc'">
                                <span class="inline-flex items-center gap-1">
                                    <x-icons.arrow-down width="13" height="13" class="text-[var(--ui-cobalt-700)]" aria-hidden="true" />
                                    <span>Desc</span>
                                </span>
                            </template>
                        </button>
                    </div>
                </div>
                <div class="flex shrink-0 items-center gap-1.5 pb-0.5">
                    <button
                        type="button"
                        class="dnd-reports-footer-filter-btn"
                        x-bind:class="{ 'is-active': (section.filters || []).length > 0 || section.filtersOpen }"
                        x-bind:aria-expanded="section.filtersOpen ? 'true' : 'false'"
                        @click="toggleSectionFilters(section)"
                    >
                        <x-icons.filter width="12" height="12" aria-hidden="true" />
                        <span>Filters</span>
                        <span x-show="(section.filters || []).length > 0" class="rounded-full bg-[var(--ui-cobalt-700)] px-1.5 text-[10px] font-bold text-white tabular-nums" x-text="(section.filters || []).length"></span>
                        <x-icons.chevron-down width="11" height="11" class="transition-transform" x-bind:class="{ 'rotate-180': section.filtersOpen }" aria-hidden="true" />
                    </button>
                    <span class="px-1 text-[11px] font-medium text-[var(--ui-ink-muted)] tabular-nums" x-text="`${sectionRows(section).length}/${rows.length}`"></span>
                    <button type="button" class="dnd-reports-preview-btn" @click="openSectionPreview(section)">
                        <x-icons.eye width="13" height="13" aria-hidden="true" />
                        <span>Preview</span>
                    </button>
                </div>
            </div>
        </template>

        {{-- Collapsible Inline Section Filters --}}
        <div
            x-show="section.filtersOpen"
            x-transition
            class="rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] px-3 py-2"
        >
            @include('dnd.reports.partials.filter-editor', [
                'filtersExpr' => 'section.filters',
                'logicExpr' => 'section.filterLogic',
                'scopeLabel' => 'section',
            ])
        </div>
    </div>
</article>
