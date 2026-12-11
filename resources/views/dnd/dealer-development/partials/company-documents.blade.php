<section id="section-corporate-documents" class="dd-part dd-part-flat dd-section-anchor"
    aria-label="Company Documents">
    <div id="part-d-other-documents" class="dd-parts-stack dd-company-document-list">
        @isset($companyDocuments)
            @foreach ($companyDocuments as $row)
                @include('dnd.dealer-development.partials.company-document-field', ['companyDocument' => [
                    'type' => $row['type'],
                    'title' => $row['title'],
                    'owner' => $row['owner'],
                    'available' => $row['can_access'],
                    'files' => $row['files'],
                    'file_name' => $row['files'][0]['name'] ?? '',
                    'download_url' => $row['files'][0]['download_url'] ?? null,
                ]])
            @endforeach
        @else
            <template x-for="doc in corporateDocumentsList" :key="doc.type">
                @include('dnd.dealer-development.partials.company-document-field')
            </template>
        @endisset
    </div>
</section>
