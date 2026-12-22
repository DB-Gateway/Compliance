<?php

namespace App\Services\PermitsLicenses;

use App\Models\CorporateDocument;
use App\Models\Site;
use App\Models\SitePermit;
use App\Services\SalesSupport\LtoBusinessPermitDocuments;

final class PermitDocumentRequests
{
    public const TYPES = [
        'received' => 'Submit Documents to DND',
        'sent' => 'Receive Documents from DND',
        'lto_received' => 'Submit Documents to Sales Support',
    ];
    public const FILTER_OPTIONS = ['all' => 'All pending documents'] + self::TYPES + [
        'submit_pending' => 'Submit Documents (Pending)',
        'received_completed' => 'Submit Documents (Completed)',
        'sent_completed' => 'Receive Documents (Completed)',
    ];

    public const RELATIONS = [
        'dealerApplication:id,site_id,reference_code,updated_at,status,bp_status,bp_file_id,noa_status,noa_file_id,other_docs_dispatched',
        'dealerApplication.bpFile:id,site_id,file_path',
        'dealerApplication.noaFile:id,site_id,file_path',
        'company:id,legal_name,is_active',
        'company.currentCompanyWideCorporateDocuments:id,company_id,document_type,file_path',
        'currentCorporateDocuments:id,site_id,company_id,document_type,file_path',
    ];

    public static function forSite(Site $site, array $evaluation, ?bool $availableToPermits = null, ?callable $fileExists = null): array
    {
        $snapshot = $site->paused_permit_requests;
        if (config('compliance.features.dealer_operational_status') && $site->isDealerClosed()
            && ($snapshot['version'] ?? null) === 1 && is_array($snapshot['requests'] ?? null)) {
            return $snapshot['requests'];
        }
        $canSubmitToDnd = config('compliance.features.dnd_document_notifications') && $site->company?->is_active;
        $canSubmitToLto = config('compliance.features.sales_support') && $evaluation['ready_for_business_permit'];
        $requestable = ($canSubmitToDnd || $canSubmitToLto) && $site->dealerApplication?->canRequestCompanyDocuments($fileExists);

        $received = $canSubmitToDnd && $requestable ? self::receivedDocuments($site, $fileExists) : [];
        $sent = $site->isDndProposal() && ($availableToPermits ?? $site->isAvailableToPermits($fileExists))
            ? collect($evaluation['items'])->only(SitePermit::DND_HANDOFF_TYPES)
                ->where('status', '!=', 'not_applicable')->values()->all()
            : [];

        $lto = $canSubmitToLto && $requestable ? self::ltoDocuments($site) : [];

        return [
            'lto_received' => ['documents' => $lto, 'count' => collect($lto)->where('status', 'missing')->count()],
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
            'all' => collect($requests)->contains(fn (array $request) => $request['count'] > 0),
            'submit_pending' => $requests['received']['count'] > 0 || $requests['lto_received']['count'] > 0,
            'received_completed' => self::completedCount($requests, ['received', 'lto_received']) > 0,
            'sent_completed' => self::completed($requests, ['sent']),
            default => $requests[$type]['count'] > 0,
        };
    }

    public static function completed(array $requests, array $types): bool
    {
        $documents = collect($types)->flatMap(fn (string $type) => $requests[$type]['documents']);

        return $documents->isNotEmpty() && $documents->every(fn (array $document) => $document['passes_gate']);
    }

    public static function completedCount(array $requests, array $types): int
    {
        return collect($types)->filter(fn (string $type) => self::completed($requests, [$type]))->count();
    }

    private static function ltoDocuments(Site $site): array
    {
        $url = route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']).'#section-business-permit';

        return array_map(fn (array $document) => [
            'label' => $document['title'],
            'status' => $document['completes_requirement'] ? 'valid' : 'missing',
            'passes_gate' => $document['completes_requirement'],
            'url' => $url,
        ], app(LtoBusinessPermitDocuments::class)->requirementsForSite($site));
    }

    /** @return list<array{label: string, status: string, passes_gate: bool}> */
    private static function receivedDocuments(Site $site, ?callable $fileExists): array
    {
        $current = $site->company->currentApplicantDocuments($site);

        return collect(CorporateDocument::SHARED_TYPES)->map(function (string $label, string $type) use ($current, $fileExists): array {
            $document = $current->get($type);
            $available = $fileExists
                ? filled($document?->file_path) && $fileExists($document->file_path)
                : ($document?->hasStoredFile() ?? false);

            return ['label' => $label, 'status' => $available ? 'valid' : 'missing', 'passes_gate' => $available];
        })->values()->all();
    }
}
