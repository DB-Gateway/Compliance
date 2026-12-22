<?php

namespace App\Http\Controllers\Dnd;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SiteLease;
use App\Services\AuditLogger;
use App\Services\Dnd\DealerDevelopmentPersistence;
use App\Services\Dnd\DndFileRequestInbox;
use App\Services\Dnd\SavedUploadCleanup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class DocumentEvidenceController extends Controller
{
    private const SLOTS = [
        'bp_final_file_input' => ['bp_file_id', 'bp_status', 'bp_date', null],
        'noa_award_file_input' => ['noa_file_id', 'noa_status', 'noa_date', 'pending'],
        'sc_notarized_file_input' => ['sec_cert_file_id', 'sec_cert_status', 'sec_cert_date', 'pending_notarization'],
        'da_executed_file_input' => ['da_file_id', 'da_status', 'da_date', 'pending'],
    ];

    /** @return array{Model, string}|null */
    public static function slot(DealerApplication $dealer, SiteFile $file): ?array
    {
        $site = $dealer->site;
        if (str_starts_with($file->context, 'lease_') || in_array($file->context, ['tax_declaration_file_input', 'rpt_file_input'], true)) {
            $lease = $site->lease;
            if ($lease && ($file->site_lease_id === $lease->id
                || ($file->site_lease_id === null && $file->site_id === $site->id))) {
                return self::fileColumn($lease, $file);
            }

            return null;
        }
        if ($file->site_id !== $dealer->site_id || $file->site_lease_id !== null) {
            return null;
        }
        if (str_starts_with($file->context, 'pp_') && ($plan = $site->projectPlan)) {
            foreach ([$plan, ...$plan->contractors] as $record) {
                if ($slot = self::fileColumn($record, $file)) {
                    return $slot;
                }
            }
            foreach (['disciplines' => ['plan_file_id'], 'soas' => ['statement_id', 'voucher_id']] as $group => $fields) {
                foreach ($plan->{$group} ?? [] as $key => $row) {
                    foreach ($fields as $field) {
                        if ((int) ($row[$field] ?? 0) === $file->id) {
                            return [$plan, "$group.$key.$field"];
                        }
                    }
                }
            }

            return null;
        }
        $field = self::SLOTS[$file->context][0] ?? null;
        if ($field && (int) $dealer->{$field} === $file->id) {
            return [$dealer, $field];
        }
        foreach ($dealer->additional_documents ?? [] as $key => $document) {
            if ((int) ($document['file_id'] ?? 0) === $file->id
                && $file->context === DealerApplication::ADDITIONAL_DOCUMENT_FILE_PREFIX.$document['id']) {
                return [$dealer, "additional_documents.$key.file_id"];
            }
        }

        return null;
    }

    private static function fileColumn(Model $record, SiteFile $file): ?array
    {
        foreach ($record->getAttributes() as $key => $id) {
            if (str_ends_with($key, '_file_id') && (int) $id === $file->id) {
                return [$record, $key];
            }
        }

        return null;
    }

    public static function canChange(DealerApplication $dealer, Model $record): bool
    {
        if ($record instanceof DealerApplication) {
            return true;
        }
        if (! $dealer->canRequestCompanyDocuments()) {
            return false;
        }
        $site = $dealer->site;
        $expiry = $site->lease?->applicableEndDate();

        return $record instanceof SiteLease || $site->property_tenure === Site::TENURE_OWNED
            || ! $expiry || $expiry->toDateString() >= now(config('compliance.sla.timezone', 'Asia/Manila'))->toDateString();
    }

    public function __invoke(Request $request, DealerApplication $dealerApplication, SiteFile $file, AuditLogger $audit): RedirectResponse
    {
        $replace = $request->isMethod('PATCH');
        $data = $request->validate([
            'confirm' => ['accepted'],
            'attachment' => $replace ? ['required', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg'] : ['prohibited'],
        ]);

        $companyId = DB::transaction(function () use ($request, $dealerApplication, $file, $audit, $replace, $data) {
            $site = Site::lockForUpdate()->findOrFail($dealerApplication->site_id);
            $dealer = $dealerApplication->refresh();
            $dealer->setRelation('site', $site);
            abort_if($site->isDealerClosed() || $dealer->status === 'completed', 403);
            $site->setRelation('lease', $site->lease()->lockForUpdate()->first());
            $current = SiteFile::lockForUpdate()->findOrFail($file->id);
            $slot = self::slot($dealer, $current);
            abort_unless($slot, 404);
            [$record, $field] = $slot;
            abort_unless(self::canChange($dealer, $record), 403);
            if ($record instanceof SiteLease && $record->linkedSites()->whereKeyNot($site->id)->exists()) {
                $request->validate(['confirm_shared' => ['accepted']]);
            }

            $changes = $record === $dealer ? ['updated_by' => $request->user()->id] : [];
            $replacement = null;
            if ($replace) {
                $upload = $data['attachment'];
                $disk = Storage::disk('local');
                $path = $disk->putFile("dnd-sites/{$site->id}", $upload);
                if (! $path) {
                    throw ValidationException::withMessages(['attachment' => 'The replacement could not be saved. Please try again.']);
                }
                DB::afterRollBack(fn () => $disk->delete($path));
                $replacement = ($record instanceof SiteLease ? $record->files() : $site->files())->create([
                    'context' => $current->context,
                    'original_file_name' => $upload->getClientOriginalName(),
                    'file_path' => $path,
                    'mime_type' => $upload->getMimeType(),
                    'file_size' => $upload->getSize(),
                    'uploaded_by' => $request->user()->id,
                ]);
            }
            if ($record === $dealer && isset(self::SLOTS[$current->context])
                && (! $replace || in_array($field, ['bp_file_id', 'noa_file_id'], true))) {
                [, $statusField, $dateField, $emptyStatus] = self::SLOTS[$current->context];
                $changes[$statusField] = $emptyStatus;
                $changes[$dateField] = null;
                if ($field === 'sec_cert_file_id') {
                    $changes['sec_cert_signatory'] = null;
                    $changes['sec_cert_reused'] = false;
                }
            }

            $attachment = $replacement?->id;
            if (str_contains($field, '.')) {
                [$group, $key, $column] = explode('.', $field);
                $rows = $record->{$group};
                Arr::set($rows, "$key.$column", $attachment);
                if ($group === 'disciplines') {
                    $rows[$key]['plan_file'] = $replacement?->original_file_name ?? '';
                }
                $changes[$group] = $rows;
            } else {
                $changes[$field] = $attachment;
            }
            $record->update($changes);
            SavedUploadCleanup::retire($site, [$current->id]);
            if (SiteFile::whereKey($current->id)->exists()) {
                throw ValidationException::withMessages(['confirm' => 'This file is used by another saved record and cannot be permanently removed here.']);
            }
            $audit->record(
                $replace ? 'dnd_directory_evidence_replaced' : 'dnd_directory_evidence_deleted',
                AuditLog::MODULE_DEALER_DEVELOPMENT,
                $replace ? 'Replaced a Dealer Development attachment.' : 'Deleted a Dealer Development attachment.',
                $dealer,
                [$field => $current->id],
                [$field => $replacement?->id],
            );
            if ($replacement) {
                app(DealerDevelopmentPersistence::class)->notifyPermits($request->user(), $dealer, $site, [$current->context]);
            }
            if (in_array($field, ['bp_file_id', 'noa_file_id'], true)) {
                DB::afterCommit(fn () => rescue(fn () => app(DndFileRequestInbox::class)->refreshForDealer($dealer->id), []));
            }

            return $site->company_id;
        });

        return redirect()->route('dnd.documents.index', [$companyId, $dealerApplication])
            ->with('directory_status', $replace ? 'File replaced.' : 'File deleted.');
    }
}
