<x-ui.panel
    variant="dossier"
    id="section-lto-checklist"
    class="dd-section-panel"
    x-bind:class="sectionPanelClasses('lto-checklist')"
    @focusin="activeLifecycleStep = 'lto-checklist'"
    title="LTO Application Checklist"
    title-id="lto-checklist-heading"
>
    <x-slot:icon>
        <x-icons.clipboard-check width="18" height="18" />
    </x-slot:icon>

    <x-slot:actions>
        <span class="ui-badge ui-badge-sm" :class="applicationSubmitted ? 'ui-badge-resolved' : (readyToSubmit ? 'ui-badge-resolved' : (checklistCompletedCount > 0 ? 'ui-badge-in-progress' : 'ui-badge-cancelled'))">
            <span class="ui-badge-dot" aria-hidden="true"></span>
            <span x-text="applicationSubmitted ? 'Submitted' : (readyToSubmit ? 'Ready' : (checklistCompletedCount > 0 ? 'In Progress' : 'Incomplete'))">Incomplete</span>
        </span>
    </x-slot:actions>

    <div class="pl-checklist-box" id="lto-checklist-box" tabindex="-1">
        <div class="mb-3 flex items-center justify-between gap-2">
            <h3 class="text-xs font-bold uppercase tracking-wide text-[var(--ui-ink-strong)]">Requirements</h3>
            <span class="text-xs font-semibold tabular-nums text-[var(--ui-ink-muted)]" x-text="checklistCompletedCount + '/' + checklistTotalCount + ' ready'">0/13 ready</span>
        </div>

        <div class="pl-checklist-grid">
            <section aria-label="Application and Documents" class="min-w-0">
                <h4 class="mb-1.5 text-[11px] font-semibold text-[var(--ui-ink-muted)]">Application &amp; Documents</h4>
                <ul class="divide-y divide-[var(--ui-divider)]">
                    <template x-for="item in checklistLeftItems" :key="item.key">
                        <li class="pl-checklist-row">
                            <div class="pl-checklist-label">
                                <span class="sr-only" x-text="item.done ? 'Completed:' : 'Pending:'"></span>
                                <span x-show="item.done" x-cloak class="dd-repo-check" aria-hidden="true">
                                    <x-icons.circle-check width="14" height="14" />
                                </span>
                                <span x-show="!item.done" class="inline-grid w-4 shrink-0 place-items-center text-[var(--ui-status-current-accent)]" aria-hidden="true">
                                    <x-icons.clock width="14" height="14" />
                                </span>
                                <span class="min-w-0 break-words" x-text="item.label"></span>
                            </div>
                            <div class="pl-checklist-actions">
                                <span
                                    x-show="item.done"
                                    x-cloak
                                    class="ui-badge ui-badge-resolved ui-badge-sm !font-normal"
                                >Done</span>
                                <span
                                    x-show="!item.done && item.inProgress"
                                    x-cloak
                                    class="ui-badge ui-badge-in-progress ui-badge-sm !font-normal"
                                >Upload Copy</span>
                                <button
                                    type="button"
                                    class="dd-view-pdf-btn"
                                    :aria-label="'Open ' + item.label"
                                    @click="jumpToItem(item.step, item.anchor)"
                                >
                                    <span x-text="item.done ? 'View' : 'Open'">Open</span>
                                    <x-icons.arrow-right width="11" height="11" class="text-[var(--ui-cobalt-700)]" aria-hidden="true" />
                                </button>
                            </div>
                        </li>
                    </template>
                </ul>
            </section>

            <section aria-label="Photos" class="min-w-0">
                <h4 class="mb-1.5 text-[11px] font-semibold text-[var(--ui-ink-muted)]">Photos</h4>
                <ul class="divide-y divide-[var(--ui-divider)]">
                    <template x-for="item in checklistRightItems" :key="item.key">
                        <li class="pl-checklist-row">
                            <div class="pl-checklist-label">
                                <span class="sr-only" x-text="item.done ? 'Completed:' : 'Pending:'"></span>
                                <span x-show="item.done" x-cloak class="dd-repo-check" aria-hidden="true">
                                    <x-icons.circle-check width="14" height="14" />
                                </span>
                                <span x-show="!item.done" class="inline-grid w-4 shrink-0 place-items-center text-[var(--ui-status-current-accent)]" aria-hidden="true">
                                    <x-icons.clock width="14" height="14" />
                                </span>
                                <span class="min-w-0 break-words" x-text="item.label"></span>
                            </div>
                            <div class="pl-checklist-actions">
                                <span
                                    x-show="item.done"
                                    x-cloak
                                    class="ui-badge ui-badge-resolved ui-badge-sm !font-normal"
                                >Done</span>
                                <span
                                    x-show="!item.done && item.inProgress"
                                    x-cloak
                                    class="ui-badge ui-badge-in-progress ui-badge-sm !font-normal"
                                >1/2</span>
                                <button
                                    type="button"
                                    class="dd-view-pdf-btn"
                                    :aria-label="'Open ' + item.label"
                                    @click="jumpToItem(item.step, item.anchor)"
                                >
                                    <span x-text="item.done ? 'View' : 'Open'">Open</span>
                                    <x-icons.arrow-right width="11" height="11" class="text-[var(--ui-cobalt-700)]" aria-hidden="true" />
                                </button>
                            </div>
                        </li>
                    </template>
                </ul>
            </section>
        </div>
    </div>

    <div class="mt-4 border-t border-[var(--ui-divider)] pt-4">
        <div
            class="pl-section-locked-line"
            x-show="!readyToSubmit && !applicationSubmitted"
        >
            <x-icons.lock-keyhole width="14" height="14" class="shrink-0" aria-hidden="true" />
            <span>Complete all 13 checklist items to submit.</span>
        </div>

        <div
            class="pl-permit-actions-row"
            x-show="readyToSubmit && !applicationSubmitted"
            x-cloak
        >
            <p class="m-0 text-xs font-medium text-[var(--ui-status-done)]">All 13 items complete.</p>
            <div class="pl-permit-actions-end">
                <x-ui.button type="button" variant="primary" size="sm" @click="submitApplication()">
                    <x-slot:icon><x-icons.check width="14" height="14" /></x-slot:icon>
                    Submit Application
                </x-ui.button>
            </div>
        </div>

        <div
            class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[var(--ui-status-done-border)] bg-[var(--ui-status-done-bg)] px-3.5 py-2.5 text-xs text-[var(--ui-status-done)]"
            x-show="applicationSubmitted"
            x-cloak
        >
            <span class="inline-flex items-center gap-2 font-semibold">
                <x-icons.circle-check width="15" height="15" aria-hidden="true" />
                <span>Application submitted</span>
            </span>
            <span class="font-medium tabular-nums" x-text="submittedAt"></span>
        </div>
    </div>
</x-ui.panel>
