<?php

namespace App\Services\Dnd;

use App\Models\AuditLog;
use App\Models\BusinessPermitApplication;
use App\Models\BusinessPermitSubmission;
use App\Models\DealerApplication;
use App\Models\LtoDraftItem;
use App\Models\Site;
use App\Models\SitePermit;
use App\Notifications\BusinessPermitFilesReceived;
use App\Notifications\DndSupportingDocumentNotification;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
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
        $paths = DB::transaction(function () use ($ids) {
            // Match the Site-first lock order used when saving a dealer or its permits.
            $sites = Site::withoutGlobalScope('renewal_samples')
                ->whereIn('id', DealerApplication::whereKey($ids)->select('site_id'))
                ->orderBy('id')->lockForUpdate()->get();
            $applications = DealerApplication::whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            if ($applications->count() !== count($ids) || $sites->count() !== count($ids)) {
                throw ValidationException::withMessages(['ids' => 'The selection has changed. Review the remaining dealers and try again.']);
            }

            $siteIds = $sites->modelKeys();
            $references = $applications->pluck('reference_code')
                ->reject(fn (string $reference) => $reference === LtoDraftItem::REFERENCE)
                ->concat($sites->pluck('reference_code')->map(LtoDraftItem::renewalReference(...)));
            // Renewal saves lock the accreditation before writing a draft.
            $accreditationIds = DB::table('lto_accreditations')->whereIn('site_id', $siteIds)->orderBy('id')->lockForUpdate()->pluck('id');
            $ltoItems = LtoDraftItem::whereIn('reference', $references)->lockForUpdate()->get();
            $permitIds = SitePermit::whereIn('site_id', $siteIds)->pluck('id');
            $businessIds = BusinessPermitApplication::whereIn('site_id', $siteIds)->pluck('id');
            $paths = $this->sitePaths($siteIds, $businessIds->all());
            foreach (DB::table('lto_inventory_tasks')->whereIn('lto_accreditation_id', $accreditationIds)
                ->whereNotNull('signed_path')->get(['lto_accreditation_id', 'signed_path']) as $task) {
                if (Str::startsWith($task->signed_path, "compliance-evidence/lto-inventory/{$task->lto_accreditation_id}/")) {
                    $paths[] = $task->signed_path;
                }
            }
            $snapshotPrefixes = array_map(fn (int $id): string => "compliance-evidence/lto-renewals/site-{$id}/", $siteIds);
            foreach ($ltoItems as $item) {
                foreach ($item->uploadPaths() as $path) {
                    if (Str::startsWith($path, ["sales-support/lto/{$item->user_id}/", ...$snapshotPrefixes])) {
                        $paths[] = $path;
                    }
                }
            }

            DB::table('permit_reminder_dispatches')->where('remindable_type', SitePermit::class)->whereIn('remindable_id', $permitIds)->delete();
            DB::table('permit_reminder_dispatches')->where('remindable_type', BusinessPermitApplication::class)->whereIn('remindable_id', $businessIds)->delete();
            DB::table('notifications')->whereIn('data->dealer_application_id', $applications->modelKeys())
                ->orWhereIn('data->site_id', $siteIds)->delete();
            LtoDraftItem::whereKey($ltoItems->modelKeys())->delete();

            foreach ($applications as $application) {
                $this->deleteLegacyNotifications($application);
                $this->audit->record('dealer_development.deleted', AuditLog::MODULE_DEALER_DEVELOPMENT,
                    "Deleted dealer development record {$application->reference_code} and its linked workflows.", $application,
                    oldValues: $application->only(['reference_code', 'site_id', 'status']));
            }

            // Site-owned dealer evidence is deleted with its dealer. Lease evidence has
            // independent ownership and must survive deletion of any linked site.
            $dealerFiles = DB::table('site_files')->whereIn('site_id', $siteIds);
            if (Schema::hasColumn('site_files', 'site_lease_id')) $dealerFiles->whereNull('site_lease_id');
            $dealerFiles->delete();

            // The site owns the remaining dealer, lease, project, and permit records by foreign key.
            Site::withoutGlobalScope('renewal_samples')->whereKey($sites->modelKeys())->delete();

            return array_unique($paths);
        }, 3);

        return $this->removeUnreferencedFiles($paths);
    }

    private function deleteLegacyNotifications(DealerApplication $application): void
    {
        $links = [
            DndSupportingDocumentNotification::class => route('dnd.dealer-development.edit', [
                'dealerApplication' => $application, 'section' => 'documents',
            ]).'#part-d-other-documents',
            'dnd_lease_expiry' => route('dnd.dealer-development.edit', [
                'dealerApplication' => $application, 'section' => 'lease-details',
            ]).'#lease-renewal-decision',
            BusinessPermitFilesReceived::class => route('permits-licenses.sites.show', [
                'site' => $application->site_id, 'tab' => 'permits', 'section' => 'business-permit',
            ]),
        ];
        foreach ($links as $type => $url) {
            DB::table('notifications')->where('type', $type)->where('data->action_url', $url)->delete();
        }
    }

    /** @return list<string> */
    private function sitePaths(array $siteIds, array $businessIds): array
    {
        $paths = [];
        $prefixes = [];
        foreach ($siteIds as $id) {
            array_push($prefixes, "dnd-sites/{$id}/", "compliance-evidence/site-permits/site-{$id}/", "compliance-evidence/business-permits/site-{$id}/");
        }
        foreach (self::FILE_COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                array_push($paths, ...DB::table($table)->whereIn('site_id', $siteIds)->whereNotNull($column)->pluck($column));
            }
        }
        foreach (BusinessPermitSubmission::whereIn('business_permit_application_id', $businessIds)->lazyById() as $submission) {
            array_push($paths, ...$this->submissionPaths($submission));
        }

        $paths = array_values(array_filter($paths, fn (string $path) => Str::startsWith($path, $prefixes)));
        foreach (DB::table('corporate_documents')->whereIn('site_id', $siteIds)->select('company_id', 'file_path')->get() as $document) {
            if (Str::startsWith($document->file_path, "compliance-evidence/corporate-documents/company-{$document->company_id}/")) {
                $paths[] = $document->file_path;
            }
        }

        return $paths;
    }

    /** @param list<string> $paths */
    public function removeUnreferencedFiles(array $paths): bool
    {
        $remaining = array_fill_keys(array_filter($paths, fn (string $path) => ! str_contains($path, '\\')
            && ! array_intersect(['', '.', '..'], explode('/', $path))), true);
        if ($remaining === []) {
            return true;
        }

        try {
            foreach (self::FILE_COLUMNS + ['corporate_documents' => ['file_path']] as $table => $columns) {
                foreach ($columns as $column) {
                    foreach (array_chunk(array_keys($remaining), 500) as $batch) {
                        foreach (DB::table($table)->whereIn($column, $batch)->pluck($column) as $path) {
                            unset($remaining[$path]);
                        }
                    }
                }
            }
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
            if ($remaining === [] || Storage::disk('local')->delete(array_keys($remaining))) {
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
