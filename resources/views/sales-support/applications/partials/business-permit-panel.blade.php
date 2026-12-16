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
            <div class="dd-part-head sr-only">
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
                            <span class="dd-dropzone-sub">Uploaded on {{ $doc['uploaded_at'] }}</span>
                        </button>
                    @else
                        <span class="grid gap-0.5"><strong class="dd-dropzone-title">{{ $doc['title'] }}</strong><span class="dd-company-document-label">Waiting for Permits &amp; Licenses Team to upload</span></span>
                    @endif
                </div>
                <div class="dd-company-document-status">
                    @if ($doc['available'])
                        <button type="button" class="dd-view-pdf-btn dd-document-view-action" aria-label="View {{ $doc['title'] }}" title="View" @click='$dispatch("company-document-preview", @json($preview))'>
                            <x-icons.eye width="19" height="19" aria-hidden="true" />
                        </button>
                        <a class="dd-view-pdf-btn" href="{{ $doc['download_url'] }}" aria-label="Download {{ $doc['title'] }}">
                            <x-icons.download width="19" height="19" aria-hidden="true" />
                        </a>
                        @unless ($doc['completes_requirement']) <x-ui.badge variant="pending" size="sm">{{ $status }}</x-ui.badge> @endunless
                    @else
                        <x-ui.badge variant="pending" size="sm">{{ $status }}</x-ui.badge>
                    @endif
                </div>
            </div>
        </section>
    @endforeach
</div>
