<?php

namespace Tests\Feature;

use App\Models\BusinessPermitApplication;
use App\Models\Company;
use App\Models\LtoAccreditation;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LtoRenewalTest extends TestCase
{
    use RefreshDatabase;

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
            ->assertSee(route('sales-support.renewals.index', ['status' => 'expiring']))
            ->assertSee(route('sales-support.renewals.index', ['status' => 'expired']));
        $this->get(route('sales-support.renewals.index'))->assertOk()
            ->assertSeeTextInOrder(['ACC-DATE--1-END', 'ACC-DATE-0-END', 'ACC-DATE-60-END', 'ACC-DATE-61-END']);
        $this->get(route('sales-support.renewals.index', ['status' => 'active']))->assertOk()
            ->assertSeeText('ACC-DATE-61-END')->assertDontSeeText('ACC-DATE-60-END');
        $this->get(route('sales-support.renewals.index', ['status' => 'expired']))->assertOk()
            ->assertSeeText('ACC-DATE--1-END')->assertDontSeeText('ACC-DATE-0-END');
        $this->get(route('sales-support.renewals.index', ['status' => 'expiring', 'search' => 'DATE-60']))->assertOk()
            ->assertSeeText('ACC-DATE-60-END')->assertDontSeeText('ACC-DATE--1-END')->assertDontSeeText('ACC-DATE-0-END');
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
            ->assertDontSee('data-row-href="'.e($futureUrl).'"', false);

        $this->get(route('sales-support.renewals.show', $future))->assertOk()->assertSee('Active');

        $this->get($showUrl)
            ->assertOk()
            ->assertSee('LTO Renewal Checklist')
            ->assertSee('LTO renewal lifecycle')
            ->assertSee('of 4 sections ready')
            ->assertSeeInOrder([
                'Renewal Application Form',
                'Secretary’s Certificate &amp; IDs',
                'Business Permit',
                'Unsold Units (Inventory)',
            ], false)
            ->assertDontSee('MAIRDOE Account')
            ->assertDontSee('Inspection Certificate')
            ->assertDontSee('Export Printable PDF')
            ->assertSee('ACC-2025-8899')
            ->assertSee('id="renewal-signed-form-business-name"', false)
            ->assertSee('id="renewal-signed-form-business-address"', false)
            ->assertSee('id="ltoSignedFormDialog"', false)
            ->assertSee('I confirm that this document is signed and notarized.');

        $formSaveUrl = route('sales-support.renewals.save', [$due, 'renewal-signed-form']);
        $this->postJson($formSaveUrl, [
            'version' => 0,
            'attachments' => [UploadedFile::fake()->create('renewal.pdf', 4, 'application/pdf')],
        ])->assertUnprocessable()->assertJsonValidationErrors('signed_and_notarized');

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
            'attachments' => [UploadedFile::fake()->create('renewal-signed.pdf', 4, 'application/pdf')],
        ])->assertOk()
            ->assertJsonPath('version', 1)
            ->assertJsonPath('fields.business-name', 'GATEWAY RENEWAL MOTORS CORP.')
            ->assertJsonPath('fields.business-address', '123 RENEWAL AVE, CEBU CITY')
            ->assertJsonPath('fields.prior-accreditation-number', 'ACC-2025-8899')
            ->assertJsonPath('fields.prior-expiry-date', $due->expires_on->toDateString())
            ->assertJsonPath('files.0.name', 'renewal-signed.pdf');

        $fileUrl = $savedForm->json('files.0.url');
        $this->get($fileUrl)->assertOk()->assertDownload('renewal-signed.pdf');
        $this->get($fileUrl.'&preview=1')->assertOk()->assertHeader('Content-Disposition', 'inline; filename=renewal-signed.pdf');

        $unsoldSaveUrl = route('sales-support.renewals.save', [$due, 'unsold_units']);
        $this->postJson($unsoldSaveUrl, [
            'version' => 0,
            'attachments' => [UploadedFile::fake()->create('unsold-units.pdf', 4, 'application/pdf')],
        ])->assertOk()->assertJsonPath('version', 1)->assertJsonPath('files.0.name', 'unsold-units.pdf');

        // Stale version conflict check.
        $this->postJson($unsoldSaveUrl, [
            'version' => 0,
            'attachments' => [UploadedFile::fake()->create('stale.pdf', 4, 'application/pdf')],
        ])->assertConflict();

        // Signed renewal form prohibits remove_indices.
        $this->postJson($formSaveUrl, [
            'version' => 1,
            'remove_indices' => [0],
        ])->assertUnprocessable()->assertJsonValidationErrors('remove_indices');

        // Business Permit section is read-only and auto-reflects Permits & Licenses uploads.
        $this->postJson(route('sales-support.renewals.save', [$due, 'business_permit_ctc']), [
            'version' => 0,
            'attachments' => [UploadedFile::fake()->create('ctc.pdf', 4, 'application/pdf')],
        ])->assertForbidden();

        Storage::disk('local')->put('business-permits/renewal-ctc.pdf', "%PDF-1.4\nCTC\n%%EOF");
        Storage::disk('local')->put('business-permits/renewal-receipt.pdf', "%PDF-1.4\nReceipt\n%%EOF");
        BusinessPermitApplication::create([
            'site_id' => $dueSite->id,
            'application_reference' => 'BP-2026-0100',
            'permit_year' => 2026,
            'application_type' => BusinessPermitApplication::TYPE_RENEWAL,
            'status' => BusinessPermitApplication::STATUS_ISSUED,
            'receipt_number' => 'OR-2026-0100',
            'receipt_file_path' => 'business-permits/renewal-receipt.pdf',
            'receipt_original_file_name' => 'renewal-receipt.pdf',
            'ctc_status' => BusinessPermitApplication::CTC_OBTAINED,
            'ctc_file_path' => 'business-permits/renewal-ctc.pdf',
            'ctc_original_file_name' => 'renewal-ctc.pdf',
        ]);

        $this->get($showUrl)
            ->assertOk()
            ->assertSeeInOrder(['Documents', 'Status', 'Actions', 'Business Permit CTC', 'Completed', 'PDF', 'Business Permit Receipt', 'Completed', 'PDF']);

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
