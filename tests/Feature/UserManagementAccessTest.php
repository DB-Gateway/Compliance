<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserManagementAccessTest extends TestCase
{
    use RefreshDatabase;

    public static function departmentalRoles(): array
    {
        return array_map(fn ($role) => [$role], array_diff(array_keys(User::ROLES), [User::ROLE_SYSTEM_ADMIN]));
    }

    #[DataProvider('departmentalRoles')]
    public function test_departmental_accounts_cannot_use_admin_directory_or_actions(string $role): void
    {
        $user = User::factory()->create(['system_role' => $role]);
        $this->actingAs($user);

        foreach (['index', 'import-template', 'export-credentials'] as $action) {
            $this->get(route('admin.users.'.$action))->assertForbidden();
        }
        $this->get(route('admin.roles.index'))->assertForbidden();
        foreach (['edit', 'show'] as $action) {
            $this->get(route('admin.users.'.$action, $user))->assertForbidden();
        }
        $this->post(route('admin.users.store'))->assertForbidden();
        $this->post(route('admin.users.import'))->assertForbidden();
        $this->put(route('admin.users.update', $user))->assertForbidden();
        $this->patch('/admin/users/'.$user->id.'/status')->assertForbidden();
        $this->post(route('admin.users.reset-password', $user))->assertForbidden();
    }
}
