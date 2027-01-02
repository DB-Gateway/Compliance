@props([
    'id',
    'indexed' => false,
    'indexedBy' => 'index',
    'multiple' => false,
    'rows' => null,
    'replaceable' => false,
    'inlineIconActions' => false,
    'documentStyle' => false,
    'smallIconActions' => false,
    'confirmRemoval' => false,
    'documentTitleExpression' => null,
    'documentUploadedExpression' => null,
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
    'downloadUrl' => null,
    'downloadIconOnly' => false,
    'downloadWhenLocked' => false,
    'fileError' => null,
    'readonly' => false,
    'lockedWhen' => null,
    'required' => false,
    'name' => null,
])

@php
    $inputId = $indexed ? "'{$id}' + {$indexedBy}" : "'{$id}'";
    $changeHandler = $onChange ?? "if (\$event.target.files.length) { {$model} = \$event.target.files[0].name; isDirty = true }";
    $removeHandler = $onRemove ?? "{$model} = ''; const input = document.getElementById({$inputId}); if (input) { input.value = ''; input.focus(); } isDirty = true";
    $hintText = $subtitle ?? "Drop or choose a file · {$formats}";
    $attachedTitle = $replaceable ? \Illuminate\Support\Str::chopStart($title, 'Upload ') : $title;
    $previewTitle = \Illuminate\Support\Js::from($attachedTitle);
    $previewHandler = $onPreview ?? "if (typeof openUploadedFileModal === 'function') { openUploadedFileModal({$inputId}, {$model}, {$previewTitle}); }";
    $showRemove = implode(' && ', array_filter([$lockedWhen ? "!({$lockedWhen})" : null, $removeWhen ? "({$removeWhen})" : null]));
    if (! $downloadUrl && $downloadWhenLocked && $lockedWhen) {
        $downloadUrl = "({$lockedWhen}) && uploadedFileRegistry[{$inputId}]?.downloadUrl";
    }
@endphp

<div {{ $attributes->class(['ui-field', 'ui-field-full' => $full, 'dd-replaceable-upload' => $replaceable]) }}>
    @unless ($readonly)
        <label @class(['dd-dropzone', 'is-compact' => $compact, 'dd-document-empty' => $documentStyle]) @if ($indexed) :for="{{ $inputId }}" @else for="{{ $id }}" @endif
               @if ($replaceable) x-show="!({{ $model }})" @endif :class="{ 'has-file': Boolean({{ $model }}) }"
               @if ($fileError) :style="({{ $fileError }}) ? { borderColor: 'var(--ui-crimson-500)' } : {}" @endif>
            <input @if ($indexed) :id="{{ $inputId }}" @else id="{{ $id }}" @endif @if ($name) name="{{ $name }}" @endif type="file" @if ($lockedWhen) x-bind:disabled="{{ $lockedWhen }}" @endif @if ($multiple) multiple @endif @required($required) class="dd-dropzone-input" accept="{{ $accept }}"
                   @if ($uploadLabel) aria-label="{{ $title }}"
                   @elseif ($indexed) :aria-labelledby="{{ $inputId }} + '-title'"
                   @else aria-labelledby="{{ $id }}-title" @endif
                   @if ($indexed)
                       :aria-describedby="{{ $inputId }} + '-hint'{{ $fileError ? " + ' ' + ({$inputId}) + '-error'" : '' }}"
                   @else
                       aria-describedby="{{ $id }}-hint{{ $fileError ? ' '.$id.'-error' : '' }}"
                   @endif
                   @if ($fileError) :aria-invalid="Boolean({{ $fileError }})" @endif
                   @change="@if ($registerOnChange) if ($event.target.files?.length && typeof registerUploadedFile === 'function') { registerUploadedFile($event.target.id, $event.target.files[0]); } @endif {{ $changeHandler }}">
            <span class="dd-dropzone-icon" aria-hidden="true">
                <span x-show="!{{ $model }}">
                    @if (isset($icon))
                        {{ $icon }}
                    @else
                        <x-icons.upload width="20" height="20" />
                    @endif
                </span>
                @unless ($replaceable)
                    <span x-show="Boolean({{ $model }})" x-cloak><x-icons.circle-check width="20" height="20" /></span>
                @endunless
            </span>
            <span @if ($indexed) :id="{{ $inputId }} + '-title'" @else id="{{ $id }}-title" @endif class="dd-dropzone-title"@if ($documentTitleExpression) x-text="{{ $documentTitleExpression }}"@endif>{{ $uploadLabel ?? ($documentStyle ? $attachedTitle : $title) }}{{ $documentStatus ?? '' }}</span>
            <span @if ($indexed) :id="{{ $inputId }} + '-hint'" @else id="{{ $id }}-hint" @endif class="dd-dropzone-sub">{{ $hintText }}</span>
            @if ($documentStyle)
                <span class="dd-document-upload-action" aria-hidden="true"><x-icons.upload width="16" height="16" /> Upload File</span>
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
    @php($rowName = $rows ? 'row.name' : $model)
    @if ($rows)
        <template x-for="row in {{ $rows }}" :key="row.index">
    @endif
    <div @class(['dd-dropzone-file-row', 'is-compact' => $compact || $replaceable, 'dd-attached-file' => $replaceable, 'dd-attached-file-inline-actions' => $inlineIconActions && ! $readonly, 'dd-document-style' => $documentStyle]) @unless ($rows) x-show="Boolean({{ $model }})" @endunless x-cloak>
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
                @if ($replaceable && $smallIconActions && $previewLabel)
                    <x-icons.eye width="16" height="16" aria-hidden="true" />
                    <span class="dd-dropzone-view-label">{{ $previewLabel }}</span>
                @elseif ($replaceable)
                    <span class="dd-dropzone-icon" aria-hidden="true">
                        @isset($icon)
                            {{ $icon }}
                        @else
                            <x-icons.paperclip width="20" height="20" />
                        @endisset
                    </span>
                    <span class="dd-dropzone-title"@if ($documentTitleExpression) x-text="{{ $documentTitleExpression }}"@endif>{{ $previewLabel ?? $attachedTitle }}{{ $documentStatus ?? '' }}</span>
                    @if ($documentStyle)
                        <span class="dd-dropzone-sub" x-text="{{ $documentUploadedExpression ?? "uploadedFileDate({$inputId})" }}"></span>
                    @else
                        <span @class(['dd-dropzone-sub', 'dd-dropzone-filename', 'sr-only' => $previewLabel]) x-text="{{ $rowName }}" :title="{{ $rowName }}"></span>
                    @endif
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
        @isset($beforeActions)
            {{ $beforeActions }}
        @endisset
        @if ($preview && $viewAction)
            <button type="button" class="dd-inline-action-link dd-document-view-action"
                aria-label="View {{ $attachedTitle }}" title="View" @click="{{ $previewHandler }}">
                <x-icons.eye width="16" height="16" aria-hidden="true" />
            </button>
        @endif
        @if ($downloadUrl)
            <a class="dd-inline-action-link" title="Download"
                @if ($rows) :aria-label="'Download ' + row.name" @elseif ($documentTitleExpression) :aria-label="'Download ' + ({{ $documentTitleExpression }})" @else aria-label="Download {{ $attachedTitle }}" @endif
                x-show="{{ $downloadUrl }}" :href="({{ $downloadUrl }}) || null" :download="{{ $rowName }}" x-cloak>
                <x-icons.download width="16" height="16" aria-hidden="true" />
                @unless ($downloadIconOnly) Download @endunless
            </a>
        @endif
        @unless ($readonly)
            @if ($replaceable)
                <button type="button" class="dd-inline-action-link"
                        title="Replace" aria-label="{{ $rows ? 'Replace all files for '.$attachedTitle : 'Replace '.$attachedTitle }}"
                        @if ($rows) x-show="row.index === {{ $rows }}[0]?.index && !({{ $lockedWhen ?? 'false' }})" x-cloak
                        @elseif ($lockedWhen) x-show="!({{ $lockedWhen }})" x-cloak @endif
                        @click="document.getElementById({{ $inputId }}).click()">
                    @if ($documentStyle || $smallIconActions)<x-icons.refresh-cw width="19" height="19" />@else<x-icons.upload width="16" height="16" />@endif
                    @unless ($inlineIconActions || $documentStyle) {{ $rows ? 'Replace all' : 'Replace' }} @endunless
                </button>
            @endif
            <button type="button" class="dd-dropzone-remove"
                    @if ($rows) :aria-label="'Remove ' + row.name" @else aria-label="Remove file for {{ $attachedTitle }}" @endif
                    @if ($showRemove) x-show="{{ $showRemove }}" x-cloak @endif
                    @click="@if ($confirmRemoval) requestDealerFileRemoval({{ $documentTitleExpression ?: \Illuminate\Support\Js::from($attachedTitle) }}, () => { @endif if (typeof revokeUploadedFile === 'function') { revokeUploadedFile({{ $inputId }}); } {{ $removeHandler }}; @if ($replaceable) $nextTick(() => document.getElementById({{ $inputId }})?.focus()) @endif @if ($confirmRemoval) }, Boolean($event.currentTarget.closest('tr')?.querySelector('input[name=project-award]:checked'))) @endif">
                @if ($replaceable && ($documentStyle || $smallIconActions))<x-icons.trash-2 width="19" height="19" />@elseif ($replaceable)<x-icons.x width="16" height="16" />@else Remove @endif
            </button>
        @endunless
    </div>
    @if ($rows)
        </template>
    @endif
    @if ($fileError)
        @if ($indexed)
            <x-ui.field-error x-bind:id="{{ $inputId }} + '-error'" x-show="{{ $fileError }}" x-text="{{ $fileError }}" x-cloak />
        @else
            <x-ui.field-error :id="$id.'-error'" x-show="{{ $fileError }}" x-text="{{ $fileError }}" x-cloak />
        @endif
    @endif
</div>
