<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->dnd()->create();

        $this->actingAs($user)
            ->get('/profile')
            ->assertOk()
            ->assertSee('My Profile')
            ->assertSee('DND (Dealers Network Development)');
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->dnd()->create();

        $response = $this->actingAs($user)->patch('/profile', [
            'name' => 'Updated DND User',
            'username' => 'updated.dnd',
        ]);

        $response->assertSessionHasNoErrors()->assertRedirect('/profile');

        $user->refresh();
        $this->assertSame('Updated DND User', $user->name);
        $this->assertSame('updated.dnd', $user->username);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->dnd()->create();

        $response = $this->actingAs($user)->delete('/profile', [
            'password' => 'password',
        ]);

        $response->assertSessionHasNoErrors()->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }
}
