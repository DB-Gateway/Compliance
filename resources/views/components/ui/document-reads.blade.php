@foreach ($reads as $read)
    <template data-document-read="{{ $read['url'] }}" data-read-target="{{ $read['selector'] }}"
        data-read-version="{{ $read['version'] }}"></template>
@endforeach
