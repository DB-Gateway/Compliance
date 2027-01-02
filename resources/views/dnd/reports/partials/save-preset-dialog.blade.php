<x-ui.dialog
    id="dnd-reports-save-preset-dialog"
    size="lg"
    class="dnd-reports-dialog dnd-reports-dialog-lg"
    title="Report Preset"
    description="Manage preset details and the sections included in this preset."
>
    <form class="grid gap-4" @submit.prevent="submitSavePreset()">
        <div class="grid gap-3 md:grid-cols-2">
            <div class="ui-field">
                <label for="dnd-preset-name" class="ui-field-label">Preset Name <span class="ui-field-required">*</span></label>
                <input
                    id="dnd-preset-name"
                    type="text"
                    class="ui-input"
                    maxlength="120"
                    required
                    x-model="savePresetForm.name"
                    placeholder="e.g. Monthly NCR Lease Review"
                />
            </div>

            @if ($canManageSharedPresets)
                <div class="ui-field">
                    <label for="dnd-preset-scope" class="ui-field-label">Visibility</label>
                    <select id="dnd-preset-scope" class="ui-select" x-model="savePresetForm.scope">
                        <option value="personal">Personal (only me)</option>
                        <option value="shared">Shared (all DND & Admin users)</option>
                    </select>
                </div>
            @endif
        </div>

        <div class="ui-field">
            <label for="dnd-preset-description" class="ui-field-label">Description</label>
            <textarea
                id="dnd-preset-description"
                class="ui-textarea"
                style="min-height: 60px;"
                maxlength="255"
                x-model="savePresetForm.description"
                placeholder="Optional note about what this preset shows"
            ></textarea>
        </div>

        <div class="grid gap-2 border-t border-[var(--ui-divider)] pt-3">
            <div class="flex items-center justify-between">
                <span class="dnd-reports-control-label mb-0">
                    Sections (<span x-text="sections.length"></span>)
                </span>
                <span class="text-[11px] text-[var(--ui-ink-muted)]">Edit titles, reorder, or remove sections saved in this preset.</span>
            </div>

            <template x-if="sections.length === 0">
                <p class="rounded-lg border border-dashed border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] px-3 py-3 text-center text-xs text-[var(--ui-ink-muted)]">
                    No sections in this preset yet.
                </p>
            </template>

            <div class="grid max-h-60 gap-1.5 overflow-y-auto pr-0.5">
                <template x-for="(sec, idx) in sections" :key="sec.id || idx">
                    <div class="flex items-center gap-2 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] px-2.5 py-1.5">
                        <span class="font-mono text-[11px] font-semibold text-[var(--ui-ink-subtle)] tabular-nums" x-text="String(idx + 1).padStart(2, '0')"></span>
                        <span class="dnd-reports-type-badge shrink-0" x-bind:class="sectionTypeBadgeClass(sec.type)" x-text="sectionTypeLabel(sec.type)"></span>
                        <input
                            type="text"
                            class="ui-input !h-8 min-w-0 flex-1 !text-xs"
                            maxlength="120"
                            x-model="sec.title"
                            @input="sec.customTitle = $event.target.value.trim() !== ''"
                            :aria-label="`Section ${idx + 1} title`"
                        />
                        <button type="button" class="dnd-reports-icon-btn" title="Move up" :disabled="idx === 0" @click="moveSection(idx, -1)">
                            <x-icons.arrow-up width="13" height="13" aria-hidden="true" />
                        </button>
                        <button type="button" class="dnd-reports-icon-btn" title="Move down" :disabled="idx === sections.length - 1" @click="moveSection(idx, 1)">
                            <x-icons.arrow-down width="13" height="13" aria-hidden="true" />
                        </button>
                        <button type="button" class="dnd-reports-icon-btn dnd-reports-icon-btn-danger" title="Remove section" @click="removeSection(idx)">
                            <x-icons.trash-2 width="13" height="13" aria-hidden="true" />
                        </button>
                    </div>
                </template>
            </div>
        </div>

        <template x-if="savePresetForm.error">
            <x-ui.field-error x-text="savePresetForm.error" />
        </template>
    </form>

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" size="sm" data-dialog-close>Cancel</x-ui.button>
        <x-ui.button
            type="button"
            variant="primary"
            size="sm"
            x-bind:disabled="savePresetForm.saving"
            @click="submitSavePreset()"
        >
            <span x-text="savePresetForm.saving ? 'Saving…' : (savePresetForm.mode === 'update' ? 'Update Preset' : 'Save Preset')"></span>
        </x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
