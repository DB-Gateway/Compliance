<x-ui.dialog
    id="addFacilityOptionDialog"
    x-ref="facilityOptionDialog"
    aria-labelledby="facility-option-title"
    size="sm"
    variant="info"
    :dismissible="false"
    @cancel="if (isSavingFacilityOption) $event.preventDefault()"
>
    <x-slot:header>
        <h2 id="facility-option-title" class="ui-dialog-title" x-text="facilityOptionTitle"></h2>
    </x-slot:header>

    <form id="facility-option-form" @submit.prevent="saveFacilityOption()">
        <x-ui.field label="Name" for="facility-option-name" required>
            <x-ui.input
                id="facility-option-name"
                name="facility-option-name"
                placeholder="Enter a name"
                x-model="newFacilityOption"
                @input="facilityOptionError = ''"
                x-bind:aria-invalid="facilityOptionError ? 'true' : null"
                aria-describedby="facility-option-error"
                maxlength="30"
                autocomplete="off"
                autofocus
                required
            />
            <p id="facility-option-error" class="ui-field-error" role="alert"
                x-show="facilityOptionError" x-text="facilityOptionError" x-cloak></p>
        </x-ui.field>
    </form>

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" data-dialog-close x-bind:disabled="isSavingFacilityOption">Cancel</x-ui.button>
        <x-ui.button type="submit" form="facility-option-form" x-bind:aria-busy="isSavingFacilityOption" x-bind:disabled="isSavingFacilityOption">
            <span x-text="isSavingFacilityOption ? 'Adding…' : 'Add'">Add</span>
        </x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
