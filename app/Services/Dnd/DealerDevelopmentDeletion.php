<?php

namespace App\Services\Dnd;

use App\Events\DealerDevelopmentDeleting;
use App\Models\AuditLog;
use App\Models\BusinessPermitApplication;
use App\Models\BusinessPermitSubmission;
use App\Models\DealerApplication;
use App\Models\LocationPreset;
use App\Models\LtoDraftItem;
use App\Models\Site;
use App\Models\SitePermit;
use App\Notifications\BusinessPermitFilesReceived;
use App\Notifications\DndSupportingDocumentNotification;
use App\Notifications\LtoInventoryNotification;
use App\Notifications\SalesSupportBusinessPermitNotification;
use App\Services\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class DealerDevelopmentDeletion
{
    private const FILE_COLUMNS = [
        'site_files' => ['file_path'],
        'site_permits' => ['file_path'],
        'business_permit_applications' => ['permit_file_path', 'receipt_file_path', 'ctc_file_path'],
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param list<int|string> $ids */
    public function delete(array $ids): bool
    {
        $ids = array_map('intval', $ids);

        [$paths, $cleanupDirs] = DB::transaction(function () use ($ids): array {
            // Match the Site-first lock order used when saving a dealer or its permits.
            $sites = Site::withoutGlobalScope('renewal_samples')
                ->whereIn('id', DealerApplication::whereKey($ids)->select('site_id'))
                ->orderBy('id')->lockForUpdate()->get();
            $applications = DealerApplication::whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            if ($applications->count() !== count($ids) || $sites->count() !== count($ids)) {
                throw ValidationException::withMessages(['ids' => 'The selection has changed. Review the remaining dealers and try again.']);
            }

            $appIds = array_map('intval', $applications->modelKeys());
            $siteIds = array_map('intval', $sites->modelKeys());
            $hasCurrentLeaseColumn = Schema::hasColumn('sites', 'current_lease_id');
            $hasLeaseFilesColumn = Schema::hasColumn('site_files', 'site_lease_id');
            [$sharedLeaseIds, $unsharedLeaseIds] = $this->partitionLeases($sites, $siteIds, $hasCurrentLeaseColumn);

            $references = $applications->pluck('reference_code')
                ->concat($sites->pluck('reference_code'))
                ->map(fn ($reference) => strtoupper(trim((string) $reference)))
                ->filter(fn (string $reference) => $reference !== '' && $reference !== LtoDraftItem::REFERENCE)
                ->unique()
                ->values();
            $ltoReferences = $references
                ->concat($references->map(LtoDraftItem::renewalReference(...)))
                ->unique()
                ->values()
                ->all();

            // Renewal saves lock the accreditation before writing a draft.
            $accreditationIds = DB::table('lto_accreditations')->whereIn('site_id', $siteIds)
                ->orderBy('id')->lockForUpdate()->pluck('id')->map(fn ($id) => (int) $id)->all();
            $ltoItems = $ltoReferences === []
                ? collect()
                : LtoDraftItem::whereIn(DB::raw('UPPER(reference)'), $ltoReferences)->lockForUpdate()->get();
            $permitIds = SitePermit::whereIn('site_id', $siteIds)->pluck('id');
            $businessIds = BusinessPermitApplication::whereIn('site_id', $siteIds)->pluck('id');

            $archivedRows = DB::table('archived_documents')
                ->where(function ($query) use ($siteIds, $appIds): void {
                    $query->whereIn('site_id', $siteIds)
                        ->orWhereIn('dealer_application_id', $appIds);
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'department', 'site_id', 'file_path']);

            $storageRows = $this->matchingStorageItems($appIds, $siteIds);

            $paths = $this->sitePaths($siteIds, $businessIds->all(), $unsharedLeaseIds, $hasLeaseFilesColumn);
            foreach ($archivedRows as $archive) {
                if (is_string($archive->file_path)
                    && preg_match('#\Adocument-archives/[a-z0-9_-]+/site-'.(int) $archive->site_id.'/#', $archive->file_path) === 1) {
                    $paths[] = $archive->file_path;
                }
            }
            foreach ($storageRows as $item) {
                if (is_string($item->path) && preg_match('#\A[a-z0-9_-]+-storage/#', $item->path) === 1) {
                    $paths[] = $item->path;
                }
            }
            foreach (DB::table('lto_inventory_tasks')->whereIn('lto_accreditation_id', $accreditationIds)
                ->whereNotNull('signed_path')->get(['lto_accreditation_id', 'signed_path']) as $task) {
                if (Str::startsWith($task->signed_path, "compliance-evidence/lto-inventory/{$task->lto_accreditation_id}/")) {
                    $paths[] = $task->signed_path;
                }
            }
            $snapshotPrefixes = array_map(fn (int $id): string => "compliance-evidence/lto-renewals/site-{$id}/", $siteIds);
            foreach ($ltoItems as $item) {
                foreach ($item->uploadPaths() as $path) {
                    if (Str::startsWith($path, ['sales-support/lto/', ...$snapshotPrefixes])) {
                        $paths[] = $path;
                    }
                }
            }

            $cleanupDirs = $this->siteDirectories($siteIds, $accreditationIds, $archivedRows->pluck('department')->all());
            $disk = Storage::disk('local');
            foreach ($cleanupDirs as $directory) {
                array_push($paths, ...$disk->allFiles($directory));
            }

            DB::table('permit_reminder_dispatches')->where('remindable_type', SitePermit::class)->whereIn('remindable_id', $permitIds)->delete();
            DB::table('permit_reminder_dispatches')->where('remindable_type', BusinessPermitApplication::class)->whereIn('remindable_id', $businessIds)->delete();
            DB::table('notifications')
                ->whereIn('data->dealer_application_id', [...$appIds, ...array_map('strval', $appIds)])
                ->orWhereIn('data->site_id', [...$siteIds, ...array_map('strval', $siteIds)])
                ->delete();
            $this->deleteLegacyNotifications($applications, $sites, $accreditationIds);

            if ($ltoItems->isNotEmpty()) {
                LtoDraftItem::whereKey($ltoItems->modelKeys())->delete();
            }
            if ($archivedRows->isNotEmpty()) {
                DB::table('archived_documents')->whereIn('id', $archivedRows->pluck('id')->all())->delete();
            }
            if ($storageRows->isNotEmpty()) {
                DB::table('dnd_storage_items')->whereIn('id', $storageRows->pluck('id')->all())->delete();
            }

            $event = new DealerDevelopmentDeleting(
                $applications,
                $sites,
                $appIds,
                $siteIds,
                $sharedLeaseIds,
                $unsharedLeaseIds,
                $accreditationIds,
            );
            Event::dispatch($event);
            array_push($paths, ...$event->filePaths());

            foreach ($applications as $application) {
                $this->audit->record('dealer_development.deleted', AuditLog::MODULE_DEALER_DEVELOPMENT,
                    "Deleted dealer development record {$application->reference_code} and its linked workflows.", $application,
                    oldValues: $application->only(['reference_code', 'site_id', 'status']));
            }

            // Site-owned dealer evidence is deleted with its dealer. Shared lease evidence
            // has independent ownership and must survive deletion of any linked site.
            $dealerFiles = DB::table('site_files')->whereIn('site_id', $siteIds);
            if ($hasLeaseFilesColumn) {
                $dealerFiles->whereNull('site_lease_id');
            }
            $dealerFiles->delete();

            if ($unsharedLeaseIds !== []) {
                if ($hasLeaseFilesColumn) {
                    DB::table('site_files')->whereIn('site_lease_id', $unsharedLeaseIds)->delete();
                }
                DB::table('site_leases')->whereIn('id', $unsharedLeaseIds)->delete();
            }

            // The site owns the remaining dealer, project, permit, accreditation, and site-scoped corporate records by foreign key.
            Site::withoutGlobalScope('renewal_samples')->whereKey($siteIds)->delete();
            LocationPreset::clearDirectoryCache();

            return [array_values(array_unique($paths)), array_values(array_unique($cleanupDirs))];
        }, 3);

        return $this->removeUnreferencedFiles($paths, $cleanupDirs);
    }

    /**
     * @param  Collection<int, Site>  $sites
     * @param  list<int>  $siteIds
     * @return array{list<int>, list<int>}
     */
    private function partitionLeases($sites, array $siteIds, bool $hasCurrentLeaseColumn): array
    {
        if (! $hasCurrentLeaseColumn) {
            $ownedLeaseIds = DB::table('site_leases')->whereIn('site_id', $siteIds)
                ->orderBy('id')->lockForUpdate()->pluck('id')->map(fn ($id) => (int) $id)->all();

            return [[], $ownedLeaseIds];
        }

        $linkedLeaseIds = $sites->pluck('current_lease_id')->filter()->map(fn ($id) => (int) $id);
        $ownedLeaseIds = DB::table('site_leases')->whereIn('site_id', $siteIds)->pluck('id')->map(fn ($id) => (int) $id);
        $candidateIds = $linkedLeaseIds->merge($ownedLeaseIds)->unique()->sort()->values()->all();
        if ($candidateIds === []) {
            return [[], []];
        }

        $leases = DB::table('site_leases')->whereIn('id', $candidateIds)
            ->orderBy('id')->lockForUpdate()->get(['id', 'site_id']);
        $survivingLinked = DB::table('sites')->whereIn('current_lease_id', $candidateIds)
            ->whereNotIn('id', $siteIds)->lockForUpdate()->pluck('current_lease_id')
            ->map(fn ($id) => (int) $id)->all();
        $survivingLinkedLookup = array_fill_keys($survivingLinked, true);

        $shared = [];
        $unshared = [];
        foreach ($leases as $lease) {
            $leaseId = (int) $lease->id;
            $ownerSurvives = $lease->site_id !== null && ! in_array((int) $lease->site_id, $siteIds, true);
            if ($ownerSurvives || isset($survivingLinkedLookup[$leaseId])) {
                $shared[] = $leaseId;
            } else {
                $unshared[] = $leaseId;
            }
        }

        return [$shared, $unshared];
    }

    /**
     * @param  list<int>  $appIds
     * @param  list<int>  $siteIds
     * @return Collection<int, object>
     */
    private function matchingStorageItems(array $appIds, array $siteIds)
    {
        $exactScopes = [];
        $prefixScopes = [];
        foreach ($appIds as $id) {
            $exactScopes[] = "dealer:{$id}";
            $prefixScopes[] = "dealer:{$id}:%";
        }
        foreach ($siteIds as $id) {
            $exactScopes[] = "site:{$id}";
            $prefixScopes[] = "site:{$id}:%";
        }

        return DB::table('dnd_storage_items')
            ->where(function ($query) use ($exactScopes, $prefixScopes): void {
                $query->whereIn('scope', $exactScopes);
                foreach ($prefixScopes as $pattern) {
                    $query->orWhere('scope', 'like', $pattern);
                }
            })
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'path']);
    }

    /**
     * @param  Collection<int, DealerApplication>  $applications
     * @param  Collection<int, Site>  $sites
     * @param  list<int>  $accreditationIds
     */
    private function deleteLegacyNotifications($applications, $sites, array $accreditationIds): void
    {
        $sitesById = $sites->keyBy('id');
        foreach ($applications as $application) {
            $site = $sitesById->get($application->site_id);
            $exactLinks = [
                DndSupportingDocumentNotification::class => [
                    route('dnd.dealer-development.edit', ['dealerApplication' => $application, 'section' => 'documents']).'#part-d-other-documents',
                ],
                'dnd_lease_expiry' => [
                    route('dnd.dealer-development.edit', ['dealerApplication' => $application, 'section' => 'lease-details']).'#lease-renewal-decision',
                ],
                BusinessPermitFilesReceived::class => [
                    route('permits-licenses.sites.show', ['site' => $application->site_id, 'tab' => 'permits', 'section' => 'business-permit']),
                ],
                SalesSupportBusinessPermitNotification::class => array_values(array_unique(array_filter([
                    route('sales-support.applications.create', ['dealer' => $application->reference_code]).'#section-business-permit',
                    $site ? route('sales-support.applications.create', ['dealer' => $site->reference_code]).'#section-business-permit' : null,
                ]))),
            ];
            foreach ($exactLinks as $type => $urls) {
                DB::table('notifications')->where('type', $type)->whereIn('data->action_url', $urls)->delete();
            }

            $this->deleteNotificationsForBaseUrl(
                route('dnd.dealer-development.edit', ['dealerApplication' => $application, 'section' => 'corporate-documents']),
                DndSupportingDocumentNotification::class,
                ['&', '#'],
            );
            $this->deleteNotificationsForBaseUrl(route('bir.supporting-documents.show', $application), DndFileRequestInbox::TYPE);
            $this->deleteNotificationsForBaseUrl(route('permits-licenses.sites.show', $application->site_id), DndFileRequestInbox::TYPE);
        }

        foreach ($accreditationIds as $accreditationId) {
            $renewalUrl = route('sales-support.renewals.show', $accreditationId);
            $taskUrl = route('inventory.tasks.show', $accreditationId);
            $this->deleteNotificationsForBaseUrl($renewalUrl, 'lto_expiry');
            $this->deleteNotificationsForBaseUrl($renewalUrl, LtoInventoryNotification::class);
            $this->deleteNotificationsForBaseUrl($renewalUrl, SalesSupportBusinessPermitNotification::class);
            $this->deleteNotificationsForBaseUrl($taskUrl, LtoInventoryNotification::class);
        }
    }

    /** @param list<string> $delimiters */
    private function deleteNotificationsForBaseUrl(string $baseUrl, string $type, array $delimiters = ['?', '#']): void
    {
        if (! str_contains($baseUrl, '%') && ! str_contains($baseUrl, '_') && ! str_contains($baseUrl, '\\')) {
            DB::table('notifications')->where('type', $type)->where(function ($query) use ($baseUrl, $delimiters): void {
                $query->where('data->action_url', $baseUrl);
                foreach ($delimiters as $delimiter) {
                    $query->orWhere('data->action_url', 'like', $baseUrl.$delimiter.'%');
                }
            })->delete();

            return;
        }

        $ids = DB::table('notifications')->where('type', $type)->get(['id', 'data'])
            ->filter(function (object $row) use ($baseUrl, $delimiters): bool {
                $url = json_decode($row->data, true)['action_url'] ?? '';
                if (! is_string($url)) {
                    return false;
                }

                return $url === $baseUrl || array_any($delimiters, fn (string $d) => str_starts_with($url, $baseUrl.$d));
            })
            ->pluck('id')->all();
        if ($ids !== []) {
            DB::table('notifications')->whereIn('id', $ids)->delete();
        }
    }

    /**
     * @param  list<int>  $siteIds
     * @param  list<int>  $accreditationIds
     * @param  list<string>  $archiveDepartments
     * @return list<string>
     */
    private function siteDirectories(array $siteIds, array $accreditationIds, array $archiveDepartments): array
    {
        $disk = Storage::disk('local');
        $directories = [];
        $departments = collect($archiveDepartments)
            ->merge(collect($disk->directories('document-archives'))->map(fn (string $dir) => basename($dir)))
            ->filter(fn ($dept) => is_string($dept) && preg_match('/\A[a-z0-9_-]+\z/', $dept) === 1)
            ->unique()
            ->values()
            ->all();

        foreach ($siteIds as $id) {
            array_push(
                $directories,
                "dnd-sites/{$id}",
                "compliance-evidence/site-permits/site-{$id}",
                "compliance-evidence/sites/{$id}",
                "compliance-evidence/business-permits/site-{$id}",
                "compliance-evidence/lto-renewals/site-{$id}",
            );
            foreach ($departments as $department) {
                $directories[] = "document-archives/{$department}/site-{$id}";
            }
        }
        foreach ($accreditationIds as $accreditationId) {
            $directories[] = "compliance-evidence/lto-inventory/{$accreditationId}";
        }

        return $directories;
    }

    /**
     * @param  list<int>  $siteIds
     * @param  list<int>  $businessIds
     * @param  list<int>  $unsharedLeaseIds
     * @return list<string>
     */
    private function sitePaths(array $siteIds, array $businessIds, array $unsharedLeaseIds, bool $hasLeaseFilesColumn): array
    {
        $paths = [];
        $prefixes = [];
        foreach ($siteIds as $id) {
            array_push(
                $prefixes,
                "dnd-sites/{$id}/",
                "compliance-evidence/site-permits/site-{$id}/",
                "compliance-evidence/sites/{$id}/",
                "compliance-evidence/business-permits/site-{$id}/",
                "compliance-evidence/lto-renewals/site-{$id}/",
            );
        }
        foreach (self::FILE_COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $query = DB::table($table)->whereIn('site_id', $siteIds)->whereNotNull($column);
                if ($table === 'site_files' && $hasLeaseFilesColumn) {
                    $query->whereNull('site_lease_id');
                }
                array_push($paths, ...$query->pluck($column));
            }
        }
        foreach (BusinessPermitSubmission::whereIn('business_permit_application_id', $businessIds)->lazyById() as $submission) {
            array_push($paths, ...$this->submissionPaths($submission));
        }

        $paths = array_values(array_filter($paths, fn (string $path) => Str::startsWith($path, $prefixes)));
        if ($unsharedLeaseIds !== [] && $hasLeaseFilesColumn) {
            foreach (DB::table('site_files')->whereIn('site_lease_id', $unsharedLeaseIds)->whereNotNull('file_path')->pluck('file_path') as $path) {
                if (is_string($path) && preg_match('#\Adnd-sites/\d+/#', $path) === 1) {
                    $paths[] = $path;
                }
            }
        }
        foreach (DB::table('corporate_documents')->whereIn('site_id', $siteIds)
            ->whereNotNull('file_path')->where('file_path', '!=', '')
            ->select('company_id', 'file_path')->get() as $document) {
            if (Str::startsWith($document->file_path, "compliance-evidence/corporate-documents/company-{$document->company_id}/")) {
                $paths[] = $document->file_path;
            }
        }

        return $paths;
    }

    /**
     * @param  list<string>  $paths
     * @param  list<string>  $cleanupDirs
     */
    public function removeUnreferencedFiles(array $paths, array $cleanupDirs = []): bool
    {
        $remaining = array_fill_keys(array_filter($paths, fn (string $path) => ! str_contains($path, '\\')
            && ! array_intersect(['', '.', '..'], explode('/', $path))), true);
        if ($remaining === [] && $cleanupDirs === []) {
            return true;
        }

        try {
            $referenceColumns = self::FILE_COLUMNS + [
                'corporate_documents' => ['file_path'],
                'archived_documents' => ['file_path'],
                'dnd_storage_items' => ['path'],
                'lto_inventory_tasks' => ['signed_path'],
            ];
            foreach ($referenceColumns as $table => $columns) {
                foreach ($columns as $column) {
                    foreach (array_chunk(array_keys($remaining), 500) as $batch) {
                        foreach (DB::table($table)->whereIn($column, $batch)->pluck($column) as $path) {
                            unset($remaining[$path]);
                        }
                    }
                }
            }
            if ($remaining !== []) {
                foreach (BusinessPermitSubmission::select('id', 'checklist_snapshot')->lazyById() as $submission) {
                    foreach ($this->submissionPaths($submission) as $path) {
                        unset($remaining[$path]);
                    }
                }
                foreach (LtoDraftItem::select('id', 'files', 'permit_evidence')->lazyById() as $item) {
                    foreach ($item->uploadPaths() as $path) {
                        unset($remaining[$path]);
                    }
                }
            }

            $disk = Storage::disk('local');
            $deleted = $remaining === [] || $disk->delete(array_keys($remaining));
            foreach ($cleanupDirs as $directory) {
                if ($disk->directoryExists($directory) && $disk->allFiles($directory) === []) {
                    $disk->deleteDirectory($directory);
                }
            }

            if ($deleted) {
                return true;
            }
        } catch (Throwable $error) {
            report($error);
        }

        Log::warning('Dealer development file cleanup did not complete.', ['paths' => array_keys($remaining)]);

        return false;
    }

    private function submissionPaths(BusinessPermitSubmission $submission): array
    {
        $paths = [];
        foreach ($submission->checklist_snapshot['items'] ?? [] as $item) {
            $paths[] = $item['dnd_file']['file_path'] ?? null;
            $paths[] = $item['permit']['file_path'] ?? null;
        }

        return array_filter($paths, 'is_string');
    }
}
