<div class="dd-dropzone dd-company-document dd-dropzone-locked" x-show="{{ $visibleWhen }}" x-cloak aria-disabled="true">
    <div class="dd-company-document-file">
        <span class="dd-dropzone-icon" aria-hidden="true"><x-icons.lock-keyhole width="16" height="16" /></span>
        <div class="grid gap-0.5">
            @isset($lockTitle)<strong class="dd-dropzone-title">{{ $lockTitle }}</strong>@endisset
            @isset($lockTitleExpression)<strong class="dd-dropzone-title" x-text="{{ $lockTitleExpression }}"></strong>@endisset
            <span class="dd-company-document-label">{{ $label }}</span>
            @isset($lockDescription)
                <span class="ui-field-hint">{{ $lockDescription }}</span>
            @endisset
        </div>
    </div>
</div>
