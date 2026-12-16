@props(['record'])
@if ($record && auth()->user()->isDnd())
    <template data-dnd-record="{{ $record }}"></template>
    @foreach (\App\Services\Dnd\DndNotificationReads::forPage(auth()->user(), (string) $record) as $read)
        <template data-dnd-read data-document-read="{{ $read['url'] }}" data-payload="{{ json_encode($read) }}"></template>
    @endforeach
@endif
