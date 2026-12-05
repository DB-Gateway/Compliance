<?php

namespace App\Services\Dnd;

use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class DndFileRequestInbox
{
    private const TYPE = 'dnd_company_files_needed';

    public function refresh(User $recipient): void
    {
        $inbox = $recipient->notifications()->where('type', self::TYPE);
        if (! $recipient->hasRole(User::ROLE_PERMITS_LICENSES, User::ROLE_BIR) || ! config('compliance.features.permits_licenses')
            || ! config('compliance.features.dnd_document_notifications')) {
            // A role change or disabled module also withdraws outstanding requests.
            $inbox->delete();

            return;
        }

        $isBir = $recipient->isBir();
        $requiredTypes = $isBir ? CorporateDocument::BIR_TYPES : CorporateDocument::SHARED_TYPES;

        DB::transaction(function () use ($recipient, $inbox, $isBir, $requiredTypes) {
            // The same account may poll from several tabs.
            User::whereKey($recipient->id)->lockForUpdate()->firstOrFail(['id']);
            $previous = $inbox->get()->keyBy('data.dealer_application_id');
            $entries = DealerApplication::query()
                ->where('status', '!=', 'completed')
                ->where('bp_status', 'approved')
                ->whereNotNull('bp_file_id')
                ->whereHas('site.company', fn ($query) => $query->where('is_active', true))
                ->with([
                    'bpFile:id,site_id,file_path',
                    'site:id,company_id,operating_name',
                    'site.company:id,legal_name',
                    'site.company.currentCorporateDocuments' => fn ($query) => $query
                        ->select('company_id', 'document_type', 'file_path')
                        ->whereIn('document_type', array_keys($requiredTypes)),
                ])
                ->get(['id', 'site_id', 'status', 'bp_status', 'bp_file_id', 'other_docs_dispatched']);

            $missingByCompany = [];
            foreach ($entries as $entry) {
                if (! $entry->canRequestCompanyDocuments()) {
                    continue;
                }

                $site = $entry->site;
                $company = $site->company;
                $missing = $missingByCompany[$company->id] ??= array_diff_key(
                    $requiredTypes,
                    $company->currentCorporateDocuments
                        ->filter(fn ($doc) => filled($doc->file_path) && Storage::disk('local')->exists($doc->file_path))
                        ->keyBy('document_type')->all()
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
}
