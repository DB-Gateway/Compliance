<div x-data="ltoSecretaryPresetPicker(@js($directorySecretaryPresets ?? []))">
    <x-ui.dialog id="ltoSecretaryPresetPickerDialog" title="Select Corporate Secretary Preset" size="lg" variant="info"
        description="Choose a saved Corporate Secretary preset to auto-populate Secretary's Certificate and Corporate Secretary IDs, or upload a custom file.">
        <x-slot:icon>
            <x-icons.users width="19" height="19" />
        </x-slot:icon>

        <div class="grid gap-3" role="radiogroup" aria-label="Corporate Secretary presets">
            <template x-if="presets.length === 0">
                <div class="rounded-xl border border-dashed border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-5 text-center text-xs text-[var(--ui-ink-muted)]">
                    No Corporate Secretary presets saved yet. Add one under <strong>Documents Directory → LTO Presets → Corporate Secretaries</strong>, or upload a file directly below.
                </div>
            </template>

            <template x-for="preset in presets" :key="preset.id">
                <article
                    role="radio"
                    tabindex="0"
                    :aria-checked="selectedPresetId === preset.id ? 'true' : 'false'"
                    class="flex cursor-pointer flex-col gap-3 rounded-xl border p-3.5 transition-all focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--ui-cobalt-600)]"
                    :class="selectedPresetId === preset.id
                        ? 'border-[var(--ui-cobalt-600)] bg-[#eff6ff]/70 ring-2 ring-[var(--ui-cobalt-600)]/20'
                        : 'border-[var(--ui-border)] bg-[var(--ui-surface)] hover:border-[var(--ui-cobalt-600)]/60'"
                    @click="selectPreset(preset)"
                    @keydown.enter.self.prevent="selectPreset(preset)"
                    @keydown.space.self.prevent="selectPreset(preset)"
                >
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-sm font-bold text-[var(--ui-ink-strong)]" x-text="preset.name"></h3>
                                <template x-if="preset.is_default">
                                    <span class="ui-badge ui-badge-neutral ui-badge-sm">Default</span>
                                </template>
                            </div>
                            <p class="text-xs text-[var(--ui-ink-muted)]" x-show="preset.designation" x-text="preset.designation"></p>
                        </div>
                        <span
                            class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full border-2 transition-colors"
                            :class="selectedPresetId === preset.id
                                ? 'border-[var(--ui-cobalt-600)] bg-[var(--ui-cobalt-600)] text-white'
                                : 'border-[var(--ui-border-strong,#94a3b8)] bg-[var(--ui-surface)]'"
                            aria-hidden="true"
                        >
                            <svg x-show="selectedPresetId === preset.id" x-cloak viewBox="0 0 16 16" class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m3.5 8.5 3 3 6-6.5"/></svg>
                        </span>
                    </div>

                    <div class="grid gap-2 sm:grid-cols-2">
                        <div class="rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface)] px-3 py-2">
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-[var(--ui-ink-muted)]">Secretary's Certificate</p>
                            <template x-if="preset.secretary_certificate">
                                <div class="mt-1.5 flex items-center gap-2">
                                    <template x-if="preset.secretary_certificate.is_image">
                                        <img :src="preset.secretary_certificate.preview_url" :alt="preset.secretary_certificate.name" class="h-8 w-8 shrink-0 rounded border border-[var(--ui-border)] object-cover">
                                    </template>
                                    <template x-if="preset.secretary_certificate.is_pdf">
                                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded border border-[#fecaca] bg-[#fef2f2] text-[9px] font-extrabold text-[#b91c1c]">PDF</span>
                                    </template>
                                    <span class="min-w-0 flex-1 truncate text-xs font-medium text-[var(--ui-ink-strong)]" x-text="preset.secretary_certificate.name"></span>
                                    <button type="button" class="pl-fm-icon-action !h-7 !w-7 shrink-0"
                                        :aria-label="'View ' + preset.secretary_certificate.name"
                                        title="View"
                                        @click.stop="previewPresetDoc('Secretary\'s Certificate — ' + preset.name, preset.secretary_certificate)">
                                        <x-icons.eye width="14" height="14" aria-hidden="true" />
                                    </button>
                                </div>
                            </template>
                            <template x-if="!preset.secretary_certificate">
                                <p class="mt-1 text-xs text-[var(--ui-ink-muted)]">Not attached on preset (only IDs will be filled)</p>
                            </template>
                        </div>

                        <div class="rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface)] px-3 py-2">
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-[var(--ui-ink-muted)]">
                                Corporate Secretary IDs (<span x-text="effectiveIdDocuments(preset).length"></span>)
                            </p>
                            <div class="mt-1.5 grid gap-1.5">
                                <template x-for="doc in effectiveIdDocuments(preset)" :key="doc.original_id || doc.id">
                                    <div class="grid gap-1.5">
                                        <div class="flex items-center gap-2">
                                            <template x-if="doc.is_image">
                                                <img :src="doc.preview_url" :alt="doc.name" class="h-8 w-8 shrink-0 rounded border border-[var(--ui-border)] object-cover">
                                            </template>
                                            <template x-if="doc.is_pdf">
                                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded border border-[#fecaca] bg-[#fef2f2] text-[9px] font-extrabold text-[#b91c1c]">PDF</span>
                                            </template>
                                            <span class="min-w-0 flex-1 truncate text-xs font-medium text-[var(--ui-ink-strong)]" :title="doc.name" x-text="doc.name"></span>
                                            <button type="button" class="pl-fm-icon-action !h-7 !w-7 shrink-0"
                                                :aria-label="'View ' + doc.name"
                                                title="View"
                                                @click.stop="previewPresetDoc('Corporate Secretary ID — ' + preset.name, doc)">
                                                <x-icons.eye width="14" height="14" aria-hidden="true" />
                                            </button>
                                            <button type="button" class="pl-fm-icon-action !h-7 !w-7 shrink-0 disabled:cursor-not-allowed disabled:opacity-40"
                                                :disabled="otherSecretaryIds(preset, doc).length === 0"
                                                :aria-label="'Replace ' + doc.name"
                                                :title="otherSecretaryIds(preset, doc).length ? 'Replace with another preset ID' : 'No other Corporate Secretary IDs available'"
                                                @click.stop="openReplaceIdModal(preset, doc)">
                                                <x-icons.refresh-cw width="14" height="14" aria-hidden="true" />
                                            </button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>
                </article>
            </template>
        </div>

        <x-slot:footer>
            <x-ui.button type="button" variant="secondary" class="mr-auto" @click="chooseCustomFile()" x-bind:disabled="applyingId !== null">
                <x-icons.upload width="14" height="14" />
                Upload Custom File
            </x-ui.button>
            <x-ui.button type="button" variant="secondary" data-dialog-close x-bind:disabled="applyingId !== null">Cancel</x-ui.button>
            <x-ui.button type="button" variant="primary"
                x-bind:disabled="!selectedPreset || applyingId !== null"
                @click="if (selectedPreset) applyPreset(selectedPreset)">
                <span x-text="applyingId !== null ? 'Applying…' : 'Use Preset'">Use Preset</span>
            </x-ui.button>
        </x-slot:footer>
    </x-ui.dialog>

    <x-ui.dialog id="ltoSecretaryReplaceIdDialog" title="Replace Corporate Secretary ID" size="sm" variant="info"
        description="Choose another Corporate Secretary ID from your saved presets."
        @close="replacingTarget = null">
        <x-slot:icon>
            <x-icons.refresh-cw width="18" height="18" />
        </x-slot:icon>

        <div class="grid gap-2">
            <template x-if="replacementCandidates.length === 0">
                <p class="rounded-lg border border-dashed border-[var(--ui-border)] px-3 py-4 text-center text-xs text-[var(--ui-ink-muted)]">
                    No other Corporate Secretary IDs available.
                </p>
            </template>
            <template x-for="alt in replacementCandidates" :key="alt.id">
                <div class="flex items-center gap-2.5 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface)] px-3 py-2 hover:border-[var(--ui-cobalt-600)]">
                    <template x-if="alt.is_image">
                        <img :src="alt.preview_url" :alt="alt.name" class="h-8 w-8 shrink-0 rounded border border-[var(--ui-border)] object-cover">
                    </template>
                    <template x-if="alt.is_pdf">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded border border-[#fecaca] bg-[#fef2f2] text-[9px] font-extrabold text-[#b91c1c]">PDF</span>
                    </template>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-xs font-medium text-[var(--ui-ink-strong)]" :title="alt.name" x-text="alt.name"></p>
                        <p class="truncate text-[11px] text-[var(--ui-ink-muted)]" x-text="alt.sourcePresetName"></p>
                    </div>
                    <button type="button" class="pl-fm-icon-action !h-7 !w-7 shrink-0"
                        :aria-label="'View ' + alt.name"
                        title="View"
                        @click="previewPresetDoc('Corporate Secretary ID — ' + alt.sourcePresetName, alt)">
                        <x-icons.eye width="14" height="14" aria-hidden="true" />
                    </button>
                    <x-ui.button type="button" variant="primary" size="sm"
                        @click="selectReplacementId(replacingTarget.presetId, replacingTarget.originalDocId, alt)">
                        Select
                    </x-ui.button>
                </div>
            </template>
        </div>

        <x-slot:footer>
            <x-ui.button type="button" variant="secondary" @click="closeReplaceIdModal()">Cancel</x-ui.button>
        </x-slot:footer>
    </x-ui.dialog>
</div>
