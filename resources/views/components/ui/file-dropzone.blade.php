@props([
    'id',
    'title',
    'model',
    'accept',
    'formats',
    'full' => true,
    'compact' => false,
    'subtitle' => null,
    'onChange' => null,
    'onRemove' => null,
    'preview' => true,
    'onPreview' => null,
    'fileError' => null,
    'readonly' => false,
    'name' => null,
])

@php
    $changeHandler = $onChange ?? "if (\$event.target.files.length) { {$model} = \$event.target.files[0].name; isDirty = true }";
    $removeHandler = $onRemove ?? "{$model} = ''; const input = document.getElementById('{$id}'); if (input) { input.value = ''; input.focus(); } isDirty = true";
    $hintText = $subtitle ?? "Drop or choose a file · {$formats}";
@endphp

<div {{ $attributes->class(['ui-field', 'ui-field-full' => $full]) }}>
    @unless ($readonly)
        <label @class(['dd-dropzone', 'is-compact' => $compact]) for="{{ $id }}" :class="{ 'has-file': Boolean({{ $model }}) }"
               @if ($fileError) :style="({{ $fileError }}) ? { borderColor: 'var(--ui-crimson-500)' } : {}" @endif>
            <input id="{{ $id }}" @if ($name) name="{{ $name }}" @endif type="file" class="dd-dropzone-input" accept="{{ $accept }}"
                   aria-labelledby="{{ $id }}-title" aria-describedby="{{ $id }}-hint{{ $fileError ? ' '.$id.'-error' : '' }}"
                   @if ($fileError) :aria-invalid="Boolean({{ $fileError }})" @endif
                   @change="if ($event.target.files?.length && typeof registerUploadedFile === 'function') { registerUploadedFile('{{ $id }}', $event.target.files[0]); } {{ $changeHandler }}">
            <span class="dd-dropzone-icon" aria-hidden="true">
                <span x-show="!{{ $model }}">
                    @if (isset($icon))
                        {{ $icon }}
                    @else
                        <x-icons.upload width="20" height="20" />
                    @endif
                </span>
                <span x-show="Boolean({{ $model }})" x-cloak><x-icons.circle-check width="20" height="20" /></span>
            </span>
            <span id="{{ $id }}-title" class="dd-dropzone-title">{{ $title }}</span>
            <span id="{{ $id }}-hint" class="dd-dropzone-sub">{{ $hintText }}</span>
        </label>
    @else
        <div class="dd-dropzone-file-row is-compact" x-show="!Boolean({{ $model }})">
            <span class="flex min-w-0 items-center gap-2 text-xs text-[var(--ui-ink-subtle)]">
                <x-icons.file-text width="15" height="15" />
                <span>{{ $title }} — Not uploaded yet</span>
            </span>
        </div>
    @endunless
    <div @class(['dd-dropzone-file-row', 'is-compact' => $compact]) x-show="Boolean({{ $model }})" x-cloak>
        @if ($preview)
            <button
                type="button"
                class="dd-dropzone-file-trigger"
                @if ($onPreview)
                    :aria-label="'Preview ' + {{ $model }}"
                    @click="{{ $onPreview }}"
                @else
                    aria-label="View uploaded file for {{ $title }}"
                    @click="if (typeof openUploadedFileModal === 'function') { openUploadedFileModal('{{ $id }}', {{ $model }}, @js($title)); }"
                @endif
            >
                <x-icons.paperclip width="15" height="15" />
                <span class="dd-dropzone-filename" x-text="{{ $model }}" :title="{{ $model }}"></span>
            </button>
        @else
            <span class="flex min-w-0 items-center gap-2">
                <x-icons.paperclip width="15" height="15" />
                <span class="dd-dropzone-filename" x-text="{{ $model }}" :title="{{ $model }}"></span>
            </span>
        @endif
        @unless ($readonly)
            <button type="button" class="dd-dropzone-remove" aria-label="Remove file for {{ $title }}"
                    @click="if (typeof revokeUploadedFile === 'function') { revokeUploadedFile('{{ $id }}'); } {{ $removeHandler }}">
                Remove
            </button>
        @endunless
    </div>
    @if ($fileError)
        <p id="{{ $id }}-error" class="ui-field-error" role="alert" x-show="{{ $fileError }}" x-text="{{ $fileError }}" x-cloak></p>
    @endif
</div>
