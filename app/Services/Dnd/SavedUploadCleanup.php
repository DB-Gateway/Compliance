<?php

namespace App\Services\Dnd;

use App\Models\BusinessPermitSubmission;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\SiteFile;
use Illuminate\Support\Facades\DB;

final class SavedUploadCleanup
{
    public static function afterCommit(array $paths): void
    {
        $paths = array_values(array_unique(array_filter($paths)));
        if ($paths) {
            DB::afterCommit(fn () => app(DealerDevelopmentDeletion::class)->removeUnreferencedFiles($paths));
        }
    }

    /** Compare saved IDs, since row indexes and filenames can change independently. */
    public static function references(Site $site, iterable $otherLeases = [], ?DealerApplication $dealer = null): array
    {
        $dealer ??= $site->dealerApplication;
        $plan = $site->projectPlan;
        $records = [
            $dealer?->getAttributes(), $plan?->getAttributes(),
            ...($dealer?->additional_documents ?? []),
            ...($plan?->disciplines ?? []),
            ...($plan?->soas ?? []),
        ];
        foreach ([$site->lease, ...$otherLeases] as $lease) {
            if ($lease) {
                $records[] = $lease->getAttributes();
                $records[] = $lease->renewal_draft;
                array_push($records, ...$lease->priorTerms->pluck('terms')->all());
            }
        }
        foreach ($plan?->contractors ?? [] as $bidder) {
            $records[] = $bidder->getAttributes();
        }
        $ids = [];
        foreach (array_filter($records, 'is_array') as $record) {
            foreach ($record as $key => $id) {
                if ($id && (str_ends_with($key, '_file_id') || in_array($key, ['file_id', 'voucher_id', 'statement_id'], true))) {
                    $ids[] = (int) $id;
                }
            }
        }

        return $ids;
    }

    /** @param list<int> $candidates */
    public static function retire(Site $site, array $candidates): void
    {
        if (! $candidates) {
            return;
        }
        $current = $site->fresh(['dealerApplication', 'projectPlan.contractors', 'lease.priorTerms']);
        $dispatchFiles = array_column($current->dealerApplication?->corporate_dispatch_history ?? [], 'authorization_file_id');
        $removed = array_diff($candidates, self::references($current), $dispatchFiles);
        if (! $removed) {
            return;
        }
        // Switching leases must never purge the previous lease's documents.
        $files = SiteFile::whereKey($removed)->where(function ($query) use ($current) {
            $query->where('site_id', $current->id);
            if ($current->lease) {
                $query->orWhere('site_lease_id', $current->lease->id);
            }
        })->lockForUpdate()->get();
        if ($files->isEmpty()) {
            return;
        }

        // Submitted checklists link to the original file by ID.
        $retained = [];
        $ids = array_fill_keys($files->modelKeys(), true);
        foreach (BusinessPermitSubmission::select('id', 'checklist_snapshot')->lazyById() as $submission) {
            foreach ($submission->checklist_snapshot['items'] ?? [] as $item) {
                $id = $item['dnd_file']['id'] ?? null;
                if (isset($ids[$id])) {
                    $retained[$id] = true;
                }
            }
        }
        $files = $files->whereNotIn('id', array_keys($retained));
        SiteFile::whereKey($files->modelKeys())->delete();
        self::afterCommit($files->pluck('file_path')->all());
    }
}
