<?php

namespace App\Events;

use Illuminate\Support\Collection;

/**
 * Dispatched inside the dealer deletion transaction before the Site rows are removed.
 *
 * Future modules that sync with or depend on DND Dealer Development can listen to this
 * event to delete their own database records atomically (throwing rolls back the whole
 * deletion) and register private file paths for post-commit unreferenced cleanup.
 */
final class DealerDevelopmentDeleting
{
    /** @var list<string> */
    private array $filePaths = [];

    /**
     * @param  list<int>  $applicationIds
     * @param  list<int>  $siteIds
     * @param  list<int>  $sharedLeaseIds
     * @param  list<int>  $unsharedLeaseIds
     * @param  list<int>  $accreditationIds
     */
    public function __construct(
        public readonly Collection $applications,
        public readonly Collection $sites,
        public readonly array $applicationIds,
        public readonly array $siteIds,
        public readonly array $sharedLeaseIds,
        public readonly array $unsharedLeaseIds,
        public readonly array $accreditationIds,
    ) {}

    /** @param iterable<string|null> $paths */
    public function addFilePaths(iterable $paths): void
    {
        foreach ($paths as $path) {
            if (is_string($path) && $path !== '') {
                $this->filePaths[] = $path;
            }
        }
    }

    /** @return list<string> */
    public function filePaths(): array
    {
        return array_values(array_unique($this->filePaths));
    }
}
