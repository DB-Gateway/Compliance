<x-ui.document-reads section="permit" :record="$permitSiteId ?? $accreditation->site_id ?? null" />
<div class="dd-parts-stack dd-company-document-list lto-document-panel">
    @foreach ($businessPermitDocuments as $doc)
        @php
            $status = match (true) {
                $doc['completes_requirement'] => 'Completed',
                $doc['available'] && $doc['expired'] => 'Expired',
                default => $doc['pending_label'] ?? 'Pending',
            };
        @endphp
        <section class="dd-part dd-part-flat dd-document-entry" data-business-permit-doc="{{ $doc['key'] }}"
            aria-labelledby="{{ $doc['key'] }}-heading">
            <div class="dd-part-head">
                <h3 class="dd-part-title" id="{{ $doc['key'] }}-heading">{{ $doc['title'] }}</h3>
            </div>
            <div @class(['dd-dropzone dd-company-document', 'has-file' => $doc['available']])>
                <div class="dd-company-document-file">
                    <span class="dd-dropzone-icon" aria-hidden="true">
                        @if ($doc['available'])
                            <x-icons.file-text width="20" height="20" />
                        @else
                            <x-icons.clock width="16" height="16" />
                        @endif
                    </span>
                    @if ($doc['available'])
                        @php($preview = Illuminate\Support\Arr::only($doc, ['title', 'file_name', 'preview_url', 'download_url']))
                        <button type="button" class="dd-company-document-preview" aria-label="Preview {{ $doc['title'] }}"
                            @click='$dispatch("company-document-preview", @json($preview))'>
                            <span class="dd-dropzone-title">{{ $doc['title'] }}</span>
                            <span class="dd-dropzone-filename" title="{{ $doc['file_name'] }}">{{ $doc['file_name'] }}</span>
                        </button>
                    @else
                        <span class="dd-company-document-label">Waiting for Permits &amp; Licenses Team to upload</span>
                    @endif
                </div>
                <div class="dd-company-document-status">
                    <x-ui.badge :variant="$doc['completes_requirement'] ? 'resolved' : 'pending'" size="sm">{{ $status }}</x-ui.badge>
                    @if ($doc['available'])
                        <a class="dd-view-pdf-btn" href="{{ $doc['download_url'] }}" aria-label="Download {{ $doc['title'] }}">
                            <x-icons.download width="13" height="13" aria-hidden="true" />
                            <span>Download</span>
                        </a>
                    @endif
                </div>
            </div>
        </section>
    @endforeach
</div>
