@props(['record'])
@if ($record && auth()->user()->isDnd())
    @php($snapshot = \App\Services\Dnd\DndNotificationReads::snapshot(auth()->user(), (string) $record))
    <template data-dnd-record="{{ $record }}" data-dnd-read-version="{{ $snapshot['version'] }}"></template>
    @foreach ($snapshot['reads'] as $read)
        <template data-dnd-read data-document-read="{{ $read['url'] }}" data-payload="{{ json_encode($read) }}"></template>
    @endforeach
@endif
