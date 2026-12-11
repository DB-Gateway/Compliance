<section id="section-corporate-documents" class="dd-document-group dd-section-anchor"
    aria-label="Company Documents">
    <div id="part-d-other-documents" class="dd-document-list">
        @isset($companyDocuments)
            @foreach ($companyDocuments as $row)
                @include('dnd.dealer-development.partials.company-document-field', ['companyDocument' => [
                    'type' => $row['type'],
                    'title' => $row['title'],
                    'owner' => $row['owner'],
                    'available' => $row['can_access'],
                    'files' => $row['files'],
                    'file_name' => $row['files'][0]['name'] ?? '',
                    'uploaded_at' => $row['files'][0]['uploaded_at'] ?? null,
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
