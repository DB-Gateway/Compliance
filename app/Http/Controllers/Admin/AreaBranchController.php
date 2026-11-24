<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\Branch;
use App\Models\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AreaBranchController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->hasFullAccess(), 403, 'Unauthorized access.');
    }

    public function index(Request $request): View
    {
        $this->authorizeAdmin($request);

        $areas = Area::query()
            ->with(['branches' => fn ($query) => $query->orderBy('name')->with('brands')])
            ->orderBy('name')
            ->get();

        return view('admin.areas-branches.index', [
            'pageTitle' => 'Areas & Branches',
            'areas' => $areas,
        ]);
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

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:areas,name'],
            'code' => ['required', 'string', 'max:30', 'unique:areas,code'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        Area::create([
            'name' => $validated['name'],
            'code' => strtoupper($validated['code']),
            'description' => $validated['description'] ?? null,
            'is_active' => true,
        ]);

        return redirect()
            ->route('admin.areas-branches.index')
            ->with('success', 'Area created successfully.');
    }

    public function storeBrand(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:brands,name'],
            'code' => ['required', 'string', 'max:30', 'unique:brands,code'],
        ]);

        Brand::create([
            'name' => strtoupper($validated['name']),
            'code' => strtoupper($validated['code']),
            'is_active' => true,
        ]);

        return redirect()
            ->route('admin.areas-branches.index')
            ->with('success', 'Brand created successfully.');
    }

    public function storeBranch(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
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

        $branch = Branch::create([
            'area_id' => $validated['area_id'],
            'code' => strtoupper($validated['code']),
            'name' => strtoupper($validated['name']),
            'branch_head_name' => $validated['branch_head_name'] ?? null,
            'branch_head_role' => $validated['branch_head_role'] ?? null,
            'branch_head_mobile' => $validated['branch_head_mobile'] ?? null,
            'address' => $validated['address'] ?? null,
            'brand' => null,
            'is_active' => true,
        ]);

        $branch->brands()->sync($validated['brand_ids']);

        return redirect()
            ->route('admin.areas-branches.index')
            ->with('success', 'Branch created successfully.');
    }

    public function update(Request $request, Branch $branch): RedirectResponse
    {
        $this->authorizeAdmin($request);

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

        $branch->update([
            'area_id' => $validated['area_id'],
            'code' => strtoupper($validated['code']),
            'name' => strtoupper($validated['name']),
            'branch_head_name' => $validated['branch_head_name'] ?? null,
            'branch_head_role' => $validated['branch_head_role'] ?? null,
            'branch_head_mobile' => $validated['branch_head_mobile'] ?? null,
            'address' => $validated['address'] ?? null,
            'is_active' => (bool) $validated['is_active'],
        ]);

        $branch->brands()->sync($validated['brand_ids']);

        return redirect()
            ->route('admin.branches.show', $branch)
            ->with('success', 'Branch details updated successfully.');
    }

    public function destroy(Request $request, Branch $branch): RedirectResponse
    {
        $this->authorizeAdmin($request);

        if ($branch->primaryUsers()->exists()) {
            return redirect()
                ->route('admin.areas-branches.index')
                ->with('error', 'This branch cannot be deleted because it has assigned user accounts. Set it to Inactive instead.');
        }

        $branch->brands()->detach();
        $branch->delete();

        return redirect()
            ->route('admin.areas-branches.index')
            ->with('success', 'Branch deleted successfully.');
    }
}
