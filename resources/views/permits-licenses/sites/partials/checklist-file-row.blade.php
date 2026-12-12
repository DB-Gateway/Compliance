<div class="pl-checklist-row pl-rail-validity-row">
    @include('permits-licenses.sites.partials.checklist-document-label', ['previewName' => true])
    @include('permits-licenses.sites.partials.checklist-validity', ['validity' => $doc['validity']])
</div>
