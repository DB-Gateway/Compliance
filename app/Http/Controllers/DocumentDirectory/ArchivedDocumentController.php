<?php

namespace App\Http\Controllers\DocumentDirectory;

use App\Http\Controllers\Controller;
use App\Models\ArchivedDocument;
use App\Models\AuditLog;
use App\Models\DocumentStorageItem;
use App\Models\Site;
use App\Services\AuditLogger;
use App\Services\Dnd\DocumentDirectory as DndDocumentDirectory;
use App\Services\DocumentDirectory\PrivateFileResponder;
use App\Services\PermitsLicenses\PermitsDocumentDirectory;
use App\Services\SalesSupport\SalesSupportDocumentDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ArchivedDocumentController extends Controller
{
    public function store(Request $request, AuditLogger $audit, Site $site): RedirectResponse
    {
        $department = $this->resolveDepartment($request);
        $this->authorizeSiteAccess($department, $site, requireActive: true);

        $types = $this->archiveTypes($department);
        $tz = config('compliance.sla.timezone', 'Asia/Manila');
        $currentYear = now($tz)->year;
        $maxYear = $currentYear - 1;

        $data = $request->validate([
            'document_type' => ['required', 'string', Rule::in(array_keys($types))],
            'document_year' => ['required', 'integer', 'min:2004', 'max:'.$maxYear],
            'attachment' => ['required', 'file', 'extensions:pdf,jpg,jpeg,png', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'validity_date' => ['required', 'date'],
            'reference_number' => ['required', 'string', 'max:120'],
        ], [
            'document_year.max' => "Past-year archive only accepts years before {$currentYear}. Use the live workflow page for current-year documents.",
        ]);

        $typeKey = $data['document_type'];
        $year = (int) $data['document_year'];
        $typeMeta = $types[$typeKey];
        $upload = $data['attachment'];
        $disk = Storage::disk('local');
        $storedPath = null;

        try {
            DB::transaction(function () use (
                $request,
                $audit,
                $site,
                $department,
                $typeKey,
                $typeMeta,
                $year,
                $data,
                $upload,
                $disk,
                &$storedPath,
            ): void {
                $lockedSite = Site::query()->lockForUpdate()->findOrFail($site->id);
                abort_if($lockedSite->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its archives.');
                if ($department === DocumentStorageItem::DEPARTMENT_SALES_SUPPORT
                    && app(SalesSupportDocumentDirectory::class)->isLockedArchivedYear($lockedSite, (string) $year)) {
                    throw ValidationException::withMessages([
                        'document_year' => "Year {$year} is a locked LTO workflow archive and cannot be modified.",
                    ]);
                }

                $extension = PrivateFileResponder::safeExtension($upload);
                $filename = Str::uuid().'.'.$extension;
                $directory = "document-archives/{$department}/site-{$lockedSite->id}/{$year}";
                $storedPath = $disk->putFileAs($directory, $upload, $filename);
                if (! $storedPath) {
                    throw ValidationException::withMessages(['attachment' => 'Could not save the archived file. Please retry.']);
                }
                DB::afterRollBack(fn () => PrivateFileResponder::deleteConfined($disk, $storedPath, "document-archives/{$department}"));

                $realPath = $upload->getRealPath();
                $sha256 = is_string($realPath) && is_file($realPath)
                    ? (string) hash_file('sha256', $realPath)
                    : hash('sha256', (string) $disk->get($storedPath));
                $originalName = PrivateFileResponder::sanitizeFilename($upload->getClientOriginalName(), 'archive');
                $mimeType = (string) ($upload->getMimeType() ?: 'application/octet-stream');
                $fileSize = (int) ($upload->getSize() ?: 0);
                $referenceNumber = filled($data['reference_number'] ?? null) ? trim((string) $data['reference_number']) : null;
                $validityDate = $data['validity_date'] ?? null;

                $existing = ArchivedDocument::query()
                    ->where('department', $department)
                    ->where('site_id', $lockedSite->id)
                    ->where('document_year', $year)
                    ->where('document_type', $typeKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    $oldPath = $existing->file_path;
                    $oldValues = $existing->only(['title', 'reference_number', 'validity_date', 'file_path', 'original_file_name', 'file_sha256']);

                    $existing->update([
                        'company_id' => $lockedSite->company_id,
                        'dealer_application_id' => $lockedSite->dealerApplication?->id,
                        'section_key' => $typeMeta['section_key'],
                        'title' => $typeMeta['label'],
                        'reference_number' => $referenceNumber,
                        'validity_date' => $validityDate,
                        'file_path' => $storedPath,
                        'original_file_name' => $originalName,
                        'mime_type' => $mimeType,
                        'file_size' => $fileSize,
                        'file_sha256' => $sha256,
                        'updated_by' => $request->user()->id,
                    ]);

                    $audit->record(
                        'archived_document_overwritten',
                        $this->auditModule($department),
                        "Overwrote {$year} {$typeMeta['label']} archive for {$lockedSite->operating_name}.",
                        $existing,
                        $oldValues,
                        $existing->only(['title', 'reference_number', 'validity_date', 'file_path', 'original_file_name', 'file_sha256']),
                    );

                    if (filled($oldPath) && $oldPath !== $storedPath) {
                        DB::afterCommit(fn () => PrivateFileResponder::deleteConfined($disk, $oldPath, "document-archives/{$department}"));
                    }
                } else {
                    $archive = ArchivedDocument::create([
                        'department' => $department,
                        'company_id' => $lockedSite->company_id,
                        'site_id' => $lockedSite->id,
                        'dealer_application_id' => $lockedSite->dealerApplication?->id,
                        'document_year' => $year,
                        'section_key' => $typeMeta['section_key'],
                        'document_type' => $typeKey,
                        'title' => $typeMeta['label'],
                        'reference_number' => $referenceNumber,
                        'validity_date' => $validityDate,
                        'file_path' => $storedPath,
                        'original_file_name' => $originalName,
                        'mime_type' => $mimeType,
                        'file_size' => $fileSize,
                        'file_sha256' => $sha256,
                        'uploaded_by' => $request->user()->id,
                    ]);

                    $audit->record(
                        'archived_document_created',
                        $this->auditModule($department),
                        "Archived {$year} {$typeMeta['label']} for {$lockedSite->operating_name}.",
                        $archive,
                        newValues: $archive->only(['department', 'site_id', 'document_year', 'document_type', 'title', 'reference_number', 'validity_date', 'original_file_name']),
                    );
                }
            });
        } catch (\Throwable $error) {
            if ($storedPath !== null) {
                PrivateFileResponder::deleteConfined($disk, $storedPath, "document-archives/{$department}");
            }

            throw $error;
        }

        return back()->with('directory_status', 'Past-year document archived.');
    }

    public function replace(Request $request, AuditLogger $audit, int $archivedDocument): RedirectResponse
    {
        $department = $this->resolveDepartment($request);
        $archive = ArchivedDocument::forDepartment($department)->with('site')->findOrFail($archivedDocument);
        $site = $archive->site;
        $this->authorizeSiteAccess($department, $site, requireActive: true);
        if ($department === DocumentStorageItem::DEPARTMENT_SALES_SUPPORT
            && app(SalesSupportDocumentDirectory::class)->isLockedArchivedYear($site, (string) $archive->document_year)) {
            abort(403, 'Archived LTO year folders are read-only and cannot be modified.');
        }

        $data = $request->validate([
            'confirm' => ['accepted'],
            'revision' => ['required', 'string', 'size:64'],
            'attachment' => ['required', 'file', 'extensions:pdf,jpg,jpeg,png', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);

        $disk = Storage::disk('local');
        $storedPath = null;

        try {
            DB::transaction(function () use ($request, $audit, $archive, $department, $data, $disk, &$storedPath): void {
                $lockedSite = Site::query()->lockForUpdate()->findOrFail($archive->site_id);
                abort_if($lockedSite->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its archives.');

                $locked = ArchivedDocument::query()->lockForUpdate()->findOrFail($archive->id);
                if ($department === DocumentStorageItem::DEPARTMENT_SALES_SUPPORT
                    && app(SalesSupportDocumentDirectory::class)->isLockedArchivedYear($lockedSite, (string) $locked->document_year)) {
                    abort(403, 'Archived LTO year folders are read-only and cannot be modified.');
                }

                if (! hash_equals($locked->revision(), $data['revision'])) {
                    throw ValidationException::withMessages([
                        'revision' => 'This archived document changed while you were reviewing it. Refresh and try again.',
                    ]);
                }

                $upload = $data['attachment'];
                $extension = PrivateFileResponder::safeExtension($upload);
                $filename = Str::uuid().'.'.$extension;
                $directory = "document-archives/{$department}/site-{$lockedSite->id}/{$locked->document_year}";
                $storedPath = $disk->putFileAs($directory, $upload, $filename);
                if (! $storedPath) {
                    throw ValidationException::withMessages(['attachment' => 'Could not save the replacement file. Please retry.']);
                }
                DB::afterRollBack(fn () => PrivateFileResponder::deleteConfined($disk, $storedPath, "document-archives/{$department}"));

                $oldPath = $locked->file_path;
                $oldValues = $locked->only(['file_path', 'original_file_name', 'file_sha256']);

                $realPath = $upload->getRealPath();
                $sha256 = is_string($realPath) && is_file($realPath)
                    ? (string) hash_file('sha256', $realPath)
                    : hash('sha256', (string) $disk->get($storedPath));

                $locked->update([
                    'file_path' => $storedPath,
                    'original_file_name' => PrivateFileResponder::sanitizeFilename($upload->getClientOriginalName(), 'archive'),
                    'mime_type' => (string) ($upload->getMimeType() ?: 'application/octet-stream'),
                    'file_size' => (int) ($upload->getSize() ?: 0),
                    'file_sha256' => $sha256,
                    'updated_by' => $request->user()->id,
                ]);

                $audit->record(
                    'archived_document_replaced',
                    $this->auditModule($department),
                    "Replaced archived {$locked->document_year} {$locked->title} for {$lockedSite->operating_name}.",
                    $locked,
                    $oldValues,
                    $locked->only(['file_path', 'original_file_name', 'file_sha256']),
                );

                if (filled($oldPath) && $oldPath !== $storedPath) {
                    DB::afterCommit(fn () => PrivateFileResponder::deleteConfined($disk, $oldPath, "document-archives/{$department}"));
                }
            });
        } catch (\Throwable $error) {
            if ($storedPath !== null) {
                PrivateFileResponder::deleteConfined($disk, $storedPath, "document-archives/{$department}");
            }

            throw $error;
        }

        return back()->with('directory_status', 'Archived document replaced.');
    }

    public function destroy(Request $request, AuditLogger $audit, int $archivedDocument): RedirectResponse
    {
        $department = $this->resolveDepartment($request);
        $archive = ArchivedDocument::forDepartment($department)->with('site')->findOrFail($archivedDocument);
        $site = $archive->site;
        $this->authorizeSiteAccess($department, $site, requireActive: true);
        if ($department === DocumentStorageItem::DEPARTMENT_SALES_SUPPORT
            && app(SalesSupportDocumentDirectory::class)->isLockedArchivedYear($site, (string) $archive->document_year)) {
            abort(403, 'Archived LTO year folders are read-only and cannot be modified.');
        }

        $data = $request->validate([
            'confirm' => ['accepted'],
            'revision' => ['required', 'string', 'size:64'],
        ]);

        $disk = Storage::disk('local');

        DB::transaction(function () use ($audit, $archive, $department, $data, $disk): void {
            $lockedSite = Site::query()->lockForUpdate()->findOrFail($archive->site_id);
            abort_if($lockedSite->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its archives.');

            $locked = ArchivedDocument::query()->lockForUpdate()->findOrFail($archive->id);
            if ($department === DocumentStorageItem::DEPARTMENT_SALES_SUPPORT
                && app(SalesSupportDocumentDirectory::class)->isLockedArchivedYear($lockedSite, (string) $locked->document_year)) {
                abort(403, 'Archived LTO year folders are read-only and cannot be modified.');
            }

            if (! hash_equals($locked->revision(), $data['revision'])) {
                throw ValidationException::withMessages([
                    'revision' => 'This archived document changed while you were reviewing it. Refresh and try again.',
                ]);
            }

            $oldPath = $locked->file_path;

            $audit->record(
                'archived_document_deleted',
                $this->auditModule($department),
                "Deleted archived {$locked->document_year} {$locked->title} for {$lockedSite->operating_name}.",
                $locked,
                $locked->only(['document_year', 'document_type', 'title', 'file_path', 'original_file_name']),
            );

            $locked->delete();

            if (filled($oldPath)) {
                DB::afterCommit(fn () => PrivateFileResponder::deleteConfined($disk, $oldPath, "document-archives/{$department}"));
            }
        });

        return back()->with('directory_status', 'Archived document deleted.');
    }

    public function file(Request $request, int $archivedDocument): StreamedResponse
    {
        $department = $this->resolveDepartment($request);
        $archive = ArchivedDocument::forDepartment($department)->with('site')->findOrFail($archivedDocument);
        $this->authorizeSiteAccess($department, $archive->site, requireActive: false);

        return PrivateFileResponder::stream(
            $archive->file_path,
            $archive->original_file_name ?: 'archive',
            "document-archives/{$department}",
            ! $request->boolean('download'),
            fallbackDownloadMime: $archive->mime_type,
        );
    }

    private function resolveDepartment(Request $request): string
    {
        $department = (string) $request->route('department');
        abort_unless(in_array($department, [
            DocumentStorageItem::DEPARTMENT_PERMITS,
            DocumentStorageItem::DEPARTMENT_DND,
            DocumentStorageItem::DEPARTMENT_SALES_SUPPORT,
        ], true), 404);

        return $department;
    }

    private function authorizeSiteAccess(string $department, Site $site, bool $requireActive): void
    {
        if ($department === DocumentStorageItem::DEPARTMENT_PERMITS) {
            abort_unless($site->isAvailableToPermits(), 404);
        } elseif ($department === DocumentStorageItem::DEPARTMENT_SALES_SUPPORT) {
            abort_unless(app(SalesSupportDocumentDirectory::class)->isSiteVisible($site), 404);
        } else {
            abort_unless($site->dealerApplication !== null, 404);
        }

        if ($requireActive) {
            abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its archives.');
        }
    }

    /** @return array<string, array{label: string, section_key: string, has_validity_hint: bool}> */
    private function archiveTypes(string $department): array
    {
        return match ($department) {
            DocumentStorageItem::DEPARTMENT_PERMITS => app(PermitsDocumentDirectory::class)->archiveDocumentTypes(),
            DocumentStorageItem::DEPARTMENT_SALES_SUPPORT => app(SalesSupportDocumentDirectory::class)->archiveDocumentTypes(),
            default => app(DndDocumentDirectory::class)->archiveDocumentTypes(),
        };
    }

    private function auditModule(string $department): string
    {
        return match ($department) {
            DocumentStorageItem::DEPARTMENT_PERMITS => AuditLog::MODULE_PERMITS_LICENSES,
            DocumentStorageItem::DEPARTMENT_SALES_SUPPORT => AuditLog::MODULE_SALES_SUPPORT,
            default => AuditLog::MODULE_DEALER_DEVELOPMENT,
        };
    }
}
