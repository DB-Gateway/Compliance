<?php

namespace App\Services;

use App\Models\AuditLog;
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
    private const MANIFEST_DIRECTORY = 'database-reset';

    private const STORAGE_DIRECTORIES = [
        'public' => ['compliance-attachments'],
        'local' => ['compliance-records', 'compliance-exports', 'compliance-evidence', 'dnd-sites'],
    ];

    /** Return the ID of a committed reset whose files still need cleanup. */
    public function reset(User $actor, ?string $ip, ?string $userAgent): ?string
    {
        return $this->withLock(function () use ($actor, $ip, $userAgent): ?string {
            $local = Storage::disk('local');
            $previousReset = AuditLog::where('action', 'database_reset')->latest('id')->first();
            $previousId = $previousReset?->new_values['reset_id'] ?? null;
            if (is_string($previousId) && Str::isUuid($previousId) && $local->exists($this->manifest($previousId))) {
                $operational = ($previousReset->new_values['scope'] ?? null) === 'operational';
                if (! $this->cleanupFromManifest($previousId, $operational)) {
                    return $previousId;
                }
                if ($operational) {
                    return null;
                }
            }

            $resetId = (string) Str::uuid();
            $files = DB::transaction(function () use ($local, $resetId, $actor, $ip, $userAgent) {
                $files = [];
                foreach (self::STORAGE_DIRECTORIES as $disk => $directories) {
                    $files[$disk] = [];
                    foreach ($directories as $directory) {
                        array_push($files[$disk], ...Storage::disk($disk)->allFiles($directory));
                    }
                }
                if (! $local->put($this->manifest($resetId), json_encode($files, JSON_THROW_ON_ERROR))) {
                    throw new RuntimeException('Could not save the database reset cleanup manifest.');
                }

                // Deleting sites cascades to their dealer, project, lease, permit and submission records.
                DB::table('sites')->delete();
                DB::table('corporate_documents')->delete();
                DB::table('permit_reminder_dispatches')->delete();
                DB::table('notifications')->delete();

                AuditLog::create([
                    'user_id' => $actor->id,
                    'action' => 'database_reset',
                    'module' => 'System',
                    'description' => 'Operational records and uploads reset by System Administrator.',
                    'new_values' => [
                        'reset_id' => $resetId,
                        'scope' => 'operational',
                        'reset_at' => now()->toIso8601String(),
                        'initiated_by' => $actor->username,
                    ],
                    'ip_address' => $ip,
                    'user_agent' => $userAgent,
                ]);

                return $files;
            });

            return $this->cleanup($resetId, $files) ? null : $resetId;
        });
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

        foreach (self::STORAGE_DIRECTORIES as $disk => $directories) {
            $prefixes = array_map(fn (string $directory) => $directory.'/', $directories);
            if (! is_array($files[$disk]) || ! array_is_list($files[$disk])) {
                throw new RuntimeException('The database reset cleanup manifest is invalid.');
            }
            foreach ($files[$disk] as $index => $path) {
                // Older pending manifests can include evidence that now belongs to retained records.
                if (! $operational && $disk === 'local' && is_string($path) && Str::startsWith($path, ['compliance-evidence/', 'dnd-sites/'])) {
                    unset($files[$disk][$index]);

                    continue;
                }

                if (! is_string($path) || ! Str::startsWith($path, $prefixes) || str_contains($path, '\\')
                    || array_intersect(['.', '..'], explode('/', $path))) {
                    throw new RuntimeException('The database reset cleanup manifest is invalid.');
                }
            }
        }

        return $this->cleanup($resetId, $files);
    }

    private function cleanup(string $resetId, array $files): bool
    {
        try {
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
