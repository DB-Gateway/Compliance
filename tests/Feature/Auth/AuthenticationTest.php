<?php

namespace Tests\Feature\Auth;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('debugAutoFillContainer');
    }

    public function test_local_demo_picker_shows_only_account_names_and_types_in_order(): void
    {
        $this->app->instance('env', 'local');
        config([
            'compliance.demo_accounts.enabled' => true,
            'auth.admin_bootstrap_password' => 'password',
            'auth.dnd_bootstrap_password' => 'password',
            'auth.bir_bootstrap_password' => 'password',
        ]);

        User::factory()->admin()->create(['username' => 'admin', 'name' => 'Admin Demo']);
        User::factory()->bir()->create(['username' => 'bir', 'name' => 'BIR Demo']);
        User::factory()->dnd()->create(['username' => 'dnd', 'name' => 'DND Demo']);

        $response = $this->get('/login')->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $buttons = $xpath->query('//*[@id="debugAutoFillContainer"]//button');

        $this->assertSame(['dnd', 'bir', 'admin'], array_map(
            fn ($button) => $button->getAttribute('data-debug-username'),
            iterator_to_array($buttons),
        ));
        $this->assertSame([
            'DND Demo DND (Dealers Network Development)',
            'BIR Demo BIR Team',
            'Admin Demo System Administrator',
        ], array_map(
            fn ($button) => preg_replace('/\s+/', ' ', trim($button->textContent)),
            iterator_to_array($buttons),
        ));
    }

    public function test_dnd_user_can_authenticate_and_lands_on_dashboard(): void
    {
        $user = User::factory()->dnd()->create();

        $response = $this->post('/login', [
            'username' => $user->username,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_system_admin_authenticates_and_lands_on_admin_dashboard(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->post('/login', [
            'username' => $admin->username,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($admin);
        $response->assertRedirect(route('admin.dashboard', absolute: false));
    }

    public function test_login_with_temporary_password_redirects_to_change_password(): void
    {
        $admin = User::factory()->admin()->mustChangePassword()->create();

        $this->post('/login', [
            'username' => $admin->username,
            'password' => 'password',
        ])->assertRedirect(route('password.change.show'));
    }

    public function test_users_cannot_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->dnd()->create();

        $this->post('/login', [
            'username' => $user->username,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->dnd()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect(route('login'));
    }

    public function test_repeated_logout_with_an_old_token_returns_to_login_once_signed_out(): void
    {
        // Laravel skips CSRF checks in the testing environment.
        $this->app->instance('env', 'local');
        $user = User::factory()->permitsLicenses()->create();
        $this->actingAs($user)->withSession(['_token' => 'first-token'])
            ->post(route('logout'), ['_token' => 'first-token'])->assertRedirect(route('login'));

        $this->post(route('logout'), ['_token' => 'first-token'])
            ->assertStatus(303)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame(1, AuditLog::where('action', 'user_logged_out')->count());
    }

    public function test_stale_logout_cannot_sign_out_the_new_account_in_either_direction(): void
    {
        $this->app->instance('env', 'local');
        $dnd = User::factory()->dnd()->create();
        $permits = User::factory()->permitsLicenses()->create();
        foreach ([[$dnd, $permits], [$permits, $dnd]] as [$previous, $current]) {
            $this->actingAs($previous)->withSession(['_token' => 'old-token'])
                ->post(route('logout'), ['_token' => 'old-token'])->assertRedirect(route('login'));
            $this->post(route('login.store'), [
                '_token' => session()->token(), 'username' => $current->username, 'password' => 'password',
            ])->assertRedirect(route('dashboard'));

            $this->post(route('logout'), ['_token' => 'old-token'])
                ->assertStatus(303)->assertRedirect(route('dashboard'))->assertSessionHas('logout_notice');
            $this->assertAuthenticatedAs($current);
            $this->get(route('dashboard'))->assertOk()->assertSee('You are still signed in');
            $this->post(route('logout'), ['_token' => session()->token()])->assertRedirect(route('login'));
            $this->assertGuest();
        }
    }

    public function test_expired_session_recovery_is_limited_to_browser_auth_forms(): void
    {
        $this->app->instance('env', 'local');
        $this->post(route('login.store'), ['_token' => 'stale'])
            ->assertStatus(303)->assertRedirect(route('login'))->assertSessionHasErrors('username');
        $user = User::factory()->dnd()->create();
        $this->actingAs($user)->postJson(route('logout'), ['_token' => 'stale'])->assertStatus(419);
        $this->post(route('dnd.dealer-development.store'), ['_token' => 'stale'])->assertStatus(419);
        $this->assertAuthenticatedAs($user);
    }

    public function test_logout_invalidates_the_session_when_the_audit_write_fails(): void
    {
        Exceptions::fake();
        $failure = new \RuntimeException('Audit storage unavailable');
        $this->mock(AuditLogger::class)->shouldReceive('record')->once()->andThrow($failure);
        $user = User::factory()->dnd()->create();

        $response = $this->actingAs($user)->withSession(['private_session_marker' => true])->post('/logout');

        $this->assertGuest();
        $response->assertRedirect(route('login'))->assertSessionMissing('private_session_marker');
        Exceptions::assertReported(fn (\RuntimeException $error) => $error === $failure);
    }

    public function test_legacy_import_password_is_unusable_for_login_and_existing_sessions(): void
    {
        $user = User::factory()->dnd()->mustChangePassword()->create(['imported_default_password' => true]);

        $this->from(route('login'))->post(route('login.store'), ['username' => $user->username, 'password' => 'password'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['username' => 'Your temporary password needs to be replaced. Use Forgot Password or contact your administrator.']);
        $this->assertGuest();

        $this->actingAs($user)->get(route('password.change.show'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_inactive_sessions_cannot_access_password_changes(): void
    {
        $user = User::factory()->dnd()->inactive()->create();
        $payload = ['current_password' => 'password', 'password' => 'MyNewPassword!', 'password_confirmation' => 'MyNewPassword!'];

        $this->actingAs($user)->put(route('password.change.update'), $payload)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->actingAs($user)->put(route('password.update'), $payload)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_forced_password_reuse_rejection_does_not_flash_passwords(): void
    {
        $user = User::factory()->dnd()->mustChangePassword()->create();

        $this->actingAs($user)->from(route('password.change.show'))->put(route('password.change.update'), [
            'current_password' => 'password', 'password' => 'password', 'password_confirmation' => 'password',
        ])->assertRedirect(route('password.change.show'))
            ->assertSessionHasErrors('password')
            ->assertSessionMissing('_old_input.current_password')
            ->assertSessionMissing('_old_input.password');

        $this->assertTrue($user->fresh()->must_change_password);
    }
}
