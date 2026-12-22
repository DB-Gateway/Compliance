@php($companyDocumentPreview = isset($companyDocument) ? 'openFileGroup(doc.title, doc.files)' : 'openCorporateDocPreview(doc)')

<section class="dd-part dd-part-flat dd-document-entry"
    @isset($companyDocument)
        x-data="{ doc: @js($companyDocument) }"
    @else
        x-show="!companyDocumentsLoading || Boolean(companyDocumentsByCompany[companyId])"
    @endisset
    :aria-labelledby="'company-document-' + doc.type">
    <div class="dd-part-head {{ isset($companyDocument) ? '' : 'sr-only' }}">
        <h3 class="dd-part-title" :id="'company-document-' + doc.type" x-text="doc.title">{{ $companyDocument['title'] ?? '' }}</h3>
    </div>

    <div class="dd-dropzone dd-company-document" :class="{ 'has-file': doc.available }"
        :data-dnd-file="doc.available ? doc.id : null"
        @isset($companyDocument) data-corporate-doc="{{ $companyDocument['type'] }}" @else :data-corporate-doc="doc.type" @endisset
        @unless (isset($companyDocument)) x-show="areRemainingDocumentsUnlocked" x-cloak @endunless>
        <div class="dd-company-document-file">
            <span class="dd-dropzone-icon" aria-hidden="true">
                <x-icons.clock width="16" height="16" x-show="!doc.available" x-cloak />
                <x-icons.file-text width="20" height="20" x-show="doc.available" x-cloak />
            </span>
            <span class="grid gap-0.5" x-show="!doc.available" x-cloak>
                <strong class="dd-dropzone-title" x-text="doc.title"></strong>
                <span class="dd-company-document-label" x-text="'Waiting for ' + doc.owner + ' Team to upload'"></span>
            </span>
            <button type="button" class="dd-company-document-preview" x-show="doc.available" x-cloak
                @click="{{ $companyDocumentPreview }}"
                :aria-label="'Preview ' + doc.title">
                <span class="dd-dropzone-title" x-text="doc.title"></span>
                @if (! isset($companyDocument))
                    <span class="dd-dropzone-sub" x-text="formatFileDate(doc.uploaded_at_datetime)"></span>
                @else
                    <span class="dd-dropzone-filename" x-text="doc.file_name" :title="doc.file_name"></span>
                @endif
            </button>
        </div>

        <div class="dd-company-document-status">
            <button type="button" class="dd-view-pdf-btn dd-document-view-action"
                x-show="doc.available" x-cloak :aria-label="'View ' + doc.title" title="View"
                @click="{{ $companyDocumentPreview }}">
                <x-icons.eye width="16" height="16" aria-hidden="true" />
            </button>
            <a class="dd-view-pdf-btn" :href="doc.download_url" :aria-label="'Download ' + doc.title" title="Download"
                x-show="doc.available" x-cloak>
                <x-icons.download width="13" height="13" aria-hidden="true" />
            </a>
            <x-ui.badge variant="pending" size="sm" x-show="!doc.available" x-cloak>Pending</x-ui.badge>
        </div>
    </div>
    @unless (isset($companyDocument))
        @include('dnd.dealer-development.partials.locked-document-field', [
            'visibleWhen' => '!areRemainingDocumentsUnlocked',
            'lockTitleExpression' => 'doc.title',
            'label' => 'Request locked',
        ])
    @endunless
</section>
