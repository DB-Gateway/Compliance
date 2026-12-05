<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UsersAndRolesInterfaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_navigation_is_selected_on_the_directory_catalog_and_account_pages(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->dnd()->create();
        $this->actingAs($admin);

        foreach ([route('admin.users.index'), route('admin.roles.index'), route('admin.users.show', $user), route('admin.users.edit', $user)] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('class="gateway-menu-link is-active" href="'.route('admin.users.index').'"', false)
                ->assertSee('Users &amp; Roles', false);
        }
    }

    public function test_directory_offers_exact_role_and_status_filters_and_a_clear_action_for_no_matches(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.users.index', ['role' => User::ROLE_DND, 'status' => User::STATUS_SUSPENDED]))
            ->assertOk()
            ->assertSee('name="role"', false)
            ->assertSee('name="status"', false)
            ->assertSee('Clear filters');
    }

    public function test_role_catalog_links_to_the_exact_role_filter(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.roles.index'))
            ->assertOk()
            ->assertSee('Effective Workspaces')
            ->assertSee('View users')
            ->assertSee(route('admin.users.index', ['role' => User::ROLE_DND]));
    }

    public function test_account_actions_offer_confirmation_and_preserve_the_directory_query(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->dnd()->create(['name' => 'DND Operator']);
        $query = ['role' => User::ROLE_DND, 'status' => User::STATUS_ACTIVE];
        $this->actingAs($admin);

        $this->get(route('admin.users.index', $query))
            ->assertOk()
            ->assertSee('Suspend DND Operator')
            ->assertSee('Deactivate DND Operator')
            ->assertDontSee('Delete DND Operator')
            ->assertSee(route('admin.users.edit', ['user' => $user] + $query));

        $this->get(route('admin.users.edit', ['user' => $user] + $query))
            ->assertOk()
            ->assertSee(route('admin.users.index', $query))
            ->assertSee('name="expected_system_role"', false)
            ->assertSee('name="expected_account_status"', false)
            ->assertSee('Confirm Role Change');
    }

    public function test_status_actions_match_the_current_state_and_exclude_the_current_admin(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Signed-in Admin']);
        User::factory()->dnd()->create(['name' => 'Suspended User', 'account_status' => User::STATUS_SUSPENDED]);
        User::factory()->dnd()->create(['name' => 'Inactive User', 'account_status' => User::STATUS_INACTIVE]);

        $this->actingAs($admin)->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee(['Deactivate Suspended User', 'Reactivate Suspended User', 'Reactivate Inactive User'])
            ->assertDontSee(['Suspend Suspended User', 'Suspend Inactive User', 'Deactivate Inactive User',
                'Suspend Signed-in Admin', 'Deactivate Signed-in Admin', 'Reset password for Signed-in Admin']);
    }

    public function test_success_uses_one_toast_and_credentials_remain_in_a_separate_panel(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->withSession([
            'success' => 'Account created.',
            'temporary_credentials' => ['name' => 'Created User', 'username' => 'created-user', 'password' => 'TestCredential!'],
        ])->get(route('admin.users.index'));

        $response->assertOk()
            ->assertSee('id="users-success-toast"', false)
            ->assertSee(['Temporary Credentials', 'TestCredential!']);
        $this->assertSame(1, substr_count($response->getContent(), 'Account created.'));
    }
}
