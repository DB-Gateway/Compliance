<?php

namespace App\Http\Controllers\SalesSupport;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\LtoPreset;
use App\Services\AuditLogger;
use App\Services\DocumentDirectory\PrivateFileResponder;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class LtoPresetController extends Controller
{
    public function index(Request $request, string $category): Response
    {
        $folder = LtoPreset::FOLDERS[$category] ?? null;
        abort_if($folder === null, 404);

        $search = trim((string) $request->query('search', ''));
        $sort = trim((string) $request->query('sort', 'name_asc'));
        $sort = in_array($sort, ['name_asc', 'name_desc', 'updated_desc'], true) ? $sort : 'name_asc';

        $query = LtoPreset::forCategory($folder['category']);
        $presets = $query->get()->each->ensureFixturesOnDisk();

        if ($search !== '') {
            $presets = $presets->filter(function (LtoPreset $preset) use ($search): bool {
                $haystack = implode(' ', array_filter([
                    $preset->name,
                    $preset->designation,
                    $preset->residential_address,
                    $preset->secretary_certificate['name'] ?? null,
                    ...array_column($preset->id_documents ?? [], 'name'),
                ]));

                return Str::contains($haystack, $search, ignoreCase: true);
            });
        }

        $presets = match ($sort) {
            'name_desc' => $presets->sortByDesc('name', SORT_NATURAL | SORT_FLAG_CASE),
            'updated_desc' => $presets->sortByDesc('updated_at'),
            default => $presets->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE),
        };

        $presented = $presets->values()->map(fn (LtoPreset $preset): array => $this->present($preset));

        $crumbs = $request->user()?->isSystemAdministrator()
            ? [
                ['name' => 'Documents Directory', 'url' => route('admin.documents.index')],
                ['name' => 'Sales Support', 'url' => route('sales-support.documents.index')],
                ['name' => $folder['name'], 'url' => route('sales-support.documents.presets.index', $category)],
            ]
            : [
                ['name' => 'Documents Directory', 'url' => route('sales-support.documents.index')],
                ['name' => $folder['name'], 'url' => route('sales-support.documents.presets.index', $category)],
            ];

        return response()->view('sales-support.documents.presets.index', [
            'folder' => $folder,
            'categorySlug' => $category,
            'isRepresentative' => $folder['category'] === LtoPreset::CATEGORY_AUTHORIZED_REPRESENTATIVE,
            'presets' => $presented,
            'crumbs' => $crumbs,
            'search' => $search,
            'sort' => $sort,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, string $category, AuditLogger $audit): RedirectResponse|JsonResponse
    {
        $folder = $this->resolveFolder($category);
        $isRep = $folder['category'] === LtoPreset::CATEGORY_AUTHORIZED_REPRESENTATIVE;

        $data = $request->validate($this->presetRules($isRep, isUpdate: false), [
            'id_documents.required' => 'Upload at least one ID document (PDF, JPG, or PNG).',
            'id_documents.min' => 'Upload at least one ID document (PDF, JPG, or PNG).',
        ]);

        $disk = Storage::disk('local');
        $storedPaths = [];
        $created = null;

        try {
            [$idDocs, $certificate, $storedPaths] = $this->storeUploadedFiles($request, $category, $isRep);

            DB::transaction(function () use ($request, $folder, $data, $idDocs, $certificate, $audit, &$created): void {
                $preset = LtoPreset::create([
                    'category' => $folder['category'],
                    'name' => trim($data['name']),
                    'designation' => filled($data['designation'] ?? null) ? trim((string) $data['designation']) : null,
                    'residential_address' => filled($data['residential_address'] ?? null) ? trim((string) $data['residential_address']) : null,
                    'secretary_certificate' => $certificate,
                    'id_documents' => $idDocs,
                    'is_default' => false,
                    'created_by' => $request->user()->id,
                    'updated_by' => $request->user()->id,
                ]);

                $audit->record(
                    action: 'lto_preset_created',
                    module: AuditLog::MODULE_SALES_SUPPORT,
                    description: "Created {$folder['singular']} preset ({$preset->name}).",
                    subject: $preset,
                    newValues: [
                        'category' => $preset->category,
                        'name' => $preset->name,
                        'designation' => $preset->designation,
                        'id_count' => count($idDocs),
                        'has_certificate' => $certificate !== null,
                    ],
                    request: $request,
                );

                $created = $preset;
            });
        } catch (\Throwable $error) {
            foreach ($storedPaths as $storedPath) {
                PrivateFileResponder::deleteConfined($disk, $storedPath, 'sales-support/lto-presets');
            }

            throw $error;
        }

        if ($request->expectsJson() && $created instanceof LtoPreset) {
            return response()->json($this->presentForWorkspace($created), 201);
        }

        return redirect()->route('sales-support.documents.presets.index', $category)
            ->with('directory_status', "{$folder['singular']} preset created.");
    }

    public function update(Request $request, string $category, LtoPreset $preset, AuditLogger $audit): RedirectResponse|JsonResponse
    {
        $folder = $this->resolveFolder($category);
        abort_if($preset->category !== $folder['category'], 404);

        $isRep = $folder['category'] === LtoPreset::CATEGORY_AUTHORIZED_REPRESENTATIVE;
        $data = $request->validate($this->presetRules($isRep, isUpdate: true));

        $disk = Storage::disk('local');
        $storedPaths = [];
        $updated = null;

        try {
            [$newIdDocs, $newCertificate, $storedPaths] = $this->storeUploadedFiles($request, $category, $isRep);

            DB::transaction(function () use (
                $request,
                $folder,
                $preset,
                $isRep,
                $data,
                $newIdDocs,
                $newCertificate,
                $audit,
                $disk,
                &$updated,
            ): void {
                $locked = LtoPreset::query()->lockForUpdate()->findOrFail($preset->id);
                abort_if($locked->category !== $folder['category'], 404);
                $removeIds = array_flip($data['remove_id_document_ids'] ?? []);
                $keptIds = [];
                $retiredPaths = [];

                foreach ($locked->id_documents ?? [] as $existingDoc) {
                    $docId = (string) ($existingDoc['id'] ?? '');
                    if ($docId !== '' && isset($removeIds[$docId])) {
                        if (filled($existingDoc['path'] ?? null)) {
                            $retiredPaths[] = (string) $existingDoc['path'];
                        }

                        continue;
                    }
                    $keptIds[] = $existingDoc;
                }

                $mergedIds = array_values([...$keptIds, ...$newIdDocs]);
                if ($mergedIds === []) {
                    throw ValidationException::withMessages([
                        'id_documents' => 'At least one ID document is required for this preset.',
                    ]);
                }
                if (count($mergedIds) > 10) {
                    throw ValidationException::withMessages([
                        'id_documents' => 'A preset can have at most 10 ID documents.',
                    ]);
                }

                $certificate = $locked->secretary_certificate;
                if (! $isRep) {
                    if ($newCertificate !== null) {
                        if (is_array($certificate) && filled($certificate['path'] ?? null)) {
                            $retiredPaths[] = (string) $certificate['path'];
                        }
                        $certificate = $newCertificate;
                    } elseif ($request->boolean('remove_secretary_certificate')) {
                        if (is_array($certificate) && filled($certificate['path'] ?? null)) {
                            $retiredPaths[] = (string) $certificate['path'];
                        }
                        $certificate = null;
                    }
                }

                $before = $locked->only(['name', 'designation', 'residential_address']);
                $locked->update([
                    'name' => trim($data['name']),
                    'designation' => filled($data['designation'] ?? null) ? trim((string) $data['designation']) : null,
                    'residential_address' => filled($data['residential_address'] ?? null) ? trim((string) $data['residential_address']) : null,
                    'secretary_certificate' => $certificate,
                    'id_documents' => $mergedIds,
                    'updated_by' => $request->user()->id,
                ]);

                $audit->record(
                    action: 'lto_preset_updated',
                    module: AuditLog::MODULE_SALES_SUPPORT,
                    description: "Updated {$folder['singular']} preset ({$locked->name}).",
                    subject: $locked,
                    oldValues: $before,
                    newValues: [
                        'name' => $locked->name,
                        'designation' => $locked->designation,
                        'residential_address' => $locked->residential_address,
                        'id_count' => count($mergedIds),
                        'has_certificate' => $certificate !== null,
                    ],
                    request: $request,
                );

                $deletable = array_values(array_filter(
                    array_unique($retiredPaths),
                    static fn (string $path): bool => ! LtoPreset::isProtectedDefaultPath($path),
                ));
                if ($deletable !== []) {
                    DB::afterCommit(function () use ($disk, $deletable): void {
                        foreach ($deletable as $retiredPath) {
                            PrivateFileResponder::deleteConfined($disk, $retiredPath, 'sales-support/lto-presets');
                        }
                    });
                }

                $updated = $locked;
            });
        } catch (\Throwable $error) {
            foreach ($storedPaths as $storedPath) {
                PrivateFileResponder::deleteConfined($disk, $storedPath, 'sales-support/lto-presets');
            }

            throw $error;
        }

        if ($request->expectsJson() && $updated instanceof LtoPreset) {
            return response()->json($this->presentForWorkspace($updated));
        }

        return redirect()->route('sales-support.documents.presets.index', $category)
            ->with('directory_status', "{$folder['singular']} preset updated.");
    }

    public function destroy(Request $request, string $category, LtoPreset $preset, AuditLogger $audit): RedirectResponse|JsonResponse
    {
        $folder = $this->resolveFolder($category);
        abort_if($preset->category !== $folder['category'], 404);

        $request->validate(['confirm' => ['accepted']]);

        $disk = Storage::disk('local');
        $deletedId = $preset->id;

        DB::transaction(function () use ($request, $folder, $preset, $audit, $disk): void {
            $locked = LtoPreset::query()->lockForUpdate()->findOrFail($preset->id);
            abort_if($locked->category !== $folder['category'], 404);
            $paths = array_values(array_filter(
                $locked->storedPaths(),
                static fn (string $path): bool => ! LtoPreset::isProtectedDefaultPath($path),
            ));

            $audit->record(
                action: 'lto_preset_deleted',
                module: AuditLog::MODULE_SALES_SUPPORT,
                description: "Deleted {$folder['singular']} preset ({$locked->name}).",
                subject: $locked,
                oldValues: $locked->only(['category', 'name', 'designation']),
                request: $request,
            );

            $locked->delete();

            if ($paths !== []) {
                DB::afterCommit(function () use ($disk, $paths): void {
                    foreach ($paths as $storedPath) {
                        PrivateFileResponder::deleteConfined($disk, $storedPath, 'sales-support/lto-presets');
                    }
                });
            }
        });

        if ($request->expectsJson()) {
            return response()->json(['deleted' => $deletedId]);
        }

        return redirect()->route('sales-support.documents.presets.index', $category)
            ->with('directory_status', "{$folder['singular']} preset deleted.");
    }

    public function file(Request $request, LtoPreset $preset, string $kind, string $fileId): StreamedResponse
    {
        $preset->ensureFixturesOnDisk();

        $doc = null;
        if ($kind === 'certificate') {
            $cert = $preset->secretary_certificate;
            if (is_array($cert) && (string) ($cert['id'] ?? 'certificate') === $fileId) {
                $doc = $cert;
            }
        } elseif ($kind === 'id') {
            foreach ($preset->id_documents ?? [] as $item) {
                if (is_array($item) && (string) ($item['id'] ?? '') === $fileId) {
                    $doc = $item;
                    break;
                }
            }
        }

        $path = is_array($doc) ? ($doc['path'] ?? null) : null;
        abort_unless(is_string($path) && $path !== '', 404);

        $name = (string) ($doc['name'] ?? basename($path));

        return PrivateFileResponder::stream(
            $path,
            $name,
            'sales-support/lto-presets',
            $request->boolean('preview'),
            fallbackDownloadMime: is_string($doc['mime'] ?? null) ? $doc['mime'] : null,
        );
    }

    /** @return array<string, mixed> */
    private function presentForWorkspace(LtoPreset $preset): array
    {
        $presented = $this->present($preset);

        return [
            'id' => 'dir-'.$preset->id,
            'preset_id' => $preset->id,
            'is_directory' => true,
            'is_default' => (bool) $preset->is_default,
            'representative' => $preset->name,
            'designation' => (string) ($preset->designation ?? ''),
            'residential_address' => (string) ($preset->residential_address ?? ''),
            'has_id_documents' => $presented['id_documents'] !== [],
            'id_count' => count($presented['id_documents']),
            'id_documents' => $presented['id_documents'],
            'update_url' => $presented['update_url'],
            'delete_url' => $presented['delete_url'],
        ];
    }

    /** @return array<string, mixed> */
    private function present(LtoPreset $preset): array
    {
        $disk = Storage::disk('local');
        $zone = config('compliance.sla.timezone', 'Asia/Manila');

        $formatDoc = function (array $doc, string $kind, string $docTitle) use ($preset, $disk, $zone): array {
            $path = (string) ($doc['path'] ?? '');
            $available = $path !== '' && $disk->fileExists($path);
            $mime = (string) ($doc['mime'] ?? ($available ? ($disk->mimeType($path) ?: 'application/octet-stream') : 'application/octet-stream'));
            $size = $doc['size'] ?? ($available ? $disk->size($path) : null);
            $id = (string) ($doc['id'] ?? ($kind === 'certificate' ? 'certificate' : Str::uuid()));
            $isImage = str_starts_with($mime, 'image/');
            $isPdf = $mime === 'application/pdf' || Str::endsWith(Str::lower((string) ($doc['name'] ?? '')), '.pdf');
            $uploadedRaw = $doc['uploaded_at'] ?? null;
            $uploadedAt = filled($uploadedRaw)
                ? CarbonImmutable::parse((string) $uploadedRaw)->setTimezone($zone)
                : $preset->updated_at?->timezone($zone);

            return [
                'id' => $id,
                'title' => $docTitle,
                'name' => (string) ($doc['name'] ?? basename($path)),
                'mime_type' => $mime,
                'is_image' => $isImage,
                'is_pdf' => $isPdf,
                'size_label' => $size !== null ? $this->formatBytes((int) $size) : null,
                'uploaded_label' => $uploadedAt ? 'Uploaded '.$uploadedAt->format('M j, Y, g:i A') : null,
                'available' => $available,
                'preview_url' => route('sales-support.documents.presets.file', [$preset, $kind, $id, 'preview' => 1]),
                'download_url' => route('sales-support.documents.presets.file', [$preset, $kind, $id, 'download' => 1]),
            ];
        };

        $rawIds = collect($preset->id_documents ?? [])
            ->filter(static fn ($doc): bool => is_array($doc))
            ->values();
        $idBaseTitle = $preset->category === LtoPreset::CATEGORY_AUTHORIZED_REPRESENTATIVE
            ? 'Authorized ID'
            : 'Corporate Secretary ID';
        $multiId = $rawIds->count() > 1;

        $idDocs = $rawIds
            ->map(fn (array $doc, int $idx): array => $formatDoc(
                $doc,
                'id',
                $multiId ? $idBaseTitle.' '.($idx + 1) : $idBaseTitle,
            ))
            ->values()
            ->all();

        $cert = is_array($preset->secretary_certificate)
            ? $formatDoc($preset->secretary_certificate, 'certificate', "Secretary's Certificate")
            : null;

        return [
            'id' => $preset->id,
            'category' => $preset->category,
            'name' => $preset->name,
            'designation' => $preset->designation,
            'residential_address' => $preset->residential_address,
            'is_default' => (bool) $preset->is_default,
            'secretary_certificate' => $cert,
            'id_documents' => $idDocs,
            'updated_label' => $preset->updated_at?->timezone($zone)->format('M j, Y, g:i A'),
            'update_url' => route('sales-support.documents.presets.update', [$preset->slug(), $preset]),
            'delete_url' => route('sales-support.documents.presets.destroy', [$preset->slug(), $preset]),
        ];
    }

    /** @return array<string, mixed> */
    private function resolveFolder(string $category): array
    {
        $folder = LtoPreset::FOLDERS[$category] ?? null;
        abort_if($folder === null, 404);

        return $folder;
    }

    /** @return array<string, array<int, mixed>> */
    private function presetRules(bool $isRep, bool $isUpdate): array
    {
        $fileRules = ['file', 'extensions:pdf,jpg,jpeg,png', 'mimes:pdf,jpg,jpeg,png', 'max:10240'];

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'designation' => [$isRep ? 'required' : 'nullable', 'string', 'max:255'],
            'residential_address' => [$isRep ? 'required' : 'prohibited', 'string', 'max:300'],
            'secretary_certificate' => $isRep ? ['prohibited'] : ['nullable', ...$fileRules],
            'id_documents' => $isUpdate ? ['sometimes', 'array', 'max:10'] : ['required', 'array', 'min:1', 'max:10'],
            'id_documents.*' => ['required', ...$fileRules],
        ];

        if ($isUpdate) {
            $rules['remove_secretary_certificate'] = ['sometimes', 'boolean'];
            $rules['remove_id_document_ids'] = ['sometimes', 'array'];
            $rules['remove_id_document_ids.*'] = ['required', 'string', 'max:80'];
        }

        return $rules;
    }

    /** @return array{0: list<array<string, mixed>>, 1: ?array<string, mixed>, 2: list<string>} */
    private function storeUploadedFiles(Request $request, string $category, bool $isRep): array
    {
        $idDocs = [];
        $storedPaths = [];

        foreach ($request->file('id_documents', []) as $upload) {
            $entry = $this->storeUpload($upload, "sales-support/lto-presets/{$category}");
            $storedPaths[] = $entry['path'];
            $idDocs[] = $entry;
        }

        $certificate = null;
        if (! $isRep && $request->hasFile('secretary_certificate')) {
            $certificate = $this->storeUpload($request->file('secretary_certificate'), "sales-support/lto-presets/{$category}");
            $storedPaths[] = $certificate['path'];
        }

        return [$idDocs, $certificate, $storedPaths];
    }

    /** @return array<string, mixed> */
    private function storeUpload(UploadedFile $upload, string $directory): array
    {
        $extension = PrivateFileResponder::safeExtension($upload);
        $filename = Str::uuid().'.'.$extension;
        $path = Storage::disk('local')->putFileAs($directory, $upload, $filename);
        if (! $path) {
            throw ValidationException::withMessages(['id_documents' => 'Could not save the uploaded file. Please try again.']);
        }

        return [
            'id' => (string) Str::uuid(),
            'path' => $path,
            'name' => PrivateFileResponder::sanitizeFilename($upload->getClientOriginalName(), 'document', 180),
            'mime' => (string) ($upload->getMimeType() ?: 'application/octet-stream'),
            'size' => (int) ($upload->getSize() ?: 0),
            'uploaded_at' => now()->toIso8601String(),
        ];
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1).' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 0).' KB';
        }

        return $bytes.' B';
    }
}
