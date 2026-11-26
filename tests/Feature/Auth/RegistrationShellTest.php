<?php

namespace Tests\Feature\Auth;

use App\Models\Area;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class RegistrationShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_signup_shell_screen_renders_when_enabled(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertSee('Compliance Management System')
            ->assertSee('Create your compliance account')
            ->assertSee('DND (Dealers Network Development)');
    }

    public function test_new_dnd_user_can_register_via_signup_shell(): void
    {
        $area = Area::create([
            'name' => 'Metro Manila',
            'code' => 'NCR',
            'is_active' => true,
        ]);

        $response = $this->post('/register', [
            'name' => 'Maria Santos',
            'username' => 'Maria.Dnd',
            'email' => 'maria.dnd@gateway.ph',
            'system_role' => User::ROLE_DND,
            'area_id' => $area->id,
            'password' => 'SecurePass@2026',
            'password_confirmation' => 'SecurePass@2026',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();

        $this->assertDatabaseHas('users', [
            'name' => 'Maria Santos',
            'username' => 'maria.dnd',
            'email' => 'maria.dnd@gateway.ph',
            'system_role' => User::ROLE_DND,
            'department' => 'Dealers Network Development',
            'area_id' => $area->id,
            'account_status' => User::STATUS_ACTIVE,
            'must_change_password' => false,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user_registered',
            'module' => 'Authentication',
        ]);
    }

    public function test_signup_shell_rejects_system_admin_self_elevation(): void
    {
        $response = $this->post('/register', [
            'name' => 'Unauthorized Admin',
            'username' => 'fakeadmin',
            'system_role' => User::ROLE_SYSTEM_ADMIN,
            'password' => 'SecurePass@2026',
            'password_confirmation' => 'SecurePass@2026',
        ]);

        $response->assertSessionHasErrors('system_role');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['username' => 'fakeadmin']);
    }

    public function test_signup_rolls_back_the_account_if_the_required_audit_write_fails(): void
    {
        AuditLog::creating(static function (): never {
            throw new RuntimeException('Simulated audit write failure');
        });

        $this->post('/register', [
            'name' => 'Audit Rollback',
            'username' => 'audit.rollback',
            'password' => 'SecurePass@2026',
            'password_confirmation' => 'SecurePass@2026',
        ])->assertServerError();

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['username' => 'audit.rollback']);
    }

    public function test_signup_shell_respects_approval_required_business_rule(): void
    {
        config(['compliance.registration.require_approval' => true]);

        $response = $this->post('/register', [
            'name' => 'Pending DND User',
            'username' => 'pending.dnd',
            'password' => 'SecurePass@2026',
            'password_confirmation' => 'SecurePass@2026',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('status');
        $this->assertGuest();

        $this->assertDatabaseHas('users', [
            'username' => 'pending.dnd',
            'system_role' => User::ROLE_DND,
            'account_status' => User::STATUS_INACTIVE,
        ]);
    }

    public function test_signup_shell_returns_404_when_registration_is_disabled(): void
    {
        config(['compliance.registration.enabled' => false]);

        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Blocked User',
            'username' => 'blockeduser',
            'password' => 'SecurePass@2026',
            'password_confirmation' => 'SecurePass@2026',
        ])->assertForbidden();
    }
}
