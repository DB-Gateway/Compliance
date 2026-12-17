<div class="ui-field">
    <div class="dd-field-label-row">
        <label for="{{ $field }}" class="ui-field-label">
            <span>{{ $label }}</span>
            <span class="ui-field-required" aria-hidden="true">*</span>
        </label>
        @unless ($completedView ?? false)
        <div class="flex shrink-0 items-center gap-1" x-show="!sectionLocked" x-cloak>
            <button type="button" class="dd-inline-action-link"
                aria-label="Add {{ strtolower($label) }}" aria-haspopup="dialog" aria-controls="addFacilityOptionDialog"
                @click="openFacilityOptionDialog('{{ $field }}', '{{ $label }}', '{{ $model }}')">
                <x-icons.plus width="13" height="13" aria-hidden="true" />
                <span>Add</span>
            </button>
            @if ($canRemoveFacilityOptions)
                <button type="button" class="dd-inline-action-link dd-remove-facility-option"
                    aria-label="Remove {{ strtolower($label) }}" aria-haspopup="dialog" aria-controls="removeFacilityOptionDialog"
                    @click="openFacilityOptionRemoval('{{ $field }}', '{{ $label }}', '{{ $model }}')">
                    <x-icons.circle-minus width="13" height="13" aria-hidden="true" />
                    <span>Remove</span>
                </button>
            @endif
        </div>
        @endunless
    </div>

    <x-ui.select
        :id="$field"
        :name="$field"
        x-model="{{ $model }}"
        @change="onFieldChange('{{ $field }}', $event.target.value)"
        x-bind:aria-invalid="errors.{{ $field }} ? 'true' : null"
        aria-describedby="{{ $field }}-error"
        :invalid="false"
        required
    >
        <option value="">Select {{ strtolower($label) }}</option>
        @if ($field === 'facility_classification' && $hasLegacy4sClassification)
            <option value="{{ \App\Models\Site::LEGACY_4S_CLASSIFICATION_LABEL }}" disabled @selected($formState[$field] === \App\Models\Site::LEGACY_4S_CLASSIFICATION_LABEL)>4S</option>
        @endif
        @foreach ($options as $value => $optionLabel)
            <option value="{{ $value }}" @selected($formState[$field] === (string) $value)>{{ $optionLabel }}</option>
        @endforeach
        <template x-for="name in addedFacilityOptions.{{ $field }}" :key="name">
            <option :value="name" x-text="name"></option>
        </template>
    </x-ui.select>

    <p id="{{ $field }}-error" class="ui-field-error" role="alert"
        x-show="errors.{{ $field }} !== ''" x-text="errors.{{ $field }}"
        @if (! $errors->has($field)) x-cloak @endif>{{ $errors->first($field) }}</p>
</div>
