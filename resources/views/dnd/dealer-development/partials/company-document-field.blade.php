@php
    $companyDocumentPreview = isset($companyDocument) ? 'openFileGroup(doc.title, doc.files)' : 'openCorporateDocPreview(doc)';
    $uploadedAt = $companyDocument['uploaded_at'] ?? null;
    $uploadedDetail = $uploadedAt ? 'Uploaded '.\Illuminate\Support\Carbon::parse($uploadedAt)->format('M j, Y') : 'File on record';
@endphp

<section class="dd-document-row"
    @isset($companyDocument) x-data="{ doc: @js($companyDocument) }" @endisset
    :aria-labelledby="'company-document-' + doc.type"
    @isset($companyDocument) data-corporate-doc="{{ $companyDocument['type'] }}" @else :data-corporate-doc="doc.type" @endisset>
    <div class="dd-document-heading">
        <h3 class="dd-part-title" :id="'company-document-' + doc.type" x-text="doc.title">{{ $companyDocument['title'] ?? '' }}</h3>
        <p class="dd-document-detail" x-text="'Maintained by ' + doc.owner">{{ isset($companyDocument) ? 'Maintained by '.$companyDocument['owner'] : '' }}</p>
    </div>

    <div class="dd-document-control" :class="{ 'is-available': doc.available }"
        @unless (isset($companyDocument)) x-show="areRemainingDocumentsUnlocked" x-cloak @endunless>
        <x-icons.file-text class="dd-document-icon" width="20" height="20" x-show="!doc.available" x-cloak />

        <div class="dd-document-control-copy" x-show="!doc.available" x-cloak>
            <span class="dd-document-name">No file uploaded</span>
            <span class="dd-document-detail" x-text="'Waiting for ' + doc.owner + ' Team to upload'"></span>
        </div>
        <button type="button" class="dd-document-preview" x-show="doc.available" x-cloak
            :aria-label="'View ' + doc.title" @click="{{ $companyDocumentPreview }}">
            <x-icons.file-check class="dd-document-icon is-available" width="20" height="20" />
            <span class="dd-document-control-copy">
                <span class="dd-document-name" x-text="doc.file_name" :title="doc.file_name">{{ $companyDocument['file_name'] ?? '' }}</span>
                <span class="dd-document-detail"
                    @unless (isset($companyDocument)) x-text="doc.uploaded_at ? 'Uploaded ' + formatDealerDate(doc.uploaded_at, 'short') : 'File on record'" @endunless>{{ $uploadedDetail }}</span>
            </span>
        </button>

        <div class="dd-document-actions">
            <x-ui.button href="#" variant="ghost" size="sm" class="dd-document-action"
                x-show="doc.available" x-cloak x-bind:href="doc.download_url" x-bind:aria-label="'Download ' + doc.title">
                <x-slot:icon><x-icons.download width="16" height="16" /></x-slot:icon>
                Download
            </x-ui.button>
            <x-ui.badge variant="pending" size="sm" x-show="!doc.available" x-cloak>Pending</x-ui.badge>
        </div>
    </div>
    @unless (isset($companyDocument))
        <div class="dd-document-control" x-show="!areRemainingDocumentsUnlocked" x-cloak aria-disabled="true">
            <x-icons.file-text class="dd-document-icon" width="20" height="20" />
            <span class="dd-document-name">Request locked</span>
        </div>
    @endunless
</section>
