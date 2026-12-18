@props(['id', 'label'])

<td data-label="Select" class="dd-selection-column" @click.stop>
    <input class="dd-directory-checkbox" type="checkbox" value="{{ $id }}" x-model="selected" aria-label="Select {{ $label }}">
</td>
