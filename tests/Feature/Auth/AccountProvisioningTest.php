<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_is_unavailable(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'New User',
            'username' => 'new.user',
            'password' => 'ExamplePassword123',
            'password_confirmation' => 'ExamplePassword123',
        ])->assertNotFound();

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_guests_and_dnd_users_cannot_create_or_import_accounts(): void
    {
        $routes = ['admin.users.store', 'admin.users.import'];
        foreach ($routes as $route) {
            $this->post(route($route))->assertRedirect(route('login'));
        }

        $this->actingAs(User::factory()->dnd()->create());
        foreach ($routes as $route) {
            $this->post(route($route))->assertForbidden();
        }

        $this->actingAs(User::factory()->permitsLicenses()->create());
        foreach ($routes as $route) {
            $this->post(route($route))->assertForbidden();
        }

        $this->assertDatabaseCount('users', 2);
    }
}
