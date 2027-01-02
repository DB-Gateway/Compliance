<x-app-layout page-title="DND Reports">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">DND Reports</h1>
    </x-slot:topbar-header>

    <div
        x-data="dndReports(@js($bootstrap))"
        x-cloak
        class="dnd-reports-shell"
    >
        {{-- 1. Sticky Prototype Header Bar --}}
        @include('dnd.reports.partials.header-toolbar', [
            'asOf' => $asOf,
            'canViewHistoryUi' => $canViewHistoryUi,
        ])

        <div class="dnd-reports-canvas mx-auto w-full max-w-5xl">
        {{-- Stale preset / compatibility warning banner --}}
        <template x-if="warnings.length > 0">
            <div role="alert" class="dnd-reports-warning-banner">
                <x-icons.triangle-alert width="18" height="18" class="shrink-0 mt-0.5" aria-hidden="true" />
                <div class="min-w-0 flex-1">
                    <p class="font-bold">Some saved report settings were adjusted</p>
                    <ul class="dnd-reports-warning-list">
                        <template x-for="(warning, wIdx) in warnings" :key="wIdx">
                            <li x-text="warning"></li>
                        </template>
                    </ul>
                </div>
                <button
                    type="button"
                    class="dnd-reports-icon-btn"
                    aria-label="Dismiss warnings"
                    @click="warnings = []"
                >
                    <x-icons.x width="16" height="16" aria-hidden="true" />
                </button>
            </div>
        </template>

        {{-- 2. Global Filters Panel --}}
        <section
            x-show="globalFiltersOpen || globalFilters.length > 0"
            x-transition
            aria-label="Global report filters"
            class="dnd-reports-global-filters"
        >
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <div class="flex flex-wrap items-center gap-2">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="text-[var(--ui-cobalt-700)]">
                        <circle cx="12" cy="12" r="10" />
                        <path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20" />
                        <path d="M2 12h20" />
                    </svg>
                    <h2 class="text-xs font-bold text-[var(--ui-ink-strong)]">Global Report Filters</h2>
                    <span class="text-[11px] text-[var(--ui-ink-muted)]">
                        Applies to all <span x-text="sections.length"></span> sections
                    </span>
                </div>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        class="text-xs font-semibold text-[var(--ui-ink-muted)] hover:text-[var(--ui-crimson-600)]"
                        x-show="globalFilters.length > 0"
                        @click="globalFilters = []"
                    >
                        Clear all
                    </button>
                    <button
                        type="button"
                        class="dnd-reports-icon-btn"
                        aria-label="Close global filters"
                        x-show="globalFilters.length === 0"
                        @click="globalFiltersOpen = false"
                    >
                        <x-icons.x width="15" height="15" aria-hidden="true" />
                    </button>
                </div>
            </div>

            @include('dnd.reports.partials.filter-editor', [
                'filtersExpr' => 'globalFilters',
                'logicExpr' => 'globalFilterLogic',
                'scopeLabel' => 'global',
            ])
        </section>

        {{-- 4. Stacked Section Configuration Cards --}}
        <div class="space-y-3 min-w-0">
            <template x-if="sections.length === 0">
                <div class="rounded-xl border border-dashed border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-6 text-center text-xs text-[var(--ui-ink-muted)]">
                    No sections in this report yet. Click <strong>Add Section</strong> or <strong>Bulk Add</strong> above to get started.
                </div>
            </template>
            <template x-for="(section, sectionIndex) in sections" :key="section.id">
                @include('dnd.reports.partials.section-card')
            </template>
        </div>

        {{-- 5. Bottom Dashed Add Strip --}}
        <div class="dnd-reports-bottom-add-strip">
            <button type="button" class="dnd-reports-dashed-btn is-matrix" @click="addSection('matrix')">
                <x-icons.plus width="13" height="13" aria-hidden="true" />
                <span>Matrix</span>
            </button>
            <button type="button" class="dnd-reports-dashed-btn is-tabular" @click="addSection('tabular')">
                <x-icons.plus width="13" height="13" aria-hidden="true" />
                <span>Tabular</span>
            </button>
            <button type="button" class="dnd-reports-dashed-btn is-bar" @click="addSection('bar')">
                <x-icons.plus width="13" height="13" aria-hidden="true" />
                <span>Bar Chart</span>
            </button>
            <span class="mx-1 text-[var(--ui-border-strong)]" aria-hidden="true">|</span>
            <button type="button" class="dnd-reports-dashed-btn is-bulk" @click="openBulkAddDialog()">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <polygon points="12 2 2 7 12 12 22 7 12 2" />
                    <polyline points="2 17 12 22 22 17" />
                    <polyline points="2 12 12 17 22 12" />
                </svg>
                <span>Bulk Add Sections</span>
            </button>
        </div>
        </div>

        {{-- Dialogs --}}
        @include('dnd.reports.partials.drilldown-dialog')
        @include('dnd.reports.partials.section-preview-dialog')
        @include('dnd.reports.partials.full-preview-dialog')
        @include('dnd.reports.partials.save-preset-dialog', ['canManageSharedPresets' => $canManageSharedPresets])
        <x-ui.confirm-dialog
            id="dndReportsDeletePresetDialog"
            title="Delete Saved Preset?"
            variant="danger"
            confirm-label="Delete Preset"
            confirm-variant="danger"
            @close="pendingDeletePreset = null"
        >
            <p class="text-sm text-[var(--ui-ink)]">
                Are you sure you want to delete <strong x-text="pendingDeletePreset?.name || 'this preset'"></strong>? This action cannot be undone.
            </p>
            <x-slot:footer>
                <x-ui.button type="button" variant="secondary" data-dialog-close x-bind:disabled="deletingPreset">Cancel</x-ui.button>
                <x-ui.button type="button" variant="danger" x-bind:disabled="deletingPreset" @click="confirmDeletePreset()">
                    <span x-text="deletingPreset ? 'Deleting…' : 'Delete Preset'">Delete Preset</span>
                </x-ui.button>
            </x-slot:footer>
        </x-ui.confirm-dialog>
        @include('dnd.reports.partials.bulk-add-dialog', ['canManageSharedPresets' => $canManageSharedPresets])
        @include('dnd.reports.partials.export-dialog')

        @if ($canViewHistoryUi)
            @include('dnd.reports.partials.history-drawer')
        @endif

        {{-- Transient Toast Notification --}}
        <template x-if="toast">
            <div
                role="status"
                aria-live="polite"
                class="dnd-reports-toast"
                x-bind:class="{
                    'is-error': toast.type === 'error',
                    'is-warning': toast.type === 'warning',
                    'is-success': toast.type === 'success',
                }"
            >
                <span class="flex-1 min-w-0" x-text="toast.message"></span>
                <button
                    type="button"
                    class="p-1 rounded hover:bg-white/15 focus-visible:outline focus-visible:outline-2 focus-visible:outline-white"
                    aria-label="Dismiss notification"
                    @click="dismissToast()"
                >
                    <x-icons.x width="15" height="15" aria-hidden="true" />
                </button>
            </div>
        </template>
    </div>
</x-app-layout>
