<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_delivering_mailers_do_not_create_reset_tokens(): void
    {
        Notification::fake();
        $user = User::factory()->dnd()->create();

        foreach (['log', 'array', 'failover'] as $mailer) {
            config(['mail.default' => $mailer]);
            $this->from(route('password.request'))->post(route('password.email'), ['username' => $user->username])
                ->assertRedirect(route('password.request'))
                ->assertSessionHasErrors(['username' => 'Email password recovery is unavailable. Contact your administrator.'])
                ->assertSessionMissing('status');
        }

        Notification::assertNothingSent();
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_a_verified_recovery_link_can_replace_a_legacy_temporary_password(): void
    {
        config(['mail.default' => 'smtp']);
        Notification::fake();
        $user = User::factory()->dnd()->mustChangePassword()->create(['imported_default_password' => true]);

        $this->from(route('password.request'))->post(route('password.email'), ['username' => $user->username])
            ->assertRedirect(route('password.request'))->assertSessionHas('status');

        $notification = Notification::sent($user, ResetPassword::class)->sole();
        $this->post(route('password.store'), [
            'username' => $user->username,
            'token' => $notification->token,
            'password' => 'NewRecoveryPassword!',
            'password_confirmation' => 'NewRecoveryPassword!',
        ])->assertRedirect(route('login'))->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertTrue(Hash::check('NewRecoveryPassword!', $user->password));
        $this->assertFalse($user->must_change_password);
        $this->assertFalse($user->imported_default_password);
        $this->assertFalse(Password::tokenExists($user, $notification->token));
    }

    public function test_suspended_user_cannot_use_an_outstanding_password_reset_link(): void
    {
        $user = User::factory()->dnd()->suspended()->create();
        $token = Password::createToken($user);

        $this->post(route('password.store'), [
            'username' => $user->username,
            'token' => $token,
            'password' => 'NewRecoveryPassword!',
            'password_confirmation' => 'NewRecoveryPassword!',
        ])->assertSessionHasErrors('username');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }
}
