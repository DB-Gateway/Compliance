@props([
    'id',
    'title',
    'name' => null,
    'accept' => null,
    'formats' => null,
    'compact' => false,
    'full' => true,
    'required' => false,
    'readonly' => false,
    'file' => null,
    'removable' => true,
    'removeName' => null,
    'previewId' => 'uploadedFilePreviewDialog',
    'uploadLabel' => null,
    'previewLabel' => null,
    'viewAction' => null,
    'maxBytes' => null,
    'error' => null,
])

@php
    $hasStoredFile = filled($file['name'] ?? null);
    $fileName = $file['name'] ?? '';
    $previewUrl = $file['url'] ?? null;
    $downloadUrl = $file['downloadUrl'] ?? $previewUrl;
    $documentTitle = \Illuminate\Support\Str::chopStart($title, 'Upload ');
    $uploadLabel ??= $compact ? 'Upload File' : 'Upload '.$documentTitle;
    $previewLabel ??= $compact ? 'View file' : $documentTitle;
    $viewAction ??= ! $compact && ! $readonly;
    $hint = $formats ? 'Drop or choose a file · '.$formats : 'Drop or choose a file';
    $canRemoveStored = ! $readonly && $removable && $removeName !== null && $hasStoredFile;
@endphp

<div
    {{ $attributes->class(['gateway-ui-upload', 'gateway-ui-field-full' => $full, 'is-compact' => $compact]) }}
    data-gateway-ui-upload
    data-upload-title="{{ $documentTitle }}"
    data-upload-required="{{ $required ? 'true' : 'false' }}"
    data-upload-saved-name="{{ $fileName }}"
    data-upload-saved-url="{{ $previewUrl }}"
    data-upload-saved-download="{{ $downloadUrl }}"
    data-upload-saved-mime="{{ $file['mime'] ?? '' }}"
    @if ($maxBytes) data-upload-max-bytes="{{ (int) $maxBytes }}" @endif
>
    @if (! $readonly)
        <label for="{{ $id }}" class="gateway-ui-upload-empty" data-upload-empty @if ($hasStoredFile) hidden @endif>
            <span class="gateway-ui-upload-icon">
                {{ $icon ?? '' }}
                @unless (isset($icon))<x-gateway-ui::icon :name="$compact ? 'upload' : 'file-text'" width="20" height="20" />@endunless
            </span>
            <span class="gateway-ui-upload-title">{{ $uploadLabel }}</span>
            <span class="gateway-ui-upload-hint" aria-hidden="true">{{ $hint }}</span>
        </label>
        <input
            type="file"
            id="{{ $id }}"
            @if ($name) name="{{ $name }}" @endif
            @if ($accept) accept="{{ $accept }}" @endif
            @required($required && ! $hasStoredFile)
            class="gateway-ui-upload-input"
            aria-label="Upload {{ $documentTitle }}"
            aria-describedby="{{ $id }}-hint {{ $id }}-error"
            @if ($error) aria-invalid="true" @endif
            @if ($hasStoredFile) tabindex="-1" @endif
            data-upload-input
        >
        <span id="{{ $id }}-hint" class="gateway-ui-sr-only">{{ $hint }}</span>
        @if ($canRemoveStored)
            <input type="hidden" name="{{ $removeName }}" value="0" data-upload-remove-saved>
        @endif
    @elseif (! $hasStoredFile)
        <div class="gateway-ui-upload-empty is-readonly">
            <span class="gateway-ui-upload-icon"><x-gateway-ui::icon name="file-text" width="20" height="20" /></span>
            <span class="gateway-ui-upload-title">{{ $title }}</span>
            <span class="gateway-ui-upload-hint">Not uploaded yet</span>
        </div>
    @endif

    <div class="gateway-ui-upload-attached" data-upload-attached @if (! $hasStoredFile) hidden @endif>
        <button
            type="button"
            class="gateway-ui-upload-preview"
            data-gateway-ui-preview="{{ $previewId }}"
            data-preview-title="{{ $documentTitle }}"
            data-preview-name="{{ $fileName }}"
            data-preview-url="{{ $previewUrl }}"
            data-preview-mime="{{ $file['mime'] ?? '' }}"
            data-download-url="{{ $downloadUrl }}"
            aria-label="View uploaded file for {{ $documentTitle }}"
            data-upload-preview
            @disabled($hasStoredFile && ! $previewUrl && ! $downloadUrl)
        >
            <span class="gateway-ui-upload-icon">
                {{ $icon ?? '' }}
                @unless (isset($icon))<x-gateway-ui::icon :name="$compact ? 'paperclip' : 'file-text'" width="20" height="20" />@endunless
            </span>
            <span class="gateway-ui-upload-title">{{ $previewLabel }}</span>
            <span class="gateway-ui-upload-filename" data-upload-name title="{{ $fileName }}">{{ $fileName }}</span>
        </button>

        @if ($viewAction)
            <button
                type="button" class="gateway-ui-upload-action" data-upload-view
                aria-label="View {{ $documentTitle }}" title="View"
                @disabled($hasStoredFile && ! $previewUrl && ! $downloadUrl)
            ><x-gateway-ui::icon name="eye" width="16" height="16" /></button>
        @endif
        @if (! $readonly)
            <button
                type="button" class="gateway-ui-upload-action" data-upload-replace
                aria-label="Replace {{ $documentTitle }}" title="Replace"
            >
                <x-gateway-ui::icon name="upload" width="15" height="15" />
                @unless ($compact)<span>Replace</span>@endunless
            </button>
            @if ($removable)
                <button
                    type="button" class="gateway-ui-upload-action is-remove" data-upload-remove
                    aria-label="Remove {{ $documentTitle }}" title="Remove"
                    @if ($hasStoredFile && ! $canRemoveStored) hidden @endif
                >
                    <x-gateway-ui::icon name="x" width="15" height="15" />
                </button>
            @endif
        @endif
    </div>

    @if ($compact)
        <p class="gateway-ui-upload-compact-name" data-upload-compact-name @unless ($hasStoredFile) hidden @endunless>{{ $fileName }}</p>
    @endif

    <p
        id="{{ $id }}-error" class="gateway-ui-field-error" data-upload-error
        aria-live="polite" @if (! $error) hidden @endif
    >{{ $error }}</p>
</div>
