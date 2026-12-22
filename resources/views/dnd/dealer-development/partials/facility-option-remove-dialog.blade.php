<x-ui.dialog id="removeFacilityOptionDialog" x-ref="facilityOptionRemoveDialog" aria-labelledby="remove-facility-option-title"
    aria-describedby="remove-facility-option-description"
    size="sm" variant="danger" :dismissible="false"
    @cancel="if (isSavingFacilityOption) $event.preventDefault()">
    <x-slot:header>
        <h2 id="remove-facility-option-title" class="ui-dialog-title" x-text="facilityOptionTitle"></h2>
        <p id="remove-facility-option-description" class="ui-dialog-description">Check the options to remove. Default options and options in use are protected.</p>
    </x-slot:header>

    <form id="facility-option-remove-form" @submit.prevent="removeFacilityOption()">
        <fieldset x-bind:disabled="isSavingFacilityOption">
            <legend class="ui-field-label mb-2">Options to remove</legend>
            <div class="database-reset-options max-h-64 overflow-y-auto divide-y divide-[var(--ui-divider)]">
                <template x-for="option in facilityRemovalOptions" :key="option.name">
                    <label class="database-reset-option has-[:disabled]:cursor-default">
                        <input type="checkbox" x-bind:value="option.name" x-model="selectedFacilityOptions"
                            x-bind:disabled="!!option.reason" @change="facilityOptionError = ''">
                        <span class="min-w-0 flex-1 break-words" x-text="option.label"></span>
                        <span class="shrink-0 text-xs text-[var(--ui-ink-muted)]" x-show="option.reason" x-text="option.reason"></span>
                    </label>
                </template>
            </div>
            <p class="ui-field-error mt-2" role="alert" x-show="facilityOptionError" x-text="facilityOptionError" x-cloak></p>
        </fieldset>
    </form>

    <x-slot:footer>
        <span class="mr-auto text-sm text-[var(--ui-ink-muted)]" aria-live="polite" x-text="`${selectedFacilityOptions.length} selected`">0 selected</span>
        <x-ui.button type="button" variant="secondary" data-dialog-close x-bind:disabled="isSavingFacilityOption" autofocus>Cancel</x-ui.button>
        <x-ui.button form="facility-option-remove-form" variant="danger" x-bind:aria-busy="isSavingFacilityOption" x-bind:disabled="isSavingFacilityOption || !selectedFacilityOptions.length">
            <span x-text="isSavingFacilityOption ? 'Removing…' : 'Remove selected'">Remove selected</span>
        </x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
