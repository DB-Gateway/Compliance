<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BusinessPermitApplication;
use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\LtoAccreditation;
use App\Models\LtoDraftItem;
use App\Models\LtoInventoryTask;
use App\Models\Site;
use App\Models\SitePermit;
use App\Models\User;
use App\Services\SalesSupport\LtoPrintableApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LtoRenewalTest extends TestCase
{
    use RefreshDatabase;

    public function test_cycle_migration_preserves_legacy_drafts_tasks_and_completed_expiry(): void
    {
        $migration = require database_path('migrations/2026_12_12_000001_scope_lto_evidence_to_renewal_cycles.php');
        $migration->down();
        $owner = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $company = Company::create(['legal_name' => 'Legacy Renewal Corporation', 'legal_address' => 'Cebu']);
        $finishedSite = $this->site($company, 'Previous Renewal');
        $pendingSite = $this->site($company, 'Draft Renewal');
        $finished = LtoAccreditation::create(['site_id' => $finishedSite->id, 'expires_on' => '2027-12-31']);
        $pending = LtoAccreditation::create(['site_id' => $pendingSite->id, 'expires_on' => '2026-12-31']);
        $finishedDraft = LtoDraftItem::create([
            'user_id' => $owner->id,
            'reference' => LtoDraftItem::renewalReference($finishedSite->reference_code),
            'item_key' => LtoDraftItem::ACCREDITATION_KEY,
            'fields' => ['prior-expiry-date' => '2026-12-31', 'validity-date' => '2027-12-31'],
            'files' => [['path' => 'previous.pdf', 'name' => 'previous.pdf']],
            'version' => 2,
        ]);
        $pendingDraft = LtoDraftItem::create([
            'user_id' => $owner->id,
            'reference' => LtoDraftItem::renewalReference($pendingSite->reference_code),
            'item_key' => 'secretary_certificate',
            'fields' => [],
            'files' => [['path' => 'draft.pdf', 'name' => 'draft.pdf']],
            'version' => 1,
        ]);
        $finishedTask = LtoInventoryTask::create(['lto_accreditation_id' => $finished->id, 'signed_path' => 'signed.pdf', 'completed_at' => now()]);
        $pendingTask = LtoInventoryTask::create(['lto_accreditation_id' => $pending->id, 'requested_by' => $owner->id, 'requested_at' => now()]);

        $migration->up();

        $this->assertSame(1, $finished->refresh()->completed_renewal_cycle);
        $this->assertSame(2, $finished->nextRenewalCycle());
        $this->assertSame('2027-12-31', $finished->expires_on->toDateString());
        $this->assertSame(0, $pending->refresh()->completed_renewal_cycle);
        $this->assertSame(1, $pending->nextRenewalCycle());
        $this->assertSame(1, $finishedDraft->refresh()->renewal_cycle);
        $this->assertSame('previous.pdf', $finishedDraft->files[0]['path']);
        $this->assertSame(1, $pendingDraft->refresh()->renewal_cycle);
        $this->assertSame('draft.pdf', $pendingDraft->files[0]['path']);
        $this->assertSame(1, $finishedTask->refresh()->renewal_cycle);
        $this->assertSame('signed.pdf', $finishedTask->signed_path);
        $this->assertSame(1, $pendingTask->refresh()->renewal_cycle);
        $this->assertSame($owner->id, $pendingTask->requested_by);
    }

    public function test_queue_uses_recorded_accreditation_expiry_and_includes_both_window_boundaries(): void
    {
        $this->travelTo(Carbon::parse('2026-12-05 18:00:00'));
        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']));
        $company = Company::create(['legal_name' => 'Cebu Dealer Group', 'legal_address' => 'Cebu']);
        foreach ([60, 61, -1, 0] as $days) {
            $site = $this->site($company, 'Dealership '.$days);
            $this->post(route('sales-support.renewals.store'), [
                'site_id' => $site->id,
                'accreditation_number' => 'ACC-DATE-'.$days.'-END',
                'expires_on' => today('Asia/Manila')->addDays($days)->toDateString(),
            ])->assertSessionHasNoErrors()->assertRedirect();
        }

        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']));
        $this->get(route('dashboard'))->assertOk()->assertViewHas('expiredCount', 1)->assertViewHas('expiringCount', 2)
            ->assertViewHas('activityCounts', ['all' => 3, 'applications' => 0, 'renewals' => 3])
            ->assertViewHas('workflowCounts.renewals', ['pending' => 4, 'completed' => 0]);
        $due = LtoAccreditation::where('accreditation_number', 'ACC-DATE-60-END')->sole();
        $checklist = route('sales-support.renewals.show', $due);
        $this->get(route('dashboard', ['activity' => 'renewals']))->assertOk()
            ->assertSee('Dealership 60')->assertDontSee('Dealership 61')->assertSee($checklist);
        $this->get(route('sales-support.renewals.index'))->assertOk()
            ->assertSee('id="lto-renewal-dealer"', false)
            ->assertSeeTextInOrder([
                'ACC-DATE--1-END', 'Expired',
                'ACC-DATE-0-END', 'Expiring',
                'ACC-DATE-60-END', 'Expiring',
                'ACC-DATE-61-END', 'Active',
            ]);
        foreach (['dealer_status', 'dealer', 'number', 'expiry', 'status', 'progress'] as $column) {
            $this->get(route('sales-support.renewals.index', ['sort_by' => $column, 'sort' => 'desc']))
                ->assertOk()->assertSee('aria-sort="descending"', false);
        }
        $this->get(route('sales-support.renewals.index', ['sort_by' => 'expiry', 'sort' => 'desc']))
            ->assertOk()->assertViewHas('rows', fn ($rows) => $rows->first()['accreditation_number'] === 'ACC-DATE-61-END');
        $this->get(route('sales-support.renewals.index', ['status' => 'active']))->assertOk()
            ->assertSeeText('ACC-DATE-61-END')->assertDontSeeText('ACC-DATE-60-END');
        $this->get(route('sales-support.renewals.index', ['status' => 'expired']))->assertOk()
            ->assertSeeText('ACC-DATE--1-END')->assertDontSeeText('ACC-DATE-0-END');
        $this->get(route('sales-support.renewals.index', ['status' => 'expiring', 'search' => 'DATE-60']))->assertOk()
            ->assertSeeText('ACC-DATE-60-END')->assertDontSeeText('ACC-DATE--1-END')->assertDontSeeText('ACC-DATE-0-END')
            ->assertSee($checklist);
        $dealerFilter = ['dealer' => $due->site->reference_code, 'company' => $company->id];
        $this->get(route('sales-support.renewals.index', $dealerFilter + ['status' => 'expiring']))
            ->assertOk()->assertViewHas('rows', fn ($rows) => $rows->sole()['id'] === $due->id);
        $this->get(route('sales-support.renewals.index', $dealerFilter + ['status' => 'active']))
            ->assertOk()->assertViewHas('rows', fn ($rows) => $rows->isEmpty());
        $this->get($checklist)->assertOk()->assertSee('LTO Renewal Checklist');
        $this->travel(1)->day();
        $this->get(route('sales-support.renewals.index', ['status' => 'expiring']))->assertOk()->assertSeeText('ACC-DATE-61-END');
    }

    public function test_historical_entry_accepts_an_unknown_number_and_protects_an_existing_site_record(): void
    {
        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']));
        $company = Company::create(['legal_name' => 'Metro Dealer Group', 'legal_address' => 'Manila']);
        $site = $this->site($company, 'Manila Dealer');
        $index = route('sales-support.renewals.index');
        $store = route('sales-support.renewals.store');
        $this->get($index)->assertOk()
            ->assertDontSee('lto-renewal-registration')
            ->assertDontSee($site->reference_code);
        $this->from($index)->post($store, ['site_id' => $site->id, 'expires_on' => 'invalid'])
            ->assertRedirect($index)->assertSessionHasErrors('expires_on');
        $this->get($index)->assertOk()->assertDontSee('lto-renewal-registration');
        $this->post($store, ['site_id' => $site->id + 1, 'expires_on' => today()->toDateString()])
            ->assertSessionHasErrors('site_id');
        $this->post($store, ['site_id' => $site->id, 'expires_on' => today()->toDateString()])
            ->assertSessionHasNoErrors()->assertRedirect($index);
        $this->get($index)->assertOk()
            ->assertSee('Accreditation recorded.')
            ->assertSee('Not recorded')
            ->assertDontSee('Register Prior Accreditation');
        $this->post($store, ['site_id' => $site->id, 'accreditation_number' => 'OTHER', 'expires_on' => today()->addYear()->toDateString()])
            ->assertSessionHasErrors('site_id');
        $this->assertDatabaseHas('lto_accreditations', ['site_id' => $site->id, 'accreditation_number' => null]);
        $this->assertDatabaseCount('lto_accreditations', 1);
    }

    public function test_renewal_register_requires_active_sales_support_access_and_feature(): void
    {
        $index = route('sales-support.renewals.index');
        $store = route('sales-support.renewals.store');
        $this->get($index)->assertRedirect(route('login'));
        $this->post($store)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->dnd()->create())->post($store)->assertForbidden();
        config(['compliance.features.sales_support' => false]);
        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']));
        $this->get($index)->assertNotFound();
        $this->post($store)->assertNotFound();
    }

    public function test_renewal_checklist_renders_tailored_sections_and_saves_protected_uploads(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create(['system_role' => 'sales_support']);
        $company = Company::create(['legal_name' => 'Gateway Renewal Motors Corp.', 'legal_address' => '123 Renewal Ave, Cebu City']);
        $dueSite = $this->site($company, 'Cebu Renewal Branch');
        $futureSite = $this->site($company, 'Future Renewal Branch');

        $due = LtoAccreditation::create([
            'site_id' => $dueSite->id,
            'accreditation_number' => 'ACC-2025-8899',
            'expires_on' => today('Asia/Manila')->addDays(15)->toDateString(),
        ]);
        $future = LtoAccreditation::create([
            'site_id' => $futureSite->id,
            'accreditation_number' => 'ACC-2027-0001',
            'expires_on' => today('Asia/Manila')->addDays(90)->toDateString(),
        ]);

        $showUrl = route('sales-support.renewals.show', $due);
        $futureUrl = route('sales-support.renewals.show', $future);
        $this->actingAs($owner)->get(route('sales-support.renewals.index'))
            ->assertOk()
            ->assertSee('data-row-href="'.e($showUrl).'"', false)
            ->assertSee('href="'.e($showUrl).'"', false)
            ->assertSee('href="'.e($futureUrl).'"', false);

        $this->get(route('sales-support.renewals.show', $future))->assertOk()->assertSee('Active');
        $this->completeInventoryTask($future, $owner);
        $this->get(route('dashboard', ['activity' => 'renewals']))
            ->assertOk()
            ->assertViewHas('expiringCount', 1)
            ->assertViewHas('activityRows', fn ($rows) => $rows
                ->firstWhere('reference_code', $futureSite->reference_code)['progress']['Unsold Units (Inventory)'] === 'Completed');

        $this->get($showUrl)
            ->assertOk()
            ->assertSee('LTO Renewal Checklist')
            ->assertSee('LTO renewal lifecycle')
            ->assertSee('of 5 sections ready')
            ->assertSeeInOrder([
                'Renewal Application Form',
                'Secretary’s Certificate &amp; IDs',
                'Business Permit',
                'Unsold Units (Inventory)',
            ], false)
            ->assertDontSee('MAIRDOE Account')
            ->assertDontSee('Inspection Certificate')
            ->assertSee('Export Printable PDF')
            ->assertSee(route('sales-support.renewals.printable-form', $due))
            ->assertSee('ACC-2025-8899')
            ->assertSee('id="renewal-signed-form-business-name"', false)
            ->assertSee('id="renewal-signed-form-business-address"', false)
            ->assertDontSee('renewal-signed-form-business-address-hint', false)
            ->assertSee('id="ltoSignedFormDialog"', false)
            ->assertSee('id="gw-feedback"', false)
            ->assertSee('id="ltoRemoveDocumentDialog"', false)
            ->assertSee('id="ltoSecretaryReplaceIdDialog"', false)
            ->assertSee('id="lto-manual-override"', false)
            ->assertSee('I confirm that this document is signed and notarized.');

        $formSaveUrl = route('sales-support.renewals.save', [$due, 'renewal-signed-form']);
        $printUrl = route('sales-support.renewals.printable-form', $due);
        $fields = [
            'date' => '2026-12-07',
            'contact-number' => '09171234567',
            'email' => 'branch@example.test',
            'representative' => 'Juan Dela Cruz',
            'designation' => 'Branch Manager',
        ];
        $this->postJson($printUrl, ['fields' => $fields])->assertUnprocessable()
            ->assertJsonValidationErrors('fields.residential-address');
        $pdf = $this->postJson($printUrl, ['fields' => $fields + ['residential-address' => 'Cebu City']])
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertSame(2, preg_match_all('~/Type /Page\b~', $pdf));
        $this->assertDatabaseMissing('lto_draft_items', ['item_key' => 'renewal-signed-form']);
        $this->postJson($formSaveUrl, [
            'version' => 0,
            'attachments' => [UploadedFile::fake()->create('renewal.pdf', 4, 'application/pdf')],
        ])->assertUnprocessable()->assertJsonValidationErrors('signed_and_notarized');

        $this->postJson($formSaveUrl, [
            'version' => 0,
            'signed_and_notarized' => true,
            'attachments' => [UploadedFile::fake()->create('unreadable.pdf', 4, 'application/pdf')],
        ])->assertUnprocessable()->assertJsonPath('mismatch', true);
        $this->assertDatabaseMissing('lto_draft_items', ['item_key' => 'renewal-signed-form']);

        $wrongBusiness = app(LtoPrintableApplication::class)->generateRenewal($fields + [
            'residential-address' => 'Cebu City',
            'business-name' => 'Another Dealer',
            'business-address' => '123 Renewal Ave, Cebu City',
        ]);
        $this->postJson($formSaveUrl, [
            'version' => 0,
            'signed_and_notarized' => true,
            'attachments' => [UploadedFile::fake()->createWithContent('wrong-business.pdf', $wrongBusiness)],
        ])->assertUnprocessable()->assertJsonPath('mismatch', true)
            ->assertJsonPath('extracted_fields.business-name', 'ANOTHER DEALER');
        $newApplication = app(LtoPrintableApplication::class)->generate($fields + [
            'residential-address' => 'Cebu City',
            'business-name' => 'Gateway Renewal Motors Corp.',
            'business-address' => '123 Renewal Ave, Cebu City',
        ]);
        $this->postJson($formSaveUrl, [
            'version' => 0,
            'signed_and_notarized' => true,
            'attachments' => [UploadedFile::fake()->createWithContent('new-application.pdf', $newApplication)],
        ])->assertUnprocessable()->assertJsonPath('mismatch', true)
            ->assertJsonPath('mismatches.0', 'The document is a new application form. Upload an LTO renewal form.');

        $savedForm = $this->postJson($formSaveUrl, [
            'version' => 0,
            'signed_and_notarized' => '1',
            'fields' => json_encode([
                'prior-accreditation-number' => 'TAMPERED',
                'prior-expiry-date' => '2000-01-01',
                'date' => '2026-12-07',
                'business-name' => 'Tampered Corp',
                'business-address' => 'Tampered Address',
                'contact-number' => '09171234567',
                'email' => 'branch@example.test',
                'representative' => 'Juan Dela Cruz',
                'designation' => 'Branch Manager',
                'residential-address' => 'Cebu City',
            ], JSON_THROW_ON_ERROR),
            'attachments' => [UploadedFile::fake()->createWithContent('renewal-signed.pdf', $pdf)],
        ])->assertOk()
            ->assertJsonPath('version', 1)
            ->assertJsonPath('matched', true)
            ->assertJsonPath('manual_override', false)
            ->assertJsonPath('fields.representative', 'JUAN DELA CRUZ')
            ->assertJsonPath('fields.designation', 'BRANCH MANAGER')
            ->assertJsonPath('fields.email', 'branch@example.test')
            ->assertJsonPath('fields.residential-address', 'CEBU CITY')
            ->assertJsonPath('fields.business-name', 'GATEWAY RENEWAL MOTORS CORP.')
            ->assertJsonPath('fields.business-address', '123 RENEWAL AVE, CEBU CITY')
            ->assertJsonPath('fields.prior-accreditation-number', 'ACC-2025-8899')
            ->assertJsonPath('fields.prior-expiry-date', $due->expires_on->toDateString())
            ->assertJsonPath('files.0.name', 'renewal-signed.pdf');

        $fileUrl = $savedForm->json('files.0.url');
        $this->get($fileUrl)->assertOk()->assertDownload('renewal-signed.pdf');
        $this->get($fileUrl.'&preview=1')->assertOk()->assertHeader('Content-Disposition', 'inline; filename=renewal-signed.pdf');

        $this->postJson(route('sales-support.renewals.save', [$due, 'unsold_units']), [
            'version' => 0,
            'attachments' => [UploadedFile::fake()->create('unsold-units.pdf', 4, 'application/pdf')],
        ])->assertForbidden();

        $this->completeInventoryTask($due, $owner);

        // Removing the signed renewal form file clears files and saved fields so the form resets.
        $this->postJson($formSaveUrl, [
            'version' => 1,
            'remove_indices' => [0],
        ])->assertOk()
            ->assertJsonPath('version', 2)
            ->assertJsonPath('files', [])
            ->assertJsonPath('fields', []);

        // Business Permit section is read-only and auto-reflects Permits & Licenses uploads.
        $this->postJson(route('sales-support.renewals.save', [$due, 'business_permit_ctc']), [
            'version' => 0,
            'attachments' => [UploadedFile::fake()->create('ctc.pdf', 4, 'application/pdf')],
        ])->assertForbidden();

        Storage::disk('local')->put('compliance-evidence/business-permits/renewal-ctc.pdf', "%PDF-1.4\nCTC\n%%EOF");
        Storage::disk('local')->put('compliance-evidence/business-permits/renewal-receipt.pdf', "%PDF-1.4\nReceipt\n%%EOF");
        Storage::disk('local')->put('compliance-evidence/business-permits/renewal-issued.pdf', "%PDF-1.4\nPermit\n%%EOF");
        BusinessPermitApplication::create([
            'site_id' => $dueSite->id,
            'application_reference' => 'BP-2026-0100',
            'permit_year' => 2026,
            'confirmed_expiry_date' => today('Asia/Manila')->toDateString(),
            'application_type' => BusinessPermitApplication::TYPE_RENEWAL,
            'status' => BusinessPermitApplication::STATUS_ISSUED,
            'permit_file_path' => 'compliance-evidence/business-permits/renewal-issued.pdf',
            'address_check_status' => SitePermit::ADDRESS_MATCHED,
            'receipt_number' => 'OR-2026-0100',
            'receipt_file_path' => 'compliance-evidence/business-permits/renewal-receipt.pdf',
            'receipt_original_file_name' => 'renewal-receipt.pdf',
            'ctc_status' => BusinessPermitApplication::CTC_OBTAINED,
            'ctc_file_path' => 'compliance-evidence/business-permits/renewal-ctc.pdf',
            'ctc_original_file_name' => 'renewal-ctc.pdf',
        ]);

        $this->get($showUrl)
            ->assertOk()
            ->assertSee('aria-label="View Business Permit CTC"', false)
            ->assertSee('aria-label="Download Business Permit CTC"', false)
            ->assertSee('aria-label="View Business Permit Receipt"', false)
            ->assertSee('aria-label="Download Business Permit Receipt"', false);

        // Renewal main page syncs progress from the checklist and Permits & Licenses.
        $this->get(route('sales-support.renewals.index', ['status' => 'expiring']))
            ->assertOk()
            ->assertSeeInOrder([
                $dueSite->reference_code,
                'Renewal Application Form',
                'Completed',
                'Secretary’s Certificate &amp; IDs',
                'Not Started',
                'Business Permit',
                'Completed',
                'Unsold Units (Inventory)',
                'Completed',
            ], false);

        $this->travel(1)->day();
        $this->get(route('sales-support.renewals.index'))->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->firstWhere('id', $due->id)['progress']['Business Permit'] === 'Not Started');
        $this->get($showUrl)->assertOk()
            ->assertSee('data-business-permit-validity data-validity-state="expired"', false)
            ->assertSee('aria-label="Download Business Permit CTC"', false)
            ->assertSee('aria-label="Download Business Permit Receipt"', false);

        // Renewal drafts must not appear on the New LTO Applications list or be reachable via ?dealer=RENEWAL:...
        $this->get(route('sales-support.applications.index'))
            ->assertOk()
            ->assertDontSee($dueSite->reference_code);
        $this->get(route('sales-support.applications.create', ['dealer' => 'RENEWAL:'.$dueSite->reference_code]))
            ->assertNotFound();

        // Owner isolation and role protection.
        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']))
            ->get($fileUrl)->assertNotFound();
        $this->actingAs(User::factory()->dnd()->create())
            ->get($showUrl)->assertForbidden();
    }

    public function test_final_renewal_accreditation_requires_all_sections_and_preserves_the_prior_record(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 17:00:00 UTC'));
        Storage::fake('local');
        $owner = User::factory()->create(['system_role' => 'sales_support']);
        $company = Company::create(['legal_name' => 'Gateway Motors', 'legal_address' => 'Cebu City']);
        $site = $this->site($company, 'Cebu Dealer');
        $dealer = DealerApplication::create(['site_id' => $site->id, 'reference_code' => $site->reference_code]);
        $accreditation = LtoAccreditation::create([
            'site_id' => $site->id,
            'accreditation_number' => 'ACC-Original-104',
            'expires_on' => '2026-12-31',
        ]);
        Storage::disk('local')->put('original.pdf', 'Original certificate');
        $original = LtoDraftItem::create([
            'user_id' => $owner->id,
            'reference' => $dealer->reference_code,
            'item_key' => LtoDraftItem::ACCREDITATION_KEY,
            'fields' => ['accreditation-number' => 'ACC-Original-104', 'validity-date' => '2026-12-31'],
            'files' => [['path' => 'original.pdf', 'name' => 'original.pdf']],
            'version' => 1,
        ]);
        $this->actingAs($owner);
        $show = route('sales-support.renewals.show', $accreditation);
        $save = fn ($item) => route('sales-support.renewals.save', [$accreditation, $item]);
        $final = $save(LtoDraftItem::ACCREDITATION_KEY);
        $index = route('sales-support.renewals.index');
        $fields = ['validity-date' => '2027-12-31'];
        $certificate = fn () => UploadedFile::fake()->create('renewed.pdf', 4, 'application/pdf');
        $finalPayload = fn () => ['version' => 0, 'fields' => $fields, 'attachments' => [$certificate()]];
        $originalSave = route('sales-support.applications.save', [
            'dealer' => $dealer->reference_code, 'item' => LtoDraftItem::ACCREDITATION_KEY,
        ]);
        $this->postJson($originalSave, [
            'version' => 1, 'fields' => $original->fields, 'remove_indices' => [0],
        ])->assertUnprocessable()->assertJsonValidationErrors('remove_indices');

        $this->get($show)->assertOk()
            ->assertSee('data-lto-accreditation-locked="true"', false)
            ->assertSee('class="dd-part-grid-2" x-show="!accreditationLocked"  x-cloak', false)
            ->assertSeeInOrder(['LTO Accreditation</span>', '>Validity</span>', 'data-lto-accreditation-validity', 'No validity date', '—'], false)
            ->assertDontSee('datetime="2026-12-31"', false)
            ->assertSee('id="lto-accreditation-number"', false)
            ->assertSee('value="ACC-Original-104"', false)
            ->assertDontSeeText(['Prior Accreditation Number', 'Prior Expiry Date', 'Application Form Date'])
            ->assertDontSee('id="renewal-signed-form-date"', false)
            ->assertDontSee('id="renewal-signed-form-prior-accreditation-number"', false)
            ->assertDontSee('id="renewal-signed-form-prior-expiry-date"', false)
            ->assertDontSee('name="fields[accreditation-number]"', false);
        $this->postJson($final, $finalPayload())->assertForbidden();
        $this->get($index)->assertOk()
            ->assertSee('dd-entries-table workflow-activity', false)
            ->assertViewHas('rows', fn ($rows) => $rows->sole()['progress']['LTO Accreditation'] === 'Locked');
        $pendingUrl = route('sales-support.renewals.index', ['progress' => 'pending']);
        $completedUrl = route('sales-support.renewals.index', ['progress' => 'completed']);
        $this->get(route('dashboard'))->assertOk()->assertSee($pendingUrl)->assertSee($completedUrl)
            ->assertViewHas('workflowCounts.renewals', ['pending' => 1, 'completed' => 0]);
        $this->get($pendingUrl)->assertOk()->assertViewHas('rows', fn ($rows) => $rows->sole()['id'] === $accreditation->id);
        $this->get($completedUrl)->assertOk()->assertViewHas('rows', fn ($rows) => $rows->isEmpty());

        $this->postJson($save('renewal-signed-form'), [
            'version' => 0,
            'signed_and_notarized' => '1',
            'manual_override' => '1',
            'attachments' => [UploadedFile::fake()->create('signed.pdf', 4, 'application/pdf')],
        ])->assertOk()->assertJsonPath('fields.date', '2026-12-09')
            ->assertJsonPath('matched', false)->assertJsonPath('manual_override', true);
        $this->postJson($save('secretary_certificate'), [
            'version' => 0, 'attachments' => [UploadedFile::fake()->create('secretary-certificate.pdf', 4, 'application/pdf')],
        ])->assertOk();
        $this->get($index)->assertOk()->assertViewHas('rows', fn ($rows) => $rows->sole()['progress'] === [
            'Renewal Application Form' => 'Completed',
            'Secretary’s Certificate & IDs' => 'In Progress',
            'Business Permit' => 'Not Started',
            'Unsold Units (Inventory)' => 'Not Started',
            'LTO Accreditation' => 'Locked',
        ]);
        foreach (['corporate_secretary_ids', 'authorized_signatory_ids'] as $item) {
            $this->postJson($save($item), [
                'version' => 0, 'attachments' => [UploadedFile::fake()->create($item.'.pdf', 4, 'application/pdf')],
            ])->assertOk();
        }
        $this->postJson($final, $finalPayload())->assertForbidden();
        $this->assertSame('2026-12-31', $accreditation->refresh()->expires_on->toDateString());
        $this->completeInventoryTask($accreditation, auth()->user());

        $permit = BusinessPermitApplication::create([
            'site_id' => $site->id,
            'application_reference' => 'BP-2026-0101',
            'permit_year' => 2026,
            'confirmed_expiry_date' => '2026-12-31',
            'application_type' => BusinessPermitApplication::TYPE_RENEWAL,
            'status' => BusinessPermitApplication::STATUS_ISSUED,
            'permit_file_path' => 'compliance-evidence/permit.pdf',
            'address_check_status' => SitePermit::ADDRESS_MATCHED,
            'receipt_number' => 'OR-2026-0101',
            'receipt_file_path' => 'compliance-evidence/receipt.pdf',
            'ctc_status' => BusinessPermitApplication::CTC_OBTAINED,
            'ctc_file_path' => 'compliance-evidence/ctc.pdf',
        ]);
        Storage::disk('local')->put('compliance-evidence/receipt.pdf', 'Receipt');
        Storage::disk('local')->put('compliance-evidence/ctc.pdf', 'CTC');
        Storage::disk('local')->put('compliance-evidence/permit.pdf', 'Permit');

        $permit->update(['status' => BusinessPermitApplication::STATUS_SUBMITTED]);
        $this->get($show)->assertOk()->assertSee('data-lto-accreditation-locked="true"', false);
        $this->postJson($final, $finalPayload())->assertForbidden();
        $permit->update(['status' => BusinessPermitApplication::STATUS_ISSUED]);
        Storage::disk('local')->delete('compliance-evidence/permit.pdf');
        $this->get($show)->assertOk()->assertSee('data-lto-accreditation-locked="true"', false);
        $this->postJson($final, $finalPayload())->assertForbidden();
        Storage::disk('local')->put('compliance-evidence/permit.pdf', 'Permit');

        $signed = LtoDraftItem::where('reference', LtoDraftItem::renewalReference($site->reference_code))
            ->where('item_key', 'renewal-signed-form')->firstOrFail();
        Storage::disk('local')->delete($signed->files[0]['path']);
        $this->get($show)->assertOk()->assertSee('data-lto-accreditation-locked="true"', false);
        $this->get($index)->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->sole()['progress']['Renewal Application Form'] === 'Not Started');
        $this->postJson($final, $finalPayload())->assertForbidden();
        $this->postJson($save('renewal-signed-form'), [
            'version' => 1, 'signed_and_notarized' => '1', 'manual_override' => '1',
            'attachments' => [UploadedFile::fake()->create('restored-signed.pdf', 4, 'application/pdf')],
        ])->assertOk();

        $this->get($show)->assertOk()->assertSee('data-lto-accreditation-locked="false"', false);
        $this->get($index)->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->sole()['progress']['LTO Accreditation'] === 'Not Started');
        $this->postJson($final, ['version' => 0, 'fields' => $fields])
            ->assertUnprocessable()->assertJsonValidationErrors('attachments');
        $tampered = $finalPayload();
        $tampered['fields']['accreditation-number'] = 'TAMPERED';
        $this->postJson($final, $tampered)->assertUnprocessable()->assertJsonValidationErrors('fields');

        $issued = $this->postJson($final, $finalPayload())->assertOk()
            ->assertJsonPath('fields.accreditation-number', 'ACC-Original-104')
            ->assertJsonPath('fields.prior-expiry-date', '2026-12-31')
            ->assertJsonPath('fields.validity-date', '2027-12-31')
            ->assertJsonPath('validity', ['date' => '2027-12-31', 'state' => 'current', 'label' => '1 year 22 days left'])
            ->assertJsonPath('renewal_overview.status', 'active')
            ->assertJsonPath('renewal_overview.label', 'Active · Dec 31, 2027');
        $this->get($issued->json('files.0.url').'&preview=1')->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename=renewed.pdf');
        $this->get($show)->assertOk()
            ->assertSee('data-lto-accreditation-status="issued"', false)
            ->assertSeeInOrder(['data-lto-accreditation-validity', 'datetime="2027-12-31"', '1 year 22 days left'], false)
            ->assertDontSeeText(['Prior Accreditation Number', 'Prior Expiry Date', 'Application Form Date', '2026-12-31', '2026-12-09']);
        $this->assertSame($original->fields, $original->fresh()->fields);
        Storage::disk('local')->assertExists('original.pdf');

        $this->postJson($originalSave, [
            'version' => 1, 'fields' => $original->fields,
            'attachments' => [UploadedFile::fake()->create('corrected-original.pdf', 4, 'application/pdf')],
        ])->assertOk()->assertJsonPath('files.0.name', 'corrected-original.pdf');
        $this->assertSame('2027-12-31', $accreditation->refresh()->expires_on->toDateString());
        $this->postJson($originalSave, [
            'version' => 2, 'fields' => $original->fields, 'remove_indices' => [0],
        ])->assertOk()->assertJsonPath('files', [])->assertJsonPath('validity', ['date' => null, 'state' => 'undated', 'label' => '—']);
        $this->assertSame('2027-12-31', $accreditation->refresh()->expires_on->toDateString());

        $savedCertificate = LtoDraftItem::where('reference', LtoDraftItem::renewalReference($site->reference_code))
            ->where('item_key', LtoDraftItem::ACCREDITATION_KEY)->firstOrFail();
        $certificatePath = $savedCertificate->files[0]['path'];
        Storage::disk('local')->move($certificatePath, $certificatePath.'.held');
        $this->postJson($final, ['version' => 1, 'fields' => ['validity-date' => '2028-01-15']])
            ->assertUnprocessable()->assertJsonValidationErrors('attachments');
        $this->assertSame('2027-12-31', $accreditation->refresh()->expires_on->toDateString());
        Storage::disk('local')->move($certificatePath.'.held', $certificatePath);

        $this->postJson($final, ['version' => 1, 'fields' => ['validity-date' => '2028-01-15']])
            ->assertOk()->assertJsonPath('fields.prior-expiry-date', '2026-12-31')
            ->assertJsonPath('files.0.name', 'renewed.pdf');
        $this->assertSame('ACC-Original-104', $accreditation->refresh()->accreditation_number);
        $this->assertSame('2028-01-15', $accreditation->expires_on->toDateString());
        $history = AuditLog::where('subject_type', LtoAccreditation::class)
            ->where('subject_id', $accreditation->id)->orderBy('id')->get();
        $this->assertSame(['2026-12-31', '2027-12-31'], $history->pluck('old_values.expires_on')->all());
        $this->assertSame(['2027-12-31', '2028-01-15'], $history->pluck('new_values.expires_on')->all());

        $completed = fn ($row) => $row['progress']['LTO Accreditation'] === 'Completed'
            && $row['expires_on']->toDateString() === '2028-01-15';
        $this->get(route('sales-support.renewals.index', ['status' => 'active']))->assertOk()
            ->assertSee('Jan 15, 2028')
            ->assertViewHas('rows', fn ($rows) => $completed($rows->sole()));
        $this->get(route('dashboard', ['activity' => 'renewals']))->assertOk()
            ->assertViewHas('expiringCount', 0)
            ->assertViewHas('workflowCounts.renewals', ['pending' => 0, 'completed' => 1])
            ->assertViewHas('activityRows', fn ($rows) => $completed($rows->sole()));
        $this->get($pendingUrl)->assertOk()->assertViewHas('rows', fn ($rows) => $rows->isEmpty());
        $this->get($completedUrl)->assertOk()->assertViewHas('rows', fn ($rows) => $rows->sole()['id'] === $accreditation->id);

        $permit->update(['confirmed_expiry_date' => '2026-12-08']);
        $this->get($show)->assertOk()->assertSee('data-lto-accreditation-locked="false"', false)
            ->assertSee('data-lto-accreditation-status="issued"', false);
        $this->get($index)->assertOk()
            ->assertViewHas('rows', fn ($rows) => $completed($rows->sole()));
        $this->get(route('dashboard', ['activity' => 'renewals']))->assertOk()
            ->assertViewHas('workflowCounts.renewals', ['pending' => 0, 'completed' => 1]);
        $archivedPermit = $savedCertificate->fresh()->permit_evidence;
        $this->postJson($final, ['version' => 2, 'fields' => ['validity-date' => '2028-01-15']])->assertOk();
        $this->assertSame($archivedPermit, $savedCertificate->fresh()->permit_evidence);

        $this->travelTo(Carbon::parse('2027-12-12 09:00:00 Asia/Manila'));
        Storage::disk('local')->put('compliance-evidence/ctc-2027.pdf', 'Second CTC');
        Storage::disk('local')->put('compliance-evidence/receipt-2027.pdf', 'Second Receipt');
        $permit->update([
            'permit_year' => 2027, 'confirmed_expiry_date' => '2027-12-31',
            'ctc_file_path' => 'compliance-evidence/ctc-2027.pdf',
            'receipt_file_path' => 'compliance-evidence/receipt-2027.pdf',
        ]);
        $secondCycle = ['accreditation' => $accreditation, 'cycle' => 2];
        $this->get($show)->assertOk()->assertViewHas('renewalCycle', 2)
            ->assertSee('data-lto-accreditation-locked="true"', false)
            ->assertSeeInOrder(['data-lto-accreditation-validity', 'No validity date', '—'], false)
            ->assertDontSee('datetime="2028-01-15"', false)
            ->assertDontSee('signed-inventory.pdf')->assertDontSee('renewed.pdf');
        $this->get($pendingUrl)->assertOk()->assertViewHas('rows', fn ($rows) => $rows->sole()['id'] === $accreditation->id);
        $this->postJson($final, ['version' => 3, 'fields' => ['validity-date' => '2029-01-15']])->assertConflict();
        $secondSave = fn ($item) => route('sales-support.renewals.save', $secondCycle + ['item' => $item]);
        $nextCertificate = fn () => [
            'version' => 0, 'fields' => ['validity-date' => '2029-01-15'],
            'attachments' => [UploadedFile::fake()->create('second-renewal.pdf', 4, 'application/pdf')],
        ];
        $this->postJson($secondSave(LtoDraftItem::ACCREDITATION_KEY), $nextCertificate())->assertForbidden();
        $this->postJson($secondSave('renewal-signed-form'), [
            'version' => 0, 'signed_and_notarized' => '1', 'manual_override' => '1',
            'attachments' => [UploadedFile::fake()->create('second-signed.pdf', 4, 'application/pdf')],
        ])->assertOk();
        foreach (['secretary_certificate', 'corporate_secretary_ids', 'authorized_signatory_ids'] as $item) {
            $this->postJson($secondSave($item), [
                'version' => 0, 'attachments' => [UploadedFile::fake()->create('second-'.$item.'.pdf', 4, 'application/pdf')],
            ])->assertOk();
        }
        $this->completeInventoryTask($accreditation, $owner, 2);
        $secondTask = $accreditation->inventoryTask(2)->firstOrFail();
        Storage::disk('local')->delete($secondTask->signed_path);
        $this->postJson($secondSave(LtoDraftItem::ACCREDITATION_KEY), $nextCertificate())->assertForbidden();
        $this->assertSame('2028-01-15', $accreditation->refresh()->expires_on->toDateString());
        $this->actingAs(User::factory()->inventory()->create())->post(route('inventory.tasks.upload', $secondCycle), [
            'version' => $secondTask->version, 'signed_confirmation' => '1',
            'signed_pdf' => UploadedFile::fake()->create('restored-second-inventory.pdf', 4, 'application/pdf'),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($owner);
        $this->postJson($secondSave(LtoDraftItem::ACCREDITATION_KEY), $nextCertificate())
            ->assertOk()->assertJsonPath('fields.prior-expiry-date', '2028-01-15');
        $this->assertSame('2029-01-15', $accreditation->refresh()->expires_on->toDateString());
        $this->assertDatabaseCount('lto_inventory_tasks', 2);
        $previousFile = route('sales-support.renewals.file', [
            $accreditation, LtoDraftItem::ACCREDITATION_KEY, 0, 'version' => $savedCertificate->fresh()->version,
        ]);
        $this->get($previousFile)->assertDownload('renewed.pdf');
        $this->get(route('sales-support.renewals.inventory-file', $accreditation))->assertDownload('signed-inventory.pdf');
        Storage::disk('local')->delete(['compliance-evidence/ctc.pdf', 'compliance-evidence/receipt.pdf']);
        $permitEvidence = ['accreditation' => $accreditation, 'cycle' => 1];
        $ctcArchive = route('sales-support.renewals.permit-evidence', $permitEvidence + ['fileType' => 'ctc']);
        $receiptArchive = route('sales-support.renewals.permit-evidence', $permitEvidence + ['fileType' => 'receipt']);
        $this->get($ctcArchive)->assertDownload('ctc.pdf')->assertStreamedContent('CTC');
        $this->get($receiptArchive)->assertDownload('receipt.pdf')->assertStreamedContent('Receipt');
        $this->get(route('sales-support.renewals.permit-evidence', $secondCycle + ['fileType' => 'ctc']))
            ->assertDownload('ctc-2027.pdf')->assertStreamedContent('Second CTC');
        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']))
            ->get($ctcArchive)->assertNotFound();
        $this->actingAs($owner);
        $this->get(route('sales-support.renewals.show', ['accreditation' => $accreditation, 'cycle' => 1]))
            ->assertOk()->assertSee('Renewal 1 · Completed')->assertSee('renewed.pdf')->assertDontSee('second-renewal.pdf')
            ->assertSee($ctcArchive)->assertSee($receiptArchive)
            ->assertSeeInOrder(['data-lto-accreditation-validity', 'datetime="2028-01-15"', 'Jan 15, 2028'], false)
            ->assertDontSee('datetime="2029-01-15"', false);
        $this->get(route('sales-support.documents.index', [$company, $site]))->assertOk()
            ->assertSee('2028')->assertSee('2029')->assertSee('Photos');
        $this->get(route('sales-support.documents.index', [$company, $site, '2028']))->assertOk()
            ->assertSee('Renewed LTO Accreditation')->assertSee('renewed.pdf')->assertDontSee('second-renewal.pdf');
        $this->get(route('sales-support.documents.index', [$company, $site, '2029']))->assertOk()
            ->assertSee('Renewed LTO Accreditation')->assertSee('second-renewal.pdf')->assertDontSee('renewed.pdf');

        $firstTask = $accreditation->inventoryTask(1)->firstOrFail();
        Storage::disk('local')->delete($firstTask->signed_path);
        $firstCycle = ['accreditation' => $accreditation, 'cycle' => 1];
        $this->actingAs(User::factory()->inventory()->create())->get(route('inventory.tasks.show', $firstCycle))
            ->assertOk()->assertSee('Restore Signed PDF')->assertDontSee('Save Changes');
        $this->post(route('inventory.tasks.save', $firstCycle), ['version' => $firstTask->version])->assertConflict();
        $this->post(route('inventory.tasks.upload', $firstCycle), [
            'version' => $firstTask->version, 'signed_confirmation' => '1',
            'signed_pdf' => UploadedFile::fake()->create('restored-first-inventory.pdf', 4, 'application/pdf'),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($firstTask->completed_by, $firstTask->fresh()->completed_by);
        $this->assertEquals($firstTask->completed_at, $firstTask->fresh()->completed_at);
        $this->actingAs($owner)->get(route('sales-support.renewals.inventory-file', $firstCycle))
            ->assertDownload('restored-first-inventory.pdf');
    }

    public function test_printable_renewal_uses_the_local_date_or_the_existing_signed_form_date_while_locked(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 17:00:00 UTC'));
        $owner = User::factory()->create(['system_role' => 'sales_support']);
        $this->actingAs($owner);
        $site = $this->site(Company::create(['legal_name' => 'Gateway Motors', 'legal_address' => 'Cebu City']), 'Cebu Dealer');
        $accreditation = LtoAccreditation::create(['site_id' => $site->id, 'expires_on' => '2026-12-31']);
        $print = route('sales-support.renewals.printable-form', $accreditation);
        $fields = [
            'contact-number' => '09171234567', 'email' => 'branch@example.test', 'representative' => 'Juan Dela Cruz',
            'designation' => 'Branch Manager', 'residential-address' => 'Cebu City',
        ];
        $pdf = new LtoPrintableApplication;
        $this->mock(LtoPrintableApplication::class, function ($mock) use ($pdf) {
            foreach (['2026-12-09', '2026-11-17'] as $date) {
                $mock->shouldReceive('generateRenewal')->once()->ordered()
                    ->withArgs(fn (array $details) => $details['date'] === $date)
                    ->andReturnUsing($pdf->generateRenewal(...));
            }
        });
        $this->postJson($print, ['fields' => $fields])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        LtoDraftItem::create([
            'user_id' => $owner->id,
            'reference' => LtoDraftItem::renewalReference($site->reference_code),
            'item_key' => 'renewal-signed-form',
            'fields' => $fields + ['date' => '2026-11-17'],
            'files' => [],
            'version' => 1,
        ]);
        $this->postJson($print, ['fields' => $fields])->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    private function completeInventoryTask(LtoAccreditation $accreditation, User $sales, int $cycle = 1): void
    {
        $parameters = ['accreditation' => $accreditation, 'cycle' => $cycle];
        $this->post(route('sales-support.renewals.notify-inventory', $parameters))->assertRedirect();
        $this->actingAs(User::factory()->inventory()->create());
        $this->post(route('inventory.tasks.save', $parameters), [
            'version' => 0,
            'submitter_name' => 'Inventory Tester',
            'designation' => 'Inventory Officer',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('inventory.tasks.export', $parameters), ['version' => 1])
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->post(route('inventory.tasks.upload', $parameters), [
            'version' => 1,
            'signed_confirmation' => '1',
            'signed_pdf' => UploadedFile::fake()->create('signed-inventory.pdf', 4, 'application/pdf'),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($sales);
    }

    private function site(Company $company, string $name): Site
    {
        return Site::create([
            'company_id' => $company->id,
            'reference_code' => Site::nextReferenceCode(),
            'operating_name' => $name,
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
        ]);
    }
}
