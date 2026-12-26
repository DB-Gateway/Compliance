<?php

namespace App\Http\Controllers\PermitsLicenses;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\DocumentStorageItem;
use App\Models\Site;
use App\Services\AuditLogger;
use App\Services\PermitsLicenses\PermitsDocumentDirectory;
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
        PermitsDocumentDirectory $directory,
        ?Company $company = null,
        ?Site $site = null,
    ): RedirectResponse {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(DocumentStorageItem::TYPES))],
            'title' => ['exclude_unless:kind,folder', ...self::TITLE_RULES],
            'storage' => ['nullable', 'integer', 'min:1'],
            'year' => ['nullable', 'digits:4', Rule::prohibitedIf(! $site)],
            'attachment' => ['exclude_unless:kind,upload', 'required', 'file', 'extensions:pdf,jpg,jpeg,png', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);

        if ($site !== null) {
            abort_unless($directory->visibleSites()->contains('id', $site->id), 404);
            abort_if($company && (int) $site->company_id !== (int) $company->id, 404);
            abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its permits.');
            $company ??= $site->company;
        }

        $year = $data['year'] ?? null;
        if ($year !== null) {
            abort_unless($directory->years($site, $directory->files($site))->containsStrict((string) $year), 404);
        }

        $scope = $site
            ? DocumentStorageItem::siteLocation($site, $year)
            : ($company ? 'company:'.$company->id : 'root');

        $parent = isset($data['storage'])
            ? DocumentStorageItem::folder(DocumentStorageItem::DEPARTMENT_PERMITS, $scope, $data['storage'])
            : null;

        $kind = $data['kind'];
        $upload = $data['attachment'] ?? null;
        $title = $upload ? Str::substr($upload->getClientOriginalName(), 0, 120) : $data['title'];
        $values = [
            'department' => DocumentStorageItem::DEPARTMENT_PERMITS,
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
            DB::transaction(function () use ($values, $upload, $parent, $audit, $disk, &$path): void {
                if ($parent) {
                    DocumentStorageItem::forDepartment(DocumentStorageItem::DEPARTMENT_PERMITS)
                        ->lockForUpdate()
                        ->findOrFail($parent->id);
                }

                $item = DocumentStorageItem::create($values);
                if ($upload) {
                    $mime = $upload->getMimeType();
                    $filename = $upload->getClientOriginalName();
                    $path = 'permits-storage/'.Str::uuid().'.'.$upload->extension();
                    if (! $disk->putFileAs('permits-storage', $upload, basename($path))) {
                        throw ValidationException::withMessages(['attachment' => 'Could not save the file. Please retry.']);
                    }
                    $item->update(compact('path', 'mime', 'filename'));
                }

                $audit->record(
                    'permits_storage_created',
                    AuditLog::MODULE_PERMITS_LICENSES,
                    'Created a Permits directory item.',
                    $item,
                    newValues: $values,
                );
            });
        } catch (\Throwable $error) {
            if ($path) {
                $disk->delete($path);
            }
            if ($error instanceof UniqueConstraintViolationException) {
                if ($upload) {
                    throw ValidationException::withMessages(['attachment' => 'This name is already in use in this folder. Rename the file before uploading it again.']);
                }
                throw ValidationException::withMessages(['title' => 'This name is already in use in this folder.']);
            }
            throw $error;
        }

        return redirect()->route('permits-licenses.documents.index', array_filter([
            'company' => $company,
            'site' => $site,
            'year' => $year,
            'storage' => $parent?->id,
            'group' => $site ? $request->query('group') : ($company ? null : 'company'),
        ]))->with('directory_status', $kind === 'folder' ? 'Folder created.' : 'Document saved.');
    }

    public function rename(Request $request, int $item, AuditLogger $audit): RedirectResponse
    {
        $title = $request->validate(['title' => self::TITLE_RULES])['title'];

        try {
            DB::transaction(function () use ($item, $title, $audit): void {
                $current = DocumentStorageItem::forDepartment(DocumentStorageItem::DEPARTMENT_PERMITS)
                    ->lockForUpdate()
                    ->findOrFail($item);

                $this->abortIfClosedSiteScope($current->scope);

                $before = $current->only('title');
                $current->update(['title' => $title, 'name_key' => Str::lower($title)]);
                $audit->record(
                    'permits_storage_renamed',
                    AuditLog::MODULE_PERMITS_LICENSES,
                    'Renamed a Permits storage item.',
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

    public function replace(Request $request, int $item, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'confirm' => ['accepted'],
            'revision' => ['required', 'string'],
            'attachment' => ['required', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg'],
        ]);

        DB::transaction(function () use ($item, $data, $audit): void {
            $current = DocumentStorageItem::forDepartment(DocumentStorageItem::DEPARTMENT_PERMITS)
                ->lockForUpdate()
                ->findOrFail($item);

            $this->abortIfClosedSiteScope($current->scope);
            abort_unless($current->path, 404);

            $previous = $current->path;
            if (! hash_equals(hash('sha256', $previous), $data['revision'])) {
                throw ValidationException::withMessages(['attachment' => 'This file changed. Review the latest version before replacing it.']);
            }

            $upload = $data['attachment'];
            $disk = Storage::disk('local');
            $path = $disk->putFile('permits-storage', $upload);
            if (! $path) {
                throw ValidationException::withMessages(['attachment' => 'The replacement could not be saved. Please try again.']);
            }

            DB::afterRollBack(fn () => $disk->delete($path));
            $original = $current->filename;
            $current->update([
                'path' => $path,
                'filename' => $upload->getClientOriginalName(),
                'mime' => $upload->getMimeType(),
            ]);

            $audit->record(
                'permits_storage_replaced',
                AuditLog::MODULE_PERMITS_LICENSES,
                'Replaced a Permits storage attachment.',
                $current,
                ['filename' => $original],
                $current->only('filename'),
            );

            DB::afterCommit(fn () => $disk->delete($previous));
        });

        return back()->with('directory_status', 'File replaced.');
    }

    public function destroy(Request $request, int $item, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate(['confirm' => ['accepted'], 'revision' => ['nullable', 'string']]);

        DB::transaction(function () use ($item, $audit, $data): void {
            $current = DocumentStorageItem::forDepartment(DocumentStorageItem::DEPARTMENT_PERMITS)
                ->lockForUpdate()
                ->findOrFail($item);

            $this->abortIfClosedSiteScope($current->scope);

            if ($current->kind === 'upload' && (! $current->path || ! hash_equals(hash('sha256', $current->path), $data['revision'] ?? ''))) {
                throw ValidationException::withMessages(['revision' => 'This file changed. Review the latest version before deleting it.']);
            }

            if (DocumentStorageItem::forDepartment(DocumentStorageItem::DEPARTMENT_PERMITS)
                ->where('parent_id', $current->id)
                ->exists()) {
                throw ValidationException::withMessages(['folder' => 'Empty this folder before deleting it.']);
            }

            $audit->record(
                'permits_storage_deleted',
                AuditLog::MODULE_PERMITS_LICENSES,
                'Deleted a Permits storage item.',
                $current,
                $current->only('scope', 'title', 'kind', 'parent_id'),
            );

            $current->delete();
            if ($current->path) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($current->path));
            }
        });

        return back()->with('directory_status', 'Item deleted.');
    }

    public function file(Request $request, int $item): StreamedResponse
    {
        $storageItem = DocumentStorageItem::forDepartment(DocumentStorageItem::DEPARTMENT_PERMITS)->findOrFail($item);
        $disk = Storage::disk('local');
        abort_unless($storageItem->path && $disk->fileExists($storageItem->path), 404);

        return $disk->response($storageItem->path, $storageItem->filename, [
            'Content-Type' => $storageItem->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], $request->boolean('download') ? 'attachment' : 'inline');
    }

    private function abortIfClosedSiteScope(string $scope): void
    {
        if (preg_match('/^site:(\d+)(?::year:\d{4})?$/', $scope, $matches)) {
            $site = Site::find((int) $matches[1]);
            abort_if($site?->isDealerClosed() ?? false, 403, 'This dealer is closed. Reopen it before changing its permits.');
        }
    }
}
