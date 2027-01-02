<div class="dd-parts-stack dd-company-document-list">
    @foreach ($documents as $doc)
        @php
            $expired = $doc['expired'] ?? false;
            $completed = $doc['completes_requirement'];
            $previewPayload = $doc['available']
                ? ['title' => $doc['title'], 'file_name' => $doc['file_name'], 'preview_url' => $doc['preview_url'], 'download_url' => $doc['download_url']]
                : null;
        @endphp
        <div class="ui-field ui-field-full dd-dealer-document-upload dd-replaceable-upload" data-business-permit-doc="{{ $doc['key'] }}">
            @if ($doc['available'])
                <div class="dd-dropzone-file-row is-compact dd-attached-file dd-document-style">
                    <button type="button" class="dd-dropzone-file-main text-left"
                        aria-label="Preview {{ $doc['title'] }}" aria-haspopup="dialog"
                        x-on:click='$dispatch("company-document-preview", @json($previewPayload))'>
                        <span class="dd-dropzone-icon" aria-hidden="true">
                            <x-icons.file-check width="20" height="20" />
                        </span>
                        <span class="dd-dropzone-title">{{ $doc['title'] }}</span>
                        <span class="dd-dropzone-sub">
                            {{ $doc['file_name'] ?: ($completed ? 'Completed' : ($expired ? 'Expired' : ($doc['pending_label'] ?? 'Pending'))) }}
                        </span>
                    </button>
                    <button type="button" class="dd-inline-action-link dd-document-view-action"
                        aria-label="Preview {{ $doc['title'] }}" title="View"
                        x-on:click='$dispatch("company-document-preview", @json($previewPayload))'>
                        <x-icons.eye width="20" height="20" />
                    </button>
                    <a class="dd-inline-action-link" href="{{ $doc['download_url'] }}"
                        aria-label="Download {{ $doc['title'] }}" title="Download">
                        <x-icons.download width="20" height="20" />
                    </a>
                </div>
            @else
                <div class="dd-dropzone dd-document-empty" role="status">
                    <span class="dd-dropzone-icon" aria-hidden="true">
                        <x-icons.clock width="20" height="20" />
                    </span>
                    <span class="dd-dropzone-title">{{ $doc['title'] }}</span>
                    <span class="dd-dropzone-sub">{{ $doc['pending_label'] ?? 'Waiting for document' }}</span>
                </div>
            @endif
        </div>
    @endforeach
</div>
