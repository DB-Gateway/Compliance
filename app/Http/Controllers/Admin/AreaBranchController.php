<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Brand;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AreaBranchController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->hasFullAccess(), 403, 'Unauthorized access.');
    }

    private function uppercaseFields(Request $request, string ...$fields): void
    {
        foreach ($fields as $field) {
            $value = $request->input($field);

            if (is_string($value)) {
                $request->merge([$field => strtoupper($value)]);
            }
        }
    }

    public function index(Request $request): View
    {
        $this->authorizeAdmin($request);

        $regions = config('branch-directory.regions');
        $cities = config('branch-coverage-cities');
        $legacyRegions = config('branch-directory.legacy_city_regions');
        $search = $request->query('search');
        $search = is_string($search) ? trim($search) : '';
        $region = $request->query('region');
        $region = is_string($region) && isset($regions[$region]) ? $region : '';
        $brandId = filter_var($request->query('brand_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $branchId = filter_var($request->query('branch_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $layout = $request->query('layout') === 'horizontal' ? 'horizontal' : 'vertical';

        $branchChoices = Branch::query()->with(['area', 'brands'])->orderBy('name')->orderBy('code')->get();
        $branchRegions = $branchChoices->mapWithKeys(fn (Branch $branch) => [
            $branch->id => $this->directoryRegion($branch, $cities[$branch->code] ?? null, $regions, $legacyRegions),
        ]);
        $branches = $branchChoices->filter(function (Branch $branch) use ($region, $branchRegions, $brandId, $branchId, $search, $cities): bool {
            return ($region === '' || $branchRegions[$branch->id] === $region)
                && ($brandId === false || $branch->brands->contains($brandId))
                && ($branchId === false || $branch->id === $branchId)
                && ($search === '' || Str::contains(implode(' ', [
                    $branch->name,
                    $branch->code,
                    $branch->brands->pluck('name')->join(' ') ?: $branch->brand,
                    $cities[$branch->code] ?? '',
                ]), $search, ignoreCase: true));
        });
        $regionLabels = $branchChoices->mapWithKeys(fn (Branch $branch) => [
            $branch->id => $regions[$branchRegions[$branch->id]] ?? $branch->area?->name ?? 'Unassigned',
        ]);
        $regionOrder = array_flip(array_values($regions));
        $branchGroups = $branches
            ->groupBy(fn (Branch $branch) => $regionLabels[$branch->id])
            ->sortKeysUsing(fn (string $left, string $right) => ($regionOrder[$left] ?? PHP_INT_MAX)
                <=> ($regionOrder[$right] ?? PHP_INT_MAX) ?: strnatcasecmp($left, $right));

        return view('admin.areas-branches.index', [
            'pageTitle' => 'Areas & Branches',
            'areas' => Area::query()->orderBy('name')->get(),
            'brands' => Brand::query()->orderBy('name')->get(),
            'regions' => $regions,
            'search' => $search,
            'region' => $region,
            'brandId' => $brandId,
            'branchId' => $branchId,
            'layout' => $layout,
            'branchChoices' => $branchChoices,
            'branches' => $branches,
            'branchGroups' => $branchGroups,
            'regionLabels' => $regionLabels,
            'cities' => $cities,
        ]);
    }

    private function directoryRegion(Branch $branch, ?string $city, array $regions, array $legacyRegions): ?string
    {
        $areaName = Str::slug($branch->area?->name ?? '');
        $areaCode = Str::slug($branch->area?->code ?? '');

        foreach ([$areaName, $areaCode] as $value) {
            if (isset($regions[$value])) {
                return $value;
            }
        }

        $areaGroup = $areaName === 'metro-manila' ? 'ncr' : $areaName;
        foreach ($legacyRegions[$areaCode] ?? $legacyRegions[$areaGroup] ?? [] as $region => $regionCities) {
            if (in_array($city, $regionCities, true)) {
                return $region;
            }
        }

        return null;
    }

    public function show(Request $request, Branch $branch): View
    {
        $this->authorizeAdmin($request);

        $branch->load(['area', 'brands', 'primaryUsers', 'assignedUsers']);

        return view('admin.areas-branches.show', [
            'pageTitle' => $branch->name,
            'branch' => $branch,
        ]);
    }

    public function edit(Request $request, Branch $branch): View
    {
        $this->authorizeAdmin($request);

        $branch->load('brands');

        return view('admin.areas-branches.edit', [
            'pageTitle' => 'Edit Branch',
            'branch' => $branch,
            'areas' => Area::query()->orderBy('name')->get(),
            'brands' => Brand::query()->orderBy('name')->get(),
        ]);
    }

    public function storeArea(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $this->uppercaseFields($request, 'code');

        $validated = $request->validateWithBag('areaCreation', [
            'name' => ['required', 'string', 'max:100', 'unique:areas,name'],
            'code' => ['required', 'string', 'max:30', 'unique:areas,code'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $area = Area::create([
            'name' => $validated['name'],
            'code' => $validated['code'],
            'description' => $validated['description'] ?? null,
            'is_active' => true,
        ]);

        app(AuditLogger::class)->record(
            action: 'area_created',
            module: AuditLog::MODULE_AREAS_BRANCHES,
            description: "Created area {$area->name} ({$area->code}).",
            subject: $area,
            newValues: $area->only(['name', 'code', 'description', 'is_active']),
            request: $request,
        );

        return redirect()
            ->route('admin.areas-branches.index')
            ->with('success', 'Area created successfully.');
    }

    public function storeBrand(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $this->uppercaseFields($request, 'name', 'code');

        $validated = $request->validateWithBag('brandCreation', [
            'name' => ['required', 'string', 'max:100', 'unique:brands,name'],
            'code' => ['required', 'string', 'max:30', 'unique:brands,code'],
        ]);

        $brand = Brand::create([
            'name' => $validated['name'],
            'code' => $validated['code'],
            'is_active' => true,
        ]);

        app(AuditLogger::class)->record(
            action: 'brand_created',
            module: AuditLog::MODULE_AREAS_BRANCHES,
            description: "Created brand {$brand->name} ({$brand->code}).",
            subject: $brand,
            newValues: $brand->only(['name', 'code', 'is_active']),
            request: $request,
        );

        return redirect()
            ->route('admin.areas-branches.index')
            ->with('success', 'Brand created successfully.');
    }

    public function storeBranch(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $this->uppercaseFields($request, 'name', 'code');

        $validated = $request->validateWithBag('branchCreation', [
            'area_id' => ['required', 'exists:areas,id'],
            'code' => ['required', 'string', 'max:50', 'unique:branches,code'],
            'name' => ['required', 'string', 'max:150', 'unique:branches,name'],
            'brand_ids' => ['required', 'array', 'min:1'],
            'brand_ids.*' => ['integer', 'exists:brands,id'],
            'branch_head_name' => ['nullable', 'string', 'max:150'],
            'branch_head_role' => ['nullable', 'string', 'max:50'],
            'branch_head_mobile' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($request, $validated): void {
            $branch = Branch::create([
                'area_id' => $validated['area_id'],
                'code' => $validated['code'],
                'name' => $validated['name'],
                'branch_head_name' => $validated['branch_head_name'] ?? null,
                'branch_head_role' => $validated['branch_head_role'] ?? null,
                'branch_head_mobile' => $validated['branch_head_mobile'] ?? null,
                'address' => $validated['address'] ?? null,
                'brand' => null,
                'is_active' => true,
            ]);

            $branch->brands()->sync($validated['brand_ids']);

            app(AuditLogger::class)->record(
                action: 'branch_created',
                module: AuditLog::MODULE_AREAS_BRANCHES,
                description: "Created branch {$branch->name} ({$branch->code}).",
                subject: $branch,
                newValues: $branch->only(['area_id', 'code', 'name', 'branch_head_name', 'branch_head_role', 'branch_head_mobile', 'address', 'is_active'])
                    + ['brand_ids' => array_values(array_map('intval', $validated['brand_ids']))],
                request: $request,
            );
        });

        return redirect()
            ->route('admin.areas-branches.index')
            ->with('success', 'Branch created successfully.');
    }

    public function update(Request $request, Branch $branch): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $this->uppercaseFields($request, 'name', 'code');

        $validated = $request->validate([
            'area_id' => ['required', 'exists:areas,id'],
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('branches', 'code')->ignore($branch->id),
            ],
            'name' => [
                'required',
                'string',
                'max:150',
                Rule::unique('branches', 'name')->ignore($branch->id),
            ],
            'brand_ids' => ['required', 'array', 'min:1'],
            'brand_ids.*' => ['integer', 'exists:brands,id'],
            'branch_head_name' => ['nullable', 'string', 'max:150'],
            'branch_head_role' => ['nullable', 'string', 'max:50'],
            'branch_head_mobile' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
            'is_active' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($request, $branch, $validated): void {
            $lockedBranch = Branch::query()->lockForUpdate()->findOrFail($branch->id);
            $snapshotFields = ['area_id', 'code', 'name', 'branch_head_name', 'branch_head_role', 'branch_head_mobile', 'address', 'is_active'];
            $oldValues = $lockedBranch->only($snapshotFields)
                + ['brand_ids' => $lockedBranch->brands()->orderBy('brands.id')->pluck('brands.id')->all()];

            $lockedBranch->update([
                'area_id' => $validated['area_id'],
                'code' => $validated['code'],
                'name' => $validated['name'],
                'is_active' => (bool) $validated['is_active'],
            ] + array_intersect_key($validated, array_flip([
                'branch_head_name', 'branch_head_role', 'branch_head_mobile', 'address',
            ])));

            $lockedBranch->brands()->sync($validated['brand_ids']);

            if ($lockedBranch->wasChanged('area_id')) {
                $lockedBranch->primaryUsers()->update(['area_id' => $lockedBranch->area_id]);
            }

            $newValues = $lockedBranch->only($snapshotFields)
                + ['brand_ids' => $lockedBranch->brands()->orderBy('brands.id')->pluck('brands.id')->all()];

            app(AuditLogger::class)->record(
                action: 'branch_updated',
                module: AuditLog::MODULE_AREAS_BRANCHES,
                description: "Updated branch {$lockedBranch->name} ({$lockedBranch->code}).",
                subject: $lockedBranch,
                oldValues: $oldValues,
                newValues: $newValues,
                request: $request,
            );
        }, 3);

        return redirect()
            ->route('admin.branches.show', $branch)
            ->with('success', 'Branch details updated successfully.');
    }

    public function destroy(Request $request, Branch $branch): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $deleted = DB::transaction(function () use ($request, $branch): bool {
            $lockedBranch = Branch::query()->lockForUpdate()->findOrFail($branch->id);

            if ($lockedBranch->primaryUsers()->exists() || $lockedBranch->assignedUsers()->exists()) {
                return false;
            }

            app(AuditLogger::class)->record(
                action: 'branch_deleted',
                module: AuditLog::MODULE_AREAS_BRANCHES,
                description: "Deleted branch {$lockedBranch->name} ({$lockedBranch->code}).",
                subject: $lockedBranch,
                oldValues: $lockedBranch->only(['area_id', 'code', 'name', 'address', 'is_active']),
                request: $request,
            );

            return (bool) $lockedBranch->delete();
        }, 3);

        if (! $deleted) {
            return redirect()
                ->route('admin.areas-branches.index')
                ->with('error', 'This branch cannot be deleted because it has assigned user accounts. Set it to Inactive instead.');
        }

        return redirect()
            ->route('admin.areas-branches.index')
            ->with('success', 'Branch deleted successfully.');
    }
}
