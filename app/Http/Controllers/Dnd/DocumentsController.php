<?php

namespace App\Http\Controllers\Dnd;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\DndDocumentFolder;
use App\Models\DndStorageItem;
use App\Models\Site;
use App\Services\Dnd\DocumentDirectory;
use App\Support\WorkflowPagination;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class DocumentsController extends Controller
{
    public const TITLE = 'Documents Directory';

    private const GROUP_OPTIONS = [
        'company' => 'Company',
        'region' => 'Region',
        'status' => 'Dealer Status',
        'hub' => 'Facility Hub',
        'class' => 'Facility Class',
    ];

    private const STATUS_FOLDERS = [Site::DEALER_STATUS_ACTIVE => 'Active', Site::DEALER_STATUS_CLOSED => 'Closed'];

    private const REGION_ORDER = [
        'North Luzon', 'NCR District 1', 'NCR District 2', 'NCR District 3', 'NCR District 4',
        'South Luzon', 'Visayas', 'North Mindanao', 'South Mindanao',
    ];

    private const CLASS_CODES = ['3S' => '3S', '2S' => '2S', '1S' => '1S', '4S' => '4S'];

    public function __invoke(
        Request $request,
        DocumentDirectory $directory,
        ?Company $company = null,
        ?DealerApplication $dealerApplication = null,
        ?string $year = null,
    ): Response {
        $site = $dealerApplication?->site;
        abort_if($dealerApplication && (! $site || $site->company_id !== $company?->id), 404);

        $filters = array_map('trim', array_filter($request->only(['search', 'sort', 'section', 'group', 'folder', 'custom_folder']), 'is_string'));
        $search = $filters['search'] ?? '';
        $groupOptions = self::GROUP_OPTIONS;
        $groupLabels = match ($filters['group'] ?? '') {
            'region' => Site::REGIONS,
            'status' => self::STATUS_FOLDERS,
            'hub' => array_combine($hubs = DealerDevelopmentController::facilityHubOptions(), $hubs),
            'class' => self::CLASS_CODES + array_diff_key(DealerDevelopmentController::facilityClassificationOptions(), array_flip([
                Site::CLASSIFICATIONS['3S'], Site::CLASSIFICATIONS['2S'], Site::CLASSIFICATIONS['1S'],
            ])),
            default => [],
        };
        $defaultGroup = $company || isset($filters['custom_folder']) || $request->integer('storage') ? 'company' : 'dealer';
        $group = $filters['group'] ?? $defaultGroup;
        if (($company && ! $dealerApplication) || ($group !== 'dealer' && ! isset($groupOptions[$group]))) {
            $group = $defaultGroup;
        }
        $groupQuery = $group === 'company' ? [] : ['group' => $group];
        $customFolder = ! $company && $group === 'company' && isset($filters['custom_folder'])
            ? DndDocumentFolder::whereNull('company_id')->findOrFail($filters['custom_folder'])
            : null;
        $isGrouped = ! in_array($group, ['company', 'dealer'], true);
        $groupFolder = $isGrouped && ! $dealerApplication ? ($filters['folder'] ?? '') : '';
        $folderType = match (true) {
            $dealerApplication !== null => 'year',
            $customFolder !== null => 'folder',
            $company !== null, $groupFolder !== '', $group === 'dealer' => 'dealer',
            $isGrouped => match ($group) {
                'hub' => 'facility hub',
                'class' => 'facility class',
                default => $group,
            },
            default => 'company',
        };
        $defaultSort = match (true) {
            $year !== null => 'updated_desc',
            $dealerApplication !== null => 'name_desc',
            default => 'name_asc',
        };
        $sort = $filters['sort'] ?? '';
        $sort = in_array($sort, ['name_asc', 'name_desc', 'updated_desc'], true) ? $sort : $defaultSort;
        $section = $filters['section'] ?? '';
        $section = $year && isset(DocumentDirectory::SECTIONS[$section]) ? $section : '';
        $sections = $section === '' ? DocumentDirectory::SECTIONS : [$section => DocumentDirectory::SECTIONS[$section]];
        $folders = collect();
        $files = null;
        $crumbs = [['name' => self::TITLE, 'url' => route('dnd.documents.index', ['group' => $group])]];

        if ($company && $group === 'company') {
            $name = DndDocumentFolder::where('company_id', $company->id)->value('name') ?? $company->documentFolderName();
            $crumbs[] = $this->folder($name, [$company]);
        }
        if ($dealerApplication) {
            if ($isGrouped) {
                $key = $this->dealerGroupKey($dealerApplication, $group);
                $crumbs[] = $this->groupFolder($group, $key, $groupLabels[$key] ?? $key);
            }
            $crumbs[] = $this->dealerFolder($dealerApplication, $company, $groupQuery);
            $uploads = $directory->files($dealerApplication);
            $years = $directory->years($dealerApplication, $uploads);

            if ($year !== null) {
                abort_unless($years->containsStrict($year), 404);
                $crumbs[] = $this->folder($year, [$company, $dealerApplication, $year, ...$groupQuery]);
                $visible = $uploads->filter(fn (array $file) => $file['date']->format('Y') === $year
                    && isset($sections[$file['section']]))
                    ->map(function (array $file): array {
                        $file['available'] ??= Storage::disk('local')->fileExists($file['path']);
                        unset($file['path']);

                        return $file;
                    });
                $matching = $directory->groupProjectFiles($visible, $site->projectPlan, $search);
                $files = WorkflowPagination::fromRows(
                    $request,
                    $this->sort($matching, $sort, 'title', 'date'),
                    compact('search', 'sort', 'section') + $groupQuery,
                    WorkflowPagination::FILES_PER_PAGE,
                );
            } else {
                $folders = $years->map(fn (string $folderYear) => $this->folder($folderYear, [$company, $dealerApplication, $folderYear, ...$groupQuery]));
            }
        } elseif ($customFolder) {
            $crumbs[] = $this->folder($customFolder->name, ['custom_folder' => $customFolder->id]);
        } elseif ($folderType === 'company') {
            $customFolders = DndDocumentFolder::all()->groupBy(fn (DndDocumentFolder $folder) => $folder->company_id ?? 'custom');
            $folders = Company::query()
                ->withCount(['sites as dealer_count' => fn ($sites) => $sites->whereHas('dealerApplication')])
                ->get()->map(function (Company $item) use ($customFolders): array {
                    $alias = $customFolders->get($item->id)?->first();
                    $name = $alias?->name ?? $item->documentFolderName();

                    return $this->folder($name.($item->is_active ? '' : ' — Archived'), [$item], $alias?->updated_at ?? $item->updated_at) + [
                        'dealer_count' => $item->dealer_count,
                    ];
                })->concat($customFolders->get('custom', collect())->map(fn (DndDocumentFolder $folder) => $this->folder($folder->name, ['custom_folder' => $folder->id], $folder->updated_at)));
        } else {
            $dealers = DealerApplication::query()
                ->whereHas('site.company', fn ($query) => $query->when($company, fn ($query) => $query->whereKey($company->id)))
                ->with('site.company')->when($group === 'region', fn ($query) => $query->with('site.lease'))
                ->get(['id', 'site_id', 'reference_code', 'created_at', 'updated_at',
                    'bp_file_id', 'noa_file_id', 'da_file_id', 'sec_cert_file_id', 'additional_documents']);

            if ($isGrouped) {
                $groups = $dealers->groupBy(fn (DealerApplication $dealer) => $this->dealerGroupKey($dealer, $group));
                $labels = $groupLabels + $groups->keys()->mapWithKeys(fn ($key) => [$key => (string) $key])->all();
                if ($groupFolder === '') {
                    $folders = collect($labels)->map(fn (string $label, $key) => $this->groupFolder($group, (string) $key, $label, $groups->get($key)?->max('updated_at'))
                        + ['dealer_count' => $groups->get($key)?->count() ?? 0]);
                } else {
                    abort_unless(isset($labels[$groupFolder]), 404);
                    $crumbs[] = $this->groupFolder($group, $groupFolder, $labels[$groupFolder]);
                    $dealers = $groups->get($groupFolder, collect());
                }
            }
            if ($folderType === 'dealer') {
                $yearSpans = $directory->yearSpans($dealers);
                $folders = $dealers->map(fn (DealerApplication $dealer) => $this->dealerFolder($dealer, $dealer->site->company, $groupQuery) + ['year_span' => $yearSpans[$dealer->id]]);
            }
        }

        $folders = $this->sort($folders->filter(fn (array $folder) => $search === '' || Str::contains(implode(' ', [
            $folder['name'], $folder['reference'] ?? '', $folder['company'] ?? '',
        ]), $search, ignoreCase: true)
        ), $sort, 'name', $dealerApplication ? 'name' : 'date');

        if ($folderType === 'region') {
            $order = array_flip($sort === 'name_desc' ? array_reverse(self::REGION_ORDER) : self::REGION_ORDER);
            $folders = $folders->sortBy(static fn (array $folder) => match (true) {
                $folder['name'] === 'Region not recorded' => -1,
                $sort === 'updated_desc' => 0,
                default => $order[$folder['name']] ?? PHP_INT_MAX,
            });
        }

        $canStore = $group === 'company' || $dealerApplication;
        $storageFolders = $storageFiles = collect();
        $storage = $request->integer('storage');
        abort_if($storage && ! $canStore, 404);
        $location = array_filter(['company' => $company, 'dealerApplication' => $dealerApplication,
            'year' => $year, 'custom_folder' => $customFolder?->id, ...$groupQuery]);
        if ($canStore) {
            $scope = DndStorageItem::location($company, $dealerApplication, $customFolder, $year);
            if ($storage) {
                $trail = [];
                for ($id = $storage; $id; $id = $ancestor->parent_id) {
                    $ancestor = DndStorageItem::folder($scope, $id);
                    $trail[] = $this->folder($ancestor->title, $location + ['storage' => $id]);
                }
                array_push($crumbs, ...array_reverse($trail));
                $folders = collect();
                $folderType = 'folder';
                $files = null;
                $section = '';
            }
            $items = $section !== '' ? collect() : DndStorageItem::where('scope', $scope)->where('parent_id', $storage)->get()
                ->filter(fn ($item) => $search === '' || Str::contains($item->title.' '.$item->filename, $search, ignoreCase: true));
            [$directories, $documents] = $this->sort($items, $sort, 'title', 'updated_at')->partition(fn ($item) => $item->kind === 'folder');
            $storageFolders = $directories->map(fn ($item) => $this->folder($item->title, $location + ['storage' => $item->id])
                + ['storage' => $item->properties()]);
            $storageFiles = $documents->map(fn ($item) => $item->directoryFile());
        }

        return response()->view('dnd.documents.index', compact(
            'canStore', 'storage', 'storageFolders', 'storageFiles', 'location',
            'site', 'company', 'dealerApplication', 'year', 'folders', 'files', 'sections', 'crumbs',
            'search', 'sort', 'section', 'group', 'groupOptions', 'groupFolder', 'folderType', 'customFolder',
        ))->header('Cache-Control', 'private, no-store');
    }

    private function dealerFolder(DealerApplication $dealer, Company $company, array $groupQuery): array
    {
        return $this->folder($dealer->site->operating_name ?: 'Untitled Dealer Entry', [$company, $dealer, ...$groupQuery], $dealer->updated_at)
            + ['reference' => $dealer->reference_code, 'company' => $groupQuery ? $company->documentFolderName() : ''];
    }

    private function dealerGroupKey(DealerApplication $dealer, string $group): string
    {
        $site = $dealer->site;

        return match ($group) {
            'region' => $site->lease?->region ?: 'Region not recorded',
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

    private function groupFolder(string $group, string $key, string $label, ?CarbonInterface $date = null): array
    {
        return $this->folder($label, [
            'group' => $group,
            'folder' => $key,
        ], $date);
    }

    private function folder(string $name, array $parameters, ?CarbonInterface $date = null): array
    {
        return ['name' => $name, 'url' => route('dnd.documents.index', $parameters), 'date' => $date];
    }

    private function sort(Collection $items, string $sort, string $name, string $date): Collection
    {
        return match ($sort) {
            'name_desc' => $items->sortByDesc($name, SORT_NATURAL | SORT_FLAG_CASE),
            'updated_desc' => $items->sortByDesc($date),
            default => $items->sortBy($name, SORT_NATURAL | SORT_FLAG_CASE),
        };
    }
}
