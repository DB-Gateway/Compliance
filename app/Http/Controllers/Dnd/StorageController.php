<?php

namespace App\Http\Controllers\Dnd;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\DndDocumentFolder;
use App\Models\DndStorageItem;
use App\Services\AuditLogger;
use App\Services\Dnd\DocumentDirectory;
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

    public function store(Request $request, AuditLogger $audit, ?Company $company = null, ?DealerApplication $dealerApplication = null): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(DndStorageItem::TYPES))],
            'title' => ['exclude_unless:kind,folder', ...self::TITLE_RULES],
            'storage' => ['nullable', 'integer', 'min:1'],
            'year' => ['nullable', 'digits:4', Rule::prohibitedIf(! $dealerApplication)],
            'custom_folder' => ['nullable', 'integer', 'min:1', Rule::prohibitedIf((bool) $company)],
            'attachment' => ['exclude_unless:kind,upload', 'required', 'file', 'extensions:pdf,jpg,jpeg,png', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);
        $legacy = isset($data['custom_folder']) ? DndDocumentFolder::whereNull('company_id')->findOrFail($data['custom_folder']) : null;
        $year = $data['year'] ?? null;
        $scope = DndStorageItem::location($company, $dealerApplication, $legacy, $year);
        if ($year !== null) {
            $directory = app(DocumentDirectory::class);
            abort_unless($directory->years($dealerApplication, $directory->files($dealerApplication))->containsStrict((string) $year), 404);
        }
        $parent = isset($data['storage']) ? DndStorageItem::folder($scope, $data['storage']) : null;
        $kind = $data['kind'];
        $upload = $data['attachment'] ?? null;
        $title = $upload ? Str::substr($upload->getClientOriginalName(), 0, 120) : $data['title'];
        $values = [
            'scope' => $scope, 'parent_id' => $parent?->id ?? 0, 'kind' => $kind,
            'title' => $title, 'name_key' => Str::lower($title), 'created_by' => $request->user()->id,
        ];
        $disk = Storage::disk('local');
        $path = null;
        try {
            DB::transaction(function () use ($values, $upload, $parent, $audit, $disk, &$path) {
                if ($parent) {
                    DndStorageItem::lockForUpdate()->findOrFail($parent->id);
                }
                $item = DndStorageItem::create($values);
                if ($upload) {
                    $mime = $upload->getMimeType();
                    $filename = $upload->getClientOriginalName();
                    $path = 'dnd-storage/'.Str::uuid().'.'.$upload->extension();
                    if (! $disk->putFileAs('dnd-storage', $upload, basename($path))) {
                        throw ValidationException::withMessages(['attachment' => 'Could not save the file. Please retry.']);
                    }
                    $item->update(compact('path', 'mime', 'filename'));
                }
                $audit->record('dnd_storage_created', AuditLog::MODULE_DEALER_DEVELOPMENT, 'Created a DND directory item.', $item, newValues: $values);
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

        return redirect()->route('dnd.documents.index', array_filter([
            'company' => $company, 'dealerApplication' => $dealerApplication, 'custom_folder' => $legacy?->id,
            'year' => $year, 'storage' => $parent?->id,
            'group' => $dealerApplication ? $request->query('group') : ($company || $legacy ? null : 'company'),
        ]))->with('directory_status', $kind === 'folder' ? 'Folder created.' : 'Document saved.');
    }

    public function rename(Request $request, DndStorageItem $item, AuditLogger $audit): RedirectResponse
    {
        $title = $request->validate(['title' => self::TITLE_RULES])['title'];
        try {
            DB::transaction(function () use ($item, $title, $audit) {
                $current = DndStorageItem::lockForUpdate()->findOrFail($item->id);
                $before = $current->only('title');
                $current->update(['title' => $title, 'name_key' => Str::lower($title)]);
                $audit->record('dnd_storage_renamed', AuditLog::MODULE_DEALER_DEVELOPMENT,
                    'Renamed a DND storage item.', $current, $before, ['title' => $title]);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['title' => 'This name is already in use in this folder.']);
        }

        return back()->with('directory_status', 'Item renamed.');
    }

    public function replace(Request $request, DndStorageItem $item, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'confirm' => ['accepted'],
            'revision' => ['required', 'string'],
            'attachment' => ['required', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg'],
        ]);
        DB::transaction(function () use ($item, $data, $audit) {
            $current = DndStorageItem::lockForUpdate()->findOrFail($item->id);
            abort_unless($current->path, 404);
            $previous = $current->path;
            if (! hash_equals(hash('sha256', $previous), $data['revision'])) {
                throw ValidationException::withMessages(['attachment' => 'This file changed. Review the latest version before replacing it.']);
            }
            $upload = $data['attachment'];
            $disk = Storage::disk('local');
            $path = $disk->putFile('dnd-storage', $upload);
            if (! $path) {
                throw ValidationException::withMessages(['attachment' => 'The replacement could not be saved. Please try again.']);
            }
            DB::afterRollBack(fn () => $disk->delete($path));
            $original = $current->filename;
            $current->update(['path' => $path, 'filename' => $upload->getClientOriginalName(), 'mime' => $upload->getMimeType()]);
            $audit->record('dnd_storage_replaced', AuditLog::MODULE_DEALER_DEVELOPMENT,
                'Replaced a DND storage attachment.', $current, ['filename' => $original], $current->only('filename'));
            DB::afterCommit(fn () => $disk->delete($previous));
        });

        return back()->with('directory_status', 'File replaced.');
    }

    public function destroy(Request $request, DndStorageItem $item, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate(['confirm' => ['accepted'], 'revision' => ['nullable', 'string']]);
        DB::transaction(function () use ($item, $audit, $data) {
            $current = DndStorageItem::lockForUpdate()->findOrFail($item->id);
            if ($current->kind === 'upload' && (! $current->path || ! hash_equals(hash('sha256', $current->path), $data['revision'] ?? ''))) {
                throw ValidationException::withMessages(['revision' => 'This file changed. Review the latest version before deleting it.']);
            }
            if (DndStorageItem::where('parent_id', $current->id)->exists()) {
                throw ValidationException::withMessages(['folder' => 'Empty this folder before deleting it.']);
            }
            $audit->record('dnd_storage_deleted', AuditLog::MODULE_DEALER_DEVELOPMENT,
                'Deleted a DND storage item.', $current, $current->only('scope', 'title', 'kind', 'parent_id'));
            $current->delete();
            if ($current->path) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($current->path));
            }
        });

        return back()->with('directory_status', 'Item deleted.');
    }

    public function file(Request $request, DndStorageItem $item): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($item->path && $disk->fileExists($item->path), 404);

        return $disk->response($item->path, $item->filename, [
            'Content-Type' => $item->mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ], $request->boolean('download') ? 'attachment' : 'inline');
    }
}
