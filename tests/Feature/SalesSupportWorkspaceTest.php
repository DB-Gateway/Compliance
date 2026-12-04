<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\SalesSupportUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SalesSupportWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_support_signs_in_to_its_own_dashboard_and_account_menus(): void
    {
        $user = User::factory()->create(['system_role' => 'sales_support']);

        $this->post(route('login.store'), ['username' => $user->username, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Sales Support Dashboard')
            ->assertSeeInOrder(['All Activity', 'New LTO Application', 'LTO Renewal', 'Recent Activity'])
            ->assertSee('No LTO activity yet.')
            ->assertDontSee('View LTO Applications')
            ->assertDontSee('View LTO Renewals')
            ->assertSee(route('sales-support.applications.index'))
            ->assertSee(route('sales-support.renewals.index'))
            ->assertSee(route('notifications.index'))
            ->assertSee(route('profile.edit'))
            ->assertDontSee('Dealer Development');

        $this->get(route('dashboard', ['activity' => 'renewals']))
            ->assertOk()
            ->assertSee('No LTO renewals yet.');

        $this->get(route('dashboard', ['activity' => ['invalid']]))
            ->assertOk()
            ->assertSee('No LTO activity yet.');

        $this->get(route('notifications.index'))->assertOk();
        $this->get(route('profile.edit'))->assertOk();
    }

    public function test_application_and_renewal_have_distinct_role_protected_pages(): void
    {
        $applications = route('sales-support.applications.index');
        $renewals = route('sales-support.renewals.index');

        $this->get($applications)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->dnd()->create())->get($renewals)->assertForbidden();

        $salesSupport = User::factory()->create(['system_role' => 'sales_support']);
        $this->actingAs($salesSupport)->get($applications)
            ->assertOk()
            ->assertSee('MAIRDOE account number')
            ->assertDontSee('unsold-unit list');
        $this->get($renewals)
            ->assertOk()
            ->assertSee('unsold-unit list')
            ->assertDontSee('MAIRDOE account number');
        $this->get(route('dnd.dealer-development.index'))->assertForbidden();
        $this->get(route('dealer-network.index'))->assertForbidden();
        $this->get(route('permits-licenses.dealer-compliance.index'))->assertForbidden();

        $temporaryAccount = User::factory()->mustChangePassword()->create(['system_role' => 'sales_support']);
        $this->actingAs($temporaryAccount)->get($renewals)->assertRedirect(route('password.change.show'));

        $inactiveAccount = User::factory()->inactive()->create(['system_role' => 'sales_support']);
        $this->actingAs($inactiveAccount)->get($renewals)->assertRedirect(route('login'));
    }

    public function test_application_draft_validates_persists_and_protects_attachments(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $owner = User::factory()->create(['system_role' => 'sales_support']);
        $url = route('sales-support.applications.save', 'confirmation');
        $this->actingAs($owner)->postJson($url, [])->assertUnprocessable();
        $response = $this->postJson($url, [
            'version' => 0,
            'fields' => ['account-number' => 'ABC-123'],
            'attachments' => [\Illuminate\Http\UploadedFile::fake()->create('proof.pdf', 4, 'application/pdf')],
        ])->assertOk()->assertJsonPath('version', 1);
        $file = $response->json('files.0.url');
        $this->get($file)->assertOk()->assertDownload('proof.pdf');
        $this->get($file.'&preview=1')->assertOk()->assertHeader('Content-Disposition', 'inline; filename=proof.pdf');
        $this->postJson($url, ['version' => 1, 'fields' => ['account-number' => 'UPDATED']])
            ->assertOk()->assertJsonPath('files.0.name', 'proof.pdf');
        $this->postJson($url, ['version' => 1, 'fields' => ['account-number' => 'STALE']])->assertConflict();
        $this->get(route('sales-support.applications.index'))->assertSee('UPDATED');
        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']))->get($file)->assertNotFound();
        $this->actingAs(User::factory()->dnd()->create())->postJson($url)->assertForbidden();
    }

    public function test_showroom_saves_multiple_images_and_rejects_documents(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']));
        $url = route('sales-support.applications.save', 'showroom');
        $files = \Illuminate\Http\UploadedFile::fake();
        $this->postJson($url, ['version' => 0, 'attachments' => [$files->create('bad.pdf', 4, 'application/pdf')]])
            ->assertUnprocessable();
        $this->postJson($url, ['version' => 0, 'attachments' => [
            $files->create('left.jpg', 4, 'image/jpeg'), $files->create('right.jpg', 4, 'image/jpeg'),
        ]])->assertOk()->assertJsonCount(2, 'files');
    }

    public function test_feature_flag_hides_and_blocks_lto_workspace(): void
    {
        config(['compliance.features.sales_support' => false]);
        $salesSupport = User::factory()->create(['system_role' => 'sales_support']);

        $this->actingAs($salesSupport)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Sales Support Dashboard')
            ->assertDontSee('Recent Activity')
            ->assertDontSee(route('sales-support.applications.index'));
        $this->get(route('sales-support.applications.index'))->assertNotFound();
        $this->get(route('profile.edit'))->assertOk();
    }

    public function test_administrator_can_provision_a_sales_support_user(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.users.index'))->assertSee('Sales Support');

        $this->post(route('admin.users.store'), [
            'name' => 'Sales Support Staff',
            'username' => 'sales-staff',
            'system_role' => 'sales_support',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('users', [
            'username' => 'sales-staff',
            'system_role' => 'sales_support',
            'department' => 'Sales Support',
            'must_change_password' => true,
        ]);
    }

    public function test_bootstrap_account_retains_its_password_when_reseeded(): void
    {
        config([
            'auth.admin_bootstrap_password' => 'admin-test-password',
            'auth.permits_licenses_bootstrap_password' => null,
            'auth.bir_bootstrap_password' => null,
            'auth.sales_support_bootstrap_password' => 'initial-test-password',
        ]);
        $this->seed();

        config(['auth.sales_support_bootstrap_password' => 'different-test-password']);
        $this->seed(SalesSupportUserSeeder::class);

        $user = User::where('username', 'sales-support')->sole();
        $this->assertSame('sales_support', $user->system_role);
        $this->assertTrue($user->must_change_password);
        $this->assertTrue(Hash::check('initial-test-password', $user->password));
    }
}
