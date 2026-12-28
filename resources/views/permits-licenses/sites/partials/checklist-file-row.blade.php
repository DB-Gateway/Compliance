@php
    $renewKey = ($doc['key'] ?? null) === 'permit'
        ? \App\Services\PermitsLicenses\DocumentRenewalService::TYPE_BUSINESS_PERMIT
        : ($doc['key'] ?? null);
    $canLinkRenew = isset($site, $renewKey)
        && in_array($doc['validity']['state'] ?? '', ['expiring', 'expired'], true)
        && app(\App\Services\PermitsLicenses\DocumentRenewalService::class)->isValidDocumentType($renewKey);
@endphp
<div class="pl-checklist-row pl-rail-validity-row">
    @include('permits-licenses.sites.partials.checklist-document-label', ['previewName' => true])
    @include('permits-licenses.sites.partials.checklist-validity', [
        'validity' => $doc['validity'],
        'renewUrl' => $canLinkRenew ? route('permits-licenses.renewals.document.show', ['site' => $site, 'documentType' => $renewKey]) : null,
        'renewLabel' => 'Renew '.($doc['label'] ?? 'document'),
    ])
</div>
