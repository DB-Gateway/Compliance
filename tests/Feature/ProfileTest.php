<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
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

    public function test_failed_profile_photo_upload_keeps_the_existing_photo(): void
    {
        $path = 'profile-photos/current.png';
        $disk = Storage::fake('public');
        $disk->put($path, 'current photo');
        $failingDisk = Mockery::mock($disk)->makePartial();
        $failingDisk->shouldReceive('putFileAs')->once()->andReturn(false);
        Storage::set('public', $failingDisk);
        $user = User::factory()->dnd()->create(['profile_photo_path' => $path]);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aJz8AAAAASUVORK5CYII=');

        $this->actingAs($user)->from('/profile')->patch('/profile', [
            'name' => $user->name,
            'username' => $user->username,
            'profile_photo' => UploadedFile::fake()->createWithContent('replacement.png', $png),
        ])->assertRedirect('/profile')->assertSessionHasErrors('profile_photo');

        $this->assertSame($path, $user->fresh()->profile_photo_path);
        $disk->assertExists($path);
    }
}
