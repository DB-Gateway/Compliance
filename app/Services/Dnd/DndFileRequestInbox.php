<?php

namespace App\Services\Dnd;

use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DndFileRequestInbox
{
    private const TYPE = 'dnd_company_files_needed';

    public function refreshForDealer(int $dealerApplicationId): void
    {
        if (! $this->enabled()) {
            return;
        }

        User::query()
            ->whereIn('system_role', [User::ROLE_PERMITS_LICENSES, User::ROLE_BIR])
            ->where('account_status', User::STATUS_ACTIVE)
            ->eachById(fn (User $recipient) => $this->refresh($recipient, $dealerApplicationId));
    }

    public function refresh(User $recipient, ?int $dealerApplicationId = null): void
    {
        $inbox = $recipient->notifications()->where('type', self::TYPE);
        if ($dealerApplicationId !== null) {
            $inbox->where('data->dealer_application_id', $dealerApplicationId);
        }
        if (! $recipient->hasRole(User::ROLE_PERMITS_LICENSES, User::ROLE_BIR) || ! $this->enabled()) {
            // A role change or disabled module also withdraws outstanding requests.
            $inbox->delete();

            return;
        }

        $isBir = $recipient->isBir();
        $requiredTypes = $isBir ? CorporateDocument::BIR_TYPES : CorporateDocument::SHARED_TYPES;

        DB::transaction(function () use ($recipient, $inbox, $isBir, $requiredTypes, $dealerApplicationId) {
            // The same account may poll from several tabs.
            User::whereKey($recipient->id)->lockForUpdate()->firstOrFail(['id']);
            $previous = $inbox->get()->keyBy('data.dealer_application_id');
            $entries = DealerApplication::query()
                ->when($dealerApplicationId !== null, fn ($query) => $query->whereKey($dealerApplicationId))
                ->whereNotNull('bp_file_id')
                ->where('bp_status', 'approved')
                ->whereNotNull('noa_file_id')
                ->where('noa_status', 'signed_and_notarized')
                ->whereHas('site.company', fn ($query) => $query->where('is_active', true))
                ->with([
                    'bpFile:id,site_id,file_path',
                    'noaFile:id,site_id,file_path',
                    'site:id,company_id,operating_name',
                    'site.company:id,legal_name',
                    'site.company.currentCompanyWideCorporateDocuments' => fn ($query) => $query
                        ->select('company_id', 'document_type', 'file_path')
                        ->whereIn('document_type', array_keys($requiredTypes)),
                    'site.currentCorporateDocuments' => fn ($query) => $query
                        ->select('site_id', 'company_id', 'document_type', 'file_path')
                        ->whereIn('document_type', array_keys($requiredTypes)),
                ])
                ->get(['id', 'site_id', 'bp_file_id', 'bp_status', 'noa_file_id', 'noa_status']);

            foreach ($entries as $entry) {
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
                    'company_id' => $company->id,
                    'file_types' => array_keys($missing),
                    'title' => $isBir ? 'Upload Financial Statement' : 'DND needs '.count($missing).' '.Str::plural('file', count($missing)).' for '.$site->operating_name,
                    'message' => $isBir ? "DND needs it for {$company->legal_name} ({$site->operating_name})." : $company->legal_name.' — '.implode(', ', $missing).'.',
                    'action_url' => $isBir
                        ? route('bir.supporting-documents.show', $entry).'#supporting-other-docs-upload'
                        : route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'supporting-documents']).'#supporting-other-docs-upload',
                ];
                $item = $previous->pull($entry->id);
                if (! $item) {
                    $recipient->notifications()->create(['id' => (string) Str::uuid(), 'type' => self::TYPE, 'data' => $data]);
                } elseif ($item->data !== $data) {
                    if ($item->data['company_id'] !== $company->id || array_diff($data['file_types'], $item->data['file_types'])) {
                        $item->read_at = null;
                        $item->created_at = now();
                    }
                    $item->data = $data;
                    $item->save();
                }
            }

            if ($previous->isNotEmpty()) {
                $inbox->whereKey($previous->pluck('id'))->delete();
            }
        }, 3);
    }

    private function enabled(): bool
    {
        return config('compliance.features.permits_licenses') && config('compliance.features.dnd_document_notifications');
    }
}
