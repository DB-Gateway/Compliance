@props(['id', 'title', 'model', 'accept', 'formats'])

<div {{ $attributes->class(['ui-field', 'ui-field-full']) }}>
    <label class="dd-dropzone" for="{{ $id }}" :class="{ 'has-file': {{ $model }} }">
        <input id="{{ $id }}" type="file" class="dd-dropzone-input" accept="{{ $accept }}"
               aria-labelledby="{{ $id }}-title" aria-describedby="{{ $id }}-hint"
               @change="if ($event.target.files.length) { {{ $model }} = $event.target.files[0].name; isDirty = true }">
        <span class="dd-dropzone-icon" aria-hidden="true">
            <span x-show="!{{ $model }}"><x-icons.upload width="20" height="20" /></span>
            <span x-show="{{ $model }}" x-cloak><x-icons.circle-check width="20" height="20" /></span>
        </span>
        <span id="{{ $id }}-title" class="dd-dropzone-title">{{ $title }}</span>
        <span id="{{ $id }}-hint" class="dd-dropzone-sub">Drop or choose a file &middot; {{ $formats }}</span>
    </label>
    <div class="dd-dropzone-file-row" x-show="{{ $model }}" x-cloak>
        <x-icons.paperclip width="16" height="16" />
        <span x-text="{{ $model }}"></span>
        <button type="button" class="dd-dropzone-remove" aria-label="Remove file for {{ $title }}"
                @click="{{ $model }} = ''; const input = document.getElementById('{{ $id }}'); input.value = ''; input.focus(); isDirty = true">
            Remove
        </button>
    </div>
</div>
