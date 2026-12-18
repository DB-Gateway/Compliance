<?php

namespace App\Services\Dnd;

use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DndFileRequestInbox
{
    public const TYPE = 'dnd_company_files_needed';

    public function refreshForCompany(int $companyId, ?int $siteId): void
    {
        if (! $this->enabled()) {
            return;
        }

        DealerApplication::query()
            ->whereHas('site', fn ($query) => $query->where('company_id', $companyId))
            ->when($siteId !== null, fn ($query) => $query->where('site_id', $siteId))
            ->select('id')->chunkById(200, fn ($entries) => $this->refreshForDealers($entries->modelKeys()));
    }

    public function reconcileAll(): void
    {
        User::query()->where(function ($query): void {
            $query->where(fn ($officers) => $officers->whereIn('system_role', [User::ROLE_PERMITS_LICENSES, User::ROLE_BIR])
                ->where('account_status', User::STATUS_ACTIVE))
                ->orWhereHas('notifications', fn ($inbox) => $inbox->where('type', self::TYPE));
        })->eachById(function (User $recipient): void {
            $this->refresh($recipient);
        });
    }

    public function canReceiveRequests(User $recipient): bool
    {
        return $recipient->isActive() && $recipient->hasRole(User::ROLE_PERMITS_LICENSES, User::ROLE_BIR) && $this->enabled();
    }

    /** @return list<string> */
    public function refreshForDealer(int $dealerApplicationId): array
    {
        return $this->refreshForDealers([$dealerApplicationId]);
    }

    /** @param list<int> $dealerApplicationIds */
    private function refreshForDealers(array $dealerApplicationIds): array
    {
        if (! $this->enabled()) {
            return [];
        }

        $notifiedRoles = [];
        User::query()
            ->whereIn('system_role', [User::ROLE_PERMITS_LICENSES, User::ROLE_BIR])
            ->where('account_status', User::STATUS_ACTIVE)
            ->eachById(function (User $recipient) use ($dealerApplicationIds, &$notifiedRoles): void {
                if (rescue(fn () => $this->refresh($recipient, $dealerApplicationIds), false)) {
                    $notifiedRoles[$recipient->system_role] = true;
                }
            });

        return array_values(array_intersect_key([
            User::ROLE_BIR => 'BIR',
            User::ROLE_PERMITS_LICENSES => 'Permits & Licenses',
        ], $notifiedRoles));
    }

    /** @param list<int>|null $dealerApplicationIds */
    private function refresh(User $recipient, ?array $dealerApplicationIds = null): bool
    {
        $inbox = $recipient->notifications()->where('type', self::TYPE);
        if ($dealerApplicationIds !== null) {
            $inbox->whereIn('data->dealer_application_id', $dealerApplicationIds);
        }
        return DB::transaction(function () use ($recipient, $inbox, $dealerApplicationIds): bool {
            // Serialize scheduled reconciliation with workflow updates for each account.
            $recipient = User::whereKey($recipient->id)->lockForUpdate()->first();
            if (! $recipient || ! $this->canReceiveRequests($recipient)) {
                $inbox->delete();

                return false;
            }

            $isBir = $recipient->isBir();
            $requiredTypes = $isBir ? CorporateDocument::BIR_TYPES : CorporateDocument::SHARED_TYPES;
            $previous = $inbox->get()->keyBy('data.dealer_application_id');
            $pausedIds = config('compliance.features.dealer_operational_status')
                ? DealerApplication::query()->whereKey($previous->keys()->filter()->all())
                    ->whereHas('site', fn ($query) => $query->where('dealer_operational_status', 'closed'))->pluck('id')
                : collect();
            foreach ($pausedIds as $pausedId) {
                $previous->forget($pausedId);
            }
            $entries = DealerApplication::query()
                ->when($dealerApplicationIds !== null, fn ($query) => $query->whereKey($dealerApplicationIds))
                ->whereNotNull('bp_file_id')
                ->where('bp_status', 'approved')
                ->whereNotNull('noa_file_id')
                ->where('noa_status', 'signed_and_notarized')
                ->whereHas('site.company', fn ($query) => $query->where('is_active', true))
                ->with([
                    'bpFile:id,site_id,file_path',
                    'noaFile:id,site_id,file_path',
                    config('compliance.features.dealer_operational_status')
                        ? 'site:id,company_id,operating_name,dealer_operational_status'
                        : 'site:id,company_id,operating_name',
                    'site.company:id,legal_name',
                    'site.company.currentCompanyWideCorporateDocuments' => fn ($query) => $query
                        ->select('company_id', 'document_type', 'file_path')
                        ->whereIn('document_type', array_keys($requiredTypes)),
                    'site.currentCorporateDocuments' => fn ($query) => $query
                        ->select('site_id', 'company_id', 'document_type', 'file_path')
                        ->whereIn('document_type', array_keys($requiredTypes)),
                ])
                ->get(['id', 'site_id', 'bp_file_id', 'bp_status', 'noa_file_id', 'noa_status']);

            $requestSent = false;
            $newRequests = [];
            $timestamp = now();
            foreach ($entries as $entry) {
                if (config('compliance.features.dealer_operational_status') && $entry->site?->isDealerClosed()) {
                    // Keep the existing request and its timestamp unchanged while paused.
                    $previous->pull($entry->id);

                    continue;
                }
                if (! $entry->canRequestCompanyDocuments()) {
                    continue;
                }

                $site = $entry->site;
                $company = $site->company;
                $missing = array_diff_key(
                    $requiredTypes,
                    $company->currentApplicantDocuments($site)
                        ->filter(fn (CorporateDocument $document) => $document->hasStoredFile())->all()
                );
                if (! $missing) {
                    continue;
                }

                $data = [
                    'dealer_application_id' => $entry->id,
                    'dealer_name' => $site->operating_name,
                    'company_id' => $company->id,
                    'company_name' => $company->legal_name,
                    'file_types' => array_keys($missing),
                    ...self::notificationSummary(array_keys($missing), $company->legal_name),
                    'action_url' => $isBir
                        ? route('bir.supporting-documents.show', $entry).'#supporting-other-docs-upload'
                        : route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'supporting-documents']).'#supporting-other-docs-upload',
                ];
                $item = $previous->pull($entry->id);
                if (! $item) {
                    $newRequests[] = [
                        'id' => (string) Str::uuid(), 'type' => self::TYPE, 'data' => json_encode($data, JSON_THROW_ON_ERROR),
                        'notifiable_type' => $recipient->getMorphClass(), 'notifiable_id' => $recipient->id,
                        'created_at' => $timestamp, 'updated_at' => $timestamp,
                    ];
                    $requestSent = true;
                } elseif ($item->data !== $data) {
                    if ($item->data['company_id'] !== $company->id || array_diff($data['file_types'], $item->data['file_types'])) {
                        $item->read_at = null;
                        $item->created_at = now();
                        $requestSent = true;
                    }
                    $item->data = $data;
                    $item->save();
                }
            }

            foreach (array_chunk($newRequests, 200) as $batch) {
                DB::table('notifications')->insert($batch);
            }

            if ($previous->isNotEmpty()) {
                $inbox->whereKey($previous->pluck('id'))->delete();
            }

            return $requestSent;
        }, 3);
    }

    public static function notificationSummary(array $fileTypes, ?string $companyName): array
    {
        $labels = array_values(array_intersect_key(CorporateDocument::BIR_TYPES + CorporateDocument::SHARED_TYPES, array_flip($fileTypes)));
        $count = count($labels);
        if ($labels === []) {
            return [
                'title' => 'Documents requested by DND',
                'message' => 'Open the request to review the required documents.',
            ];
        }
        $files = Arr::join($labels, ', ', ' and ');
        $recipient = filled($companyName) ? ' for '.$companyName : '';

        return [
            'title' => ($count === 1 ? $labels[0].' requested' : $count.' documents requested').' by DND',
            'message' => "Upload {$files}{$recipient}.",
        ];
    }

    private function enabled(): bool
    {
        return config('compliance.features.permits_licenses') && config('compliance.features.dnd_document_notifications');
    }
}
