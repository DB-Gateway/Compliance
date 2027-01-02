<x-ui.dialog
    id="dnd-reports-full-preview-dialog"
    size="xl"
    class="dnd-reports-dialog dnd-reports-dialog-xl"
    title="Full Report Preview"
    description="Print and export layout preview for selected sections."
>
    <div class="grid gap-5">
        <div class="border-b border-[var(--ui-divider)] pb-3">
            <h3 class="text-lg font-bold text-[var(--ui-ink-strong)]" x-text="reportTitle"></h3>
            <p class="text-xs text-[var(--ui-ink-muted)]">
                As of <span x-text="asOf"></span> · <span x-text="fullPreviewSections.length"></span> selected section(s) ·
                <span x-text="globalFilteredRows.length"></span> matching dealers
            </p>
        </div>

        <template x-if="fullPreviewSections.length === 0">
            <div class="dnd-reports-empty">No sections selected for preview.</div>
        </template>

        <template x-for="(section, pIdx) in fullPreviewSections" :key="`preview-${section.id}`">
            <section class="grid gap-2 pb-4 border-b border-[var(--ui-divider)] last:border-b-0">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="font-mono text-xs font-semibold text-[var(--ui-ink-subtle)]" x-text="String(pIdx + 1).padStart(2, '0')"></span>
                        <span class="dnd-reports-type-badge" x-bind:class="sectionTypeBadgeClass(section.type)" x-text="sectionTypeLabel(section.type)"></span>
                        <h4 class="text-sm font-bold text-[var(--ui-ink-strong)] truncate" x-text="section.title"></h4>
                    </div>
                    <span class="text-xs text-[var(--ui-ink-muted)] shrink-0" x-text="`${sectionRows(section).length} rows`"></span>
                </div>

                <template x-if="section.type === 'matrix'">
                    @include('dnd.reports.partials.preview-matrix')
                </template>
                <template x-if="section.type === 'tabular'">
                    @include('dnd.reports.partials.preview-tabular')
                </template>
                <template x-if="section.type === 'bar'">
                    @include('dnd.reports.partials.preview-bar')
                </template>
            </section>
        </template>
    </div>

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" size="sm" data-dialog-close>Back to Export</x-ui.button>
        <x-ui.button type="button" variant="primary" size="sm" @click="document.getElementById('dnd-reports-full-preview-dialog')?.close(); openExportDialog(exportForm.format || 'pdf')">
            <x-slot:icon><x-icons.download width="14" height="14" /></x-slot:icon>
            Export Report
        </x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
