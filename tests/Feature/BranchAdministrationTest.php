<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Brand;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BranchAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_directory_groups_filtered_branches_in_region_order_and_keeps_unmapped_areas(): void
    {
        $admin = User::factory()->admin()->create();
        $ncr = Area::create(['name' => 'Metro Manila', 'code' => 'NCR']);
        $visayas = Area::create(['name' => 'Visayas', 'code' => 'VISAYAS']);
        $other = Area::create(['name' => 'Special Area', 'code' => 'OTHER']);
        $otis = $ncr->branches()->create(['name' => 'Zeta Branch', 'code' => 'MG-OTIS']);
        $vinfast = $ncr->branches()->create(['name' => 'Beta Branch', 'code' => 'VINFAST-OTIS']);
        $pasig = $ncr->branches()->create(['name' => 'Alpha Branch', 'code' => 'MITSU-PASIG']);
        $cebu = $visayas->branches()->create(['name' => 'Cebu Branch', 'code' => 'HONDA-CEBU']);
        $unmapped = $other->branches()->create(['name' => 'Aardvark Branch', 'code' => 'UNKNOWN']);
        $this->actingAs($admin);

        foreach (['vertical', 'horizontal'] as $layout) {
            $groups = $this->get(route('admin.areas-branches.index', ['layout' => $layout]))
                ->assertOk()->viewData('branchGroups');

            $this->assertSame(['NCR District 1', 'NCR District 2', 'Visayas', 'Special Area'], $groups->keys()->all());
            $this->assertSame([$vinfast->id, $otis->id], $groups['NCR District 1']->pluck('id')->all());
            $this->assertSame([$pasig->id, $cebu->id, $unmapped->id], $groups->slice(1)->flatten(1)->pluck('id')->all());
        }

        $this->get(route('admin.areas-branches.index', ['region' => 'ncr-district-1']))
            ->assertOk()
            ->assertViewHas('branchGroups', fn ($groups) => $groups->keys()->all() === ['NCR District 1']);
    }

    public function test_directory_defaults_to_a_table_and_filters_regions_and_branches_in_both_layouts(): void
    {
        $admin = User::factory()->admin()->create();
        $ncr = Area::create(['name' => 'Metro Manila', 'code' => 'NCR']);
        $mindanao = Area::create(['name' => 'Mindanao', 'code' => 'MINDANAO']);
        $districtThree = Area::create(['name' => 'NCR District 3', 'code' => 'NCR3']);
        $branches = [
            'ncr-district-1' => $ncr->branches()->create(['name' => 'MG Otis', 'code' => 'MG-OTIS']),
            'ncr-district-2' => $ncr->branches()->create(['name' => 'Mitsubishi Pasig', 'code' => 'MITSU-PASIG']),
            'ncr-district-3' => $districtThree->branches()->create(['name' => 'Caloocan Branch', 'code' => 'CALOOCAN']),
            'ncr-district-4' => $ncr->branches()->create(['name' => 'Honda Makati', 'code' => 'HONDA-MAKATI']),
            'south-luzon' => $ncr->branches()->create(['name' => 'Geely Cainta', 'code' => 'GEELY-CAINTA']),
            'north-mindanao' => $mindanao->branches()->create(['name' => 'Kia CDO', 'code' => 'KIA-CDO']),
            'south-mindanao' => $mindanao->branches()->create(['name' => 'Mitsubishi Matina', 'code' => 'MITSU-MATINA']),
        ];
        $index = 'admin.areas-branches.index';
        $list = $this->actingAs($admin)->get(route($index))->assertOk()
            ->assertSee('data-directory-layout="vertical"', false)
            ->assertDontSee('<tr class="bg-[var(--ui-cobalt-soft)]', false)
            ->assertDontSee('ui-filter-control-active')
            ->assertDontSee('data-branch-filter-summary', false);
        foreach ($branches as $branch) {
            $list->assertSee(route('admin.branches.show', $branch));
        }

        $regionLabels = config('branch-directory.regions');
        $expectedRegions = array_intersect_key($regionLabels, $branches);
        foreach (['vertical', 'horizontal'] as $layout) {
            $directory = $this->get(route($index, ['layout' => $layout]))->assertOk();
            $document = new \DOMDocument;
            $document->loadHTML($directory->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            $sections = $xpath->query("//*[@data-directory-layout='{$layout}']/section");

            $this->assertSame(count($expectedRegions), $sections->length);
            foreach (array_keys($expectedRegions) as $position => $regionKey) {
                $section = $sections->item($position);
                $this->assertSame($expectedRegions[$regionKey], $xpath->evaluate('normalize-space(.//h2)', $section));
                $branchUrl = route('admin.branches.show', $branches[$regionKey]);
                $this->assertGreaterThan(0, $xpath->evaluate("count(.//a[@href='{$branchUrl}'])", $section));
            }
        }

        foreach ($branches as $region => $branch) {
            $result = $this->get(route($index, ['region' => $region]))->assertOk();
            foreach ($branches as $otherBranch) {
                $link = route('admin.branches.show', $otherBranch);
                $otherBranch->is($branch) ? $result->assertSee($link) : $result->assertDontSee($link);
            }
        }

        $branch = $branches['ncr-district-1'];
        $branchFilter = ['layout' => 'horizontal', 'branch_id' => $branch->id];
        $this->get(route($index, $branchFilter))->assertOk()
            ->assertSee('data-directory-layout="horizontal"', false)
            ->assertSee('ui-select ui-filter-control-active')
            ->assertSee(route('admin.branches.show', $branch))
            ->assertDontSee(route('admin.branches.show', $branches['ncr-district-2']));
        $this->get(route($index, $branchFilter + ['region' => 'ncr-district-2']))->assertOk()
            ->assertSee('No branches match the selected filters.')
            ->assertSee('Showing 0 of 7 branches')
            ->assertSee('· MG Otis')
            ->assertSee('· NCR District 2')
            ->assertDontSee(route('admin.branches.show', $branch));

        $brand = Brand::create(['name' => 'MG', 'code' => 'MG']);
        $branch->brands()->attach($brand->id);
        $this->get(route($index, ['brand_id' => $brand->id]))->assertOk()
            ->assertSee(route('admin.branches.show', $branch))
            ->assertDontSee(route('admin.branches.show', $branches['ncr-district-2']))
            ->assertSee(route($index, ['brand_id' => $brand->id, 'layout' => 'horizontal']));

        $searchFilters = ['search' => '  mG-oTiS  ', 'region' => 'ncr-district-1', 'brand_id' => $brand->id];
        $response = $this->get(route($index, $searchFilters))->assertOk()
            ->assertSee(route('admin.branches.show', $branch))
            ->assertDontSee('<tr class="bg-[var(--ui-cobalt-soft)]', false)
            ->assertDontSee(route('admin.branches.show', $branches['ncr-district-2']))
            ->assertSee('Showing 1 of 7 branches')
            ->assertSee('· mG-oTiS')
            ->assertSee('· NCR District 1')
            ->assertSee('· MG')
            ->assertSee(route($index, ['search' => 'mG-oTiS', 'region' => 'ncr-district-1', 'brand_id' => $brand->id, 'layout' => 'horizontal']));
        $html = new \DOMDocument;
        $html->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $input = $html->getElementById('directory-search');
        $this->assertSame('input', $input?->tagName);
        $classes = preg_split('/\s+/', $input->getAttribute('class'));
        $this->assertContains('ui-input', $classes);
        $this->assertContains('ui-filter-control-active', $classes);

        $this->get(route($index, ['search' => 'cainta', 'layout' => 'horizontal']))->assertOk()
            ->assertSee(route('admin.branches.show', $branches['south-luzon']))
            ->assertDontSee(route('admin.branches.show', $branch));
    }

    public function test_moving_branch_updates_primary_users_and_preserves_other_area_assignments(): void
    {
        $admin = User::factory()->admin()->create();
        $oldArea = Area::create(['name' => 'Metro Manila', 'code' => 'NCR']);
        $newArea = Area::create(['name' => 'South Luzon', 'code' => 'SL']);
        $brand = Brand::create(['name' => 'HONDA', 'code' => 'HONDA']);
        $branch = $oldArea->branches()->create(['name' => 'HONDA MAKATI', 'code' => 'HON-MAK']);
        $oldArea->branches()->create(['name' => 'HONDA MANILA', 'code' => 'HON-MNL']);
        $primaryUser = User::factory()->dnd()->create(['area_id' => $oldArea->id, 'branch_id' => $branch->id]);
        $areaUser = User::factory()->dnd()->create(['area_id' => $oldArea->id]);
        $areaUser->assignedBranches()->attach($branch);

        $this->actingAs($admin)->put(route('admin.branches.update', $branch), [
            'name' => $branch->name,
            'code' => $branch->code,
            'is_active' => true,
            'area_id' => $newArea->id,
            'brand_ids' => [$brand->id],
        ])->assertRedirect(route('admin.branches.show', $branch));

        $this->assertEquals($newArea->id, $branch->fresh()->area_id);
        $this->assertEquals($newArea->id, $primaryUser->fresh()->area_id);
        $this->assertEquals($oldArea->id, $areaUser->fresh()->area_id);
        $this->assertTrue($areaUser->assignedBranches()->whereKey($branch->id)->exists());

        $this->actingAs($primaryUser->fresh())->get(route('dealer-network.index'))
            ->assertOk()
            ->assertSee('HONDA MAKATI')
            ->assertDontSee('HONDA MANILA');

        $this->actingAs($admin)->put(route('admin.users.update', $primaryUser), [
            'name' => 'Correctly Scoped User',
            'username' => $primaryUser->username,
            'system_role' => User::ROLE_DND,
            'account_status' => User::STATUS_ACTIVE,
            'area_id' => $newArea->id,
            'branch_id' => $branch->id,
        ])->assertRedirect(route('admin.users.index'))->assertSessionHasNoErrors();
    }

    public function test_delete_guard_preserves_primary_and_additional_branch_assignments_and_displays_its_reason(): void
    {
        $admin = User::factory()->admin()->create();
        $area = Area::create(['name' => 'Metro Manila', 'code' => 'NCR']);
        $primaryBranch = $area->branches()->create(['name' => 'Primary Location', 'code' => 'PRIMARY']);
        $additionalBranch = $area->branches()->create(['name' => 'Additional Location', 'code' => 'ADDITIONAL']);
        $user = User::factory()->dnd()->create(['area_id' => $area->id, 'branch_id' => $primaryBranch->id]);
        $user->assignedBranches()->attach($additionalBranch);

        foreach ([$primaryBranch, $additionalBranch] as $branch) {
            $this->actingAs($admin)->followingRedirects()->delete(route('admin.branches.destroy', $branch))
                ->assertOk()
                ->assertSee('This branch cannot be deleted because it has assigned user accounts.');

            $this->assertModelExists($branch);
        }

        $this->assertEquals($primaryBranch->id, $user->fresh()->branch_id);
        $this->assertTrue($user->assignedBranches()->whereKey($additionalBranch->id)->exists());

        $this->get(route('admin.branches.show', $additionalBranch))->assertOk()
            ->assertSee($user->name)
            ->assertSee('Additional');
    }

    public function test_coverage_links_to_branch_details_and_branch_name_is_rendered_in_confirmation_text(): void
    {
        $admin = User::factory()->admin()->create();
        $area = Area::create(['name' => 'Metro Manila', 'code' => 'NCR']);
        $branch = $area->branches()->create(['name' => "O'Brien Motor Sales", 'code' => 'OBRIEN']);
        Brand::create(['name' => 'HONDA', 'code' => 'HONDA']);

        $this->actingAs($admin)->get(route('admin.areas-branches.index'))->assertOk()
            ->assertSee(route('admin.branches.show', $branch))
            ->assertSee(route('admin.branches.edit', $branch))
            ->assertSee('data-label="Actions"', false)
            ->assertSee('data-branch-delete-url="'.route('admin.branches.destroy', $branch).'"', false)
            ->assertSee('data-branch-name="'.e($branch->name).'"', false)
            ->assertSee('Permanently Delete Branch')
            ->assertSee(route('admin.areas.store'))
            ->assertSee(route('admin.brands.store'))
            ->assertSee(route('admin.branches.store'));

        $this->get(route('admin.branches.show', $branch))->assertOk()
            ->assertSee('data-dialog-open="delete-branch"', false)
            ->assertSee('Permanently Delete Branch')
            ->assertSee('<strong data-delete-branch-name>'.e($branch->name).'</strong>', false)
            ->assertSee('action="'.route('admin.branches.destroy', $branch).'"', false);

        $this->followingRedirects()->delete(route('admin.branches.destroy', $branch))
            ->assertOk()
            ->assertSee('Branch deleted successfully.');

        $this->assertModelMissing($branch);
    }

    public function test_creation_validation_reopens_only_the_submitted_dialog(): void
    {
        $admin = User::factory()->admin()->create();
        Area::create(['name' => 'Metro Manila', 'code' => 'NCR']);
        Brand::create(['name' => 'HONDA', 'code' => 'HONDA']);
        $index = route('admin.areas-branches.index');

        $this->actingAs($admin)->from($index)->post(route('admin.brands.store'), [
            'name' => 'Another Brand',
            'code' => 'honda',
        ])->assertRedirect($index)->assertSessionHasErrorsIn('brandCreation', 'code');

        $response = $this->get($index)->assertOk()
            ->assertSee('The code has already been taken.')
            ->assertSee('value="ANOTHER BRAND"', false);

        $this->assertMatchesRegularExpression('/<dialog\s+id="add-brand"[^>]+data-dialog-auto-open="true"/', $response->getContent());
        $this->assertSame(1, substr_count($response->getContent(), 'data-dialog-auto-open="true"'));
    }

    public function test_data_repair_aligns_stale_primary_branch_areas(): void
    {
        $oldArea = Area::create(['name' => 'Metro Manila', 'code' => 'NCR']);
        $newArea = Area::create(['name' => 'South Luzon', 'code' => 'SL']);
        $branch = $newArea->branches()->create(['name' => 'Honda South', 'code' => 'HON-S']);
        $staleUser = User::factory()->dnd()->create(['area_id' => $oldArea->id, 'branch_id' => $branch->id]);
        $areaUser = User::factory()->dnd()->create(['area_id' => $oldArea->id]);

        $migration = require database_path('migrations/2026_11_26_000010_align_primary_branch_areas.php');
        $migration->up();

        $this->assertEquals($newArea->id, $staleUser->fresh()->area_id);
        $this->assertEquals($oldArea->id, $areaUser->fresh()->area_id);
    }
}
