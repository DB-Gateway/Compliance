<?php

namespace App\Services\PermitsLicenses;

use App\Models\CorporateDocument;
use App\Models\Site;
use App\Models\SitePermit;

final class PermitDocumentRequests
{
    public const TYPES = [
        'received' => 'Dealer Development (Received)',
        'sent' => 'Business Permit (Sent)',
    ];
    public const FILTER_OPTIONS = ['all' => 'All open requests'] + self::TYPES;

    public const RELATIONS = [
        'dealerApplication:id,site_id,reference_code,updated_at,status,bp_status,bp_file_id,noa_status,noa_file_id,other_docs_dispatched',
        'dealerApplication.bpFile:id,site_id,file_path',
        'dealerApplication.noaFile:id,site_id,file_path',
        'company:id,legal_name,is_active',
        'company.currentCompanyWideCorporateDocuments:id,company_id,document_type,file_path',
        'currentCorporateDocuments:id,site_id,company_id,document_type,file_path',
    ];

    public static function forSite(Site $site, array $evaluation): array
    {
        $received = self::receivedDocuments($site);
        $sent = $site->isDndProposal()
            ? collect($evaluation['items'])->only(SitePermit::DND_HANDOFF_TYPES)
                ->where('status', '!=', 'not_applicable')->values()->all()
            : [];

        return [
            'received' => ['documents' => $received, 'count' => collect($received)->where('status', 'missing')->count()],
            'sent' => ['documents' => $sent, 'count' => collect($sent)->where('status', 'missing')->count()],
        ];
    }

    public static function filterType(mixed $type): string
    {
        return is_string($type) && isset(self::FILTER_OPTIONS[$type]) ? $type : '';
    }

    public static function matchesFilter(array $requests, string $type): bool
    {
        return match ($type) {
            '' => true,
            'all' => $requests['received']['count'] > 0 || $requests['sent']['count'] > 0,
            default => $requests[$type]['count'] > 0,
        };
    }

    /** @return list<array{label: string, status: string, passes_gate: bool}> */
    private static function receivedDocuments(Site $site): array
    {
        if (! config('compliance.features.dnd_document_notifications')
            || ! $site->company?->is_active || ! $site->dealerApplication?->canRequestCompanyDocuments()) {
            return [];
        }

        $current = $site->company->currentApplicantDocuments($site);

        return collect(CorporateDocument::SHARED_TYPES)->map(function (string $label, string $type) use ($current): array {
            $available = $current->get($type)?->hasStoredFile() ?? false;

            return ['label' => $label, 'status' => $available ? 'valid' : 'missing', 'passes_gate' => $available];
        })->values()->all();
    }
}
