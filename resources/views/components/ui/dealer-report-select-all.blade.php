<th scope="col" class="dd-selection-column">
    <input class="dd-directory-checkbox" type="checkbox" aria-label="Select all visible records"
        disabled :disabled="!visibleIds.length"
        :checked="visibleIds.length > 0 && selected.length === visibleIds.length"
        x-effect="$el.indeterminate = selected.length > 0 && selected.length < visibleIds.length"
        @change="selected = $el.checked ? [...visibleIds] : []">
</th>
