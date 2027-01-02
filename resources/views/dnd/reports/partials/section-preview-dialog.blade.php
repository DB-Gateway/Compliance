<x-ui.dialog
    id="dnd-reports-section-preview-dialog"
    size="xl"
    class="dnd-reports-dialog dnd-reports-dialog-xl"
    title="Section Preview"
>
    <template x-if="previewSection">
        <div
            class="grid gap-3"
            @keydown.window.arrow-left="if (document.getElementById('dnd-reports-section-preview-dialog')?.open) prevPreviewSection()"
            @keydown.window.arrow-right="if (document.getElementById('dnd-reports-section-preview-dialog')?.open) nextPreviewSection()"
        >
            {{-- Header bar with Prev/Next section nav --}}
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--ui-divider)] pb-3">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-mono text-xs font-semibold text-[var(--ui-ink-subtle)] tabular-nums" x-text="`${String(previewSectionIndex + 1).padStart(2, '0')} / ${String(sections.length).padStart(2, '0')}`"></span>
                        <span class="dnd-reports-type-badge" x-bind:class="sectionTypeBadgeClass(previewSection.type)" x-text="sectionTypeLabel(previewSection.type)"></span>
                        <h3 class="text-base font-bold text-[var(--ui-ink-strong)] truncate" x-text="previewSection.title"></h3>
                    </div>
                    <p class="mt-1 text-xs text-[var(--ui-ink-muted)]" x-show="previewSection.type === 'matrix' || previewSection.type === 'bar'">
                        Click any cell or bar to inspect matching dealers.
                    </p>
                </div>

                <div class="flex items-center gap-1.5 shrink-0">
                    <button
                        type="button"
                        class="dnd-reports-nav-btn"
                        x-bind:disabled="previewSectionIndex <= 0"
                        @click="prevPreviewSection()"
                    >
                        <x-icons.arrow-left width="13" height="13" aria-hidden="true" />
                        <span>Prev</span>
                    </button>
                    <button
                        type="button"
                        class="dnd-reports-nav-btn"
                        x-bind:disabled="previewSectionIndex < 0 || previewSectionIndex >= sections.length - 1"
                        @click="nextPreviewSection()"
                    >
                        <span>Next</span>
                        <x-icons.arrow-right width="13" height="13" aria-hidden="true" />
                    </button>
                </div>
            </div>

            {{-- Active Filter Chips --}}
            <template x-if="globalActiveFilterCount > 0 || (previewSection.filters || []).some(f => f.values && f.values.length > 0)">
                <div class="flex flex-wrap items-center gap-1.5 rounded-lg border border-[var(--ui-divider)] bg-[var(--ui-surface-subtle)] px-3 py-2">
                    <x-icons.filter width="12" height="12" class="text-[var(--ui-ink-subtle)]" aria-hidden="true" />
                    <template x-for="(rule, gIdx) in globalFilters.filter(f => f.values && f.values.length > 0)" :key="`pg-${gIdx}`">
                        <span class="rounded border border-[var(--ui-border)] bg-[var(--ui-surface)] px-2 py-0.5 text-[11px] font-medium text-[var(--ui-ink)]" x-text="`Global: ${describeFilterRule(rule)}`"></span>
                    </template>
                    <template x-for="(rule, sIdx) in (previewSection.filters || []).filter(f => f.values && f.values.length > 0)" :key="`ps-${sIdx}`">
                        <span class="rounded border border-[var(--ui-border)] bg-[var(--ui-surface)] px-2 py-0.5 text-[11px] font-medium text-[var(--ui-ink)]" x-text="describeFilterRule(rule)"></span>
                    </template>
                </div>
            </template>

            {{-- Preview Body + Embedded Drill-Down Inspector --}}
            <div class="dnd-reports-preview-split">
                <div class="min-w-0 flex-1" x-data="{ get section() { return previewSection; } }">
                    <template x-if="previewSection.type === 'matrix'">
                        @include('dnd.reports.partials.preview-matrix')
                    </template>
                    <template x-if="previewSection.type === 'tabular'">
                        @include('dnd.reports.partials.preview-tabular')
                    </template>
                    <template x-if="previewSection.type === 'bar'">
                        @include('dnd.reports.partials.preview-bar')
                    </template>
                </div>

                <template x-if="previewDrillData">
                    <aside class="dnd-reports-drill-aside" aria-label="Drill-down inspector">
                        <div class="flex items-start justify-between gap-2 border-b border-[var(--ui-border)] bg-[var(--ui-surface)] px-3.5 py-2.5">
                            <div class="min-w-0">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-[var(--ui-cobalt-700)]">Drill-Down</p>
                                <p class="truncate text-xs font-bold text-[var(--ui-ink-strong)]" x-text="previewDrillData.title"></p>
                                <p class="text-[11px] text-[var(--ui-ink-muted)]" x-text="previewDrillData.subtitle"></p>
                            </div>
                            <button
                                type="button"
                                class="dnd-reports-icon-btn"
                                aria-label="Close drill-down inspector"
                                @click="previewDrillData = null"
                            >
                                <x-icons.x width="14" height="14" aria-hidden="true" />
                            </button>
                        </div>

                        <div class="flex-1 overflow-y-auto p-3 space-y-2" style="max-height: 52vh;">
                            <template x-for="rec in previewDrillData.rows" :key="rec.id">
                                <div class="rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface)] p-3 text-xs">
                                    <div class="flex items-start justify-between gap-2">
                                        <a x-bind:href="rec.dealerUrl" class="font-bold text-[var(--ui-cobalt-700)] hover:underline" x-text="rec.dealer"></a>
                                        <span
                                            class="ui-badge ui-badge-sm shrink-0"
                                            x-bind:class="{
                                                'ui-badge-resolved': rec.leaseStatus === 'Active',
                                                'ui-badge-in-progress': rec.leaseStatus === 'Expiring',
                                                'ui-badge-denied': rec.leaseStatus === 'Expired',
                                                'ui-badge-neutral': rec.leaseStatus === 'Not available',
                                            }"
                                            x-text="rec.leaseStatus"
                                        ></span>
                                    </div>
                                    <p class="mt-0.5 text-[11px] text-[var(--ui-ink-muted)]" x-text="`${rec.region} · ${rec.facilityClass}`"></p>
                                    <div class="mt-2 flex items-center justify-between border-t border-[var(--ui-divider)] pt-2 text-[11px] tabular-nums">
                                        <span class="font-semibold text-[var(--ui-ink-strong)]" x-text="rec.ownership === 'Owned' ? 'Owned' : formatCurrency(rec.monthlyRent)"></span>
                                        <span class="text-[var(--ui-ink-muted)]" x-text="rec.remainingValidityDays !== null && rec.remainingValidityDays !== undefined ? `${rec.remainingValidityDays}d left` : 'N/A'"></span>
                                    </div>
                                    <div class="mt-1.5 flex items-center gap-3 text-[11px] font-semibold">
                                        <a x-bind:href="rec.dealerUrl" class="inline-flex items-center gap-1 text-[var(--ui-cobalt-700)] hover:underline">
                                            Dealer <x-icons.external-link width="10" height="10" aria-hidden="true" />
                                        </a>
                                        <template x-if="rec.leaseUrl">
                                            <a x-bind:href="rec.leaseUrl" class="inline-flex items-center gap-1 text-[var(--ui-cobalt-700)] hover:underline">
                                                Lease <x-icons.external-link width="10" height="10" aria-hidden="true" />
                                            </a>
                                        </template>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </aside>
                </template>
            </div>
        </div>
    </template>

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" size="sm" data-dialog-close>Close</x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
