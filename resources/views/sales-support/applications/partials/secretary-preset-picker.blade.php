<div x-data="ltoSecretaryPresetPicker(@js($directorySecretaryPresets ?? []))">
    <x-ui.dialog id="ltoSecretaryPresetPickerDialog" title="Select Corporate Secretary Preset" size="lg" variant="info"
        description="Choose a saved Corporate Secretary preset to auto-populate Secretary's Certificate and Corporate Secretary IDs, or upload a custom file.">
        <x-slot:icon>
            <x-icons.users width="19" height="19" />
        </x-slot:icon>

        <div class="grid gap-3">
            <template x-if="presets.length === 0">
                <div class="rounded-xl border border-dashed border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-5 text-center text-xs text-[var(--ui-ink-muted)]">
                    No Corporate Secretary presets saved yet. Add one under <strong>Documents Directory → LTO Presets → Corporate Secretaries</strong>, or upload a file directly below.
                </div>
            </template>

            <template x-for="preset in presets" :key="preset.id">
                <article class="flex flex-col gap-3 rounded-xl border border-[var(--ui-border)] bg-[var(--ui-surface)] p-3.5 transition-colors hover:border-[var(--ui-cobalt-600)]">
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
                        <button type="button" class="ui-btn ui-btn-primary ui-btn-sm shrink-0"
                            :disabled="applyingId !== null"
                            @click="applyPreset(preset)">
                            <span x-text="applyingId === preset.id ? 'Applying…' : 'Use Preset'"></span>
                        </button>
                    </div>

                    <div class="grid gap-2 sm:grid-cols-2">
                        <div class="rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] px-3 py-2">
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-[var(--ui-ink-muted)]">Secretary's Certificate</p>
                            <template x-if="preset.secretary_certificate">
                                <div class="mt-1.5 flex items-center gap-2">
                                    <template x-if="preset.secretary_certificate.is_image">
                                        <img :src="preset.secretary_certificate.preview_url" :alt="preset.secretary_certificate.name" class="h-8 w-8 shrink-0 rounded border border-[var(--ui-border)] object-cover">
                                    </template>
                                    <template x-if="preset.secretary_certificate.is_pdf">
                                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded border border-[#fecaca] bg-[#fef2f2] text-[9px] font-extrabold text-[#b91c1c]">PDF</span>
                                    </template>
                                    <span class="truncate text-xs font-medium text-[var(--ui-ink-strong)]" x-text="preset.secretary_certificate.name"></span>
                                </div>
                            </template>
                            <template x-if="!preset.secretary_certificate">
                                <p class="mt-1 text-xs text-[var(--ui-ink-muted)]">Not attached on preset (only IDs will be filled)</p>
                            </template>
                        </div>

                        <div class="rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] px-3 py-2">
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-[var(--ui-ink-muted)]">
                                Corporate Secretary IDs (<span x-text="preset.id_documents.length"></span>)
                            </p>
                            <div class="mt-1.5 grid gap-1.5">
                                <template x-for="doc in preset.id_documents" :key="doc.id">
                                    <div class="flex items-center gap-2">
                                        <template x-if="doc.is_image">
                                            <img :src="doc.preview_url" :alt="doc.name" class="h-8 w-8 shrink-0 rounded border border-[var(--ui-border)] object-cover">
                                        </template>
                                        <template x-if="doc.is_pdf">
                                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded border border-[#fecaca] bg-[#fef2f2] text-[9px] font-extrabold text-[#b91c1c]">PDF</span>
                                        </template>
                                        <span class="truncate text-xs font-medium text-[var(--ui-ink-strong)]" x-text="doc.name"></span>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>
                </article>
            </template>
        </div>

        <x-slot:footer>
            <x-ui.button type="button" variant="secondary" @click="chooseCustomFile()" x-bind:disabled="applyingId !== null">
                <x-icons.upload width="14" height="14" />
                Upload Custom File
            </x-ui.button>
            <x-ui.button type="button" variant="ghost" data-dialog-close x-bind:disabled="applyingId !== null">Cancel</x-ui.button>
        </x-slot:footer>
    </x-ui.dialog>
</div>
