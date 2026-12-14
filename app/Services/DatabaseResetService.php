<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BusinessPermitApplication;
use App\Models\BusinessPermitSubmission;
use App\Models\LtoDraftItem;
use App\Models\SitePermit;
use App\Models\User;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class DatabaseResetService
{
    public const OPTIONS = [
        'sites' => [
            'label' => 'Dealers, Permits & LTO',
            'description' => 'Dealer records, leases, projects, permits, and linked LTO and Inventory data.',
        ],
        'inventory' => [
            'label' => 'Inventory',
            'description' => 'Unsold-unit requests, worksheets, and signed PDFs.',
        ],
        'company_documents' => [
            'label' => 'Company Documents',
            'description' => 'All versions of uploaded company documents, including VAT, SEC, and GIS files.',
        ],
        'notifications' => [
            'label' => 'Notifications & Reminders',
            'description' => 'In-app notifications and permit reminder history.',
        ],
        'legacy_files' => [
            'label' => 'Legacy Files',
            'description' => 'Older compliance attachments, records, and exports.',
        ],
    ];

    private const MANIFEST_DIRECTORY = 'database-reset';

    private const STORAGE_DIRECTORIES = [
        'public' => ['compliance-attachments'],
        'local' => ['compliance-records', 'compliance-exports', 'compliance-evidence', 'dnd-sites', 'sales-support/lto'],
    ];

    private const CATEGORY_DIRECTORIES = [
        'sites' => ['local' => [
            'dnd-sites', 'compliance-evidence/site-permits', 'compliance-evidence/business-permits', 'compliance-evidence/samples',
        ]],
        'company_documents' => ['local' => ['compliance-evidence/corporate-documents']],
        'legacy_files' => ['public' => ['compliance-attachments'], 'local' => ['compliance-records', 'compliance-exports']],
    ];

    /**
     * @param  list<string>  $categories
     * @return array{applied: bool, pending_cleanup: ?string}
     */
    public function reset(User $actor, array $categories, ?string $ip, ?string $userAgent): array
    {
        return $this->withLock(function () use ($actor, $categories, $ip, $userAgent): array {
            $local = Storage::disk('local');
            $previousReset = AuditLog::where('action', 'database_reset')->latest('id')->first();
            $previousId = $previousReset?->new_values['reset_id'] ?? null;
            if (is_string($previousId) && Str::isUuid($previousId) && $local->exists($this->manifest($previousId))) {
                $operational = ($previousReset->new_values['scope'] ?? null) === 'operational';
                if (! $this->cleanupFromManifest($previousId, $operational)) {
                    return ['applied' => false, 'pending_cleanup' => $previousId];
                }
            }

            $resetId = (string) Str::uuid();
            $manifestAttempted = false;
            try {
                $files = DB::transaction(function () use ($local, $resetId, $actor, $categories, $ip, $userAgent, &$manifestAttempted): array {
                    $resetSites = in_array('sites', $categories, true);
                    // Lock sites before dealers so LTO saves and dealer deletion serialize with reset.
                    $sites = $resetSites ? DB::table('sites')->orderBy('id')->lockForUpdate()->pluck('reference_code', 'id') : collect();
                    $siteIds = $sites->keys()->all();
                    $files = $this->selectedFiles($categories);
                    if ($resetSites) {
                        $renewalReferences = $sites->map(LtoDraftItem::renewalReference(...))->values()->all();
                        $files['local'] = array_values(array_unique([
                            ...$files['local'], ...$this->deleteLinkedLtoDrafts($siteIds, $renewalReferences),
                        ]));
                        // Deleting these sites cascades to their dealer, lease, permit and accreditation records.
                        DB::table('sites')->whereIntegerInRaw('id', $siteIds)->delete();
                        DB::table('permit_reminder_dispatches')->whereIn('remindable_type', [SitePermit::class, BusinessPermitApplication::class])->delete();
                    } elseif (in_array('inventory', $categories, true)) {
                        // Inventory requests and worksheet writes lock their accreditation first.
                        DB::table('lto_accreditations')->orderBy('id')->lockForUpdate()->pluck('id');
                        $tasks = DB::table('lto_inventory_tasks');
                        array_push($files['local'], ...$this->inventoryPaths($tasks));
                        $tasks->delete();
                    }
                    if (in_array('company_documents', $categories, true)) {
                        DB::table('corporate_documents')->delete();
                    }
                    if (in_array('notifications', $categories, true)) {
                        DB::table('permit_reminder_dispatches')->delete();
                        DB::table('notifications')->delete();
                    }

                    AuditLog::create([
                        'user_id' => $actor->id,
                        'action' => 'database_reset',
                        'module' => 'System',
                        'description' => 'Selected operational data reset by System Administrator.',
                        'new_values' => [
                            'reset_id' => $resetId,
                            'scope' => 'operational',
                            'categories' => $categories,
                            'reset_at' => now()->toIso8601String(),
                            'initiated_by' => $actor->username,
                        ],
                        'ip_address' => $ip,
                        'user_agent' => $userAgent,
                    ]);

                    if ($files['local'] !== [] || $files['public'] !== []) {
                        $manifestAttempted = true;
                        if (! $local->put($this->manifest($resetId), json_encode($files, JSON_THROW_ON_ERROR))) {
                            throw new RuntimeException('Could not save the database reset cleanup manifest.');
                        }
                    }

                    return $files;
                });
            } catch (Throwable $exception) {
                if ($manifestAttempted) {
                    $this->discardUncommittedManifest($resetId);
                }

                throw $exception;
            }

            $hasFiles = $files['local'] !== [] || $files['public'] !== [];
            $pendingCleanup = $hasFiles && ! $this->cleanup($resetId, $files) ? $resetId : null;

            return ['applied' => true, 'pending_cleanup' => $pendingCleanup];
        });
    }

    /** @param list<int> $siteIds
     *  @param list<string> $renewalReferences
     */
    private function deleteLinkedLtoDrafts(array $siteIds, array $renewalReferences): array
    {
        $references = DB::table('dealer_applications')->whereIntegerInRaw('site_id', $siteIds)
            ->where('reference_code', '!=', LtoDraftItem::REFERENCE)
            ->orderBy('id')->lockForUpdate()->pluck('reference_code');
        // Renewal saves lock the accreditation before writing a draft.
        $accreditationIds = DB::table('lto_accreditations')->whereIntegerInRaw('site_id', $siteIds)
            ->orderBy('id')->lockForUpdate()->pluck('id');
        $paths = $this->inventoryPaths(DB::table('lto_inventory_tasks')->whereIn('lto_accreditation_id', $accreditationIds));
        $snapshotPrefixes = array_map(fn (int $id): string => "compliance-evidence/lto-renewals/site-{$id}/", $siteIds);
        LtoDraftItem::whereIn('reference', $references->concat($renewalReferences))->lockForUpdate()->chunkById(500, function ($drafts) use (&$paths, $snapshotPrefixes): void {
            foreach ($drafts as $draft) {
                foreach ($draft->uploadPaths() as $path) {
                    if (Str::startsWith($path, ["sales-support/lto/{$draft->user_id}/", ...$snapshotPrefixes])
                        && $this->isResetPath('local', $path)) {
                        $paths[] = $path;
                    }
                }
            }
            LtoDraftItem::whereKey($drafts->modelKeys())->delete();
        });

        return $paths;
    }

    /** @return list<string> */
    private function inventoryPaths(Builder $tasks): array
    {
        return (clone $tasks)->whereNotNull('signed_path')->get(['lto_accreditation_id', 'signed_path'])
            ->filter(fn ($row) => Str::startsWith($row->signed_path, "compliance-evidence/lto-inventory/{$row->lto_accreditation_id}/")
                && $this->isResetPath('local', $row->signed_path))
            ->pluck('signed_path')->all();
    }

    private function discardUncommittedManifest(string $resetId): void
    {
        try {
            // A commit can succeed even when the connection fails before acknowledging it.
            if (AuditLog::where('action', 'database_reset')->where('new_values->reset_id', $resetId)->exists()
                || Storage::disk('local')->delete($this->manifest($resetId))) {
                return;
            }
        } catch (Throwable $exception) {
            Log::warning('Could not verify or remove the reset cleanup manifest.', [
                'reset_id' => $resetId, 'exception_type' => $exception::class,
            ]);

            return;
        }

        Log::warning('Could not remove the uncommitted reset cleanup manifest.', ['reset_id' => $resetId]);
    }

    private function selectedFiles(array $categories): array
    {
        $files = ['public' => [], 'local' => []];
        foreach ($categories as $category) {
            foreach (self::CATEGORY_DIRECTORIES[$category] ?? [] as $disk => $directories) {
                foreach ($directories as $directory) {
                    array_push($files[$disk], ...Storage::disk($disk)->allFiles($directory));
                }
            }
        }

        array_push($files['local'], ...$this->referencedLocalFiles($categories));

        foreach ($files as $disk => $paths) {
            $files[$disk] = array_values(array_unique(array_filter($paths, fn ($path) => $this->isResetPath($disk, $path))));
        }

        return $files;
    }

    private function referencedLocalFiles(array $categories): array
    {
        $files = [];
        if (in_array('company_documents', $categories, true)) {
            $files = DB::table('corporate_documents')->pluck('file_path')->all();
        } elseif (in_array('sites', $categories, true)) {
            $files = DB::table('corporate_documents')->whereNotNull('site_id')->pluck('file_path')->all();
        }

        if (in_array('sites', $categories, true)) {
            array_push($files, ...DB::table('site_files')->pluck('file_path')->all());
            array_push($files, ...DB::table('site_permits')->pluck('file_path')->all());
            foreach (['permit_file_path', 'receipt_file_path', 'ctc_file_path'] as $column) {
                array_push($files, ...DB::table('business_permit_applications')->whereNotNull($column)->pluck($column)->all());
            }

            foreach (BusinessPermitSubmission::select('id', 'checklist_snapshot')->lazyById() as $submission) {
                foreach ($submission->checklist_snapshot['items'] ?? [] as $item) {
                    $files[] = $item['dnd_file']['file_path'] ?? null;
                    $files[] = $item['permit']['file_path'] ?? null;
                }
            }
        }

        return array_filter($files, 'is_string');
    }

    public function retryCleanup(string $resetId): bool
    {
        if (! Str::isUuid($resetId)) {
            return false;
        }

        return $this->withLock(function () use ($resetId): bool {
            $reset = AuditLog::where('action', 'database_reset')->where('new_values->reset_id', $resetId)->first();

            return $reset !== null && $this->cleanupFromManifest($resetId, ($reset->new_values['scope'] ?? null) === 'operational');
        });
    }

    private function cleanupFromManifest(string $resetId, bool $operational): bool
    {
        $local = Storage::disk('local');
        if (! $local->exists($this->manifest($resetId))) {
            return true;
        }

        $files = json_decode($local->get($this->manifest($resetId)) ?? '', true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($files) || array_keys($files) !== array_keys(self::STORAGE_DIRECTORIES)) {
            throw new RuntimeException('The database reset cleanup manifest is invalid.');
        }

        foreach ($files as $disk => $paths) {
            if (! is_array($paths) || ! array_is_list($paths)) {
                throw new RuntimeException('The database reset cleanup manifest is invalid.');
            }
            foreach ($paths as $index => $path) {
                // Older pending manifests can include evidence that now belongs to retained records.
                if (! $operational && $disk === 'local' && is_string($path)
                    && Str::startsWith($path, ['compliance-evidence/', 'dnd-sites/', 'sales-support/lto/'])) {
                    unset($files[$disk][$index]);

                    continue;
                }

                if (! $this->isResetPath($disk, $path)) {
                    throw new RuntimeException('The database reset cleanup manifest is invalid.');
                }
            }
        }

        return $this->cleanup($resetId, $files);
    }

    private function isResetPath(string $disk, mixed $path): bool
    {
        return is_string($path)
            && ! str_contains($path, '\\')
            && ! array_intersect(['', '.', '..'], explode('/', $path))
            && Str::startsWith($path, array_map(fn (string $directory) => $directory.'/', self::STORAGE_DIRECTORIES[$disk]));
    }

    private function cleanup(string $resetId, array $files): bool
    {
        try {
            if ($files['local'] !== []) {
                // Sample evidence and older uploads can be shared across workspaces.
                $files['local'] = array_diff($files['local'], $this->referencedLocalFiles(['sites', 'company_documents']));
                if (array_any($files['local'], fn (string $path) => Str::startsWith($path, 'compliance-evidence/lto-inventory/'))) {
                    $files['local'] = array_diff($files['local'], $this->inventoryPaths(DB::table('lto_inventory_tasks')));
                }

                if (array_any($files['local'], fn (string $path) => Str::startsWith($path, ['sales-support/lto/', 'compliance-evidence/lto-renewals/']))) {
                    $remaining = array_fill_keys($files['local'], true);
                    foreach (LtoDraftItem::select('id', 'files', 'permit_evidence')->lazyById() as $draft) {
                        foreach ($draft->uploadPaths() as $path) {
                            unset($remaining[$path]);
                        }
                    }
                    $files['local'] = array_keys($remaining);
                }
            }
            foreach ($files as $disk => $paths) {
                if ($paths && ! Storage::disk($disk)->delete($paths)) {
                    throw new RuntimeException('Could not delete all reset files.');
                }
            }

            if (Storage::disk('local')->delete($this->manifest($resetId))) {
                return true;
            }
        } catch (Throwable $exception) {
            Log::warning('Database reset file cleanup remains pending.', ['reset_id' => $resetId, 'exception_type' => $exception::class]);

            return false;
        }

        Log::warning('Could not remove the database reset cleanup manifest.', ['reset_id' => $resetId]);

        return false;
    }

    private function manifest(string $resetId): string
    {
        return self::MANIFEST_DIRECTORY.'/'.$resetId.'.json';
    }

    private function withLock(Closure $operation): mixed
    {
        $local = Storage::disk('local');
        if (! $local->makeDirectory(self::MANIFEST_DIRECTORY)) {
            throw new RuntimeException('Could not initialize database reset recovery storage.');
        }

        $handle = @fopen($local->path(self::MANIFEST_DIRECTORY.'/.lock'), 'c');
        if ($handle === false) {
            throw new RuntimeException('Could not open the database reset lock.');
        }

        try {
            if (! flock($handle, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('A database reset or cleanup is already running.');
            }

            return $operation();
        } finally {
            fclose($handle);
        }
    }
}
