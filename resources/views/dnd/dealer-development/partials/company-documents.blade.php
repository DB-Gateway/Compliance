<x-ui.dnd-reads :record="$dealerApplicationId ?? $dealerApplication->id ?? null" />
<section id="section-corporate-documents" class="dd-part dd-part-flat dd-section-anchor"
    aria-label="Company Documents">
    <div id="part-d-other-documents" class="dd-parts-stack dd-company-document-list"
        @unless(isset($companyDocuments)) @dnd:reload-files.window="loadSelectedCompanyDocuments(true)" @endunless>
        @isset($companyDocuments)
            @foreach ($companyDocuments as $row)
                @include('dnd.dealer-development.partials.company-document-field', ['companyDocument' => [
                    'type' => $row['type'],
                    'id' => $row['id'] ?? null,
                    'title' => $row['title'],
                    'owner' => $row['owner'],
                    'available' => $row['can_access'],
                    'files' => $row['files'],
                    'file_name' => $row['files'][0]['name'] ?? '',
                    'download_url' => $row['files'][0]['download_url'] ?? null,
                ]])
            @endforeach
        @else
            <x-ui.loading-rows label="Loading company documents" x-show="companyDocumentsLoading && !companyDocumentsByCompany[companyId]" />
            <span class="gw-refresh" role="status" x-show="companyDocumentsLoading && companyDocumentsByCompany[companyId]" x-cloak>
                <span class="gw-spinner" aria-hidden="true"></span>Refreshing documents…
            </span>
            <div class="flex items-center gap-2" x-show="companyDocumentsError" x-cloak>
                <span class="text-sm" role="status" x-text="companyDocumentsError"></span>
                <x-ui.button type="button" variant="secondary" size="sm" @click="loadSelectedCompanyDocuments()">Retry</x-ui.button>
            </div>
            <template x-for="doc in corporateDocumentsList" :key="doc.type">
                @include('dnd.dealer-development.partials.company-document-field')
            </template>
        @endisset
    </div>
</section>
