<div class="dnd-reports-filter-editor space-y-1.5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-2">
            <span class="dnd-reports-control-label mb-0">Filters</span>
            <div
                class="dnd-reports-logic-toggle"
                role="group"
                aria-label="Filter match logic"
                x-show="{{ $filtersExpr }}.length > 1"
                x-cloak
            >
                <button
                    type="button"
                    class="dnd-reports-logic-btn"
                    :class="{ 'is-active': {{ $logicExpr }} === 'AND' }"
                    :aria-pressed="({{ $logicExpr }} === 'AND') ? 'true' : 'false'"
                    @click="{{ $logicExpr }} = 'AND'"
                >
                    AND
                </button>
                <button
                    type="button"
                    class="dnd-reports-logic-btn"
                    :class="{ 'is-active': {{ $logicExpr }} === 'OR' }"
                    :aria-pressed="({{ $logicExpr }} === 'OR') ? 'true' : 'false'"
                    @click="{{ $logicExpr }} = 'OR'"
                >
                    OR
                </button>
            </div>
        </div>

        <x-ui.button
            type="button"
            variant="ghost"
            size="sm"
            class="!h-7 !px-2 !text-xs"
            @click="addFilter({{ $filtersExpr }}, {{ $scopeLabel === 'section' ? 'section' : 'null' }})"
        >
            <x-slot:icon><x-icons.plus width="12" height="12" /></x-slot:icon>
            Add Filter
        </x-ui.button>
    </div>

    <div class="grid gap-1.5">
        <template x-for="(rule, ruleIdx) in {{ $filtersExpr }}" :key="rule.id || ruleIdx">
            <div class="dnd-reports-filter-rule">
                <div>
                    <label class="sr-only" :for="`filter-field-${rule.id}`">Filter field</label>
                    <select
                        :id="`filter-field-${rule.id}`"
                        class="dnd-reports-select"
                        x-model="rule.field"
                        @change="onFilterFieldChange(rule)"
                    >
                        <template x-for="group in filterGroupsForScope({{ $scopeLabel === 'section' ? 'section' : 'null' }})" :key="group.label">
                            <optgroup :label="group.label">
                                <template x-for="opt in group.options" :key="opt.key">
                                    <option :value="opt.key" x-text="opt.label"></option>
                                </template>
                            </optgroup>
                        </template>
                    </select>
                </div>

                <div>
                    <label class="sr-only" :for="`filter-op-${rule.id}`">Filter operator</label>
                    <select
                        :id="`filter-op-${rule.id}`"
                        class="dnd-reports-select"
                        x-model="rule.operator"
                    >
                        <option value="is_any">Is equal to</option>
                        <option value="is_none">Not equal to</option>
                    </select>
                </div>

                <div class="relative min-w-0" @click.outside="if (openValuePickerId === rule.id) openValuePickerId = null">
                    <button
                        type="button"
                        class="dnd-reports-combobox-btn w-full"
                        :aria-expanded="openValuePickerId === rule.id ? 'true' : 'false'"
                        :aria-label="`Select values for ${fieldLabel(rule.field)}`"
                        @click="openValuePickerId = (openValuePickerId === rule.id ? null : rule.id)"
                    >
                        <span
                            class="truncate"
                            :class="(rule.values || []).length === 0 ? 'text-[var(--ui-ink-muted)]' : 'text-[var(--ui-ink-strong)]'"
                            x-text="(rule.values || []).length === 0
                                ? 'Select values…'
                                : (rule.values.length === 1
                                    ? (filterOptionsFor(rule.field).find(o => String(o.value) === String(rule.values[0]))?.label || rule.values[0])
                                    : `${rule.values.length} selected`)"
                        ></span>
                        <x-icons.chevron-down width="13" height="13" class="shrink-0 text-[var(--ui-ink-muted)]" aria-hidden="true" />
                    </button>

                    <div
                        x-show="openValuePickerId === rule.id"
                        x-cloak
                        class="absolute left-0 top-full z-40 mt-1 w-full min-w-[220px] max-w-xs rounded-[var(--ui-radius-md)] border border-[var(--ui-border)] bg-[var(--ui-surface)] p-2 shadow-lg"
                        @keydown.escape.window="if (openValuePickerId === rule.id) openValuePickerId = null"
                    >
                        <template x-if="!isBooleanField(rule.field) && filterOptionsFor(rule.field).length > 5">
                            <input
                                type="search"
                                class="ui-input mb-1.5 !h-8 w-full !text-xs"
                                placeholder="Search values…"
                                :aria-label="`Search values for ${fieldLabel(rule.field)}`"
                                x-model="filterSearches[rule.id]"
                            />
                        </template>

                        <div class="grid max-h-48 gap-0.5 overflow-y-auto">
                            <template x-for="opt in filteredOptionsFor(rule.id, rule.field)" :key="String(opt.value)">
                                <button
                                    type="button"
                                    class="flex w-full items-center gap-2 rounded-[var(--ui-radius-sm)] px-2 py-1.5 text-left text-xs transition-colors hover:bg-[var(--ui-surface-subtle)]"
                                    :class="isValueSelected(rule, opt.value) ? 'bg-[var(--ui-cobalt-soft)]/70 font-semibold text-[var(--ui-cobalt-700)]' : 'text-[var(--ui-ink)]'"
                                    :aria-pressed="isValueSelected(rule, opt.value) ? 'true' : 'false'"
                                    @click="toggleFilterValue(rule, opt.value)"
                                >
                                    <span
                                        class="inline-flex h-4 w-4 shrink-0 items-center justify-center rounded border transition-colors"
                                        :class="isValueSelected(rule, opt.value) ? 'border-[var(--ui-cobalt-600)] bg-[var(--ui-cobalt-600)] text-white' : 'border-[var(--ui-input-border)] bg-[var(--ui-surface)]'"
                                        aria-hidden="true"
                                    >
                                        <x-icons.check width="11" height="11" x-show="isValueSelected(rule, opt.value)" x-cloak />
                                    </span>
                                    <span class="truncate" x-text="opt.label"></span>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                <button
                    type="button"
                    class="dnd-reports-icon-btn dnd-reports-icon-btn-danger shrink-0"
                    aria-label="Remove filter rule"
                    @click="removeFilter({{ $filtersExpr }}, ruleIdx)"
                >
                    <x-icons.trash-2 width="14" height="14" aria-hidden="true" />
                </button>
            </div>
        </template>
    </div>
</div>
