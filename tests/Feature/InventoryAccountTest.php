<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\InventoryUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class InventoryAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_inventory_user_signs_in_to_its_own_dashboard_and_account_menus(): void
    {
        $user = User::factory()->inventory()->create();

        $this->post(route('login.store'), ['username' => $user->username, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Inventory Dashboard')
            ->assertDontSee('aria-label="All Tasks"', false)
            ->assertSeeInOrder(['Pending Tasks', 'Completed Tasks', 'Shared Renewal Queue'])
            ->assertSee('No renewal unsold-unit tasks yet.')
            ->assertSee('<span>Unsold Units</span>', false)
            ->assertSee(route('inventory.tasks.index'))
            ->assertSee(route('notifications.index'))
            ->assertSee(route('profile.edit'))
            ->assertDontSee('Dealer Development')
            ->assertDontSee('LTO Accreditation');

        $this->get(route('dashboard', ['status' => 'pending']))
            ->assertOk()
            ->assertSee('No pending renewal tasks.');

        $this->get(route('dashboard', ['status' => ['invalid']]))
            ->assertOk()
            ->assertSee('No renewal unsold-unit tasks yet.');

        $this->get(route('notifications.index'))->assertOk();
        $this->get(route('profile.edit'))->assertOk();
    }

    public function test_inventory_workspace_is_role_protected_and_isolated(): void
    {
        $tasksUrl = route('inventory.tasks.index');

        $this->get($tasksUrl)->assertRedirect(route('login'));

        foreach ([
            User::factory()->dnd()->create(),
            User::factory()->permitsLicenses()->create(),
            User::factory()->bir()->create(),
            User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]),
            User::factory()->admin()->create(),
        ] as $otherUser) {
            $this->actingAs($otherUser)->get($tasksUrl)->assertForbidden();
        }

        $inventory = User::factory()->inventory()->create();
        $this->actingAs($inventory)->get($tasksUrl)
            ->assertOk()
            ->assertSee('<h1 class="gateway-topbar-title">Unsold Units</h1>', false)
            ->assertSee('Shared Renewal Tasks')
            ->assertSee('No renewal unsold-unit tasks yet.');

        $this->get(route('dnd.dealer-development.index'))->assertForbidden();
        $this->get(route('dealer-network.index'))->assertForbidden();
        $this->get(route('permits-licenses.dealer-compliance.index'))->assertForbidden();
        $this->get(route('bir.supporting-documents.index'))->assertForbidden();
        $this->get(route('sales-support.applications.index'))->assertForbidden();
        $this->get(route('sales-support.renewals.index'))->assertForbidden();
        $this->get(route('admin.users.index'))->assertForbidden();

        $temporaryAccount = User::factory()->inventory()->mustChangePassword()->create();
        $this->actingAs($temporaryAccount)->get($tasksUrl)->assertRedirect(route('password.change.show'));

        $inactiveAccount = User::factory()->inventory()->inactive()->create();
        $this->actingAs($inactiveAccount)->get($tasksUrl)->assertRedirect(route('login'));
    }

    public function test_feature_flag_hides_and_blocks_inventory_workspace(): void
    {
        config(['compliance.features.inventory' => false]);
        $inventory = User::factory()->inventory()->create();

        $this->actingAs($inventory)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Inventory Dashboard')
            ->assertSee('Inventory workspace unavailable')
            ->assertDontSee('Shared Renewal Queue')
            ->assertDontSee(route('inventory.tasks.index'));

        $this->get(route('inventory.tasks.index'))->assertNotFound();
        $this->get(route('profile.edit'))->assertOk();
    }

    public function test_administrator_can_provision_an_inventory_user(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.users.index'))->assertSee('Inventory');

        $this->post(route('admin.users.store'), [
            'name' => 'Inventory Staff',
            'username' => 'inventory-staff',
            'system_role' => User::ROLE_INVENTORY,
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('users', [
            'username' => 'inventory-staff',
            'system_role' => User::ROLE_INVENTORY,
            'department' => 'Inventory Division',
            'must_change_password' => true,
        ]);
    }

    public function test_bootstrap_account_retains_its_password_when_reseeded(): void
    {
        config([
            'auth.admin_bootstrap_password' => 'admin-test-password',
            'auth.permits_licenses_bootstrap_password' => null,
            'auth.bir_bootstrap_password' => null,
            'auth.sales_support_bootstrap_password' => null,
            'auth.inventory_bootstrap_password' => 'initial-inventory-password',
        ]);
        $this->seed();

        config(['auth.inventory_bootstrap_password' => 'different-inventory-password']);
        $this->seed(InventoryUserSeeder::class);

        $user = User::where('username', 'inventory')->sole();
        $this->assertSame(User::ROLE_INVENTORY, $user->system_role);
        $this->assertSame('Inventory Division', $user->department);
        $this->assertTrue($user->must_change_password);
        $this->assertTrue(Hash::check('initial-inventory-password', $user->password));
    }
}
