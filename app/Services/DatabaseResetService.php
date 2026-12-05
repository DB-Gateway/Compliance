<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BusinessPermitApplication;
use App\Models\BusinessPermitSubmission;
use App\Models\SitePermit;
use App\Models\User;
use Closure;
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
            'label' => 'Dealer sites and permits',
            'description' => 'Dealer applications, leases, projects, site permits, Business Permit applications and their files.',
        ],
        'company_documents' => [
            'label' => 'Company document uploads',
            'description' => 'All current and past versions of company documents, such as VAT, SEC and GIS files.',
        ],
        'notifications' => [
            'label' => 'Notifications and reminders',
            'description' => 'In-app alerts for all users and permit reminder history. Active reminders may be sent again.',
        ],
        'legacy_files' => [
            'label' => 'Older compliance files',
            'description' => 'Files in the old compliance attachments, records and exports folders.',
        ],
    ];

    private const MANIFEST_DIRECTORY = 'database-reset';

    private const STORAGE_DIRECTORIES = [
        'public' => ['compliance-attachments'],
        'local' => ['compliance-records', 'compliance-exports', 'compliance-evidence', 'dnd-sites'],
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
            $files = DB::transaction(function () use ($local, $resetId, $actor, $categories, $ip, $userAgent): array {
                $files = $this->selectedFiles($categories);
                $hasFiles = $files['local'] !== [] || $files['public'] !== [];
                if ($hasFiles && ! $local->put($this->manifest($resetId), json_encode($files, JSON_THROW_ON_ERROR))) {
                    throw new RuntimeException('Could not save the database reset cleanup manifest.');
                }

                if (in_array('sites', $categories, true)) {
                    // Sites own their dealer, project, lease, permit and submission records.
                    DB::table('sites')->delete();
                    DB::table('permit_reminder_dispatches')->whereIn('remindable_type', [SitePermit::class, BusinessPermitApplication::class])->delete();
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

                return $files;
            });

            $hasFiles = $files['local'] !== [] || $files['public'] !== [];
            $pendingCleanup = $hasFiles && ! $this->cleanup($resetId, $files) ? $resetId : null;

            return ['applied' => true, 'pending_cleanup' => $pendingCleanup];
        });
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
                if (! $operational && $disk === 'local' && is_string($path) && Str::startsWith($path, ['compliance-evidence/', 'dnd-sites/'])) {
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
