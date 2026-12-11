@props([
    'id',
    'indexed' => false,
    'multiple' => false,
    'rows' => null,
    'replaceable' => false,
    'inlineIconActions' => false,
    'documentRow' => false,
    'title',
    'uploadLabel' => null,
    'previewLabel' => null,
    'model',
    'accept',
    'formats',
    'full' => true,
    'compact' => false,
    'subtitle' => null,
    'onChange' => null,
    'registerOnChange' => true,
    'onRemove' => null,
    'removeWhen' => null,
    'preview' => true,
    'onPreview' => null,
    'viewAction' => false,
    'fileError' => null,
    'readonly' => false,
    'lockedWhen' => null,
    'required' => false,
    'name' => null,
])

@php
    $inputId = $indexed ? "'{$id}' + index" : "'{$id}'";
    $changeHandler = $onChange ?? "if (\$event.target.files.length) { {$model} = \$event.target.files[0].name; isDirty = true }";
    $removeHandler = $onRemove ?? "{$model} = ''; const input = document.getElementById({$inputId}); if (input) { input.value = ''; input.focus(); } isDirty = true";
    $hintText = $subtitle ?? "Drop or choose a file · {$formats}";
    $attachedTitle = $replaceable ? \Illuminate\Support\Str::chopStart($title, 'Upload ') : $title;
    $previewTitle = \Illuminate\Support\Js::from($attachedTitle);
    $previewHandler = $onPreview ?? "if (typeof openUploadedFileModal === 'function') { openUploadedFileModal({$inputId}, {$model}, {$previewTitle}); }";
    $showRemove = implode(' && ', array_filter([$lockedWhen ? "!({$lockedWhen})" : null, $removeWhen ? "({$removeWhen})" : null]));
@endphp

<div {{ $attributes->class(['ui-field', 'ui-field-full' => $full, 'dd-replaceable-upload' => $replaceable]) }}>
    @unless ($readonly)
        <label @class(['dd-dropzone' => ! $documentRow, 'is-compact' => $compact, 'dd-document-control' => $documentRow]) @if ($indexed) :for="{{ $inputId }}" @else for="{{ $id }}" @endif
               @if ($replaceable) x-show="!({{ $model }})" @endif :class="{ 'has-file': Boolean({{ $model }}) }"
               @if ($fileError) :style="({{ $fileError }}) ? { borderColor: 'var(--ui-crimson-500)' } : {}" @endif>
            <input @if ($indexed) :id="{{ $inputId }}" @else id="{{ $id }}" @endif @if ($name) name="{{ $name }}" @endif type="file" @if ($lockedWhen) x-bind:disabled="{{ $lockedWhen }}" @endif @if ($multiple) multiple @endif @required($required) class="dd-dropzone-input" accept="{{ $accept }}"
                   @if ($uploadLabel || $documentRow) aria-label="{{ $title }}"
                   @elseif ($indexed) :aria-labelledby="{{ $inputId }} + '-title'"
                   @else aria-labelledby="{{ $id }}-title" @endif
                   @if ($indexed)
                       :aria-describedby="{{ $inputId }} + '-hint'{{ $fileError ? " + ' ' + ({$inputId}) + '-error'" : '' }}"
                   @else
                       aria-describedby="{{ $id }}-hint{{ $fileError ? ' '.$id.'-error' : '' }}"
                   @endif
                   @if ($fileError) :aria-invalid="Boolean({{ $fileError }})" @endif
                   @change="@if ($registerOnChange) if ($event.target.files?.length && typeof registerUploadedFile === 'function') { registerUploadedFile($event.target.id, $event.target.files[0]); } @endif {{ $changeHandler }}">
            @if ($documentRow)
                <x-icons.file-text class="dd-document-icon" width="20" height="20" />
                <span class="dd-document-control-copy">
                    <span class="dd-document-name">No file uploaded</span>
                    <span id="{{ $id }}-hint" class="dd-document-detail">{{ $formats }}</span>
                </span>
                <span class="ui-btn ui-btn-primary ui-btn-sm dd-document-action" aria-hidden="true"
                    @if ($lockedWhen) x-show="!({{ $lockedWhen }})" @endif>
                    <x-icons.upload width="16" height="16" />
                    Upload File
                </span>
            @else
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
            <span @if ($indexed) :id="{{ $inputId }} + '-title'" @else id="{{ $id }}-title" @endif class="dd-dropzone-title">{{ $uploadLabel ?? $title }}</span>
            <span @if ($indexed) :id="{{ $inputId }} + '-hint'" @else id="{{ $id }}-hint" @endif class="dd-dropzone-sub">{{ $hintText }}</span>
            @endif
        </label>
    @else
        <div class="dd-dropzone-file-row is-compact" x-show="!Boolean({{ $model }})">
            <span class="flex min-w-0 items-center gap-2 text-xs text-[var(--ui-ink-subtle)]">
                <x-icons.file-text width="15" height="15" />
                <span>{{ $title }} — Not uploaded yet</span>
            </span>
        </div>
    @endunless
    @if ($documentRow)
        @php($registryEntry = "uploadedFileRegistry[{$inputId}]")
        <div class="dd-document-control is-available" x-show="Boolean({{ $model }})" x-cloak>
            <button type="button" class="dd-document-preview" aria-label="View {{ $attachedTitle }}" @click="{{ $previewHandler }}">
                <x-icons.file-check class="dd-document-icon is-available" width="20" height="20" />
                <span class="dd-document-control-copy">
                    <span class="dd-document-name" x-text="{{ $model }}" :title="{{ $model }}"></span>
                    <span class="dd-document-detail"
                        x-text="{{ $registryEntry }}?.uploaded_at ? 'Uploaded ' + formatDealerDate({{ $registryEntry }}.uploaded_at, 'short') : ({{ $registryEntry }}?.isObjectUrl ? 'Selected file' : 'File attached')"></span>
                </span>
            </button>
            <div class="dd-document-actions">
                <x-ui.button type="button" variant="ghost" size="sm" class="dd-document-action"
                    aria-label="Replace {{ $attachedTitle }}" x-show="!({{ $lockedWhen ?? 'false' }})"
                    @click="document.getElementById({{ $inputId }}).click()">
                    <x-slot:icon><x-icons.upload width="16" height="16" /></x-slot:icon>
                    Replace
                </x-ui.button>
                <x-ui.button type="button" variant="ghost" size="sm" class="dd-document-action dd-document-action-compact"
                    aria-label="Remove file for {{ $attachedTitle }}" title="Remove" x-show="!({{ $lockedWhen ?? 'false' }})"
                    @click="if (typeof revokeUploadedFile === 'function') { revokeUploadedFile({{ $inputId }}); } {{ $removeHandler }}; $nextTick(() => document.getElementById({{ $inputId }})?.focus())">
                    <x-slot:icon><x-icons.x width="16" height="16" /></x-slot:icon>
                    Remove
                </x-ui.button>
                @if ($lockedWhen)
                    <x-ui.button href="#" variant="ghost" size="sm" class="dd-document-action"
                        aria-label="Download {{ $attachedTitle }}" x-show="{{ $lockedWhen }} && {{ $registryEntry }}?.downloadUrl"
                        x-bind:href="{{ $registryEntry }}?.downloadUrl" x-bind:download="{{ $model }}">
                        <x-slot:icon><x-icons.download width="16" height="16" /></x-slot:icon>
                        Download
                    </x-ui.button>
                @endif
            </div>
        </div>
    @else
    @php($rowName = $rows ? 'row.name' : $model)
    @if ($rows)
        <template x-for="row in {{ $rows }}" :key="row.index">
    @endif
    <div @class(['dd-dropzone-file-row', 'is-compact' => $compact || $replaceable, 'dd-attached-file' => $replaceable, 'dd-attached-file-inline-actions' => $inlineIconActions && ! $readonly]) @unless ($rows) x-show="Boolean({{ $model }})" @endunless x-cloak>
        @if ($preview)
            <button
                type="button"
                class="dd-dropzone-file-trigger"
                @if ($previewLabel) :title="{{ $rowName }}" @endif
                @if ($onPreview)
                    :aria-label="'Preview ' + {{ $rowName }}"
                @else
                    aria-label="View uploaded file for {{ $attachedTitle }}"
                @endif
                @click="{{ $previewHandler }}"
            >
                @if ($replaceable)
                    <span class="dd-dropzone-icon" aria-hidden="true">
                        @isset($icon)
                            {{ $icon }}
                        @else
                            <x-icons.paperclip width="20" height="20" />
                        @endisset
                    </span>
                    <span class="dd-dropzone-title">{{ $previewLabel ?? $attachedTitle }}</span>
                    <span @class(['dd-dropzone-sub', 'dd-dropzone-filename', 'sr-only' => $previewLabel]) x-text="{{ $rowName }}" :title="{{ $rowName }}"></span>
                @else
                    <x-icons.paperclip width="15" height="15" />
                    <span class="dd-dropzone-filename" x-text="{{ $rowName }}" :title="{{ $rowName }}"></span>
                @endif
            </button>
        @else
            <span class="flex min-w-0 items-center gap-2">
                <x-icons.paperclip width="15" height="15" />
                <span class="dd-dropzone-filename" x-text="{{ $rowName }}" :title="{{ $rowName }}"></span>
            </span>
        @endif
        @if ($preview && $viewAction)
            <button type="button" class="dd-inline-action-link dd-document-view-action"
                aria-label="View {{ $attachedTitle }}" title="View" @click="{{ $previewHandler }}">
                <x-icons.eye width="16" height="16" aria-hidden="true" />
            </button>
        @endif
        @unless ($readonly)
            @if ($replaceable)
                <button type="button" class="dd-inline-action-link"
                        aria-label="{{ $rows ? 'Replace all files for '.$attachedTitle : 'Replace '.$attachedTitle }}"
                        @if ($rows) x-show="row.index === {{ $rows }}[0]?.index && !({{ $lockedWhen ?? 'false' }})" x-cloak
                        @elseif ($lockedWhen) x-show="!({{ $lockedWhen }})" x-cloak @endif
                        @click="document.getElementById({{ $inputId }}).click()">
                    <x-icons.upload width="16" height="16" />
                    @unless ($inlineIconActions) {{ $rows ? 'Replace all' : 'Replace' }} @endunless
                </button>
            @endif
            <button type="button" class="dd-dropzone-remove"
                    @if ($rows) :aria-label="'Remove ' + row.name" @else aria-label="Remove file for {{ $attachedTitle }}" @endif
                    @if ($showRemove) x-show="{{ $showRemove }}" x-cloak @endif
                    @click="if (typeof revokeUploadedFile === 'function') { revokeUploadedFile({{ $inputId }}); } {{ $removeHandler }}; @if ($replaceable) $nextTick(() => document.getElementById({{ $inputId }})?.focus()) @endif">
                @if ($replaceable)<x-icons.x width="16" height="16" />@else Remove @endif
            </button>
        @endunless
    </div>
    @if ($rows)
        </template>
    @endif
    @endif
    @if ($fileError)
        <p @if ($indexed) :id="{{ $inputId }} + '-error'" @else id="{{ $id }}-error" @endif class="ui-field-error" role="alert" x-show="{{ $fileError }}" x-text="{{ $fileError }}" x-cloak></p>
    @endif
</div>
