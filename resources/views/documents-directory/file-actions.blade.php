@if ($file['available'])
    @php($preview = \Illuminate\Support\Arr::only($file, ['title', 'file_name', 'mime_type', 'preview_url', 'download_url', 'reference_number']))
    <div class="pl-fm-row-actions justify-end">
        <button type="button" class="pl-fm-icon-action" aria-label="Preview {{ $file['file_name'] }}"
            aria-haspopup="dialog" title="Preview" @click.stop="openPreview(@js($preview))">
            <x-icons.eye width="15" height="15" />
        </button>
        <a href="{{ $file['download_url'] }}" class="pl-fm-icon-action" aria-label="Download {{ $file['file_name'] }}" title="Download" @click.stop>
            <x-icons.download width="15" height="15" />
        </a>
    </div>
@endif
