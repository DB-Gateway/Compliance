<?php

namespace Tests\Feature;

use App\Models\BrowserPushSubscription;
use App\Models\User;
use App\Services\BrowserPush;
use App\Services\Dnd\DndFileRequestInbox;
use GuzzleHttp\Psr7\Request;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\WebPush;
use Tests\TestCase;

class BrowserPushTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['browser-push' => ['subject' => 'mailto:gateway@example.test', 'publicKey' => 'test', 'privateKey' => 'test']]);
    }

    private function subscription(string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc'): array
    {
        return [
            'enabled' => true,
            'endpoint' => $endpoint,
            'keys' => ['p256dh' => 'B'.str_repeat('a', 86), 'auth' => str_repeat('b', 22)],
        ];
    }

    public function test_opt_in_is_account_scoped_and_logout_detaches_only_that_device(): void
    {
        $user = User::factory()->dnd()->create();
        $other = User::factory()->dnd()->create();

        $this->putJson(route('notifications.desktop'), $this->subscription())->assertUnauthorized();
        $this->actingAs($user)->putJson(route('notifications.desktop'), $this->subscription('https://fcm.googleapis.com.evil.test/abc'))
            ->assertUnprocessable();
        $this->putJson(route('notifications.desktop'), $this->subscription())->assertOk()->assertJsonPath('enabled', true);
        $device = BrowserPushSubscription::sole();
        $this->assertEquals($user->id, $device->user_id);
        $this->assertStringNotContainsString('googleapis', $device->getRawOriginal('subscription'));
        $this->assertNull($other->fresh()->desktop_notifications);

        $this->post(route('logout'))->assertRedirect();
        $this->assertDatabaseCount('browser_push_subscriptions', 0);
        $this->assertTrue((bool) $user->fresh()->desktop_notifications);
        $this->actingAs($user)->putJson(route('notifications.desktop'), $this->subscription() + ['resume' => true])->assertOk();
        $this->putJson(route('notifications.desktop'), ['enabled' => false])->assertOk();
        $this->assertDatabaseCount('browser_push_subscriptions', 0);
        $this->putJson(route('notifications.desktop'), $this->subscription() + ['resume' => true])->assertConflict();
    }

    public function test_dispatch_sends_only_new_unread_notifications_and_deduplicates_delivery(): void
    {
        $user = User::factory()->dnd()->create();
        $other = User::factory()->dnd()->create();
        $this->actingAs($user)->putJson(route('notifications.desktop'), $this->subscription())->assertOk();
        $this->travel(2)->minutes();
        foreach ([[$user, false], [$user, true], [$other, false]] as [$recipient, $read]) {
            $recipient->notifications()->create([
                'id' => (string) Str::uuid(), 'type' => 'test_notification',
                'data' => ['title' => 'Private dealer update'],
                'read_at' => $read ? now() : null,
            ]);
        }

        $client = \Mockery::mock(WebPush::class);
        $client->shouldReceive('setReuseVAPIDHeaders')->once()->with(true)->ordered()->andReturnSelf();
        $client->shouldReceive('sendOneNotification')->once()->withArgs(fn ($subscription, $payload) => $payload === '{}')
            ->ordered()->andReturn(new MessageSentReport(new Request('POST', $this->subscription()['endpoint']), null, true));
        $client->shouldReceive('setReuseVAPIDHeaders')->once()->with(true)->ordered()->andReturnSelf();
        $service = app(BrowserPush::class);
        $inbox = app(DndFileRequestInbox::class);

        $this->assertSame(1, $service->dispatch($inbox, $client));
        $this->assertSame(0, $service->dispatch($inbox, $client));
    }
}
