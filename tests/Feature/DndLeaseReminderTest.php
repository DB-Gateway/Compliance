<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\SiteLease;
use App\Models\User;
use App\Services\Dnd\LeaseReminders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DndLeaseReminderTest extends TestCase
{
    use RefreshDatabase;

    private function dealer(User $owner): DealerApplication
    {
        config(['compliance.features.dnd_lease_reminders' => true]);
        $company = Company::create(['legal_name' => 'Lease Company', 'legal_address' => 'Manila']);
        $this->actingAs($owner)->postJson(route('dnd.dealer-development.store'), [
            'section' => 'lease-details', 'submit_action' => 'draft',
            'company_id' => (string) $company->id, 'company_name' => $company->legal_name, 'dealer_name' => 'Test Dealer',
            'lease' => ['start_date' => '2024-01-01', 'end_date' => '2028-05-31'],
        ])->assertOk();

        return DealerApplication::firstOrFail();
    }

    public function test_owner_receives_each_calendar_milestone_once_including_short_months(): void
    {
        $owner = User::factory()->dnd()->create();
        $other = User::factory()->dnd()->create();
        $dealer = $this->dealer($owner);
        $dealer->update(['status' => 'completed']);
        foreach (['2027-05-30' => 0, '2027-05-31' => 1, '2027-08-31' => 2, '2027-11-30' => 3, '2028-02-29' => 4] as $date => $count) {
            $this->travelTo(Carbon::parse($date.' 08:00', 'Asia/Manila'));
            $this->artisan('compliance:dispatch-lease-reminders')->assertSuccessful();
            $this->artisan('compliance:dispatch-lease-reminders')->assertSuccessful();
            $this->assertSame($count, $owner->notifications()->count());
        }
        $this->assertSame(0, $other->notifications()->count());
        $this->get($owner->notifications()->first()->data['action_url'])->assertOk()->assertSee('New lease duration');
    }

    public function test_notification_reads_do_not_run_lease_dispatch(): void
    {
        $this->travelTo(Carbon::parse('2028-03-01 08:00', 'Asia/Manila'));
        $owner = User::factory()->dnd()->create();
        $admin = User::factory()->admin()->create();
        $this->dealer($owner);
        $this->getJson(route('notifications.count'))->assertJsonPath('unread', 0);
        $this->get(route('notifications.index'))->assertOk()->assertDontSee('Lease reminder (3 months)');
        $this->assertDatabaseCount('notifications', 0);
        $this->artisan('compliance:dispatch-lease-reminders')->assertSuccessful();
        $this->getJson(route('notifications.count'))->assertJsonPath('unread', 1)
            ->assertJsonPath('notifications.0.title', 'Lease reminder (3 months)')
            ->assertJsonPath('notifications.0.dealer_name', 'Test Dealer');
        $owner->notifications()->firstOrFail()->markAsRead();
        $this->getJson(route('notifications.count'))->assertJsonPath('unread', 0);
        $owner->update(['account_status' => User::STATUS_INACTIVE]);
        $this->actingAs($admin)->getJson(route('notifications.count'))->assertJsonPath('unread', 0);
        $this->artisan('compliance:dispatch-lease-reminders')->assertSuccessful();
        $this->actingAs($admin)->getJson(route('notifications.count'))->assertJsonPath('unread', 1);
        $this->assertStringContainsString('ownership', $admin->notifications()->sole()->data['message']);
    }

    public function test_admin_poll_skips_leases_with_an_active_dnd_owner(): void
    {
        $this->travelTo(Carbon::parse('2028-03-01 08:00', 'Asia/Manila'));
        $this->dealer(User::factory()->dnd()->create());
        $admin = User::factory()->admin()->create();
        $loaded = 0;
        SiteLease::retrieved(function () use (&$loaded) {
            $loaded++;
        });

        $this->assertSame(0, app(LeaseReminders::class)->dispatch($admin));
        $this->assertSame(0, $loaded, 'An admin poll should only load leases requiring an administrator.');
    }

    public function test_decisions_require_the_appropriate_duration_and_preserve_the_signed_expiry(): void
    {
        $this->travelTo(Carbon::parse('2027-06-01 08:00', 'Asia/Manila'));
        $owner = User::factory()->dnd()->create();
        $dealer = $this->dealer($owner);
        $url = route('dnd.dealer-development.update', $dealer);
        $save = fn (array $lease) => $this->postJson($url, ['section' => 'lease-details', 'submit_action' => 'progress', 'lease' => $lease]);
        foreach (['renew', 'extend'] as $intent) {
            $save(['renewal_intent' => $intent, 'renewal_duration_months' => ''])->assertUnprocessable()->assertJsonValidationErrors('lease.renewal_duration_months');
            $save(['renewal_intent' => $intent, 'renewal_duration_months' => '18'])->assertOk();
            $lease = $dealer->site->lease()->firstOrFail();
            $this->assertSame('2028-05-31', $lease->end_date->toDateString());
            $this->assertSame($intent, $lease->renewal_intent);
            $this->assertEquals(18, $lease->renewal_duration_months);
        }
        $this->artisan('compliance:dispatch-lease-reminders')->assertSuccessful();
        $save(['renewal_intent' => 'end'])->assertOk();
        $this->assertDatabaseHas('site_leases', ['site_id' => $dealer->site_id, 'renewal_intent' => 'end', 'renewal_duration_months' => null]);
        $this->travelTo(Carbon::parse('2028-03-01 08:00', 'Asia/Manila'));
        $this->artisan('compliance:dispatch-lease-reminders')->assertSuccessful();
        $this->assertSame(1, $owner->notifications()->count());
        $save(['end_date' => '2032-05-31'])->assertOk();
        $this->assertDatabaseHas('site_leases', ['site_id' => $dealer->site_id, 'renewal_intent' => null]);
    }
}
