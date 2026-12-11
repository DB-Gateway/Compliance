@props(['id', 'name', 'label', 'title', 'model', 'required' => false, 'inputRequired' => false, 'onPreview', 'onChange', 'onRemove'])

<div {{ $attributes->class(['ui-field', 'min-w-0', 'pl-permit-file-field']) }}>
    <label for="{{ $id }}" class="ui-field-label">
        {{ $label }}
        @if ($required)
            <span class="ui-field-required" aria-hidden="true">*</span>
        @endif
    </label>
    <x-ui.file-dropzone replaceable inline-icon-actions compact :full="false"
        class="dd-project-upload"
        :$id :$name :$title :$model :required="$inputRequired"
        upload-label="Upload File" preview-label="View file"
        locked-when="!editing"
        accept=".pdf,.jpg,.jpeg,.png" formats="PDF, PNG or JPEG up to 10 MB"
        :$onPreview :$onChange :$onRemove
    />
    <p class="ui-field-hint truncate" x-text="{{ $model }} || 'No file uploaded'" :title="{{ $model }} || null"></p>
</div>
