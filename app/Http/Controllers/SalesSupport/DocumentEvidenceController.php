<?php

namespace App\Http\Controllers\SalesSupport;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\LtoAccreditation;
use App\Models\LtoDraftItem;
use App\Models\Site;
use App\Services\AuditLogger;
use App\Services\DocumentDirectory\PrivateFileResponder;
use App\Services\SalesSupport\SalesSupportDocumentDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class DocumentEvidenceController extends Controller
{
    public function replace(
        Request $request,
        Site $site,
        LtoDraftItem $draft,
        int $index,
        SalesSupportDocumentDirectory $directory,
        AuditLogger $audit,
    ): RedirectResponse {
        return $this->handle($request, $site, $draft, $index, true, $directory, $audit);
    }

    public function destroy(
        Request $request,
        Site $site,
        LtoDraftItem $draft,
        int $index,
        SalesSupportDocumentDirectory $directory,
        AuditLogger $audit,
    ): RedirectResponse {
        return $this->handle($request, $site, $draft, $index, false, $directory, $audit);
    }

    private function handle(
        Request $request,
        Site $site,
        LtoDraftItem $draft,
        int $index,
        bool $replace,
        SalesSupportDocumentDirectory $directory,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless($directory->isSiteVisible($site), 404);
        abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its LTO documents.');
        abort_unless($directory->draftBelongsToSite($site, $draft), 404);
        abort_unless($directory->isEditableItemKey($draft->item_key), 404);

        $isPhoto = in_array($draft->item_key, SalesSupportDocumentDirectory::PHOTO_ITEM_KEYS, true);
        $data = $request->validate([
            'confirm' => ['accepted'],
            'revision' => ['required', 'string', 'size:64'],
            'attachment' => $replace
                ? [
                    'required',
                    'file',
                    $isPhoto ? 'extensions:jpg,jpeg,png' : 'extensions:pdf,jpg,jpeg,png',
                    $isPhoto ? 'mimes:jpg,jpeg,png' : 'mimes:pdf,jpg,jpeg,png',
                    'max:10240',
                ]
                : ['prohibited'],
        ]);

        $disk = Storage::disk('local');
        $storedPath = null;

        try {
            DB::transaction(function () use (
                $request,
                $site,
                $draft,
                $index,
                $replace,
                $data,
                $directory,
                $audit,
                $disk,
                &$storedPath,
            ): void {
                $lockedSite = Site::query()->lockForUpdate()->findOrFail($site->id);
                abort_if($lockedSite->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its LTO documents.');

                $lockedDraft = LtoDraftItem::query()->lockForUpdate()->findOrFail($draft->id);
                abort_unless($directory->draftBelongsToSite($lockedSite, $lockedDraft), 404);
                abort_unless($directory->isEditableItemKey($lockedDraft->item_key), 404);

                $accreditation = LtoAccreditation::query()
                    ->where('site_id', $lockedSite->id)
                    ->lockForUpdate()
                    ->first();

                if ($directory->isDraftLockedArchived($lockedSite, $lockedDraft, $accreditation)) {
                    throw ValidationException::withMessages([
                        'confirm' => 'Archived LTO documents are read-only and cannot be modified.',
                    ]);
                }

                $files = $lockedDraft->files ?? [];
                $target = $files[$index] ?? null;
                $oldPath = is_array($target) ? ($target['path'] ?? null) : null;
                if (! is_string($oldPath) || $oldPath === '') {
                    abort(404);
                }

                if (! hash_equals(hash('sha256', $oldPath), $data['revision'])) {
                    throw ValidationException::withMessages([
                        'revision' => 'This file changed while you were reviewing it. Refresh the folder and review it again.',
                    ]);
                }

                $isRenewalDraft = str_starts_with(strtoupper($lockedDraft->reference), LtoDraftItem::RENEWAL_PREFIX);
                if (! $replace) {
                    if ($lockedDraft->item_key === LtoDraftItem::ACCREDITATION_KEY) {
                        if ($accreditation !== null || $isRenewalDraft) {
                            throw ValidationException::withMessages([
                                'confirm' => 'Replace the active LTO accreditation certificate instead of deleting it.',
                            ]);
                        }
                    }

                    if ($lockedDraft->item_key === 'renewal-signed-form') {
                        throw ValidationException::withMessages([
                            'confirm' => 'Replace the signed renewal form instead of deleting it.',
                        ]);
                    }
                }

                $oldName = (string) ($target['name'] ?? basename($oldPath));

                if ($replace) {
                    $upload = $data['attachment'];
                    $safeName = PrivateFileResponder::sanitizeFilename($upload->getClientOriginalName());
                    $storedPath = $upload->store('sales-support/lto/'.$lockedDraft->user_id, 'local');
                    if (! $storedPath) {
                        throw ValidationException::withMessages(['attachment' => 'Could not save the replacement file. Please retry.']);
                    }
                    DB::afterRollBack(fn () => PrivateFileResponder::deleteConfined($disk, $storedPath, 'sales-support/lto'));

                    if ($lockedDraft->item_key === LtoDraftItem::ACCREDITATION_KEY && ! $isRenewalDraft) {
                        $lockedDraft->document_history = [
                            ['name' => $oldName, 'validity_date' => $lockedDraft->fields['validity-date'] ?? null],
                            ...($lockedDraft->document_history ?? []),
                        ];
                    }

                    $files[$index] = [
                        'path' => $storedPath,
                        'name' => $safeName,
                        'uploaded_at' => now()->toIso8601String(),
                    ];

                    $lockedDraft->fill([
                        'files' => array_values($files),
                        'version' => (int) $lockedDraft->version + 1,
                    ])->save();

                    $audit->record(
                        action: 'sales_support_directory_evidence_replaced',
                        module: AuditLog::MODULE_SALES_SUPPORT,
                        description: "Replaced LTO {$lockedDraft->item_key} attachment for {$lockedSite->operating_name} from Documents Directory.",
                        subject: $lockedDraft,
                        oldValues: ['item' => $lockedDraft->item_key, 'filename' => $oldName],
                        newValues: ['item' => $lockedDraft->item_key, 'filename' => $safeName, 'version' => $lockedDraft->version],
                        request: $request,
                    );
                } else {
                    unset($files[$index]);
                    $remaining = array_values($files);
                    $fields = $lockedDraft->item_key === 'signed-form' && $remaining === [] ? [] : ($lockedDraft->fields ?? []);

                    $lockedDraft->fill([
                        'files' => $remaining,
                        'fields' => $fields,
                        'version' => (int) $lockedDraft->version + 1,
                    ])->save();

                    $audit->record(
                        action: 'sales_support_directory_evidence_deleted',
                        module: AuditLog::MODULE_SALES_SUPPORT,
                        description: "Deleted LTO {$lockedDraft->item_key} attachment for {$lockedSite->operating_name} from Documents Directory.",
                        subject: $lockedDraft,
                        oldValues: ['item' => $lockedDraft->item_key, 'filename' => $oldName],
                        newValues: ['item' => $lockedDraft->item_key, 'version' => $lockedDraft->version, 'remaining_files' => count($remaining)],
                        request: $request,
                    );
                }

                if ($oldPath !== $storedPath) {
                    DB::afterCommit(fn () => PrivateFileResponder::deleteConfined($disk, $oldPath, 'sales-support/lto'));
                }
            });
        } catch (\Throwable $error) {
            if ($storedPath !== null) {
                PrivateFileResponder::deleteConfined($disk, $storedPath, 'sales-support/lto');
            }

            throw $error;
        }

        return back()->with('directory_status', $replace ? 'File replaced.' : 'File deleted.');
    }
}
