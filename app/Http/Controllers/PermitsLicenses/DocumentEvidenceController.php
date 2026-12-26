<?php

namespace App\Http\Controllers\PermitsLicenses;

use App\Http\Controllers\Controller;
use App\Models\ArchivedDocument;
use App\Models\AuditLog;
use App\Models\BusinessPermitApplication;
use App\Models\BusinessPermitSubmission;
use App\Models\CorporateDocument;
use App\Models\LtoAccreditation;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SitePermit;
use App\Models\User;
use App\Notifications\SalesSupportBusinessPermitNotification;
use App\Services\AuditLogger;
use App\Services\PermitsLicenses\CorporateDocumentRepository;
use App\Services\PermitsLicenses\PermitComplianceStorage;
use App\Services\PermitsLicenses\PermitsDocumentDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class DocumentEvidenceController extends Controller
{
    public function replace(
        Request $request,
        Site $site,
        string $kind,
        int $id,
        PermitComplianceStorage $storage,
        CorporateDocumentRepository $corporateRepository,
        PermitsDocumentDirectory $directory,
        AuditLogger $audit,
    ): RedirectResponse {
        return $this->handle($request, $site, $kind, $id, true, $storage, $corporateRepository, $directory, $audit);
    }

    public function destroy(
        Request $request,
        Site $site,
        string $kind,
        int $id,
        PermitComplianceStorage $storage,
        CorporateDocumentRepository $corporateRepository,
        PermitsDocumentDirectory $directory,
        AuditLogger $audit,
    ): RedirectResponse {
        return $this->handle($request, $site, $kind, $id, false, $storage, $corporateRepository, $directory, $audit);
    }

    private function handle(
        Request $request,
        Site $site,
        string $kind,
        int $id,
        bool $replace,
        PermitComplianceStorage $storage,
        CorporateDocumentRepository $corporateRepository,
        PermitsDocumentDirectory $directory,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless($site->isAvailableToPermits(), 404);
        abort_unless(in_array($kind, ['site-permit', 'business-permit-file', 'corporate-document'], true), 404);
        abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its permits.');

        $data = $request->validate([
            'confirm' => ['accepted'],
            'revision' => ['required', 'string', 'size:64'],
            'attachment' => $replace
                ? ['required', 'file', 'extensions:pdf,jpg,jpeg,png', 'mimes:pdf,jpg,jpeg,png', 'max:10240']
                : ['prohibited'],
        ]);

        if ($kind === 'corporate-document') {
            if (! $replace) {
                throw ValidationException::withMessages([
                    'confirm' => 'Corporate documents cannot be deleted from the directory. Replace the document to record a new version.',
                ]);
            }

            $request->validate(['confirm_shared' => ['accepted']]);

            return $this->replaceCorporateDocument($request, $site, $id, $data, $corporateRepository, $audit);
        }

        if ($kind === 'site-permit') {
            return $this->handleSitePermit($request, $site, $id, $replace, $data, $storage, $directory, $audit);
        }

        $fileType = (string) ($request->input('file_type') ?? $request->query('fileType') ?? $request->input('fileType') ?? '');
        $request->merge(['_resolved_file_type' => $fileType]);
        $request->validate([
            '_resolved_file_type' => ['required', Rule::in(['permit', 'receipt', 'ctc'])],
        ]);

        return $this->handleBusinessPermitFile($request, $site, $id, $fileType, $replace, $data, $storage, $directory, $audit);
    }

    private function handleSitePermit(
        Request $request,
        Site $site,
        int $id,
        bool $replace,
        array $data,
        PermitComplianceStorage $storage,
        PermitsDocumentDirectory $directory,
        AuditLogger $audit,
    ): RedirectResponse {
        $storedPath = null;

        try {
            DB::transaction(function () use ($request, $site, $id, $replace, $data, $storage, $directory, $audit, &$storedPath): void {
                $lockedSite = Site::query()->lockForUpdate()->findOrFail($site->id);
                abort_if($lockedSite->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its permits.');

                $permit = SitePermit::query()->lockForUpdate()->findOrFail($id);
                abort_unless((int) $permit->site_id === (int) $lockedSite->id, 404);

                if (! $permit->is_current) {
                    throw ValidationException::withMessages([
                        'confirm' => 'Historical permit versions are read-only and cannot be modified.',
                    ]);
                }

                $pinned = $directory->pinnedSubmissionEvidence($lockedSite);
                if (in_array($permit->id, $pinned['permit_ids'], true)
                    || (filled($permit->file_path) && in_array($permit->file_path, $pinned['paths'], true))) {
                    throw ValidationException::withMessages([
                        'confirm' => 'This permit file is pinned by a Business Permit submission snapshot and cannot be modified.',
                    ]);
                }

                if (! filled($permit->file_path) || ! hash_equals(hash('sha256', $permit->file_path), $data['revision'])) {
                    throw ValidationException::withMessages([
                        'revision' => 'This file changed while you were reviewing it. Refresh the folder and review it again.',
                    ]);
                }

                $oldPath = $permit->file_path;
                $oldValues = $permit->only(['file_path', 'original_file_name', 'mime_type', 'file_size', 'file_sha256']);

                if ($replace) {
                    $stored = $storage->store($data['attachment'], "sites/{$lockedSite->id}/permits");
                    $storedPath = $stored['file_path'];
                    DB::afterRollBack(fn () => $storage->deleteStored($storedPath));

                    $permit->update([
                        'file_path' => $stored['file_path'],
                        'original_file_name' => $stored['original_file_name'],
                        'mime_type' => $stored['mime_type'],
                        'file_size' => $stored['file_size'],
                        'file_sha256' => $stored['file_sha256'],
                        'uploaded_by' => $request->user()->id,
                    ]);

                    $audit->record(
                        'permits_directory_evidence_replaced',
                        AuditLog::MODULE_PERMITS_LICENSES,
                        "Replaced {$permit->typeLabel()} attachment for {$lockedSite->operating_name} from Documents Directory.",
                        $permit,
                        $oldValues,
                        $permit->only(['file_path', 'original_file_name', 'mime_type', 'file_size', 'file_sha256']),
                    );
                } else {
                    $audit->record(
                        'permits_directory_evidence_deleted',
                        AuditLog::MODULE_PERMITS_LICENSES,
                        "Deleted {$permit->typeLabel()} record for {$lockedSite->operating_name} from Documents Directory.",
                        $permit,
                        $oldValues,
                    );

                    $permit->delete();
                }

                if (filled($oldPath) && $oldPath !== $storedPath) {
                    DB::afterCommit(fn () => $this->retireIfUnreferenced($oldPath, $storage));
                }
            });
        } catch (\Throwable $error) {
            if ($storedPath !== null) {
                $storage->deleteStored($storedPath);
            }

            throw $error;
        }

        return back()->with('directory_status', $replace ? 'File replaced.' : 'File deleted.');
    }

    private function handleBusinessPermitFile(
        Request $request,
        Site $site,
        int $id,
        string $fileType,
        bool $replace,
        array $data,
        PermitComplianceStorage $storage,
        PermitsDocumentDirectory $directory,
        AuditLogger $audit,
    ): RedirectResponse {
        $storedPath = null;

        try {
            DB::transaction(function () use ($site, $id, $fileType, $replace, $data, $storage, $directory, $audit, &$storedPath): void {
                $lockedSite = Site::query()->lockForUpdate()->findOrFail($site->id);
                abort_if($lockedSite->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its permits.');

                $application = BusinessPermitApplication::query()->lockForUpdate()->findOrFail($id);
                abort_unless((int) $application->site_id === (int) $lockedSite->id, 404);

                $pathColumn = "{$fileType}_file_path";
                $nameColumn = "{$fileType}_original_file_name";
                $currentPath = $application->getAttribute($pathColumn);

                $pinned = $directory->pinnedSubmissionEvidence($lockedSite);
                if (filled($currentPath) && in_array($currentPath, $pinned['paths'], true)) {
                    throw ValidationException::withMessages([
                        'confirm' => 'This Business Permit attachment is pinned by a submission snapshot and cannot be modified.',
                    ]);
                }

                if (! filled($currentPath) || ! hash_equals(hash('sha256', $currentPath), $data['revision'])) {
                    throw ValidationException::withMessages([
                        'revision' => 'This file changed while you were reviewing it. Refresh the folder and review it again.',
                    ]);
                }

                $oldValues = array_filter([
                    $pathColumn => $currentPath,
                    $nameColumn => $application->getAttribute($nameColumn),
                    'permit_file_sha256' => $fileType === 'permit' ? $application->permit_file_sha256 : null,
                ], static fn ($value) => $value !== null);

                if ($replace) {
                    $subdir = $fileType === 'permit'
                        ? "business-permits/site-{$lockedSite->id}/app-{$application->id}"
                        : "business-permits/site-{$lockedSite->id}/app-{$application->id}/{$fileType}";
                    $stored = $storage->store($data['attachment'], $subdir);
                    $storedPath = $stored['file_path'];
                    DB::afterRollBack(fn () => $storage->deleteStored($storedPath));

                    $updates = [
                        $pathColumn => $stored['file_path'],
                        $nameColumn => $stored['original_file_name'],
                    ];
                    if ($fileType === 'permit') {
                        $updates['permit_file_sha256'] = $stored['file_sha256'];
                        $updates['issued_recorded_at'] = now();
                    } elseif ($fileType === 'receipt') {
                        $updates['receipt_recorded_at'] = now();
                    } else {
                        $updates['ctc_recorded_at'] = now();
                    }

                    $application->update($updates);

                    $audit->record(
                        'permits_directory_evidence_replaced',
                        AuditLog::MODULE_PERMITS_LICENSES,
                        "Replaced Business Permit {$fileType} file for {$lockedSite->operating_name} from Documents Directory.",
                        $application,
                        $oldValues,
                        $updates,
                    );

                    if (in_array($fileType, ['receipt', 'ctc'], true)
                        && $lockedSite->latestIssuedBusinessPermit()?->is($application)
                        && $application->hasValidIssuedPermit()) {
                        $this->notifySalesSupport($lockedSite, [$fileType]);
                    }
                } else {
                    $updates = [
                        $pathColumn => null,
                        $nameColumn => null,
                    ];
                    if ($fileType === 'permit') {
                        $updates['permit_file_sha256'] = null;
                        $updates['issued_recorded_at'] = null;
                    } elseif ($fileType === 'receipt') {
                        $updates['receipt_recorded_at'] = null;
                    } else {
                        $updates['ctc_recorded_at'] = null;
                        $updates['ctc_status'] = BusinessPermitApplication::CTC_PENDING;
                    }

                    $application->update($updates);

                    $audit->record(
                        'permits_directory_evidence_deleted',
                        AuditLog::MODULE_PERMITS_LICENSES,
                        "Deleted Business Permit {$fileType} file for {$lockedSite->operating_name} from Documents Directory.",
                        $application,
                        $oldValues,
                        $updates,
                    );
                }

                if ($currentPath !== $storedPath) {
                    DB::afterCommit(fn () => $this->retireIfUnreferenced($currentPath, $storage));
                }
            });
        } catch (\Throwable $error) {
            if ($storedPath !== null) {
                $storage->deleteStored($storedPath);
            }

            throw $error;
        }

        return back()->with('directory_status', $replace ? 'File replaced.' : 'File deleted.');
    }

    private function replaceCorporateDocument(
        Request $request,
        Site $site,
        int $id,
        array $data,
        CorporateDocumentRepository $corporateRepository,
        AuditLogger $audit,
    ): RedirectResponse {
        $doc = CorporateDocument::query()->findOrFail($id);
        abort_unless((int) $doc->company_id === (int) $site->company_id, 404);
        abort_unless($doc->site_id === null || (int) $doc->site_id === (int) $site->id, 404);
        abort_unless(isset(CorporateDocument::SHARED_TYPES[$doc->document_type]), 404);

        if (! $doc->is_current) {
            throw ValidationException::withMessages([
                'confirm' => 'Only the current corporate document version can be replaced.',
            ]);
        }

        $company = $site->company;
        if (! $company || ! $company->is_active) {
            throw ValidationException::withMessages([
                'confirm' => 'Archived companies are read-only.',
            ]);
        }

        if (! filled($doc->file_path) || ! hash_equals(hash('sha256', $doc->file_path), $data['revision'])) {
            throw ValidationException::withMessages([
                'revision' => 'This corporate document changed while you were reviewing it. Refresh the folder and review it again.',
            ]);
        }

        $newDoc = $corporateRepository->upload(
            $company,
            $data['attachment'],
            [
                'document_type' => $doc->document_type,
                'document_label' => $doc->document_label,
                'document_number' => $doc->document_number,
                'filing_date' => $doc->filing_date?->toDateString(),
                'effective_date' => $doc->effective_date?->toDateString(),
                'notes' => $doc->notes,
            ],
            $request,
            $doc->site_id ? $site : null,
            $doc->site_id ? $site->company_id : null,
        );

        $audit->record(
            'permits_directory_evidence_replaced',
            AuditLog::MODULE_PERMITS_LICENSES,
            "Replaced shared corporate document {$doc->typeLabel()} for {$company->legal_name} from Documents Directory.",
            $newDoc,
            ['id' => $doc->id, 'version_number' => $doc->version_number, 'file_sha256' => $doc->file_sha256],
            ['id' => $newDoc->id, 'version_number' => $newDoc->version_number, 'file_sha256' => $newDoc->file_sha256],
        );

        return back()->with('directory_status', 'File replaced.');
    }

    private function retireIfUnreferenced(string $path, PermitComplianceStorage $storage): void
    {
        if ($path === '' || str_contains($path, '..')) {
            return;
        }

        $referenced = SitePermit::query()->where('file_path', $path)->exists()
            || BusinessPermitApplication::query()
                ->where('permit_file_path', $path)
                ->orWhere('receipt_file_path', $path)
                ->orWhere('ctc_file_path', $path)
                ->exists()
            || CorporateDocument::query()->where('file_path', $path)->exists()
            || ArchivedDocument::query()->where('file_path', $path)->exists()
            || SiteFile::query()->where('file_path', $path)->exists()
            || BusinessPermitSubmission::query()
                ->where('checklist_snapshot', 'like', '%'.addcslashes($path, '%_\\').'%')
                ->get(['checklist_snapshot'])
                ->contains(function (BusinessPermitSubmission $submission) use ($path): bool {
                    $found = false;
                    $snapshot = $submission->checklist_snapshot ?? [];
                    array_walk_recursive($snapshot, static function ($value) use ($path, &$found): void {
                        if ($value === $path) {
                            $found = true;
                        }
                    });

                    return $found;
                });

        if ($referenced) {
            return;
        }

        if (PermitComplianceStorage::hasFile($path)) {
            $storage->deleteStored($path);
        } else {
            Storage::disk('local')->delete($path);
        }
    }

    /** @param list<'ctc'|'receipt'> $documentTypes */
    private function notifySalesSupport(Site $site, array $documentTypes): void
    {
        if ($documentTypes === [] || ! config('compliance.features.sales_support')) {
            return;
        }

        $recipients = User::query()
            ->where('system_role', User::ROLE_SALES_SUPPORT)
            ->where('account_status', User::STATUS_ACTIVE)
            ->get();

        if ($recipients->isEmpty()) {
            return;
        }

        $accreditation = LtoAccreditation::dueForRenewal(today(config('compliance.sla.timezone')))
            ->where('site_id', $site->id)
            ->first();

        if ($accreditation) {
            $actionUrl = route('sales-support.renewals.show', $accreditation).'#section-business-permit';
        } elseif ($site->dealerApplication?->hasApprovedBusinessPlan()) {
            $actionUrl = route('sales-support.applications.create', ['dealer' => $site->dealerApplication->reference_code]).'#section-business-permit';
        } else {
            $actionUrl = route('sales-support.applications.index');
        }

        Notification::send($recipients, new SalesSupportBusinessPermitNotification($site, $documentTypes, $actionUrl));
    }
}
