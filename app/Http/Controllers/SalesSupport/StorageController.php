<?php

namespace App\Http\Controllers\SalesSupport;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\DocumentStorageItem;
use App\Models\Site;
use App\Services\AuditLogger;
use App\Services\DocumentDirectory\DocumentDirectoryHelper;
use App\Services\DocumentDirectory\PrivateFileResponder;
use App\Services\SalesSupport\SalesSupportDocumentDirectory;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class StorageController extends Controller
{
    private const TITLE_RULES = ['required', 'string', 'max:120', 'not_in:.,..', 'regex:~^[^/\\\\\x00-\x1f]+$~u'];

    public function store(
        Request $request,
        AuditLogger $audit,
        SalesSupportDocumentDirectory $directory,
        ?Company $company = null,
        ?Site $site = null,
    ): RedirectResponse {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(DocumentStorageItem::TYPES))],
            'title' => ['exclude_unless:kind,folder', ...self::TITLE_RULES],
            'storage' => ['nullable', 'integer', 'min:1'],
            'year' => ['nullable', 'regex:/^(\d{4}|photos)$/', Rule::prohibitedIf(! $site)],
            'attachment' => ['exclude_unless:kind,upload', 'required', 'file', 'extensions:pdf,jpg,jpeg,png', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);

        if ($site !== null) {
            abort_unless($directory->isSiteVisible($site), 404);
            abort_if($company && (int) $site->company_id !== (int) $company->id, 404);
            abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its LTO documents.');
            $company ??= $site->company;
        }

        $year = $data['year'] ?? null;
        $isPhotos = $year === SalesSupportDocumentDirectory::PHOTOS_FOLDER;
        if ($year !== null && ! $isPhotos) {
            $terms = $directory->terms($site);
            abort_unless($terms->has((string) $year), 404);
            abort_if((bool) ($terms->get((string) $year)['locked_archive'] ?? false), 403, 'Archived LTO year folders are read-only and cannot be modified.');
        }

        $scope = match (true) {
            $site !== null && $isPhotos => DocumentStorageItem::sitePhotosLocation($site),
            $site !== null => DocumentStorageItem::siteLocation($site, $year),
            $company !== null => 'company:'.$company->id,
            default => 'root',
        };

        $parent = isset($data['storage'])
            ? DocumentStorageItem::folder(DocumentStorageItem::DEPARTMENT_SALES_SUPPORT, $scope, $data['storage'])
            : null;

        $kind = $data['kind'];
        $upload = $data['attachment'] ?? null;
        $title = $upload ? PrivateFileResponder::sanitizeTitle($upload->getClientOriginalName()) : $data['title'];
        $values = [
            'department' => DocumentStorageItem::DEPARTMENT_SALES_SUPPORT,
            'scope' => $scope,
            'parent_id' => $parent?->id ?? 0,
            'kind' => $kind,
            'title' => $title,
            'name_key' => Str::lower($title),
            'created_by' => $request->user()->id,
        ];

        $disk = Storage::disk('local');
        $path = null;

        try {
            DB::transaction(function () use ($site, $year, $isPhotos, $directory, $values, $upload, $parent, $audit, $disk, &$path): void {
                if ($site !== null) {
                    $lockedSite = Site::query()->lockForUpdate()->findOrFail($site->id);
                    abort_if($lockedSite->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its LTO documents.');
                    if ($year !== null && ! $isPhotos && $directory->isLockedArchivedYear($lockedSite, (string) $year)) {
                        abort(403, 'Archived LTO year folders are read-only and cannot be modified.');
                    }
                }

                if ($parent) {
                    DocumentStorageItem::forDepartment(DocumentStorageItem::DEPARTMENT_SALES_SUPPORT)
                        ->lockForUpdate()
                        ->findOrFail($parent->id);
                }

                $item = DocumentStorageItem::create($values);
                if ($upload) {
                    $mime = (string) ($upload->getMimeType() ?: 'application/octet-stream');
                    $filename = PrivateFileResponder::sanitizeFilename($upload->getClientOriginalName());
                    $ext = PrivateFileResponder::safeExtension($upload);
                    $path = 'sales-support-storage/'.Str::uuid().'.'.$ext;
                    if (! $disk->putFileAs('sales-support-storage', $upload, basename($path))) {
                        throw ValidationException::withMessages(['attachment' => 'Could not save the file. Please retry.']);
                    }
                    $item->update(compact('path', 'mime', 'filename'));
                }

                $audit->record(
                    'sales_support_storage_created',
                    AuditLog::MODULE_SALES_SUPPORT,
                    'Created a Sales Support directory item.',
                    $item,
                    newValues: $values + ($upload ? ['filename' => $item->filename] : []),
                );
            });
        } catch (\Throwable $error) {
            if ($path) {
                PrivateFileResponder::deleteConfined($disk, $path, 'sales-support-storage');
            }
            if ($error instanceof UniqueConstraintViolationException) {
                if ($upload) {
                    throw ValidationException::withMessages(['attachment' => 'This name is already in use in this folder. Rename the file before uploading it again.']);
                }
                throw ValidationException::withMessages(['title' => 'This name is already in use in this folder.']);
            }
            throw $error;
        }

        $requestedGroup = $request->query('group');
        $allowedGroups = ['dealer', ...array_keys(DocumentDirectoryHelper::GROUP_OPTIONS)];
        $safeGroup = is_string($requestedGroup) && in_array($requestedGroup, $allowedGroups, true)
            ? $requestedGroup
            : null;

        return redirect()->route('sales-support.documents.index', array_filter([
            'company' => $company,
            'site' => $site,
            'year' => $year,
            'storage' => $parent?->id,
            'group' => $site ? $safeGroup : ($company ? null : 'company'),
        ]))->with('directory_status', $kind === 'folder' ? 'Folder created.' : 'Document saved.');
    }

    public function rename(
        Request $request,
        int $item,
        AuditLogger $audit,
        SalesSupportDocumentDirectory $directory,
    ): RedirectResponse {
        $title = $request->validate(['title' => self::TITLE_RULES])['title'];

        try {
            DB::transaction(function () use ($item, $title, $audit, $directory): void {
                $current = DocumentStorageItem::forDepartment(DocumentStorageItem::DEPARTMENT_SALES_SUPPORT)
                    ->lockForUpdate()
                    ->findOrFail($item);

                $this->abortIfLockedScope($current->scope, $directory);

                $before = $current->only('title');
                $current->update(['title' => $title, 'name_key' => Str::lower($title)]);
                $audit->record(
                    'sales_support_storage_renamed',
                    AuditLog::MODULE_SALES_SUPPORT,
                    'Renamed a Sales Support storage item.',
                    $current,
                    $before,
                    ['title' => $title],
                );
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['title' => 'This name is already in use in this folder.']);
        }

        return back()->with('directory_status', 'Item renamed.');
    }

    public function replace(
        Request $request,
        int $item,
        AuditLogger $audit,
        SalesSupportDocumentDirectory $directory,
    ): RedirectResponse {
        $data = $request->validate([
            'confirm' => ['accepted'],
            'revision' => ['required', 'string'],
            'attachment' => ['required', 'file', 'max:10240', 'extensions:pdf,jpg,jpeg,png', 'mimes:pdf,png,jpg,jpeg'],
        ]);

        DB::transaction(function () use ($item, $data, $audit, $directory): void {
            $current = DocumentStorageItem::forDepartment(DocumentStorageItem::DEPARTMENT_SALES_SUPPORT)
                ->lockForUpdate()
                ->findOrFail($item);

            $this->abortIfLockedScope($current->scope, $directory);
            abort_unless($current->path, 404);

            $previous = $current->path;
            if (! hash_equals(hash('sha256', $previous), $data['revision'])) {
                throw ValidationException::withMessages(['attachment' => 'This file changed. Review the latest version before replacing it.']);
            }

            $upload = $data['attachment'];
            $disk = Storage::disk('local');
            $ext = PrivateFileResponder::safeExtension($upload);
            $path = $disk->putFileAs('sales-support-storage', $upload, Str::uuid().'.'.$ext);
            if (! $path) {
                throw ValidationException::withMessages(['attachment' => 'The replacement could not be saved. Please try again.']);
            }

            DB::afterRollBack(fn () => PrivateFileResponder::deleteConfined($disk, $path, 'sales-support-storage'));
            $original = $current->filename;
            $current->update([
                'path' => $path,
                'filename' => PrivateFileResponder::sanitizeFilename($upload->getClientOriginalName()),
                'mime' => (string) ($upload->getMimeType() ?: 'application/octet-stream'),
            ]);

            $audit->record(
                'sales_support_storage_replaced',
                AuditLog::MODULE_SALES_SUPPORT,
                'Replaced a Sales Support storage attachment.',
                $current,
                ['filename' => $original],
                $current->only('filename'),
            );

            DB::afterCommit(fn () => PrivateFileResponder::deleteConfined($disk, $previous, 'sales-support-storage'));
        });

        return back()->with('directory_status', 'File replaced.');
    }

    public function destroy(
        Request $request,
        int $item,
        AuditLogger $audit,
        SalesSupportDocumentDirectory $directory,
    ): RedirectResponse {
        $data = $request->validate(['confirm' => ['accepted'], 'revision' => ['nullable', 'string']]);

        DB::transaction(function () use ($item, $audit, $data, $directory): void {
            $current = DocumentStorageItem::forDepartment(DocumentStorageItem::DEPARTMENT_SALES_SUPPORT)
                ->lockForUpdate()
                ->findOrFail($item);

            $this->abortIfLockedScope($current->scope, $directory);

            if ($current->kind === 'upload' && (! $current->path || ! hash_equals(hash('sha256', $current->path), $data['revision'] ?? ''))) {
                throw ValidationException::withMessages(['revision' => 'This file changed. Review the latest version before deleting it.']);
            }

            if (DocumentStorageItem::forDepartment(DocumentStorageItem::DEPARTMENT_SALES_SUPPORT)
                ->where('parent_id', $current->id)
                ->exists()) {
                throw ValidationException::withMessages(['folder' => 'Empty this folder before deleting it.']);
            }

            $audit->record(
                'sales_support_storage_deleted',
                AuditLog::MODULE_SALES_SUPPORT,
                'Deleted a Sales Support storage item.',
                $current,
                $current->only('scope', 'title', 'kind', 'parent_id'),
            );

            $current->delete();
            if ($current->path) {
                DB::afterCommit(fn () => PrivateFileResponder::deleteConfined(Storage::disk('local'), $current->path, 'sales-support-storage'));
            }
        });

        return back()->with('directory_status', 'Item deleted.');
    }

    public function file(Request $request, int $item, SalesSupportDocumentDirectory $directory): StreamedResponse
    {
        $storageItem = DocumentStorageItem::forDepartment(DocumentStorageItem::DEPARTMENT_SALES_SUPPORT)->findOrFail($item);
        if (preg_match('/^site:(\d+)(?::(?:year:\d{4}|photos))?$/', $storageItem->scope, $matches)) {
            $site = Site::find((int) $matches[1]);
            abort_unless($site && $directory->isSiteVisible($site), 404);
        }

        return PrivateFileResponder::stream(
            $storageItem->path,
            $storageItem->filename ?: $storageItem->title,
            'sales-support-storage',
            ! $request->boolean('download'),
            fallbackDownloadMime: $storageItem->mime,
        );
    }

    private function abortIfLockedScope(string $scope, SalesSupportDocumentDirectory $directory): void
    {
        if (preg_match('/^site:(\d+)(?::(?:year:(\d{4})|photos))?$/', $scope, $matches)) {
            $site = Site::query()->lockForUpdate()->find((int) $matches[1]);
            abort_unless($site && $directory->isSiteVisible($site), 404);
            abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its LTO documents.');

            $year = $matches[2] ?? null;
            if ($year !== null && $directory->isLockedArchivedYear($site, $year)) {
                abort(403, 'Archived LTO year folders are read-only and cannot be modified.');
            }
        }
    }
}
