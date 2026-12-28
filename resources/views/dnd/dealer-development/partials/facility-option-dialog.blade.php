<x-ui.dialog
    id="addFacilityOptionDialog"
    x-ref="facilityOptionDialog"
    class="dd-manage-dialog"
    aria-labelledby="facility-option-title"
    aria-describedby="facility-option-description"
    size="lg"
    :dismissible="false"
    @cancel="if (isSavingFacilityOption) $event.preventDefault()"
>
    <x-slot:icon>
        <x-icons.settings width="18" height="18" />
    </x-slot:icon>

    <x-slot:header>
        <h2 id="facility-option-title" class="ui-dialog-title" x-text="facilityOptionTitle">Manage Options</h2>
        <p id="facility-option-description" class="ui-dialog-description">
            Add, rename, or remove custom options. Built-in defaults and options assigned to dealers are locked.
        </p>
    </x-slot:header>

    {{-- Pinned Composer --}}
    <form id="facility-option-form" class="dd-manage-composer" @submit.prevent="saveFacilityOption()">
        <div class="mb-1.5 flex items-center justify-between gap-2">
            <label for="facility-option-name" class="text-xs font-semibold text-[var(--ui-ink-strong)]">
                New <span class="lowercase" x-text="facilityOptionLabel || 'option'"></span>
            </label>
            <span class="text-[11px] tabular-nums text-[var(--ui-ink-subtle)]" x-text="`${newFacilityOption.trim().length} / 30`">0 / 30</span>
        </div>
        <div class="flex items-center gap-2">
            <x-ui.input
                id="facility-option-name"
                name="facility-option-name"
                class="min-w-0 flex-1 bg-[var(--ui-surface)]"
                placeholder="Enter option name..."
                x-model="newFacilityOption"
                @input="facilityOptionError = ''; facilityOptionFeedback = ''"
                x-bind:aria-invalid="facilityOptionError ? 'true' : null"
                aria-describedby="facility-option-error"
                maxlength="30"
                autocomplete="off"
                autofocus
            />
            <x-ui.button
                type="submit"
                variant="primary"
                size="sm"
                class="shrink-0"
                x-bind:aria-busy="isSavingFacilityOption"
                x-bind:disabled="isSavingFacilityOption || newFacilityOption.trim() === ''"
            >
                <x-slot:icon><x-icons.plus width="14" height="14" /></x-slot:icon>
                <span x-text="isSavingFacilityOption && !renamingFacilityOption && !confirmingDeleteFacilityOption ? 'Adding…' : 'Add'">Add</span>
            </x-ui.button>
        </div>
        <p id="facility-option-error" class="ui-field-error mt-1.5" role="alert"
            x-show="facilityOptionError" x-text="facilityOptionError" x-cloak></p>
    </form>

    {{-- Single Unified Scrollable List (Custom + Default together) --}}
    <div class="dd-manage-scroll">
        <div
            class="mb-3 flex items-center gap-2 rounded-[var(--ui-radius-md)] border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-medium text-emerald-800"
            role="status"
            aria-live="polite"
            x-show="facilityOptionFeedback !== ''"
            x-cloak
        >
            <x-icons.circle-check width="14" height="14" class="shrink-0 text-emerald-600" aria-hidden="true" />
            <span x-text="facilityOptionFeedback"></span>
        </div>

        <div class="overflow-hidden rounded-[var(--ui-radius-md)] border border-[var(--ui-border)] bg-[var(--ui-surface)]">
            <ul class="divide-y divide-[var(--ui-divider)]">
                <template x-for="option in unifiedFacilityOptions" :key="option.key">
                    <li class="px-3.5 py-2.5 transition-colors" :class="option.isDefault ? 'bg-[var(--ui-surface-subtle)]/35' : 'hover:bg-[var(--ui-surface-subtle)]/50'">
                        {{-- Built-in Default Row (Locked) --}}
                        <template x-if="option.isDefault">
                            <div class="flex items-center justify-between gap-3">
                                <div class="flex min-w-0 flex-1 items-center gap-2.5">
                                    <span class="inline-flex h-4 w-4 shrink-0 items-center justify-center text-[var(--ui-ink-subtle)]" aria-hidden="true">
                                        <x-icons.lock-keyhole width="13" height="13" />
                                    </span>
                                    <span class="min-w-0 truncate text-sm text-[var(--ui-ink-muted)]" x-text="option.label" :title="option.label"></span>
                                    <x-ui.badge variant="info" size="sm" x-show="option.selected" x-cloak>Selected</x-ui.badge>
                                </div>
                                <span class="inline-flex shrink-0 items-center gap-1 rounded-full bg-[var(--ui-surface)] px-2 py-0.5 text-[11px] font-medium text-[var(--ui-ink-subtle)] ring-1 ring-inset ring-[var(--ui-divider)]">
                                    <x-icons.lock-keyhole width="11" height="11" aria-hidden="true" />
                                    Default
                                </span>
                            </div>
                        </template>

                        {{-- Custom Option: Inline Rename --}}
                        <template x-if="!option.isDefault && renamingFacilityOption === option.name">
                            <form class="grid gap-1.5" @submit.prevent="saveRenameFacilityOption()">
                                <div class="flex items-center gap-2">
                                    <input
                                        type="text"
                                        class="ui-input !py-1.5 text-sm min-w-0 flex-1"
                                        maxlength="30"
                                        aria-label="New option name"
                                        x-model="renameFacilityOptionValue"
                                        @keydown.escape.prevent="cancelRenameFacilityOption()"
                                        x-init="$nextTick(() => { $el.focus(); $el.select(); })"
                                        required
                                    >
                                    <x-ui.button type="submit" size="sm" variant="primary"
                                        x-bind:disabled="isSavingFacilityOption || renameFacilityOptionValue.trim() === ''">
                                        Save
                                    </x-ui.button>
                                    <x-ui.button type="button" size="sm" variant="secondary"
                                        x-bind:disabled="isSavingFacilityOption" @click="cancelRenameFacilityOption()">
                                        Cancel
                                    </x-ui.button>
                                </div>
                                <p class="text-[11px] text-[var(--ui-ink-muted)]" x-show="option.inUse">
                                    Renaming updates all dealers currently assigned to this option.
                                </p>
                            </form>
                        </template>

                        {{-- Custom Option: Inline Delete Confirmation --}}
                        <template x-if="!option.isDefault && confirmingDeleteFacilityOption === option.name && renamingFacilityOption !== option.name">
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-[var(--ui-radius-sm)] bg-red-50 px-3 py-1.5">
                                <span class="text-xs font-medium text-red-800">
                                    Remove <strong x-text="option.name"></strong> permanently?
                                </span>
                                <div class="flex items-center gap-1.5">
                                    <x-ui.button type="button" size="sm" variant="secondary"
                                        x-bind:disabled="isSavingFacilityOption" @click="cancelSingleFacilityOptionDelete()">
                                        Cancel
                                    </x-ui.button>
                                    <x-ui.button type="button" size="sm" variant="danger"
                                        x-bind:disabled="isSavingFacilityOption" @click="confirmSingleFacilityOptionDelete(option.name)">
                                        <span x-text="isSavingFacilityOption ? 'Removing…' : 'Remove'">Remove</span>
                                    </x-ui.button>
                                </div>
                            </div>
                        </template>

                        {{-- Custom Option: Standard Row --}}
                        <template x-if="!option.isDefault && renamingFacilityOption !== option.name && confirmingDeleteFacilityOption !== option.name">
                            <div class="flex items-center justify-between gap-3">
                                <div class="flex min-w-0 flex-1 items-center gap-2.5">
                                    <input
                                        type="checkbox"
                                        class="rounded border-slate-400"
                                        :value="option.name"
                                        x-model="selectedFacilityOptions"
                                        :disabled="option.inUse || isSavingFacilityOption"
                                        :aria-label="'Select ' + option.name + ' to remove'"
                                        @change="facilityOptionError = ''"
                                    >
                                    <span class="min-w-0 truncate text-sm font-medium text-[var(--ui-ink-strong)]" x-text="option.name" :title="option.name"></span>
                                    <x-ui.badge variant="info" size="sm" x-show="option.selected" x-cloak>Selected</x-ui.badge>
                                    <x-ui.badge variant="in-progress" size="sm" x-show="option.inUse" x-cloak>In use</x-ui.badge>
                                </div>

                                <div class="flex shrink-0 items-center gap-0.5">
                                    <button type="button" class="dd-manage-row-btn"
                                        :aria-label="'Rename ' + option.name" :disabled="isSavingFacilityOption"
                                        @click="startRenameFacilityOption(option.name)">
                                        <x-icons.pencil width="13" height="13" aria-hidden="true" />
                                        <span>Rename</span>
                                    </button>
                                    <button type="button" class="dd-manage-row-btn is-danger"
                                        :disabled="option.inUse || isSavingFacilityOption"
                                        :title="option.inUse ? 'In use by one or more dealers — change dealer selections before removing' : 'Remove option'"
                                        :aria-label="'Remove ' + option.name"
                                        @click="requestSingleFacilityOptionDelete(option.name)">
                                        <x-icons.trash-2 width="13" height="13" aria-hidden="true" />
                                        <span>Remove</span>
                                    </button>
                                </div>
                            </div>
                        </template>
                    </li>
                </template>
            </ul>
        </div>
    </div>

    <x-slot:footer>
        <div class="mr-auto flex items-center gap-2">
            <x-ui.button
                type="button"
                variant="danger"
                size="sm"
                x-show="selectedFacilityOptions.length > 0"
                x-cloak
                x-bind:aria-busy="isSavingFacilityOption"
                x-bind:disabled="isSavingFacilityOption"
                @click="removeFacilityOption()"
            >
                <x-slot:icon><x-icons.trash-2 width="13" height="13" /></x-slot:icon>
                <span x-text="isSavingFacilityOption ? 'Removing…' : `Remove selected (${selectedFacilityOptions.length})`">Remove selected</span>
            </x-ui.button>
        </div>
        <x-ui.button type="button" variant="secondary" data-dialog-close x-bind:disabled="isSavingFacilityOption">
            Cancel
        </x-ui.button>
        <x-ui.button type="button" variant="primary" x-bind:disabled="isSavingFacilityOption" @click="saveAndCloseFacilityOptionDialog()">
            Save
        </x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
