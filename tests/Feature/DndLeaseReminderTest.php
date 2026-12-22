<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\SiteLease;
use App\Models\User;
use App\Services\Dnd\LeaseDirectory;
use App\Services\Dnd\LeaseReminders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DndLeaseReminderTest extends TestCase
{
    use RefreshDatabase;

    private function dealer(User $owner): DealerApplication
    {
        Storage::fake('local');
        config(['compliance.features.dnd_lease_reminders' => true]);
        $company = Company::create(['legal_name' => 'Lease Company', 'legal_address' => 'Manila']);
        $this->actingAs($owner)->postJson(route('dnd.dealer-development.store'), [
            'section' => 'lease-details', 'submit_action' => 'draft',
            'documents' => [
                'business_plan' => ['status' => 'approved'],
                'notice_of_award' => ['status' => 'signed_and_notarized'],
            ],
            'files' => [
                'bp_final_file_input' => UploadedFile::fake()->create('plan.pdf', 1, 'application/pdf'),
                'noa_award_file_input' => UploadedFile::fake()->create('award.pdf', 1, 'application/pdf'),
            ],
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
        foreach (['2027-05-31' => 0, '2027-11-29' => 0, '2027-11-30' => 1, '2028-02-29' => 2] as $date => $count) {
            $this->travelTo(Carbon::parse($date.' 08:00', 'Asia/Manila'));
            $this->artisan('compliance:dispatch-lease-reminders')->assertSuccessful();
            $this->artisan('compliance:dispatch-lease-reminders')->assertSuccessful();
            $this->assertSame($count, $owner->notifications()->count());
        }
        $this->assertSame(0, $other->notifications()->count());
        $this->getJson(route('notifications.count', ['dnd_record' => $dealer->id]))
            ->assertJsonCount(2, 'dnd_reads')
            ->assertJsonPath('dnd_reads.0.expiry', '2028-05-31');
        $this->actingAs($other)->getJson(route('notifications.count', ['dnd_record' => $dealer->id]))
            ->assertJsonCount(0, 'dnd_reads');
        $this->actingAs($owner);
        $this->get(route('dnd.dealer-development.completed', $dealer))->assertOk()
            ->assertSee('data-dnd-expiry="2028-05-31"', false)
            ->assertSee('data-dnd-record="'.$dealer->id.'"', false);
        $this->get($owner->notifications()->first()->data['action_url'])->assertOk()
            ->assertSee('id="lease-renewal-decision"', false)
            ->assertSee('Extension duration (months)');
    }

    public function test_pretermination_controls_directory_and_reminders_without_changing_the_signed_end(): void
    {
        $owner = User::factory()->dnd()->create();
        $dealer = $this->dealer($owner);
        $lease = $dealer->site->lease;
        $lease->update(['pretermination_date' => '2027-08-31']);
        $directory = app(LeaseDirectory::class);
        foreach (['2027-02-27' => 'Active', '2027-02-28' => 'Expiring', '2027-03-01' => 'Expiring', '2027-09-01' => 'Expired'] as $day => $status) {
            $this->travelTo(Carbon::parse($day.' 08:00', 'Asia/Manila'));
            $this->assertSame([$status => 1], $directory->statusCounts());
            $this->assertSame($status, $directory->rows()->sole()['status']);
            app(LeaseReminders::class)->dispatch();
            $this->assertSame($status === 'Active' ? 0 : 1, $owner->notifications()->count());
        }
        $this->assertSame('2027-08-31', $owner->notifications()->sole()->data['lease_end_date']);
        $this->assertSame('2028-05-31', $lease->fresh()->end_date->toDateString());
    }

    public function test_owned_dealer_does_not_receive_a_lease_reminder(): void
    {
        $this->travelTo(Carbon::parse('2028-03-01 08:00', 'Asia/Manila'));
        $owner = User::factory()->dnd()->create();
        $dealer = $this->dealer($owner);
        $dealer->site->forceFill(['property_tenure' => Site::TENURE_OWNED])->save();
        $this->artisan('compliance:dispatch-lease-reminders')->assertSuccessful();
        $this->assertSame(0, $owner->notifications()->count());
    }

    public function test_dnd_can_reach_older_unread_items_without_marking_them_read(): void
    {
        $owner = User::factory()->dnd()->create();
        foreach (range(1, 51) as $number) {
            $owner->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => 'dnd_lease_expiry',
                'data' => ['title' => "Lease milestone {$number}", 'dealer_name' => 'Dealer'],
                'created_at' => now()->subMinutes($number),
            ]);
        }
        $this->actingAs($owner)->get(route('notifications.index'))->assertOk()
            ->assertDontSee('Lease milestone 51')->assertSee('page=2');
        $this->get(route('notifications.index', ['page' => 2]))->assertOk()
            ->assertSee('Lease milestone 51')->assertViewHas('unreadCount', 51);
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
        $this->travelTo(Carbon::parse('2027-11-30 08:00', 'Asia/Manila'));
        $this->artisan('compliance:dispatch-lease-reminders')->assertSuccessful();
        $this->assertSame(1, $owner->notifications()->count());
        $save(['renewal_intent' => 'end'])->assertOk();
        $this->assertDatabaseHas('site_leases', ['site_id' => $dealer->site_id, 'renewal_intent' => 'end', 'renewal_duration_months' => null]);
        $this->travelTo(Carbon::parse('2028-03-01 08:00', 'Asia/Manila'));
        $this->artisan('compliance:dispatch-lease-reminders')->assertSuccessful();
        $this->assertSame(1, $owner->notifications()->count());
        $save(['end_date' => '2032-05-31'])->assertOk();
        $this->assertDatabaseHas('site_leases', ['site_id' => $dealer->site_id, 'renewal_intent' => null]);
    }

    public function test_completed_dealer_can_save_a_lease_decision_without_changing_other_data(): void
    {
        $this->travelTo(Carbon::parse('2027-06-01 08:00', 'Asia/Manila'));
        $owner = User::factory()->dnd()->create();
        $dealer = $this->dealer($owner);
        $dealer->update(['status' => 'completed', 'remarks' => 'Retain this note']);
        $response = $this->get(route('dnd.dealer-development.completed', $dealer))->assertOk();
        $revision = $response->viewData('sectionRevisions')['all'];

        $this->postJson(route('dnd.dealer-development.update', $dealer), [
            'section' => 'lease-details',
            'submit_action' => 'progress',
            'section_scope' => 'all',
            'section_revision' => $revision,
            'lease' => ['renewal_intent' => 'extend', 'renewal_duration_months' => '18'],
        ])->assertOk()->assertJsonPath('status', 'incomplete');

        $this->assertSame('Retain this note', $dealer->fresh()->remarks);
        $this->assertSame('2028-05-31', $dealer->site->lease()->firstOrFail()->end_date->toDateString());
        $this->assertDatabaseHas('site_leases', [
            'site_id' => $dealer->site_id,
            'renewal_intent' => 'extend',
            'renewal_duration_months' => 18,
        ]);
        $this->assertSame('incomplete', $dealer->fresh()->status);
    }

    public function test_lease_decision_saves_exact_end_dates_and_checks_matching_months(): void
    {
        $this->travelTo(Carbon::parse('2027-06-01 08:00', 'Asia/Manila'));
        $dealer = $this->dealer(User::factory()->dnd()->create());
        $url = route('dnd.dealer-development.update', $dealer);
        $save = fn (array $lease) => $this->postJson($url, ['section' => 'lease-details', 'submit_action' => 'progress', 'lease' => $lease]);

        $save(['renewal_intent' => 'renew', 'renewal_end_date' => '2030-06-15'])->assertOk();
        $this->assertSame('2030-06-15', $dealer->site->lease()->firstOrFail()->renewal_end_date->toDateString());
        $this->assertNull($dealer->site->lease()->firstOrFail()->renewal_duration_months);
        $save(['renewal_intent' => 'extend', 'renewal_end_date' => '2028-07-15'])->assertOk();
        $this->assertSame('2028-07-15', $dealer->site->lease()->firstOrFail()->renewal_end_date->toDateString());
        $this->assertNull($dealer->site->lease()->firstOrFail()->renewal_duration_months);
        $save(['renewal_intent' => 'extend', 'renewal_duration_months' => 1, 'renewal_end_date' => '2028-07-15'])
            ->assertUnprocessable()->assertJsonValidationErrors('lease.renewal_duration_months');
        $save(['renewal_intent' => 'extend', 'renewal_end_date' => '2028-05-31'])
            ->assertUnprocessable()->assertJsonValidationErrors('lease.renewal_end_date');
        $save(['renewal_intent' => 'end'])->assertOk();
        $this->assertDatabaseHas('site_leases', ['site_id' => $dealer->site_id, 'renewal_end_date' => null]);
    }
}
