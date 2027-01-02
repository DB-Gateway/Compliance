<x-ui.dialog
    id="dnd-reports-export-dialog"
    size="lg"
    class="dnd-reports-dialog dnd-reports-dialog-lg"
    title="Export Report"
    description="Review sections, preview layout, and download PDF or Excel."
>
    <form class="grid gap-5" @submit.prevent="submitExport()">
        {{-- Format + Filename Row --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-12">
            <div class="sm:col-span-5">
                <span class="dnd-reports-control-label">Format</span>
                <div class="grid grid-cols-2 gap-2">
                    <button
                        type="button"
                        class="flex h-10 items-center justify-center gap-2 rounded-lg border text-xs font-bold transition-colors"
                        x-bind:class="exportForm.format === 'pdf' ? 'border-[var(--ui-crimson-500)] bg-[var(--ui-crimson-soft)] text-[var(--ui-crimson-700)]' : 'border-[var(--ui-border-strong)] bg-[var(--ui-surface)] text-[var(--ui-ink)]'"
                        @click="exportForm.format = 'pdf'"
                    >
                        <x-icons.file-text width="15" height="15" aria-hidden="true" />
                        <span>PDF</span>
                    </button>
                    <button
                        type="button"
                        class="flex h-10 items-center justify-center gap-2 rounded-lg border text-xs font-bold transition-colors"
                        x-bind:class="exportForm.format === 'xlsx' ? 'border-[var(--ui-status-done)] bg-[var(--ui-status-done-bg)] text-[var(--ui-status-done)]' : 'border-[var(--ui-border-strong)] bg-[var(--ui-surface)] text-[var(--ui-ink)]'"
                        @click="exportForm.format = 'xlsx'"
                    >
                        <x-icons.file-down width="15" height="15" aria-hidden="true" />
                        <span>Excel</span>
                    </button>
                </div>
            </div>

            <div class="sm:col-span-7">
                <label for="dnd-export-filename" class="dnd-reports-control-label">Filename</label>
                <div class="flex h-10 items-center rounded-lg border border-[var(--ui-input-border)] bg-[var(--ui-surface)] px-3 focus-within:border-[var(--ui-cobalt-600)]">
                    <input
                        id="dnd-export-filename"
                        type="text"
                        class="min-w-0 flex-1 bg-transparent text-xs font-medium text-[var(--ui-ink-strong)] focus:outline-none"
                        maxlength="120"
                        x-model="exportForm.filename"
                    />
                    <span class="shrink-0 pl-2 font-mono text-xs text-[var(--ui-ink-subtle)]" x-text="`.${exportForm.format}`"></span>
                </div>
            </div>
        </div>

        {{-- Report Title --}}
        <div class="ui-field">
            <label for="dnd-export-title" class="dnd-reports-control-label">Report Title</label>
            <input id="dnd-export-title" type="text" class="ui-input" style="min-height: 36px; font-size: 13px;" maxlength="160" x-model="exportForm.title" />
        </div>

        {{-- Section Selection Checklist with Per-Section Preview --}}
        <div>
            <div class="mb-2 flex items-center justify-between gap-2">
                <span class="dnd-reports-control-label mb-0" x-text="`Sections (${exportForm.selectedIds.length} of ${sections.length} selected)`"></span>
                <div class="flex items-center gap-3 text-xs">
                    <button type="button" class="font-semibold text-[var(--ui-cobalt-700)] hover:underline" @click="selectAllExportSections()">Select all</button>
                    <button type="button" class="font-medium text-[var(--ui-ink-muted)] hover:underline" @click="clearExportSections()">None</button>
                </div>
            </div>

            <div class="divide-y divide-[var(--ui-divider)] rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface)] overflow-hidden">
                <template x-for="(sec, sIdx) in sections" :key="`exp-${sec.id}`">
                    <div
                        class="flex items-center justify-between gap-3 px-4 py-2.5 transition-colors"
                        x-bind:class="exportForm.selectedIds.includes(sec.id) ? 'bg-[var(--ui-surface)]' : 'bg-[var(--ui-surface-subtle)] opacity-75'"
                    >
                        <label class="flex min-w-0 flex-1 cursor-pointer items-center gap-3">
                            <input
                                type="checkbox"
                                class="h-4 w-4 rounded border-[var(--ui-input-border)] text-[var(--ui-crimson-500)] focus:ring-[var(--ui-cobalt-600)]"
                                x-bind:checked="exportForm.selectedIds.includes(sec.id)"
                                @change="toggleExportSection(sec.id)"
                            />
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-[11px] text-[var(--ui-ink-subtle)]" x-text="String(sIdx + 1).padStart(2, '0')"></span>
                                    <span class="dnd-reports-type-badge" x-bind:class="sectionTypeBadgeClass(sec.type)" x-text="sectionTypeLabel(sec.type)"></span>
                                    <span class="truncate text-xs font-bold text-[var(--ui-ink-strong)]" x-text="sec.title"></span>
                                    <span
                                        x-show="sectionRows(sec).length === 0"
                                        class="inline-flex items-center gap-1 rounded bg-[var(--ui-status-current-bg)] px-1.5 py-0.5 text-[10px] font-bold text-[var(--ui-status-current)]"
                                    >
                                        <x-icons.triangle-alert width="10" height="10" aria-hidden="true" />
                                        Empty
                                    </span>
                                </div>
                                <p class="mt-0.5 truncate text-[11px] text-[var(--ui-ink-muted)]" x-text="getSectionMetaSummary(sec, sectionRows(sec).length)"></p>
                            </div>
                        </label>

                        <button
                            type="button"
                            class="dnd-reports-preview-btn shrink-0"
                            @click="openSectionPreview(sec)"
                        >
                            <x-icons.eye width="12" height="12" aria-hidden="true" />
                            <span>Preview</span>
                        </button>
                    </div>
                </template>
            </div>
        </div>

        {{-- Format Options --}}
        <div class="rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] px-4 py-3">
            <template x-if="exportForm.format === 'pdf'">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold text-[var(--ui-ink-strong)]">Page Orientation</p>
                        <p class="text-[11px] text-[var(--ui-ink-muted)]">Landscape fits wide matrices and multi-column tables cleanly.</p>
                    </div>
                    <div class="dnd-reports-segmented">
                        <button
                            type="button"
                            class="dnd-reports-segmented-btn"
                            x-bind:class="{ 'is-active': exportForm.orientation === 'portrait' }"
                            @click="exportForm.orientation = 'portrait'"
                        >Portrait</button>
                        <button
                            type="button"
                            class="dnd-reports-segmented-btn"
                            x-bind:class="{ 'is-active': exportForm.orientation === 'landscape' }"
                            @click="exportForm.orientation = 'landscape'"
                        >Landscape</button>
                    </div>
                </div>
            </template>

            <template x-if="exportForm.format === 'xlsx'">
                <div class="grid gap-2">
                    <label class="inline-flex items-center gap-2 text-xs font-semibold text-[var(--ui-ink)] cursor-pointer">
                        <input type="checkbox" class="rounded border-[var(--ui-input-border)] text-[var(--ui-cobalt-700)]" x-model="exportForm.oneSheetPerSection" />
                        One worksheet per section
                    </label>
                    <label class="inline-flex items-center gap-2 text-xs font-semibold text-[var(--ui-ink)] cursor-pointer">
                        <input type="checkbox" class="rounded border-[var(--ui-input-border)] text-[var(--ui-cobalt-700)]" x-model="exportForm.includeSummarySheet" />
                        Include summary sheet
                    </label>
                </div>
            </template>
        </div>

        <template x-if="exportForm.error">
            <div role="alert" class="p-2.5 rounded-[var(--ui-radius-sm)] bg-[var(--ui-status-danger-bg)] border border-[var(--ui-crimson-border)] text-xs font-semibold text-[var(--ui-crimson-700)]" x-text="exportForm.error"></div>
        </template>
    </form>

    <x-slot:footer>
        <div class="flex w-full flex-wrap items-center justify-between gap-2">
            <x-ui.button
                type="button"
                variant="secondary"
                size="sm"
                x-bind:disabled="exportForm.selectedIds.length === 0"
                @click="previewFullReportFromExport()"
            >
                <x-slot:icon><x-icons.eye width="14" height="14" /></x-slot:icon>
                <span x-text="`Preview Full Report (${exportForm.selectedIds.length})`"></span>
            </x-ui.button>

            <div class="flex items-center gap-2">
                <x-ui.button type="button" variant="secondary" size="sm" data-dialog-close x-bind:disabled="exportForm.submitting">Cancel</x-ui.button>
                <x-ui.button type="button" variant="primary" size="sm" x-bind:disabled="exportForm.submitting || exportForm.selectedIds.length === 0" @click="submitExport()">
                    <x-slot:icon><x-icons.download width="14" height="14" /></x-slot:icon>
                    <span x-text="exportForm.submitting ? 'Generating…' : (exportForm.format === 'xlsx' ? 'Export Excel' : 'Export PDF')"></span>
                </x-ui.button>
            </div>
        </div>
    </x-slot:footer>
</x-ui.dialog>
