<?php

namespace App\Http\Controllers\Dnd;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\DndDocumentFolder;
use App\Models\DndStorageItem;
use App\Models\DocumentStorageItem;
use App\Models\Site;
use App\Services\Dnd\DocumentDirectory;
use App\Services\DocumentDirectory\DocumentDirectoryHelper;
use App\Support\WorkflowPagination;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;

final class DocumentsController extends Controller
{
    public const TITLE = 'Documents Directory';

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
        $groupOptions = DocumentDirectoryHelper::GROUP_OPTIONS;
        $groupLabels = DocumentDirectoryHelper::groupLabels($filters['group'] ?? '');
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
        $allSections = DocumentDirectory::SECTIONS;
        $sections = $section === '' ? $allSections : [$section => $allSections[$section]];
        $folders = collect();
        $files = null;
        $crumbs = $request->user()?->isSystemAdministrator()
            ? [
                ['name' => self::TITLE, 'url' => route('admin.documents.index')],
                ['name' => 'Dealer Development', 'url' => route('dnd.documents.index', ['group' => $group])],
            ]
            : [['name' => self::TITLE, 'url' => route('dnd.documents.index', ['group' => $group])]];

        if ($company && $group === 'company') {
            $name = DndDocumentFolder::where('company_id', $company->id)->value('name') ?? $company->documentFolderName();
            $crumbs[] = $this->folder($name, [$company]);
        }
        if ($dealerApplication) {
            if ($isGrouped) {
                $key = DocumentDirectoryHelper::siteGroupKey($site, $group);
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
                    DocumentDirectoryHelper::sortCollection($matching, $sort, 'title', 'date'),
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
                $groups = $dealers->groupBy(fn (DealerApplication $dealer) => DocumentDirectoryHelper::siteGroupKey($dealer->site, $group));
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

        $folders = DocumentDirectoryHelper::sortCollection(
            DocumentDirectoryHelper::filterFolders($folders, $search),
            $sort,
            'name',
            $dealerApplication ? 'name' : 'date',
        );

        if ($folderType === 'region') {
            $folders = DocumentDirectoryHelper::sortRegionFolders($folders, $sort);
        }

        $canStore = $group === 'company' || $dealerApplication;
        $storageFolders = $storageFiles = collect();
        $storage = $request->integer('storage');
        abort_if($storage && ! $canStore, 404);
        $location = array_filter(['company' => $company, 'dealerApplication' => $dealerApplication,
            'year' => $year, 'custom_folder' => $customFolder?->id, ...$groupQuery]);
        if ($canStore) {
            $scope = DndStorageItem::location($company, $dealerApplication, $customFolder, $year);
            $storageResult = DocumentDirectoryHelper::storageTrailAndItems(
                DocumentStorageItem::DEPARTMENT_DND,
                $scope,
                $storage,
                $search,
                $sort,
                $section,
                fn (DocumentStorageItem $item): array => $this->folder($item->title, $location + ['storage' => $item->id]),
                fn (DocumentStorageItem $item): array => $item->properties(
                    route('dnd.storage.rename', $item),
                    $item->path ? route('dnd.storage.replace', $item) : null,
                ),
                fn (DocumentStorageItem $item): array => $item->directoryFile(
                    route('dnd.storage.rename', $item),
                    $item->path ? route('dnd.storage.replace', $item) : null,
                    route('dnd.storage.file', $item),
                    route('dnd.storage.file', [$item, 'download' => 1]),
                ),
            );
            if ($storage) {
                array_push($crumbs, ...$storageResult['trail']);
                $folders = collect();
                $folderType = 'folder';
                $files = null;
                $section = '';
            }
            $storageFolders = $storageResult['folders'];
            $storageFiles = $storageResult['files'];
        }

        $storageFoldersHeading = 'DND folders';
        $storagePanelTitle = 'DND storage';
        $storageStoreUrl = route('dnd.storage.store', Arr::only($location, ['company', 'dealerApplication', 'group']));
        $canCreateCompany = $folderType === 'company';
        $canArchive = $site !== null && ! $site->isDealerClosed();
        $archiveDocumentTypes = $canArchive ? $directory->archiveDocumentTypes() : [];
        $archiveStoreUrl = $canArchive ? route('dnd.documents.archives.store', $site) : null;
        $currentManilaYear = now(config('compliance.sla.timezone', 'Asia/Manila'))->year;
        $archiveDefaultYear = $year !== null && (int) $year < $currentManilaYear ? (int) $year : null;
        $dealerHeader = $dealerApplication ? [
            'name' => $site->operating_name ?: 'Untitled Dealer Entry',
            'reference' => $dealerApplication->reference_code,
            'ownership' => $site->property_tenure === Site::TENURE_OWNED ? 'Owned' : 'Lease',
            'company_name' => $company->legal_name,
            'address' => $site->lease?->site_address,
        ] : null;

        $showGroupSelect = ! $company && ! $dealerApplication && $groupFolder === '' && ! $customFolder && ! $storage;

        return response()->view('dnd.documents.index', compact(
            'canStore', 'storage', 'storageFolders', 'storageFiles', 'location',
            'site', 'company', 'dealerApplication', 'year', 'folders', 'files', 'sections', 'crumbs',
            'search', 'sort', 'section', 'group', 'groupOptions', 'groupFolder', 'folderType', 'customFolder',
            'allSections', 'storageFoldersHeading', 'storagePanelTitle', 'storageStoreUrl', 'canCreateCompany', 'dealerHeader',
            'canArchive', 'archiveDocumentTypes', 'archiveStoreUrl', 'archiveDefaultYear', 'showGroupSelect',
        ))->header('Cache-Control', 'private, no-store');
    }

    private function dealerFolder(DealerApplication $dealer, Company $company, array $groupQuery): array
    {
        return $this->folder($dealer->site->operating_name ?: 'Untitled Dealer Entry', [$company, $dealer, ...$groupQuery], $dealer->updated_at)
            + ['reference' => $dealer->reference_code, 'company' => $groupQuery ? $company->documentFolderName() : ''];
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
}
