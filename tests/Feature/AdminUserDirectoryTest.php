<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUserDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_directory_combines_filters_and_preserves_them_across_pages(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $matching = User::factory()->permitsLicenses()->suspended()->count(13)->create([
            'name' => 'North Officer',
            'created_at' => '2026-05-31 16:00:00',
        ]);
        User::factory()->permitsLicenses()->create(['name' => 'North Officer', 'created_at' => '2026-06-10']);
        User::factory()->dnd()->suspended()->create(['name' => 'North Officer', 'created_at' => '2026-06-10']);
        User::factory()->permitsLicenses()->suspended()->create(['name' => 'South Officer', 'created_at' => '2026-06-10']);
        User::factory()->permitsLicenses()->suspended()->create(['name' => 'North Officer', 'created_at' => '2026-06-30 16:00:00']);

        $filters = [
            'search' => 'North',
            'month' => '2026-06',
            'role' => User::ROLE_PERMITS_LICENSES,
            'status' => User::STATUS_SUSPENDED,
        ];

        $first = $this->get(route('admin.users.index', $filters))->assertOk()->viewData('users');
        $this->assertSame(13, $first->total());
        $this->assertSame($matching->slice(1)->reverse()->pluck('id')->all(), $first->pluck('id')->all());

        $second = $this->get($first->nextPageUrl())->assertOk();
        $this->assertSame([$matching->first()->id], $second->viewData('users')->pluck('id')->all());
        $this->assertSame($filters + ['page' => 2], $second->viewData('directoryQuery'));
    }

    public function test_search_matches_each_supported_field_and_returns_no_results_for_unknown_text(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $user = User::factory()->bir()->create([
            'name' => 'Aliza Reyes',
            'username' => 'compliance.officer',
            'department' => 'Regional Finance',
        ]);

        foreach (['Aliza', 'compliance.officer', 'Regional Finance', 'BIR Team'] as $search) {
            $this->get(route('admin.users.index', ['search' => $search]))
                ->assertOk()
                ->assertViewHas('users', fn ($users) => $users->pluck('id')->all() === [$user->id]);
        }

        $this->get(route('admin.users.index', ['search' => 'no matching account']))
            ->assertOk()
            ->assertViewHas('users', fn ($users) => $users->total() === 0);
    }

    public function test_malformed_filters_are_ignored(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        User::factory()->dnd()->inactive()->create();

        $this->get(route('admin.users.index', [
            'search' => ['bad input'],
            'month' => '2026-13',
            'role' => ['bad input'],
            'status' => 'bad input',
            'page' => 'bad input',
        ]))
            ->assertOk()
            ->assertViewHas('filters', [])
            ->assertViewHas('directoryQuery', [])
            ->assertViewHas('users', fn ($users) => $users->total() === 2);
    }

    public function test_status_cards_count_users_across_statuses_with_the_other_filters_applied(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        User::factory()->dnd()->create(['name' => 'North Officer']);
        User::factory()->dnd()->suspended()->create(['name' => 'North Backup']);
        User::factory()->dnd()->inactive()->create(['name' => 'South Officer']);
        User::factory()->bir()->create(['name' => 'North Finance']);
        $scope = ['search' => 'North', 'role' => User::ROLE_DND];

        $this->get(route('admin.users.index', $scope + ['status' => User::STATUS_SUSPENDED]))
            ->assertOk()
            ->assertViewHas('statusCounts', fn ($counts) => $counts->sum() === 2
                && (int) $counts->get(User::STATUS_ACTIVE) === 1
                && (int) $counts->get(User::STATUS_SUSPENDED) === 1
                && ! $counts->has(User::STATUS_INACTIVE))
            ->assertSee('aria-label="Account status summary"', false)
            ->assertSee(route('admin.users.index', $scope + ['status' => User::STATUS_ACTIVE]))
            ->assertViewHas('users', fn ($users) => $users->total() === 1);
    }

    public function test_catalog_lists_all_roles_with_totals_matching_the_exact_role_filter(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        User::factory()->dnd()->create();
        User::factory()->dnd()->inactive()->create();
        User::factory()->dnd()->suspended()->create();
        User::factory()->bir()->suspended()->create();
        User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);

        $counts = [
            User::ROLE_SYSTEM_ADMIN => 1,
            User::ROLE_DND => 3,
            User::ROLE_PERMITS_LICENSES => 0,
            User::ROLE_BIR => 1,
            User::ROLE_SALES_SUPPORT => 1,
            User::ROLE_INVENTORY => 0,
        ];
        $roles = collect($this->get(route('admin.roles.index'))->assertOk()
            ->assertSee('aria-label="Role assignment summary"', false)
            ->assertSeeInOrder(['Built-in roles', 'Roles in use', 'Roles without users'])
            ->viewData('roles'));

        $this->assertSame(User::ROLES, $roles->pluck('name', 'key')->all());
        $this->assertSame($counts, $roles->pluck('user_count', 'key')->all());

        foreach ($counts as $role => $count) {
            $filtered = $this->get(route('admin.users.index', ['role' => $role]))->assertOk()->viewData('users');
            $this->assertSame($count, $filtered->total());
            $this->assertTrue($filtered->every(fn (User $user) => $user->system_role === $role));
        }
    }

    public function test_catalog_reflects_feature_gates_without_hiding_built_in_roles(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        config()->set(['compliance.features.permits_licenses' => true, 'compliance.features.sales_support' => true]);

        $roles = collect($this->get(route('admin.roles.index'))->assertOk()->viewData('roles'))->keyBy('key');
        $this->assertContains('Permits & Licenses', $roles[User::ROLE_SYSTEM_ADMIN]['workspaces']);
        $this->assertContains('Company Documents', $roles[User::ROLE_DND]['workspaces']);
        $this->assertContains('Permits & Licenses', $roles[User::ROLE_PERMITS_LICENSES]['workspaces']);
        $this->assertContains('Supporting Documents', $roles[User::ROLE_BIR]['workspaces']);
        $this->assertContains('LTO Application', $roles[User::ROLE_SALES_SUPPORT]['workspaces']);
        $this->assertContains('Save draft application requirements and supporting files', $roles[User::ROLE_SALES_SUPPORT]['permissions']);
        $this->assertNotContains('LTO Application', $roles[User::ROLE_SYSTEM_ADMIN]['workspaces']);

        config()->set(['compliance.features.permits_licenses' => false, 'compliance.features.sales_support' => false]);

        $roles = collect($this->get(route('admin.roles.index'))->assertOk()->viewData('roles'))->keyBy('key');
        $this->assertSame(array_keys(User::ROLES), $roles->keys()->all());
        $this->assertNotContains('Permits & Licenses', $roles[User::ROLE_SYSTEM_ADMIN]['workspaces']);
        $this->assertNotContains('Company Documents', $roles[User::ROLE_DND]['workspaces']);
        $this->assertNotContains('Permits & Licenses', $roles[User::ROLE_PERMITS_LICENSES]['workspaces']);
        $this->assertContains('Supporting Documents', $roles[User::ROLE_BIR]['workspaces']);
        $this->assertContains('Sales Support Dashboard', $roles[User::ROLE_SALES_SUPPORT]['workspaces']);
        $this->assertNotContains('LTO Application', $roles[User::ROLE_SALES_SUPPORT]['workspaces']);
        $this->assertNotContains('Save draft application requirements and supporting files', $roles[User::ROLE_SALES_SUPPORT]['permissions']);
    }
}
