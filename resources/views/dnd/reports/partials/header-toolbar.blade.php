<header class="dnd-reports-sticky-header" role="toolbar" aria-label="Report builder controls">
    <div class="dnd-reports-sticky-header-inner">
        <div class="flex min-w-0 flex-1 items-center gap-3">
            <label for="dnd-report-title" class="sr-only">Report title</label>
            <input
                id="dnd-report-title"
                type="text"
                x-model="reportTitle"
                maxlength="160"
                class="dnd-reports-title-input"
                placeholder="Report title"
            />
            <span class="hidden shrink-0 text-[11px] font-medium text-[var(--ui-ink-muted)] tabular-nums lg:inline">
                <span x-text="sections.length"></span>
                <span x-text="sections.length === 1 ? 'section' : 'sections'"></span>
                <span aria-hidden="true">·</span>
                As of {{ $asOf }}
            </span>
        </div>

        <div class="flex shrink-0 items-center gap-2">
            {{-- Global Filters toggle (compact icon button with count badge) --}}
            <button
                type="button"
                class="inline-flex h-8 items-center gap-1.5 rounded-[var(--ui-radius-sm)] border px-2.5 text-xs font-semibold transition-colors"
                x-bind:class="(globalFilters.length > 0 || globalFiltersOpen)
                    ? 'border-[var(--ui-cobalt-600)] bg-[var(--ui-cobalt-soft)] text-[var(--ui-cobalt-700)]'
                    : 'border-transparent text-[var(--ui-ink-muted)] hover:border-[var(--ui-border)] hover:bg-[var(--ui-surface-subtle)] hover:text-[var(--ui-ink-strong)]'"
                title="Global Filters"
                aria-label="Global Filters"
                @click="globalFiltersOpen = !globalFiltersOpen"
                x-bind:aria-expanded="globalFiltersOpen ? 'true' : 'false'"
            >
                <x-icons.filter width="14" height="14" aria-hidden="true" />
                <span
                    x-show="globalActiveFilterCount > 0"
                    class="rounded-full bg-[var(--ui-cobalt-700)] px-1.5 text-[10px] font-bold leading-4 text-white tabular-nums"
                    x-text="globalActiveFilterCount"
                ></span>
            </button>

            {{-- Presets & History Menu --}}
            <div class="dnd-reports-menu-anchor">
                <x-ui.button
                    type="button"
                    variant="secondary"
                    size="sm"
                    popovertarget="dnd-reports-presets-menu"
                >
                    Presets
                    <x-slot:trailing><x-icons.chevron-down width="13" height="13" /></x-slot:trailing>
                </x-ui.button>

                <div
                    id="dnd-reports-presets-menu"
                    popover="auto"
                    data-ui-dropdown-panel
                    class="ui-dropdown-panel ui-dropdown-align-end dnd-reports-menu"
                    style="width: 300px; max-width: calc(100vw - 32px); overflow-x: hidden;"
                    aria-label="Saved presets"
                >
                    <p class="dnd-reports-menu-section-label">Saved Presets</p>

                    <template x-if="presets.length === 0">
                        <p class="px-2.5 py-2 text-xs text-[var(--ui-ink-muted)]">No saved presets yet.</p>
                    </template>

                    <template x-if="presets.length > 0">
                        <div style="display: grid; gap: 2px;">
                            <template x-for="preset in presets" :key="preset.id">
                                <div
                                    style="display: grid; grid-template-columns: minmax(0, 1fr) 28px 28px; align-items: center; gap: 2px; padding: 4px 6px; border-radius: 6px;"
                                    x-bind:class="activePresetId === preset.id ? 'bg-[var(--ui-cobalt-soft)]' : 'hover:bg-[var(--ui-surface-subtle)]'"
                                >
                                    <button
                                        type="button"
                                        style="min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; text-align: left; padding: 4px; background: transparent; border: 0; font-size: 12.5px; cursor: pointer;"
                                        x-bind:style="activePresetId === preset.id ? 'font-weight: 700; color: var(--ui-cobalt-700);' : 'font-weight: 500; color: var(--ui-ink-strong);'"
                                        x-bind:title="preset.name"
                                        x-text="preset.name"
                                        @click="loadPreset(preset); $el.closest('[popover]')?.hidePopover()"
                                    ></button>
                                    <button
                                        type="button"
                                        class="dnd-reports-icon-btn"
                                        style="width: 28px; height: 28px;"
                                        x-bind:aria-label="`Edit preset ${preset.name}`"
                                        title="Edit preset"
                                        x-show="preset.scope === 'personal' || permissions.canManageSharedPresets"
                                        @click.stop="loadPreset(preset); $el.closest('[popover]')?.hidePopover(); openSavePresetDialog('update')"
                                    >
                                        <x-icons.pencil width="13" height="13" aria-hidden="true" />
                                    </button>
                                    <button
                                        type="button"
                                        class="dnd-reports-icon-btn dnd-reports-icon-btn-danger"
                                        style="width: 28px; height: 28px;"
                                        x-bind:aria-label="`Delete preset ${preset.name}`"
                                        title="Delete preset"
                                        x-show="preset.scope === 'personal' || permissions.canManageSharedPresets"
                                        @click.stop="$el.closest('[popover]')?.hidePopover(); requestDeletePreset(preset)"
                                    >
                                        <x-icons.trash-2 width="13" height="13" aria-hidden="true" />
                                    </button>
                                </div>
                            </template>
                        </div>
                    </template>

                    <div class="dnd-reports-menu-divider"></div>
                    <button
                        type="button"
                        class="dnd-reports-menu-item text-[var(--ui-cobalt-700)]"
                        x-show="activePresetId && presets.some(p => p.id === activePresetId)"
                        @click="$el.closest('[popover]')?.hidePopover(); openSavePresetDialog('update')"
                    >
                        <span class="inline-flex items-center gap-2">
                            <x-icons.save width="14" height="14" aria-hidden="true" />
                            Update Active Preset
                        </span>
                    </button>
                    <button
                        type="button"
                        class="dnd-reports-menu-item text-[var(--ui-cobalt-700)]"
                        @click="$el.closest('[popover]')?.hidePopover(); openSavePresetDialog('create')"
                    >
                        <span class="inline-flex items-center gap-2">
                            <x-icons.plus width="14" height="14" aria-hidden="true" />
                            Save Current as Preset…
                        </span>
                    </button>

                    @if ($canViewHistoryUi)
                        <div class="dnd-reports-menu-divider"></div>
                        <button
                            type="button"
                            class="dnd-reports-menu-item"
                            @click="$el.closest('[popover]')?.hidePopover(); openHistoryDrawer()"
                        >
                            <span class="inline-flex items-center gap-2">
                                <x-icons.history width="14" height="14" aria-hidden="true" />
                                Export History
                            </span>
                        </button>
                    @endif
                </div>
            </div>

            {{-- Add Section & Bulk Add Menu --}}
            <div class="dnd-reports-menu-anchor">
                <x-ui.button
                    type="button"
                    variant="secondary"
                    size="sm"
                    popovertarget="dnd-reports-add-section-menu"
                >
                    <x-slot:icon><x-icons.plus width="14" height="14" /></x-slot:icon>
                    Add
                    <x-slot:trailing><x-icons.chevron-down width="13" height="13" /></x-slot:trailing>
                </x-ui.button>

                <div
                    id="dnd-reports-add-section-menu"
                    popover="auto"
                    data-ui-dropdown-panel
                    class="ui-dropdown-panel ui-dropdown-align-end dnd-reports-menu w-60"
                    aria-label="Add report section"
                >
                    <button type="button" class="dnd-reports-menu-rich-item" @click="addSection('matrix'); $el.closest('[popover]')?.hidePopover()">
                        <x-icons.layout-grid width="16" height="16" class="mt-0.5 shrink-0 text-[var(--ui-cobalt-700)]" aria-hidden="true" />
                        <div class="min-w-0">
                            <p class="text-xs font-semibold text-[var(--ui-ink-strong)]">Matrix (Cross-Tab)</p>
                            <p class="text-[11px] font-normal text-[var(--ui-ink-muted)]">Rows × Columns pivot</p>
                        </div>
                    </button>
                    <button type="button" class="dnd-reports-menu-rich-item" @click="addSection('tabular'); $el.closest('[popover]')?.hidePopover()">
                        <x-icons.list width="16" height="16" class="mt-0.5 shrink-0 text-[var(--ui-status-done)]" aria-hidden="true" />
                        <div class="min-w-0">
                            <p class="text-xs font-semibold text-[var(--ui-ink-strong)]">Tabular Directory</p>
                            <p class="text-[11px] font-normal text-[var(--ui-ink-muted)]">Dealer list with Group By</p>
                        </div>
                    </button>
                    <button type="button" class="dnd-reports-menu-rich-item" @click="addSection('bar'); $el.closest('[popover]')?.hidePopover()">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="mt-0.5 shrink-0 text-[var(--ui-status-current)]">
                            <path d="M3 3v18h18" />
                            <path d="M8 17v-6" />
                            <path d="M13 17V7" />
                            <path d="M18 17v-4" />
                        </svg>
                        <div class="min-w-0">
                            <p class="text-xs font-semibold text-[var(--ui-ink-strong)]">Bar Chart</p>
                            <p class="text-[11px] font-normal text-[var(--ui-ink-muted)]">Category comparison</p>
                        </div>
                    </button>

                    <div class="dnd-reports-menu-divider"></div>
                    <button type="button" class="dnd-reports-menu-item text-[var(--ui-cobalt-700)]" @click="$el.closest('[popover]')?.hidePopover(); openBulkAddDialog()">
                        <span class="inline-flex items-center gap-2">
                            <x-icons.plus width="14" height="14" aria-hidden="true" />
                            Bulk Add Sections…
                        </span>
                    </button>
                </div>
            </div>

            <x-ui.button type="button" variant="primary" size="sm" @click="openExportDialog('pdf')">
                <x-slot:icon><x-icons.download width="14" height="14" /></x-slot:icon>
                Export
            </x-ui.button>
        </div>
    </div>
</header>
