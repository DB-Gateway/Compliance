<x-ui.dialog
    id="dnd-reports-history-drawer"
    class="dnd-reports-dialog dnd-reports-history-dialog"
    title="Export History"
    description="Generated PDF and Excel reports stored with private retention."
>
    <div class="grid gap-3">
        <div class="flex items-center justify-between gap-2">
            <span class="text-xs text-[var(--ui-ink-muted)]" x-text="`${historyState.total} export(s) recorded`"></span>
            <button
                type="button"
                class="ui-btn ui-btn-ghost ui-btn-sm"
                :disabled="historyState.loading"
                @click="refreshHistory()"
            >
                <x-icons.refresh-cw width="13" height="13" aria-hidden="true" />
                Refresh
            </button>
        </div>

        <template x-if="historyState.loading && historyState.jobs.length === 0">
            <div class="dnd-reports-empty">Loading export history…</div>
        </template>

        <template x-if="historyState.error">
            <div role="alert" class="p-2.5 rounded-[var(--ui-radius-sm)] bg-[var(--ui-status-danger-bg)] border border-[var(--ui-crimson-border)] text-xs font-semibold text-[var(--ui-crimson-700)]" x-text="historyState.error"></div>
        </template>

        <template x-if="!historyState.loading && !historyState.error && historyState.jobs.length === 0">
            <div class="dnd-reports-empty">No report exports have been generated yet.</div>
        </template>

        <div class="grid gap-2">
            <template x-for="job in historyState.jobs" :key="job.id">
                <div class="p-3 border border-[var(--ui-border)] rounded-[var(--ui-radius-md)] bg-[var(--ui-surface)] grid gap-1.5">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="text-sm font-bold text-[var(--ui-ink-strong)] truncate" x-text="job.title"></p>
                            <p class="text-xs text-[var(--ui-ink-muted)]" x-text="`${(job.format || '').toUpperCase()} · ${job.sectionCount} sections · ${job.rowCount} rows · ${formatFileSize(job.fileSize)}`"></p>
                        </div>
                        <span
                            class="ui-badge ui-badge-sm shrink-0"
                            :class="{
                                'ui-badge-resolved': job.status === 'completed',
                                'ui-badge-denied': job.status === 'failed',
                                'ui-badge-neutral': job.status !== 'completed' && job.status !== 'failed',
                            }"
                            x-text="job.status"
                        ></span>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-[var(--ui-ink-muted)]">
                        <span x-text="`${formatDateTime(job.createdAt)}${job.requestedBy ? ' · ' + job.requestedBy : ''}`"></span>
                        <template x-if="job.status === 'completed' && job.downloadUrl">
                            <a :href="job.downloadUrl" class="inline-flex items-center gap-1 font-bold text-[var(--ui-cobalt-700)] hover:underline">
                                <x-icons.download width="12" height="12" aria-hidden="true" />
                                Download
                            </a>
                        </template>
                    </div>
                </div>
            </template>
        </div>
    </div>

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" size="sm" data-dialog-close>Close</x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
