<?php

namespace Tests\Feature;

use App\Models\BusinessPermitApplication;
use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\LtoAccreditation;
use App\Models\LtoDraftItem;
use App\Models\LtoInventoryTask;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SiteLease;
use App\Models\SitePermit;
use App\Models\User;
use App\Notifications\DndSupportingDocumentNotification;
use App\Notifications\PermitExpiryReminderNotification;
use App\Services\Dnd\DndFileRequestInbox;
use App\Services\Dnd\LeaseReminders;
use App\Services\PermitsLicenses\CorporateDocumentRepository;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use App\Services\PermitsLicenses\PermitDocumentRequests;
use App\Services\PermitsLicenses\PermitReminderDispatcher;
use App\Services\SalesSupport\LtoBusinessPermitDocuments;
use App\Services\SalesSupport\LtoExpiryReminders;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DealerOperationalStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_closed_inventory_request_preserves_saved_worksheet_without_edit_actions(): void
    {
        config(['compliance.features.dealer_operational_status' => true, 'compliance.features.sales_support' => true]);
        $company = Company::create(['legal_name' => 'Inventory Company', 'legal_address' => 'Manila']);
        $site = Site::create(['company_id' => $company->id, 'reference_code' => 'CLOSED-INV', 'operating_name' => 'Inventory Dealer', 'origin_type' => Site::ORIGIN_EXISTING_OPERATING]);
        $accreditation = LtoAccreditation::create(['site_id' => $site->id, 'expires_on' => '2030-01-01']);
        LtoInventoryTask::create(['lto_accreditation_id' => $accreditation->id, 'requested_at' => now(), 'submitter_name' => 'Saved Submitter', 'designation' => 'Officer', 'units' => [['make' => 'Saved Vehicle', 'chassis_number' => 'CHASSIS-123']]]);
        $site->dealer_operational_status = Site::DEALER_STATUS_CLOSED;
        $site->save();

        $this->actingAs(User::factory()->inventory()->create())->get(route('inventory.tasks.show', $accreditation))
            ->assertOk()->assertSee('Dealer closed')->assertSee('Saved Submitter')->assertSee('Saved Vehicle')->assertSee('CHASSIS-123')
            ->assertDontSee('Import Data')->assertDontSee('Upload Signed Form')->assertDontSee('Save Changes');
    }

    public function test_new_sites_default_to_active_independently_of_site_workflow_status(): void
    {
        $company = Company::create(['legal_name' => 'Test Dealer Company', 'legal_address' => 'Manila']);
        $site = Site::create([
            'reference_code' => 'DEALER-TEST-001',
            'company_id' => $company->id,
            'operating_name' => 'Test Dealer',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'status' => 'draft',
        ])->fresh();

        $this->assertSame('draft', $site->status);
        $this->assertSame(Site::DEALER_STATUS_ACTIVE, $site->dealer_operational_status);
        $this->assertTrue($site->isDealerActive());
        $this->assertFalse($site->isDealerClosed());
    }

    public function test_dealer_status_is_independent_from_site_workflow_status(): void
    {
        $company = Company::create(['legal_name' => 'Closed Dealer Company', 'legal_address' => 'Manila']);
        $site = Site::create([
            'reference_code' => 'DEALER-TEST-002',
            'company_id' => $company->id,
            'operating_name' => 'Closed Dealer',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'status' => 'active',
        ]);
        $site->dealer_operational_status = Site::DEALER_STATUS_CLOSED;
        $site->save();

        $this->assertTrue($site->fresh()->isDealerClosed());
        $this->assertSame('active', $site->fresh()->status);
    }

    public function test_existing_sites_receive_active_status_without_changing_their_workflow_status(): void
    {
        $migration = require database_path('migrations/2026_12_18_000001_add_dealer_operational_status_to_sites.php');
        $migration->down();

        $company = Company::create(['legal_name' => 'Existing Dealer Company', 'legal_address' => 'Manila']);
        $site = Site::create([
            'reference_code' => 'DEALER-TEST-003',
            'company_id' => $company->id,
            'operating_name' => 'Existing Dealer',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'status' => 'draft',
        ]);

        $migration->up();

        $this->assertSame(Site::DEALER_STATUS_ACTIVE, $site->fresh()->dealer_operational_status);
        $this->assertSame('draft', $site->fresh()->status);
    }

    public function test_closed_dealer_rejects_permit_updates_but_keeps_records_readable(): void
    {
        config(['compliance.features.dealer_operational_status' => true]);
        $company = Company::create(['legal_name' => 'Permit Dealer Company', 'legal_address' => 'Manila']);
        $site = Site::create([
            'reference_code' => 'DEALER-TEST-004',
            'company_id' => $company->id,
            'operating_name' => 'Permit Dealer',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'status' => 'active',
        ]);
        $site->dealer_operational_status = Site::DEALER_STATUS_CLOSED;
        $site->save();

        $this->actingAs(User::factory()->permitsLicenses()->create())
            ->put(route('permits-licenses.sites.update', $site), [])
            ->assertStatus(403);
        $this->get(route('permits-licenses.sites.show', $site))->assertOk()
            ->assertSee('Dealer closed. Permit work and requests are paused')->assertDontSee('Edit Site Details')
            ->assertDontSee('Upload Selected Documents');
        $this->get(route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']))->assertOk()
            ->assertDontSee('Save Business Permit')->assertDontSee('aria-label="Edit BFP"', false);
    }

    public function test_closed_dealer_rejects_existing_lto_application_and_renewal_updates(): void
    {
        config(['compliance.features.sales_support' => true, 'compliance.features.dealer_operational_status' => true]);
        $company = Company::create(['legal_name' => 'LTO Dealer Company', 'legal_address' => 'Manila']);
        $site = Site::create([
            'reference_code' => 'DEALER-TEST-005', 'company_id' => $company->id,
            'operating_name' => 'LTO Dealer', 'origin_type' => Site::ORIGIN_DND_PROPOSAL,
        ]);
        $site->dealer_operational_status = Site::DEALER_STATUS_CLOSED;
        $site->save();
        $dealer = DealerApplication::create(['reference_code' => 'DD-TEST-005', 'site_id' => $site->id]);
        $accreditation = LtoAccreditation::create(['site_id' => $site->id, 'expires_on' => '2030-01-01']);
        $user = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        LtoDraftItem::create([
            'user_id' => $user->id, 'reference' => $dealer->reference_code,
            'item_key' => 'invoice', 'fields' => [], 'files' => [], 'version' => 1,
        ]);
        $this->actingAs($user);

        $this->postJson(route('sales-support.applications.save', ['item' => 'invoice', 'dealer' => $dealer->reference_code]), [])
            ->assertForbidden();
        $this->postJson(route('sales-support.renewals.save', ['accreditation' => $accreditation, 'item' => 'renewal-signed-form']), [])
            ->assertForbidden();
        $this->get(route('sales-support.renewals.show', $accreditation))->assertOk()
            ->assertSee('Dealer closed. LTO work and requests are paused')
            ->assertDontSee('Notify Inventory');
    }

    public function test_closed_dealer_rejects_bir_and_inventory_request_updates(): void
    {
        config(['compliance.features.inventory' => true]);
        $company = Company::create(['legal_name' => 'Request Dealer Company', 'legal_address' => 'Manila']);
        $site = Site::create([
            'reference_code' => 'DEALER-TEST-006', 'company_id' => $company->id,
            'operating_name' => 'Request Dealer', 'origin_type' => Site::ORIGIN_DND_PROPOSAL,
        ]);
        $site->dealer_operational_status = Site::DEALER_STATUS_CLOSED;
        $site->save();
        $dealer = DealerApplication::create(['reference_code' => 'DD-TEST-006', 'site_id' => $site->id]);
        $accreditation = LtoAccreditation::create(['site_id' => $site->id, 'expires_on' => '2030-01-01']);

        $this->actingAs(User::factory()->bir()->create())
            ->post(route('bir.supporting-documents.store', $dealer), [])->assertForbidden();
        $this->actingAs(User::factory()->inventory()->create())
            ->post(route('inventory.tasks.save', $accreditation), [])->assertForbidden();
    }

    public function test_closed_dealer_request_survives_reconciliation_with_its_original_timestamp(): void
    {
        config(['compliance.features.permits_licenses' => true, 'compliance.features.dnd_document_notifications' => true, 'compliance.features.dealer_operational_status' => true]);
        $company = Company::create(['legal_name' => 'Paused Request Company', 'legal_address' => 'Manila']);
        $site = Site::create([
            'reference_code' => 'DEALER-TEST-007', 'company_id' => $company->id,
            'operating_name' => 'Paused Dealer', 'origin_type' => Site::ORIGIN_DND_PROPOSAL,
        ]);
        $site->dealer_operational_status = Site::DEALER_STATUS_CLOSED;
        $site->save();
        $dealer = DealerApplication::create(['reference_code' => 'DD-TEST-007', 'site_id' => $site->id]);
        $recipient = User::factory()->bir()->create();
        $notice = $recipient->notifications()->create([
            'id' => (string) Str::uuid(), 'type' => DndFileRequestInbox::TYPE,
            'data' => ['dealer_application_id' => $dealer->id, 'company_id' => $company->id, 'file_types' => ['financial_statement']],
            'created_at' => now()->subDays(10), 'updated_at' => now()->subDays(10),
        ]);
        $original = $notice->created_at->toISOString();

        app(DndFileRequestInbox::class)->reconcileAll();

        $this->assertNotNull($notice->fresh());
        $this->assertSame($original, $notice->fresh()->created_at->toISOString());
    }

    public function test_closed_dealer_cannot_save_dealer_information_or_complete_application(): void
    {
        $company = Company::create(['legal_name' => 'DND Closed Company', 'legal_address' => 'Manila']);
        $site = Site::create([
            'reference_code' => 'DEALER-TEST-008', 'company_id' => $company->id,
            'operating_name' => 'DND Closed Dealer', 'origin_type' => Site::ORIGIN_DND_PROPOSAL,
        ]);
        $dealer = DealerApplication::create(['reference_code' => 'DD-TEST-008', 'site_id' => $site->id]);
        $site->dealer_operational_status = Site::DEALER_STATUS_CLOSED;
        $site->save();
        $this->actingAs(User::factory()->dnd()->create());

        $this->postJson(route('dnd.dealer-development.update', $dealer), [
            'section' => 'dealer-information', 'submit_action' => 'draft', 'dealer_name' => 'Changed',
        ])->assertForbidden();
        $this->postJson(route('dnd.dealer-development.complete', $dealer))->assertForbidden();
        $this->assertSame('DND Closed Dealer', $site->fresh()->operating_name);
    }

    public function test_closed_dealer_lease_save_does_not_change_dealer_information(): void
    {
        Storage::fake('local');
        $company = Company::create(['legal_name' => 'Lease Only Company', 'legal_address' => 'Manila']);
        $this->actingAs(User::factory()->dnd()->create());
        $created = $this->postJson(route('dnd.dealer-development.store'), [
            'company_id' => (string) $company->id, 'company_name' => $company->legal_name,
            'dealer_name' => 'Lease Only Dealer', 'section' => 'lease-details', 'submit_action' => 'draft',
            'documents' => [
                'business_plan' => ['status' => 'approved'],
                'notice_of_award' => ['status' => 'signed_and_notarized'],
            ],
            'files' => [
                'bp_final_file_input' => UploadedFile::fake()->create('plan.pdf', 1, 'application/pdf'),
                'noa_award_file_input' => UploadedFile::fake()->create('award.pdf', 1, 'application/pdf'),
            ],
            'lease' => ['site_address' => 'Original Site'],
        ])->assertOk();
        $dealer = DealerApplication::sole();
        // Assign directly: operational status is intentionally not mass assignable.
        $site = $dealer->site->fresh();
        $site->dealer_operational_status = Site::DEALER_STATUS_CLOSED;
        $site->save();
        $projectBefore = $site->projectPlan?->toArray();
        $applicationBefore = $dealer->fresh()->toArray();

        $this->postJson(route('dnd.dealer-development.update', $dealer), [
            'section' => 'lease-details', 'submit_action' => 'draft', 'dealer_name' => 'Forged Dealer',
            'lease' => ['site_address' => 'Updated Site'], 'project_plan' => ['project_type' => 'renovation'],
        ])->assertOk();
        $this->assertSame('Lease Only Dealer', $site->fresh()->operating_name);
        $this->assertSame('Updated Site', $site->fresh()->lease->site_address);
        $this->assertSame('Updated Site', $site->fresh()->lease_reference_address);
        $this->assertSame($projectBefore, $site->fresh()->projectPlan?->toArray());
        $this->assertSame($applicationBefore, $dealer->fresh()->toArray());
    }

    public function test_status_transition_is_gated_authorized_confirmed_and_audited(): void
    {
        $company = Company::create(['legal_name' => 'Transition Company', 'legal_address' => 'Manila']);
        $site = Site::create(['reference_code' => 'DEALER-TEST-009', 'company_id' => $company->id,
            'operating_name' => 'Transition Dealer', 'origin_type' => Site::ORIGIN_DND_PROPOSAL]);
        $dealer = DealerApplication::create(['reference_code' => 'DD-TEST-009', 'site_id' => $site->id]);
        $url = route('dnd.dealer-development.dealer-status.update', $dealer);
        $this->actingAs(User::factory()->dnd()->create())->postJson($url, ['status' => 'closed', 'confirmed' => true])->assertNotFound();
        config(['compliance.features.dealer_operational_status' => true]);
        $this->actingAs(User::factory()->bir()->create())->postJson($url, ['status' => 'closed', 'confirmed' => true])->assertForbidden();
        $this->actingAs(User::factory()->dnd()->create())->postJson($url, ['status' => 'closed'])->assertUnprocessable();
        $this->assertTrue($site->fresh()->isDealerActive());
        $this->get(route('dnd.dealer-development.edit', $dealer))->assertOk()->assertSee('Close Dealer')->assertDontSee('Dealer closed. DND, Permits, and LTO work');
        $editUrl = route('dnd.dealer-development.edit', $dealer);
        $this->from($editUrl)->post($url, ['status' => 'closed', 'confirmed' => '1'])->assertRedirect($editUrl)
            ->assertSessionHas('dealer_operational_status_feedback', 'Dealer status updated.');
        $this->assertTrue($site->fresh()->isDealerClosed());
        $this->get($editUrl)->assertOk()
            ->assertSee('dd-dealer-status-chip is-closed')
            ->assertSee('Dealer status updated.')
            ->assertDontSee('class="ui-alert ui-alert-success"', false)
            ->assertSee('id="dealer_operational_status"', false)
            ->assertSee('<option value="closed" selected>Closed</option>', false)
            ->assertSee('Reopen Dealer')->assertSee('Dealer closed. DND, Permits, and LTO work');
        $this->post($url, ['status' => 'active'])->assertRedirect();
        $this->assertTrue($site->fresh()->isDealerActive());
        $dealer->update(['status' => 'completed']);
        $this->get(route('dnd.dealer-development.completed', $dealer))->assertOk()
            ->assertSee('dd-dealer-status-chip')
            ->assertSee('id="dealer_operational_status"', false)
            ->assertSee('<option value="active" selected>Active</option>', false)
            ->assertDontSee('id="dealerStatusDialog"', false);
        $this->assertDatabaseCount('audit_logs', 2);
    }

    public function test_directory_filters_and_sorts_dealer_status_independently_of_progress(): void
    {
        config(['compliance.features.dealer_operational_status' => true]);
        $this->actingAs(User::factory()->dnd()->create());
        $company = Company::create(['legal_name' => 'Directory Company', 'legal_address' => 'Manila']);

        foreach (['active' => 'completed', 'closed' => 'incomplete'] as $dealerStatus => $progress) {
            $site = Site::create(['reference_code' => 'SITE-'.$dealerStatus, 'company_id' => $company->id,
                'operating_name' => ucfirst($dealerStatus).' Directory Dealer', 'origin_type' => Site::ORIGIN_DND_PROPOSAL]);
            $site->dealer_operational_status = $dealerStatus;
            $site->save();
            DealerApplication::create(['reference_code' => 'APP-'.$dealerStatus, 'site_id' => $site->id, 'status' => $progress]);
        }

        $directory = route('dnd.dealer-development.index');
        $this->get($directory)->assertOk()
            ->assertSeeInOrder(['Dealer &amp; Company', 'Dealer Status', 'Submit Documents'], false)
            ->assertSee('name="dealer_status"', false)->assertSee('Progress')
            ->assertDontSee('data-label="Reference"', false);

        $this->get($directory.'?dealer_status=closed&status=incomplete')->assertOk()
            ->assertViewHas('entries', fn ($entries) => $entries->pluck('reference')->all() === ['APP-closed']);
        $this->get($directory.'?dealer_status=active&status=completed')->assertOk()
            ->assertViewHas('entries', fn ($entries) => $entries->pluck('reference')->all() === ['APP-active']);
        $this->get($directory.'?dealer_status=closed&status=completed')->assertOk()
            ->assertViewHas('entries', fn ($entries) => $entries->isEmpty());
        $this->get($directory.'?search=APP-closed')->assertOk()
            ->assertViewHas('entries', fn ($entries) => $entries->pluck('reference')->all() === ['APP-closed']);
        $this->get($directory.'?sort_by=dealer_status&sort=asc')->assertOk()
            ->assertViewHas('entries', fn ($entries) => $entries->pluck('dealer_status')->all() === ['active', 'closed']);
    }

    public function test_closed_dealer_still_receives_lease_and_permit_expiry_reminders(): void
    {
        config(['compliance.features.dealer_operational_status' => true, 'compliance.features.workflow_notifications' => true,
            'compliance.features.permits_licenses' => true, 'compliance.features.dnd_lease_reminders' => true]);
        $this->travelTo(Carbon::parse('2028-03-01 08:00', 'Asia/Manila'));
        $owner = User::factory()->dnd()->create();
        $permits = User::factory()->permitsLicenses()->create();
        $company = Company::create(['legal_name' => 'Reminder Company', 'legal_address' => 'Manila']);
        $site = Site::create(['reference_code' => 'DEALER-REMINDER-001', 'company_id' => $company->id,
            'operating_name' => 'Reminder Dealer', 'origin_type' => Site::ORIGIN_DND_PROPOSAL, 'created_by' => $owner->id]);
        $site->dealer_operational_status = Site::DEALER_STATUS_CLOSED;
        $site->save();
        DealerApplication::create(['reference_code' => 'DD-REMINDER-001', 'site_id' => $site->id]);
        SiteLease::create(['site_id' => $site->id, 'end_date' => '2028-05-31']);
        SitePermit::create(['site_id' => $site->id, 'permit_type' => SitePermit::TYPE_BFP_FSIC,
            'version_number' => 1, 'is_current' => true, 'expiry_date' => '2028-04-01',
            'file_path' => 'permit.pdf', 'original_file_name' => 'permit.pdf', 'file_sha256' => hash('sha256', 'permit'), 'address_check_status' => SitePermit::ADDRESS_MATCHED]);

        $this->assertSame(1, app(LeaseReminders::class)->dispatch($owner));
        app(PermitReminderDispatcher::class)->dispatch(CarbonImmutable::parse('2028-03-01', 'Asia/Manila'));
        $this->assertTrue($owner->notifications()->where('type', 'dnd_lease_expiry')->exists());
        $this->assertTrue($permits->notifications()->where('type', PermitExpiryReminderNotification::class)->exists());
    }

    public function test_lto_expiry_reminders_include_closed_and_active_dealers_once_per_term(): void
    {
        config(['compliance.features.dealer_operational_status' => true, 'compliance.features.sales_support' => true,
            'compliance.features.workflow_notifications' => true]);
        $this->travelTo(Carbon::parse('2028-03-01 08:00', 'Asia/Manila'));
        $recipient = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $inactive = User::factory()->inactive()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $company = Company::create(['legal_name' => 'LTO Reminder Company', 'legal_address' => 'Manila']);
        foreach (['closed', 'active'] as $status) {
            $site = Site::create(['reference_code' => 'LTO-REM-'.$status, 'company_id' => $company->id,
                'operating_name' => ucfirst($status).' Dealer', 'origin_type' => Site::ORIGIN_EXISTING_OPERATING]);
            $site->dealer_operational_status = $status;
            $site->save();
            LtoAccreditation::create(['site_id' => $site->id, 'expires_on' => '2028-04-30']);
        }
        $futureSite = Site::create(['reference_code' => 'LTO-REM-FUTURE', 'company_id' => $company->id,
            'operating_name' => 'Future Dealer', 'origin_type' => Site::ORIGIN_EXISTING_OPERATING]);
        LtoAccreditation::create(['site_id' => $futureSite->id, 'expires_on' => '2028-05-01']);
        $expiredSite = Site::create(['reference_code' => 'LTO-REM-EXPIRED', 'company_id' => $company->id,
            'operating_name' => 'Expired Dealer', 'origin_type' => Site::ORIGIN_EXISTING_OPERATING]);
        LtoAccreditation::create(['site_id' => $expiredSite->id, 'expires_on' => '2028-02-29']);

        $service = app(LtoExpiryReminders::class);
        $this->assertSame(3, $service->dispatch());
        $this->assertSame(0, $service->dispatch());
        $this->assertSame(3, $recipient->notifications()->where('type', 'lto_expiry')->count());
        $this->assertStringContainsString('expired on 2028-02-29', $recipient->notifications()->where('data->site_id', $expiredSite->id)->sole()->data['message']);
        $this->assertSame(0, $inactive->notifications()->count());
    }

    public function test_lto_replacement_keeps_old_file_and_removes_new_file_on_outer_rollback(): void
    {
        config(['compliance.features.sales_support' => true]);
        $disk = Storage::fake('local');
        $disk->put('lto-old.pdf', 'old evidence');
        $user = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        LtoDraftItem::create(['user_id' => $user->id, 'reference' => LtoDraftItem::REFERENCE,
            'item_key' => 'invoice', 'fields' => [], 'files' => [['path' => 'lto-old.pdf', 'name' => 'old.pdf']], 'version' => 1]);
        $this->actingAs($user);
        DB::beginTransaction();
        try {
            $response = $this->postJson(route('sales-support.applications.save', ['item' => 'invoice']), [
                'version' => 1, 'attachments' => [UploadedFile::fake()->create('new.pdf', 2, 'application/pdf')],
            ])->assertOk();
            $newPath = LtoDraftItem::where('user_id', $user->id)->where('item_key', 'invoice')->firstOrFail()->files[0]['path'];
            $disk->assertExists('lto-old.pdf');
            $disk->assertExists($newPath);
        } finally {
            DB::rollBack();
        }
        $disk->assertExists('lto-old.pdf');
        $disk->assertMissing($newPath);
        $this->assertSame(1, LtoDraftItem::where('user_id', $user->id)->where('item_key', 'invoice')->firstOrFail()->version);
    }

    public function test_site_document_upload_rechecks_closed_status_under_lock(): void
    {
        $disk = Storage::fake('local');
        $company = Company::create(['legal_name' => 'Locked Upload Company', 'legal_address' => 'Manila']);
        $site = Site::create(['reference_code' => 'UPLOAD-LOCK-001', 'company_id' => $company->id,
            'operating_name' => 'Upload Dealer', 'origin_type' => Site::ORIGIN_DND_PROPOSAL]);
        $staleSite = $site->fresh();
        $site->dealer_operational_status = Site::DEALER_STATUS_CLOSED;
        $site->save();
        $request = Request::create('/test', 'POST');
        $request->setUserResolver(fn () => User::factory()->bir()->create());

        try {
            app(CorporateDocumentRepository::class)->upload(
                $company, UploadedFile::fake()->create('evidence.pdf', 2, 'application/pdf'),
                ['document_type' => CorporateDocument::TYPE_FINANCIAL_STATEMENT], $request, $staleSite, $company->id,
            );
            $this->fail('A stale open-site object must not permit an upload after closure.');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $this->assertSame([], $disk->allFiles());
        $this->assertDatabaseCount('corporate_documents', 0);
    }

    public function test_permit_request_snapshot_stays_paused_when_another_dealer_receives_shared_document(): void
    {
        config(['compliance.features.dealer_operational_status' => true, 'compliance.features.permits_licenses' => true,
            'compliance.features.dnd_document_notifications' => true]);
        $disk = Storage::fake('local');
        $company = Company::create(['legal_name' => 'Shared Snapshot Company', 'legal_address' => 'Manila']);
        $dealers = [];
        foreach (['one', 'two'] as $suffix) {
            $site = Site::create(['reference_code' => 'SNAP-'.$suffix, 'company_id' => $company->id,
                'operating_name' => 'Snapshot '.$suffix, 'origin_type' => Site::ORIGIN_DND_PROPOSAL]);
            $path = 'dnd-sites/'.$site->id.'/evidence.pdf';
            $disk->put($path, 'evidence');
            $file = SiteFile::create(['site_id' => $site->id, 'context' => 'test',
                'original_file_name' => 'evidence.pdf', 'file_path' => $path]);
            $dealers[] = DealerApplication::create(['reference_code' => 'DD-SNAP-'.$suffix, 'site_id' => $site->id,
                'bp_file_id' => $file->id, 'bp_status' => 'approved', 'noa_file_id' => $file->id, 'noa_status' => 'signed_and_notarized']);
        }
        $this->actingAs(User::factory()->dnd()->create())
            ->post(route('dnd.dealer-development.dealer-status.update', $dealers[0]), ['status' => 'closed', 'confirmed' => '1'])->assertRedirect();
        $snapshot = $dealers[0]->site->fresh()->paused_permit_requests;
        $this->assertSame(1, $snapshot['version']);
        $this->assertSame(3, $snapshot['requests']['received']['count']);

        $disk->put('shared-vat.pdf', 'shared document');
        CorporateDocument::create(['company_id' => $company->id, 'document_type' => CorporateDocument::TYPE_VAT_2303,
            'version_number' => 1, 'document_label' => 'VAT', 'file_path' => 'shared-vat.pdf', 'original_file_name' => 'vat.pdf',
            'stored_file_name' => 'shared-vat.pdf', 'mime_type' => 'application/pdf', 'file_size' => 15,
            'file_sha256' => hash('sha256', 'shared document'), 'is_current' => true, 'current_key' => $company->id.':vat_2303']);
        $requests = fn (Site $site) => PermitDocumentRequests::forSite($site, app(GreenPrerequisiteEvaluator::class)->evaluate($site));
        $this->assertSame(3, $requests($dealers[0]->site->fresh())['received']['count']);
        $this->assertSame(2, $requests($dealers[1]->site->fresh())['received']['count']);
        foreach ([CorporateDocument::TYPE_SEC_REGISTRATION, CorporateDocument::TYPE_GIS] as $type) {
            $disk->put("shared-{$type}.pdf", 'shared document');
            CorporateDocument::create(['company_id' => $company->id, 'document_type' => $type,
                'version_number' => 1, 'document_label' => $type, 'file_path' => "shared-{$type}.pdf", 'original_file_name' => 'doc.pdf',
                'stored_file_name' => "shared-{$type}.pdf", 'mime_type' => 'application/pdf', 'file_size' => 15,
                'file_sha256' => hash('sha256', 'shared document'), 'is_current' => true, 'current_key' => $company->id.':'.$type]);
        }
        foreach ($dealers as $dealer) {
            SitePermit::create(['site_id' => $dealer->site_id, 'permit_type' => SitePermit::TYPE_BFP_FSIC,
                'version_number' => 1, 'is_current' => true, 'expiry_date' => '2030-01-01',
                'file_path' => 'permit.pdf', 'original_file_name' => 'permit.pdf', 'file_sha256' => hash('sha256', 'permit'),
                'address_check_status' => SitePermit::ADDRESS_MATCHED]);
        }
        $this->actingAs(User::factory()->permitsLicenses()->create());
        $this->get(route('permits-licenses.dashboard'))->assertOk()->assertViewHas('documentRequestCounts', fn ($counts) => $counts['received'] === 1);
        $this->get(route('permits-licenses.dealer-compliance.index', ['submit_documents' => 'pending']))->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->count() === 1 && $rows->first()['site']->id === $dealers[0]->site_id);
        $this->get(route('permits-licenses.renewals.index', ['document_request' => 'received']))->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->count() === 1 && $rows->first()['site_id'] === $dealers[0]->site_id);
        $this->actingAs(User::factory()->dnd()->create());
        $this->post(route('dnd.dealer-development.dealer-status.update', $dealers[0]), ['status' => 'active'])->assertRedirect();
        $this->assertNull($dealers[0]->site->fresh()->paused_permit_requests);
        $this->assertSame(0, $requests($dealers[0]->site->fresh())['received']['count']);
    }

    public function test_lto_permit_request_stays_paused_for_each_account_and_recomputes_when_reopened(): void
    {
        config(['compliance.features.dealer_operational_status' => true, 'compliance.features.permits_licenses' => true,
            'compliance.features.sales_support' => true]);
        $disk = Storage::fake('local');
        $company = Company::create(['legal_name' => 'LTO Snapshot Company', 'legal_address' => 'Manila']);
        $site = Site::create(['reference_code' => 'LTO-SNAPSHOT-001', 'company_id' => $company->id,
            'operating_name' => 'LTO Snapshot Dealer', 'origin_type' => Site::ORIGIN_DND_PROPOSAL]);
        $disk->put('dnd-sites/'.$site->id.'/evidence.pdf', 'evidence');
        $evidence = SiteFile::create(['site_id' => $site->id, 'context' => 'test',
            'original_file_name' => 'evidence.pdf', 'file_path' => 'dnd-sites/'.$site->id.'/evidence.pdf']);
        $dealer = DealerApplication::create(['reference_code' => 'DD-LTO-SNAPSHOT', 'site_id' => $site->id,
            'bp_file_id' => $evidence->id, 'bp_status' => 'approved', 'noa_file_id' => $evidence->id, 'noa_status' => 'signed_and_notarized']);
        $disk->put('compliance-evidence/bp.pdf', 'permit');
        $permit = BusinessPermitApplication::create(['site_id' => $site->id, 'application_reference' => 'BP-LTO-SNAPSHOT',
            'application_type' => 'new', 'permit_year' => 2099, 'status' => 'issued', 'confirmed_expiry_date' => '2099-12-31',
            'permit_file_path' => 'compliance-evidence/bp.pdf', 'address_check_status' => SitePermit::ADDRESS_MATCHED]);
        $accreditation = LtoAccreditation::create(['site_id' => $site->id, 'expires_on' => '2099-01-01']);
        $users = [User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]), User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT])];
        foreach ($users as $user) {
            LtoDraftItem::create(['user_id' => $user->id, 'reference' => $dealer->reference_code,
                'item_key' => 'invoice', 'fields' => [], 'files' => [], 'version' => 1]);
        }
        $this->actingAs(User::factory()->dnd()->create())->post(route('dnd.dealer-development.dealer-status.update', $dealer),
            ['status' => 'closed', 'confirmed' => '1'])->assertRedirect();
        $disk->put('compliance-evidence/receipt.pdf', 'receipt');
        $permit->update(['receipt_number' => 'OR-1', 'receipt_file_path' => 'compliance-evidence/receipt.pdf']);
        foreach ($users as $user) {
            $this->actingAs($user)->get(route('sales-support.applications.create', ['dealer' => $dealer->reference_code]))->assertOk()
                ->assertViewHas('businessPermitDocuments', fn ($documents) => ! collect($documents)->firstWhere('type', 'receipt')['completes_requirement']);
            $this->get(route('sales-support.applications.index'))->assertOk()
                ->assertViewHas('applications', fn ($rows) => ! $rows[$dealer->reference_code]['saved_keys']->contains('business_permit_receipt'));
            $this->get(route('sales-support.renewals.show', $accreditation))->assertOk()
                ->assertViewHas('businessPermitDocuments', fn ($documents) => ! collect($documents)->firstWhere('type', 'receipt')['completes_requirement']);
        }
        $this->actingAs(User::factory()->dnd()->create())->post(route('dnd.dealer-development.dealer-status.update', $dealer), ['status' => 'active'])->assertRedirect();
        $this->actingAs($users[0])->get(route('sales-support.applications.create', ['dealer' => $dealer->reference_code]))->assertOk()
            ->assertViewHas('businessPermitDocuments', fn ($documents) => collect($documents)->firstWhere('type', 'receipt')['completes_requirement']);
    }

    public function test_closure_captures_lto_requests_even_when_permits_feature_is_disabled(): void
    {
        config(['compliance.features.dealer_operational_status' => true, 'compliance.features.permits_licenses' => false,
            'compliance.features.sales_support' => true]);
        $company = Company::create(['legal_name' => 'Disabled Permits Company', 'legal_address' => 'Manila']);
        $site = Site::create(['reference_code' => 'DISABLED-PERMITS', 'company_id' => $company->id,
            'operating_name' => 'Disabled Permits Dealer', 'origin_type' => Site::ORIGIN_DND_PROPOSAL]);
        $dealer = DealerApplication::create(['reference_code' => 'DD-DISABLED-PERMITS', 'site_id' => $site->id]);
        $this->actingAs(User::factory()->dnd()->create())->post(route('dnd.dealer-development.dealer-status.update', $dealer),
            ['status' => 'closed', 'confirmed' => '1'])->assertRedirect();
        $snapshot = $site->fresh()->paused_permit_requests;
        $this->assertSame(1, $snapshot['version']);
        $this->assertFalse(collect($snapshot['lto_business_permit'])->firstWhere('type', 'receipt')['available']);
        config(['compliance.features.permits_licenses' => true]);
        $this->assertSame($snapshot['lto_business_permit'], app(LtoBusinessPermitDocuments::class)->requirementsForSite($site->fresh()));
    }

    public function test_closed_dealer_historical_inventory_cycle_remains_readable_and_cannot_be_restored(): void
    {
        config(['compliance.features.dealer_operational_status' => true, 'compliance.features.sales_support' => true]);
        $disk = Storage::fake('local');
        $company = Company::create(['legal_name' => 'Historical Company', 'legal_address' => 'Manila']);
        $site = Site::create(['reference_code' => 'HISTORY-CLOSED', 'company_id' => $company->id,
            'operating_name' => 'Historical Dealer', 'origin_type' => Site::ORIGIN_EXISTING_OPERATING]);
        $accreditation = LtoAccreditation::create(['site_id' => $site->id, 'expires_on' => '2030-01-01', 'completed_renewal_cycle' => 2]);
        $disk->put('historical-signed.pdf', 'historical signed document');
        LtoInventoryTask::create(['lto_accreditation_id' => $accreditation->id, 'renewal_cycle' => 1,
            'requested_at' => now()->subMonths(3), 'completed_at' => now()->subMonths(2), 'signed_path' => 'historical-signed.pdf',
            'signed_name' => 'historical.pdf', 'submitter_name' => 'Historical Submitter', 'units' => [['make' => 'Historic Vehicle']]]);
        $site->dealer_operational_status = Site::DEALER_STATUS_CLOSED;
        $site->save();
        $cycle = ['accreditation' => $accreditation, 'cycle' => 1];
        $this->actingAs(User::factory()->inventory()->create())->get(route('inventory.tasks.show', $cycle))
            ->assertOk()->assertSee('Dealer closed')->assertSee('Historical Submitter')->assertSee('historical.pdf')
            ->assertDontSee('Restore Signed PDF')->assertDontSee('Upload Signed Form');
        $this->get(route('inventory.tasks.file', $cycle))->assertDownload('historical.pdf')->assertStreamedContent('historical signed document');
        $this->post(route('inventory.tasks.upload', $cycle), [])->assertForbidden();
    }

    public function test_company_upload_defers_closed_dealer_response_until_reopened_without_hiding_active_response(): void
    {
        config(['compliance.features.dealer_operational_status' => true, 'compliance.features.permits_licenses' => true,
            'compliance.features.dnd_document_notifications' => true]);
        Storage::fake('local');
        $owner = User::factory()->dnd()->create();
        $uploader = User::factory()->permitsLicenses()->create();
        $company = Company::create(['legal_name' => 'Deferred Company', 'legal_address' => 'Manila']);
        $dealers = [];
        foreach (['active', 'closed'] as $status) {
            $site = Site::create(['reference_code' => 'DEFER-'.$status, 'company_id' => $company->id,
                'operating_name' => ucfirst($status).' Deferred Dealer', 'origin_type' => Site::ORIGIN_DND_PROPOSAL]);
            $site->dealer_operational_status = $status;
            $site->save();
            $dealers[$status] = DealerApplication::create(['reference_code' => 'DD-DEFER-'.$status, 'site_id' => $site->id, 'created_by' => $owner->id]);
        }
        $request = Request::create('/test', 'POST');
        $request->setUserResolver(fn () => $uploader);
        app(CorporateDocumentRepository::class)->upload($company,
            UploadedFile::fake()->create('vat.pdf', 2, 'application/pdf'),
            ['document_type' => CorporateDocument::TYPE_VAT_2303], $request);
        $responses = $owner->notifications()->where('type', DndSupportingDocumentNotification::class)->get()->keyBy('data.dealer_application_id');
        $this->assertCount(2, $responses);
        $this->actingAs($owner)->getJson(route('notifications.count'))->assertJsonCount(1, 'notifications');
        $this->postJson(route('notifications.read'))->assertOk();
        $this->assertNull($responses[$dealers['closed']->id]->read_at);
        $this->post(route('dnd.dealer-development.dealer-status.update', $dealers['closed']), ['status' => 'active'])->assertRedirect();
        $this->getJson(route('notifications.count'))->assertJsonCount(2, 'notifications');
        $this->assertNull($responses[$dealers['closed']->id]->fresh()->read_at);
        $this->assertNotNull($responses[$dealers['active']->id]->fresh()->read_at);
        $this->post(route('dnd.dealer-development.dealer-status.update', $dealers['closed']), ['status' => 'closed', 'confirmed' => 1])->assertRedirect();
        $this->getJson(route('notifications.count'))->assertJsonCount(2, 'notifications');
    }
}
