<?php

namespace App\Services\DocumentDirectory;

use App\Http\Controllers\Dnd\DealerDevelopmentController;
use App\Models\DocumentStorageItem;
use App\Models\Site;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class DocumentDirectoryHelper
{
    public const GROUP_OPTIONS = [
        'company' => 'Company',
        'region' => 'Region',
        'status' => 'Dealer Status',
        'hub' => 'Facility Hub',
        'class' => 'Facility Class',
    ];

    public const STATUS_FOLDERS = [
        Site::DEALER_STATUS_ACTIVE => 'Active',
        Site::DEALER_STATUS_CLOSED => 'Closed',
    ];

    public const REGION_ORDER = [
        'North Luzon',
        'NCR District 1',
        'NCR District 2',
        'NCR District 3',
        'NCR District 4',
        'South Luzon',
        'Visayas',
        'North Mindanao',
        'South Mindanao',
    ];

    public const CLASS_CODES = [
        '3S' => '3S',
        '2S' => '2S',
        '1S' => '1S',
        '4S' => '4S',
    ];

    /** @return array<string, string> */
    public static function groupLabels(string $group): array
    {
        return match ($group) {
            'region' => Site::REGIONS,
            'status' => self::STATUS_FOLDERS,
            'hub' => array_combine($hubs = DealerDevelopmentController::facilityHubOptions(), $hubs),
            'class' => self::CLASS_CODES + array_diff_key(
                DealerDevelopmentController::facilityClassificationOptions(),
                array_flip([
                    Site::CLASSIFICATIONS['3S'],
                    Site::CLASSIFICATIONS['2S'],
                    Site::CLASSIFICATIONS['1S'],
                ]),
            ),
            default => [],
        };
    }

    public static function siteGroupKey(Site $site, string $group): string
    {
        return match ($group) {
            'region' => $site->lease?->region ?: $site->region ?: 'Region not recorded',
            'hub' => $site->facility_hub ?: 'Facility hub not recorded',
            'class' => match ($site->facility_classification) {
                Site::CLASSIFICATIONS['3S'] => '3S',
                Site::CLASSIFICATIONS['2S'] => '2S',
                Site::CLASSIFICATIONS['1S'] => '1S',
                Site::LEGACY_4S_CLASSIFICATION_LABEL => '4S',
                default => $site->facility_classification ?: 'Facility class not recorded',
            },
            default => $site->isDealerClosed() ? Site::DEALER_STATUS_CLOSED : Site::DEALER_STATUS_ACTIVE,
        };
    }

    public static function sortCollection(Collection $items, string $sort, string $nameField, string $dateField): Collection
    {
        return match ($sort) {
            'name_desc' => $items->sortByDesc($nameField, SORT_NATURAL | SORT_FLAG_CASE),
            'updated_desc' => $items->sortByDesc($dateField),
            default => $items->sortBy($nameField, SORT_NATURAL | SORT_FLAG_CASE),
        };
    }

    public static function filterFolders(Collection $folders, string $search): Collection
    {
        if ($search === '') {
            return $folders;
        }

        return $folders->filter(fn (array $folder): bool => Str::contains(implode(' ', [
            $folder['name'] ?? '',
            $folder['reference'] ?? '',
            $folder['company'] ?? '',
        ]), $search, ignoreCase: true));
    }

    public static function sortRegionFolders(Collection $folders, string $sort): Collection
    {
        $order = array_flip($sort === 'name_desc' ? array_reverse(self::REGION_ORDER) : self::REGION_ORDER);

        return $folders->sortBy(static fn (array $folder): int => match (true) {
            $folder['name'] === 'Region not recorded' => -1,
            $sort === 'updated_desc' => 0,
            default => $order[$folder['name']] ?? PHP_INT_MAX,
        });
    }

    /**
     * Load breadcrumb trail and sorted storage folders/files for a department storage scope.
     *
     * @param  callable(DocumentStorageItem): array{name: string, url: string, date: ?CarbonInterface}  $trailFolder
     * @param  callable(DocumentStorageItem): array<string, mixed>  $folderProperties
     * @param  callable(DocumentStorageItem): array<string, mixed>  $directoryFile
     * @return array{trail: list<array{name: string, url: string, date: ?CarbonInterface}>, folders: Collection, files: Collection}
     */
    public static function storageTrailAndItems(
        string $department,
        string $scope,
        int $parentId,
        string $search,
        string $sort,
        string $section,
        callable $trailFolder,
        callable $folderProperties,
        callable $directoryFile,
    ): array {
        $trail = [];
        for ($id = $parentId; $id; $id = $ancestor->parent_id) {
            $ancestor = DocumentStorageItem::folder($department, $scope, $id);
            $trail[] = $trailFolder($ancestor);
        }

        $items = $section !== '' ? collect() : DocumentStorageItem::forDepartment($department)
            ->where('scope', $scope)
            ->where('parent_id', $parentId)
            ->get()
            ->filter(fn (DocumentStorageItem $item): bool => $search === ''
                || Str::contains($item->title.' '.$item->filename, $search, ignoreCase: true));

        [$directories, $documents] = self::sortCollection($items, $sort, 'title', 'updated_at')
            ->partition(fn (DocumentStorageItem $item): bool => $item->kind === 'folder');

        return [
            'trail' => array_reverse($trail),
            'folders' => $directories->map(fn (DocumentStorageItem $item): array => $trailFolder($item) + [
                'storage' => $folderProperties($item),
            ]),
            'files' => $documents->map(fn (DocumentStorageItem $item): array => $directoryFile($item)),
        ];
    }
}
