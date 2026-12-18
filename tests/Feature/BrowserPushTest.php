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

    public function test_paused_request_does_not_trigger_push_but_expiry_notification_does(): void
    {
        config(['compliance.features.permits_licenses' => true, 'compliance.features.dnd_document_notifications' => true, 'compliance.features.dealer_operational_status' => true]);
        $recipient = User::factory()->bir()->create();
        $this->actingAs($recipient)->putJson(route('notifications.desktop'), $this->subscription())->assertOk();
        $company = \App\Models\Company::create(['legal_name' => 'Push Company', 'legal_address' => 'Manila']);
        $site = \App\Models\Site::create(['reference_code' => 'PUSH-001', 'company_id' => $company->id, 'operating_name' => 'Push Dealer', 'origin_type' => \App\Models\Site::ORIGIN_DND_PROPOSAL]);
        $site->dealer_operational_status = \App\Models\Site::DEALER_STATUS_CLOSED;
        $site->save();
        $dealer = \App\Models\DealerApplication::create(['reference_code' => 'PUSH-DD-001', 'site_id' => $site->id]);
        $this->travel(2)->minutes();
        $recipient->notifications()->create(['id' => (string) Str::uuid(), 'type' => DndFileRequestInbox::TYPE, 'data' => ['dealer_application_id' => $dealer->id]]);
        $client = \Mockery::mock(WebPush::class);
        $client->shouldReceive('setReuseVAPIDHeaders')->twice()->with(true)->andReturnSelf();
        $client->shouldReceive('sendOneNotification')->once()->andReturn(new MessageSentReport(new Request('POST', $this->subscription()['endpoint']), null, true));
        $service = app(BrowserPush::class);

        $this->assertSame(0, $service->dispatch(app(DndFileRequestInbox::class), $client));
        $recipient->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'dnd_lease_expiry', 'data' => ['dealer_application_id' => $dealer->id]]);
        $this->assertSame(1, $service->dispatch(app(DndFileRequestInbox::class), $client));
    }

    public function test_request_reconciliation_and_push_work_before_status_migration_when_gate_is_off(): void
    {
        config(['compliance.features.permits_licenses' => true, 'compliance.features.dnd_document_notifications' => true, 'compliance.features.dealer_operational_status' => false]);
        \Illuminate\Support\Facades\Schema::table('sites', fn ($table) => $table->dropColumn('dealer_operational_status'));
        $company = \App\Models\Company::create(['legal_name' => 'Legacy Push Company', 'legal_address' => 'Manila']);
        $site = \App\Models\Site::create(['reference_code' => 'LEGACY-PUSH-001', 'company_id' => $company->id, 'operating_name' => 'Legacy Dealer', 'origin_type' => \App\Models\Site::ORIGIN_DND_PROPOSAL]);
        $file = \App\Models\SiteFile::create(['site_id' => $site->id, 'context' => 'test', 'original_file_name' => 'test.pdf', 'file_path' => 'test.pdf']);
        \App\Models\DealerApplication::create(['reference_code' => 'LEGACY-DD-001', 'site_id' => $site->id, 'bp_file_id' => $file->id, 'bp_status' => 'approved', 'noa_file_id' => $file->id, 'noa_status' => 'signed_and_notarized']);
        $recipient = User::factory()->bir()->create();
        $this->actingAs($recipient)->putJson(route('notifications.desktop'), $this->subscription())->assertOk();
        $this->travel(2)->minutes();
        $recipient->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'dnd_lease_expiry', 'data' => ['title' => 'Lease']]);
        app(DndFileRequestInbox::class)->reconcileAll();
        $client = \Mockery::mock(WebPush::class);
        $client->shouldReceive('setReuseVAPIDHeaders')->once()->with(true)->andReturnSelf();
        $client->shouldReceive('sendOneNotification')->once()->andReturn(new MessageSentReport(new Request('POST', $this->subscription()['endpoint']), null, true));
        $this->assertSame(1, app(BrowserPush::class)->dispatch(app(DndFileRequestInbox::class), $client));
    }

    public function test_closed_dealer_inventory_request_push_is_paused_but_received_update_is_not(): void
    {
        config(['compliance.features.dealer_operational_status' => true]);
        $recipient = User::factory()->inventory()->create();
        $this->actingAs($recipient)->putJson(route('notifications.desktop'), $this->subscription())->assertOk();
        $company = \App\Models\Company::create(['legal_name' => 'Inventory Push Company', 'legal_address' => 'Manila']);
        $site = \App\Models\Site::create(['reference_code' => 'PUSH-INV-001', 'company_id' => $company->id,
            'operating_name' => 'Inventory Dealer', 'origin_type' => \App\Models\Site::ORIGIN_EXISTING_OPERATING]);
        $site->dealer_operational_status = \App\Models\Site::DEALER_STATUS_CLOSED;
        $site->save();
        $this->travel(2)->minutes();
        $recipient->notifications()->create(['id' => (string) Str::uuid(), 'type' => \App\Notifications\LtoInventoryNotification::class,
            'data' => ['site_id' => $site->id, 'request_response' => false]]);
        $client = \Mockery::mock(WebPush::class);
        $client->shouldReceive('setReuseVAPIDHeaders')->twice()->with(true)->andReturnSelf();
        $client->shouldReceive('sendOneNotification')->once()->andReturn(new MessageSentReport(new Request('POST', $this->subscription()['endpoint']), null, true));
        $service = app(BrowserPush::class);
        $this->assertSame(0, $service->dispatch(app(DndFileRequestInbox::class), $client));
        $recipient->notifications()->create(['id' => (string) Str::uuid(), 'type' => \App\Notifications\LtoInventoryNotification::class,
            'data' => ['site_id' => $site->id, 'request_response' => true]]);
        $this->assertSame(1, $service->dispatch(app(DndFileRequestInbox::class), $client));
    }
}
