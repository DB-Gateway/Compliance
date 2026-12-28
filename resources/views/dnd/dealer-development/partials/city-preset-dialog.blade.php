<x-ui.dialog
    id="manageCityPresetDialog"
    x-ref="cityPresetDialog"
    class="dd-manage-dialog"
    aria-labelledby="city-preset-title"
    aria-describedby="city-preset-description"
    size="lg"
    :dismissible="false"
    @cancel="if (isSavingCityPreset) $event.preventDefault()"
>
    <x-slot:icon>
        <x-icons.map-pin width="18" height="18" />
    </x-slot:icon>

    <x-slot:header>
        <h2 id="city-preset-title" class="ui-dialog-title">Manage City / Municipality</h2>
        <p id="city-preset-description" class="ui-dialog-description">
            Add, rename, reassign regions, or remove city and municipality presets. Entries assigned to dealers are locked from removal.
        </p>
    </x-slot:header>

    {{-- Pinned Composer (1 row: City / Municipality + Assigned Region + Add) --}}
    <form id="city-preset-form" class="dd-manage-composer" @submit.prevent="saveCityPreset()" novalidate>
        <div class="grid items-start gap-2.5 sm:grid-cols-2">
            <div class="ui-field">
                <div class="flex items-center justify-between gap-2">
                    <label for="city-preset-name" class="text-xs font-semibold text-[var(--ui-ink-strong)]">
                        <span>New city or municipality</span>
                    </label>
                    <span class="text-[11px] tabular-nums text-[var(--ui-ink-subtle)]" x-text="`${newCityPresetName.trim().length} / 120`">0 / 120</span>
                </div>
                <x-ui.input
                    id="city-preset-name"
                    name="city-preset-name"
                    x-ref="newCityPresetInput"
                    class="bg-[var(--ui-surface)]"
                    placeholder="e.g., Lipa City"
                    x-model="newCityPresetName"
                    @input="cityPresetCityError = ''; cityPresetError = ''; cityPresetFeedback = ''"
                    x-bind:aria-invalid="cityPresetCityError ? 'true' : null"
                    aria-describedby="city-preset-name-error"
                    maxlength="120"
                    autocomplete="off"
                />
                <p id="city-preset-name-error" class="ui-field-error" role="alert"
                    x-show="cityPresetCityError" x-text="cityPresetCityError" x-cloak></p>
            </div>

            <div class="ui-field">
                <label for="city-preset-region" class="text-xs font-semibold text-[var(--ui-ink-strong)]">
                    <span>Assigned region</span>
                </label>
                <div class="flex items-center gap-2">
                    <x-ui.select
                        id="city-preset-region"
                        name="city-preset-region"
                        class="min-w-0 flex-1 bg-[var(--ui-surface)]"
                        x-model="newCityPresetRegion"
                        @change="cityPresetRegionError = ''; cityPresetError = ''; cityPresetFeedback = ''"
                        x-bind:aria-invalid="cityPresetRegionError ? 'true' : null"
                        aria-describedby="city-preset-region-error"
                    >
                        <option value="">Select region</option>
                        @foreach ($regionOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.button
                        type="submit"
                        variant="primary"
                        size="sm"
                        class="shrink-0"
                        x-bind:aria-busy="isSavingCityPreset"
                        x-bind:disabled="isSavingCityPreset || newCityPresetName.trim() === '' || newCityPresetRegion === ''"
                    >
                        <x-slot:icon><x-icons.plus width="14" height="14" /></x-slot:icon>
                        <span x-text="isSavingCityPreset && !editingCityPresetId && !confirmingDeleteCityPresetId ? 'Adding…' : 'Add'">Add</span>
                    </x-ui.button>
                </div>
                <p id="city-preset-region-error" class="ui-field-error" role="alert"
                    x-show="cityPresetRegionError" x-text="cityPresetRegionError" x-cloak></p>
            </div>
        </div>
    </form>

    {{-- Search Filter Bar right above locations --}}
    <div class="dd-manage-toolbar">
        <div class="relative min-w-0 flex-1">
            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-[var(--ui-ink-subtle)]" aria-hidden="true">
                <x-icons.search width="14" height="14" />
            </span>
            <input
                type="text"
                id="city-preset-search"
                class="ui-input w-full !py-1.5 !pl-8 !pr-8 text-xs"
                placeholder="Search city, municipality, or region..."
                aria-label="Search locations"
                x-model="cityPresetSearch"
                autocomplete="off"
            >
            <button
                type="button"
                class="absolute inset-y-0 right-2 flex items-center px-1 text-[var(--ui-ink-subtle)] hover:text-[var(--ui-ink-strong)]"
                aria-label="Clear location search"
                x-show="cityPresetSearch !== ''"
                @click="cityPresetSearch = ''"
                x-cloak
            >
                <x-icons.x width="13" height="13" />
            </button>
        </div>
        <span
            class="shrink-0 text-xs tabular-nums text-[var(--ui-ink-muted)]"
            x-text="cityPresetSearch.trim() === '' ? `${cityPresets.length} ${cityPresets.length === 1 ? 'location' : 'locations'}` : `${filteredManageCityPresets.length} of ${cityPresets.length}`"
        ></span>
    </div>

    {{-- Single Unified Scrollable List (All presets editable & removable) --}}
    <div class="dd-manage-scroll">
        <div
            class="mb-3 flex items-center gap-2 rounded-[var(--ui-radius-md)] border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-medium text-emerald-800"
            role="status"
            aria-live="polite"
            x-show="cityPresetFeedback !== ''"
            x-cloak
        >
            <x-icons.circle-check width="14" height="14" class="shrink-0 text-emerald-600" aria-hidden="true" />
            <span x-text="cityPresetFeedback"></span>
        </div>

        <p class="ui-field-error mb-3" role="alert" x-show="cityPresetError" x-text="cityPresetError" x-cloak></p>

        <div class="overflow-hidden rounded-[var(--ui-radius-md)] border border-[var(--ui-border)] bg-[var(--ui-surface)]">
            <ul class="divide-y divide-[var(--ui-divider)]">
                <template x-for="preset in filteredManageCityPresets" :key="preset.id ?? preset.city">
                    <li class="px-3.5 py-2.5 transition-colors hover:bg-[var(--ui-surface-subtle)]/50">
                        {{-- Inline Edit (City / Municipality + Region) --}}
                        <template x-if="String(editingCityPresetId) === String(preset.id)">
                            <form class="grid gap-2" @submit.prevent="saveEditCityPreset()">
                                <div class="grid gap-2 sm:grid-cols-2">
                                    <input
                                        type="text"
                                        class="ui-input !py-1.5 text-sm min-w-0"
                                        maxlength="120"
                                        aria-label="City or municipality name"
                                        placeholder="City or municipality"
                                        x-model="editCityPresetName"
                                        @input="cityPresetError = ''"
                                        @keydown.escape.prevent="cancelEditCityPreset()"
                                        x-init="$nextTick(() => { $el.focus(); $el.select(); })"
                                        required
                                    >
                                    <select
                                        class="ui-select !py-1.5 text-sm min-w-0"
                                        aria-label="Assigned region"
                                        x-model="editCityPresetRegion"
                                        @change="cityPresetError = ''"
                                        @keydown.escape.prevent="cancelEditCityPreset()"
                                        required
                                    >
                                        <option value="">Select region</option>
                                        @foreach ($regionOptions as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-[11px] text-[var(--ui-ink-muted)]" x-show="preset.inUse" x-cloak>
                                        Saving updates all dealers currently assigned to this location.
                                    </p>
                                    <div class="ml-auto flex items-center gap-1.5">
                                        <x-ui.button type="button" size="sm" variant="secondary"
                                            x-bind:disabled="isSavingCityPreset" @click="cancelEditCityPreset()">
                                            Cancel
                                        </x-ui.button>
                                        <x-ui.button type="submit" size="sm" variant="primary"
                                            x-bind:disabled="isSavingCityPreset || editCityPresetName.trim() === '' || editCityPresetRegion === ''">
                                            <span x-text="isSavingCityPreset ? 'Saving…' : 'Save'">Save</span>
                                        </x-ui.button>
                                    </div>
                                </div>
                            </form>
                        </template>

                        {{-- Inline Delete Confirmation --}}
                        <template x-if="String(confirmingDeleteCityPresetId) === String(preset.id) && String(editingCityPresetId) !== String(preset.id)">
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-[var(--ui-radius-sm)] bg-red-50 px-3 py-1.5">
                                <span class="text-xs font-medium text-red-800">
                                    Remove <strong x-text="preset.city"></strong> (<span x-text="preset.region"></span>) permanently?
                                </span>
                                <div class="flex items-center gap-1.5">
                                    <x-ui.button type="button" size="sm" variant="secondary"
                                        x-bind:disabled="isSavingCityPreset" @click="cancelSingleCityPresetDelete()">
                                        Cancel
                                    </x-ui.button>
                                    <x-ui.button type="button" size="sm" variant="danger"
                                        x-bind:disabled="isSavingCityPreset" @click="confirmSingleCityPresetDelete(preset.id)">
                                        <span x-text="isSavingCityPreset ? 'Removing…' : 'Remove'">Remove</span>
                                    </x-ui.button>
                                </div>
                            </div>
                        </template>

                        {{-- Standard Row --}}
                        <template x-if="String(editingCityPresetId) !== String(preset.id) && String(confirmingDeleteCityPresetId) !== String(preset.id)">
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex min-w-0 flex-1 items-start gap-2.5">
                                    <input
                                        type="checkbox"
                                        class="mt-1 rounded border-slate-400"
                                        :value="String(preset.id)"
                                        x-model="selectedCityPresetIds"
                                        :disabled="preset.inUse || isSavingCityPreset || !preset.id"
                                        :aria-label="'Select ' + preset.city + ' to remove'"
                                        @change="cityPresetError = ''"
                                    >
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="min-w-0 truncate text-sm font-medium text-[var(--ui-ink-strong)]" x-text="preset.city" :title="preset.city"></span>
                                            <x-ui.badge variant="info" size="sm" x-show="!cityManualMode && String(lease.city || '').toLowerCase() === preset.city.toLowerCase()" x-cloak>Selected</x-ui.badge>
                                            <x-ui.badge variant="in-progress" size="sm" x-show="preset.inUse" x-cloak>In use</x-ui.badge>
                                        </div>
                                        <p class="mt-0.5 text-xs text-[var(--ui-ink-muted)]" x-text="preset.region"></p>
                                    </div>
                                </div>

                                <div class="flex shrink-0 items-center gap-0.5">
                                    <button type="button" class="dd-manage-row-btn"
                                        :aria-label="'Rename ' + preset.city" :disabled="isSavingCityPreset || !preset.id"
                                        @click="startEditCityPreset(preset)">
                                        <x-icons.pencil width="13" height="13" aria-hidden="true" />
                                        <span>Rename</span>
                                    </button>
                                    <button type="button" class="dd-manage-row-btn is-danger"
                                        :disabled="preset.inUse || isSavingCityPreset || !preset.id"
                                        :title="preset.inUse ? 'In use by one or more dealers — change dealer locations before removing' : 'Remove city or municipality'"
                                        :aria-label="'Remove ' + preset.city"
                                        @click="requestSingleCityPresetDelete(preset.id)">
                                        <x-icons.trash-2 width="13" height="13" aria-hidden="true" />
                                        <span>Remove</span>
                                    </button>
                                </div>
                            </div>
                        </template>
                    </li>
                </template>
                <li class="px-4 py-8 text-center text-xs text-[var(--ui-ink-muted)]" x-show="cityPresets.length > 0 && filteredManageCityPresets.length === 0" x-cloak>
                    No locations match "<span class="font-medium text-[var(--ui-ink-strong)]" x-text="cityPresetSearch.trim()"></span>".
                </li>
                <li class="px-4 py-8 text-center text-xs text-[var(--ui-ink-muted)]" x-show="!cityPresets.length" x-cloak>
                    No cities or municipalities configured yet.
                </li>
            </ul>
        </div>
    </div>

    <x-slot:footer>
        <div class="mr-auto flex items-center gap-2">
            <x-ui.button
                type="button"
                variant="danger"
                size="sm"
                x-show="selectedCityPresetIds.length > 0"
                x-cloak
                x-bind:aria-busy="isSavingCityPreset"
                x-bind:disabled="isSavingCityPreset"
                @click="removeSelectedCityPresets()"
            >
                <x-slot:icon><x-icons.trash-2 width="13" height="13" /></x-slot:icon>
                <span x-text="isSavingCityPreset ? 'Removing…' : `Remove selected (${selectedCityPresetIds.length})`">Remove selected</span>
            </x-ui.button>
        </div>
        <x-ui.button type="button" variant="secondary" data-dialog-close x-bind:disabled="isSavingCityPreset">
            Cancel
        </x-ui.button>
        <x-ui.button type="button" variant="primary" x-bind:disabled="isSavingCityPreset" @click="saveAndCloseCityPresetDialog()">
            Save
        </x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
