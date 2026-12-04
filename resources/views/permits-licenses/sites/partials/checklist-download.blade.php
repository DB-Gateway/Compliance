@if ($doc['download_url'])
    <a class="dd-view-pdf-btn" href="{{ $doc['download_url'] }}" aria-label="Download {{ $doc['label'] }}">
        <x-icons.download width="11" height="11" class="text-[var(--ui-crimson-600)]" aria-hidden="true" />
        <span>{{ \Illuminate\Support\Str::endsWith(strtolower($doc['file_name'] ?? ''), '.pdf') ? 'PDF' : 'Download' }}</span>
    </a>
@endif
