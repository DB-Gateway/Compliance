<?php

namespace Tests\Feature\PermitsLicenses;

use App\Models\BusinessPermitApplication;
use App\Models\Company;
use App\Models\Site;
use App\Models\SitePermit;
use App\Models\User;
use App\Services\PermitsLicenses\PermitReminderDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class PermitExpiryRemindersTest extends TestCase
{
    use RefreshDatabase;

    public function test_dispatcher_sends_deduplicated_2_month_and_6_month_pco_reminders_to_active_permits_users(): void
    {
        config(['compliance.features.workflow_notifications' => true]);

        $activePermits1 = User::factory()->permitsLicenses()->create(['name' => 'Permits One']);
        $activePermits2 = User::factory()->permitsLicenses()->create(['name' => 'Permits Two']);
        $inactivePermits = User::factory()->permitsLicenses()->inactive()->create();
        $dndUser = User::factory()->dnd()->create();

        $company = Company::create([
            'legal_name' => 'Gateway Motors Philippines Inc.',
            'legal_address' => '1188 EDSA Balintawak, Quezon City 1106',
        ]);

        $site = Site::create([
            'reference_code' => 'SITE-2026-700',
            'company_id' => $company->id,
            'operating_name' => 'Gateway Reminder Site',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'facility_type' => Site::FACILITY_TYPE_MAIN,
            'facility_classification' => '3S',
            'has_workshop' => true,
            'lease_reference_address' => '1520 Paz St., Paco, Manila 1007',
        ]);

        $asOf = CarbonImmutable::parse('2026-11-01', 'Asia/Manila');

        // BFP expiring within 2 months -> triggers 2_months reminder
        SitePermit::create([
            'site_id' => $site->id,
            'permit_type' => SitePermit::TYPE_BFP_FSIC,
            'version_number' => 1,
            'is_current' => true,
            'permit_number' => 'FSIC-REM-01',
            'expiry_date' => '2026-12-20',
            'file_path' => 'compliance-evidence/bfp.pdf',
            'original_file_name' => 'bfp.pdf',
            'file_sha256' => hash('sha256', 'bfp'),
            'address_check_status' => SitePermit::ADDRESS_MATCHED,
        ]);

        // PCO expiring in 5 months -> triggers 6_months reminder ONLY (not 2_months_followup yet)
        $pco = SitePermit::create([
            'site_id' => $site->id,
            'permit_type' => SitePermit::TYPE_PCO_DENR_ACCREDITATION,
            'version_number' => 1,
            'is_current' => true,
            'permit_number' => 'PCO-REM-01',
            'pco_name' => 'Engr. Test PCO',
            'pco_covered_site_confirmed' => true,
            'expiry_date' => '2027-04-01',
            'file_path' => 'compliance-evidence/pco.pdf',
            'original_file_name' => 'pco.pdf',
            'file_sha256' => hash('sha256', 'pco'),
            'address_check_status' => SitePermit::ADDRESS_MATCHED,
        ]);

        // Issued Business Permit expiring Dec 31 -> triggers 2_months reminder
        BusinessPermitApplication::create([
            'site_id' => $site->id,
            'application_reference' => 'BP-2026-0700',
            'application_type' => BusinessPermitApplication::TYPE_NEW,
            'permit_year' => 2026,
            'status' => BusinessPermitApplication::STATUS_ISSUED,
            'issued_permit_number' => 'MP-2026-700',
            'confirmed_expiry_date' => '2026-12-31',
        ]);

        $dispatcher = app(PermitReminderDispatcher::class);
        BusinessPermitApplication::create([
            'site_id' => $site->id,
            'application_reference' => 'BP-2025-0700',
            'application_type' => BusinessPermitApplication::TYPE_NEW,
            'permit_year' => 2025,
            'status' => BusinessPermitApplication::STATUS_ISSUED,
            'confirmed_expiry_date' => '2025-12-31',
        ]);
        config(['compliance.features.permits_licenses' => false]);
        $this->assertSame(0, $dispatcher->dispatch($asOf)['dispatched']);
        config(['compliance.features.permits_licenses' => true]);

        $failDelivery = true;
        Event::listen(
            NotificationSent::class,
            static function () use (&$failDelivery): void {
                if ($failDelivery) {
                    throw new \RuntimeException('Interrupted reminder delivery');
                }
            }
        );
        try {
            $dispatcher->dispatch($asOf);
            $this->fail('Expected delivery to be interrupted.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Interrupted reminder delivery', $exception->getMessage());
        }
        $this->assertDatabaseCount('permit_reminder_dispatches', 0);
        $this->assertDatabaseCount('notifications', 0);
        $failDelivery = false;
        $firstRun = $dispatcher->dispatch($asOf);

        $this->assertSame(3, $firstRun['dispatched']); // BFP + PCO 6mo + BP 2mo
        $this->assertSame(2, $firstRun['recipients']); // 2 active permits users

        $this->assertSame(3, $activePermits1->unreadNotifications()->count());
        $this->assertSame(3, $activePermits2->unreadNotifications()->count());
        $this->assertSame(0, $inactivePermits->unreadNotifications()->count());
        $this->assertSame(0, $dndUser->unreadNotifications()->count());

        $this->assertTrue($activePermits1->notifications->contains(fn ($notice) => $notice->data['permit_label'] === 'Business Permit' && $notice->data['expiry_date'] === '2026-12-31'));

        // Second run on same date is deduplicated (0 new dispatches)
        $secondRun = $dispatcher->dispatch($asOf);
        $this->assertSame(0, $secondRun['dispatched']);
        $this->assertSame(3, $activePermits1->unreadNotifications()->count());

        // Advance to 1 month before PCO expiry -> fires the 2-month follow-up reminder for PCO!
        $followUpRun = $dispatcher->dispatch(CarbonImmutable::parse('2027-02-15', 'Asia/Manila'));
        $this->assertSame(1, $followUpRun['dispatched']);
        $this->assertSame(4, $activePermits1->unreadNotifications()->count());

        // NotificationsController returns live unread count & supports mark-read / mark-all-read
        $this->actingAs($activePermits1)
            ->getJson(route('notifications.count'))
            ->assertOk()
            ->assertJsonPath('unread', 4)
            ->assertJsonPath('notifications.0.dealer_name', 'Gateway Reminder Site');

        $this->actingAs($activePermits1)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('PCO Accreditation Follow-Up (2 Months)');

        $firstNotif = $activePermits1->unreadNotifications()->firstOrFail();
        $this->actingAs($activePermits1)
            ->post(route('notifications.item-read', $firstNotif->id))
            ->assertRedirect();
        $this->assertSame(3, $activePermits1->fresh()->unreadNotifications()->count());

        $this->actingAs($activePermits1)
            ->postJson(route('notifications.read'))
            ->assertOk()
            ->assertJson(['ok' => true, 'unread' => 0]);
        $this->assertSame(0, $activePermits1->fresh()->unreadNotifications()->count());

        // Verify Artisan command exits cleanly
        $this->artisan('compliance:dispatch-permit-reminders')->assertExitCode(0);
    }

    public function test_dispatcher_skips_notifications_when_workflow_notifications_feature_is_disabled(): void
    {
        config(['compliance.features.workflow_notifications' => false]);

        $permitsUser = User::factory()->permitsLicenses()->create();
        $company = Company::create([
            'legal_name' => 'Gateway Disabled Gate Corp.',
            'legal_address' => '1188 EDSA Balintawak, Quezon City 1106',
        ]);
        $site = Site::create([
            'reference_code' => 'SITE-2026-701',
            'company_id' => $company->id,
            'operating_name' => 'Gateway Disabled Gate Site',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'facility_type' => Site::FACILITY_TYPE_MAIN,
            'facility_classification' => '3S',
            'lease_reference_address' => '1520 Paz St., Paco, Manila 1007',
        ]);

        SitePermit::create([
            'site_id' => $site->id,
            'permit_type' => SitePermit::TYPE_BFP_FSIC,
            'version_number' => 1,
            'is_current' => true,
            'permit_number' => 'FSIC-OFF-01',
            'expiry_date' => '2026-12-20',
            'file_path' => 'compliance-evidence/bfp.pdf',
            'original_file_name' => 'bfp.pdf',
            'file_sha256' => hash('sha256', 'bfp'),
            'address_check_status' => SitePermit::ADDRESS_MATCHED,
        ]);

        $result = app(PermitReminderDispatcher::class)->dispatch(CarbonImmutable::parse('2026-11-01', 'Asia/Manila'));

        $this->assertSame(0, $result['dispatched']);
        $this->assertSame(0, $permitsUser->unreadNotifications()->count());
    }
}
