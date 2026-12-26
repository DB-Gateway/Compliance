<div class="min-w-0">
    <div class="pl-fm-file-title" title="{{ $file['title'] }}">{{ $file['title'] }}</div>
    @if ($file['title'] !== $file['file_name'] || !$file['available'])
        <div class="pl-fm-file-name" title="{{ $file['file_name'] }}">
            {{ $file['file_name'] }}{{ $file['available'] ? '' : ' (file unavailable)' }}
        </div>
    @endif
</div>
