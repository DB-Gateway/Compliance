<label class="database-reset-option">
    <input type="checkbox" class="ui-checkbox" name="categories[]" value="{{ $key }}" x-model="selected"
        aria-labelledby="reset-{{ $key }}-label" aria-describedby="reset-{{ $key }}-description"
        @checked(in_array($key, $selectedCategories, true))>
    <span>
        <span id="reset-{{ $key }}-label" class="database-reset-option-label">{{ $option['label'] }}</span>
        <span id="reset-{{ $key }}-description" class="database-reset-detail">{{ $option['description'] }}</span>
    </span>
</label>
