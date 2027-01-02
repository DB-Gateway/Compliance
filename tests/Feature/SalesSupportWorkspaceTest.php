<?php

namespace Tests\Feature;

use App\Models\BusinessPermitApplication;
use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\LtoAccreditation;
use App\Models\LtoDraftItem;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\User;
use App\Notifications\SalesSupportBusinessPermitNotification;
use Database\Seeders\SalesSupportUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SalesSupportWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_support_signs_in_to_its_own_dashboard_and_account_menus(): void
    {
        $user = User::factory()->create(['system_role' => 'sales_support']);

        $this->post(route('login.store'), ['username' => $user->username, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Sales Support Dashboard')
            ->assertDontSee('All Activity')
            ->assertSeeInOrder(['LTO Application', 'Pending', 'Completed', 'LTO Renewal', 'Pending', 'Completed', 'Receive Documents', 'Pending', 'Completed', 'Recent Activity'], false)
            ->assertSee('No LTO activity yet.')
            ->assertDontSee('View LTO Applications')
            ->assertDontSee('View LTO Renewals')
            ->assertDontSee('LTO Accreditation')
            ->assertSee(route('sales-support.applications.index'))
            ->assertSee(route('sales-support.renewals.index'))
            ->assertSee(route('notifications.index'))
            ->assertSee(route('profile.edit'))
            ->assertDontSee('Dealer Development');

        $this->get(route('dashboard', ['activity' => 'renewals']))
            ->assertOk()
            ->assertSee('No LTO renewals yet.');

        $this->get(route('dashboard', ['activity' => ['invalid']]))
            ->assertOk()
            ->assertSee('No LTO activity yet.');

        $this->get(route('notifications.index'))->assertOk();
        $this->get(route('profile.edit'))->assertOk();
    }

    public function test_application_and_renewal_have_distinct_role_protected_pages(): void
    {
        $applications = route('sales-support.applications.index');
        $create = route('sales-support.applications.create');
        $renewals = route('sales-support.renewals.index');

        $this->get($applications)->assertRedirect(route('login'));
        $this->get($create)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->dnd()->create());
        $this->get($applications)->assertForbidden();
        $this->get($create)->assertForbidden();
        $this->get($renewals)->assertForbidden();

        $salesSupport = User::factory()->create(['system_role' => 'sales_support']);
        $this->actingAs($salesSupport)->get($applications)
            ->assertOk()
            ->assertSee('No LTO applications yet.')
            ->assertDontSee('Create LTO Application')
            ->assertDontSee('MAIRDOE account number');
        $this->get($create)->assertRedirect($applications)->assertSessionHas('lto_create_blocked');
        $this->get($applications)->assertOk()
            ->assertSee('data-toast-variant="warning"', false)
            ->assertSee('No dealerships are available to start an LTO application.');
        $this->get($applications)->assertDontSee('No dealerships are available to start an LTO application.');
        $filters = ['search' => 'Cebu', 'status' => 'not-started'];
        $this->get(route('sales-support.applications.create', $filters))
            ->assertRedirect(route('sales-support.applications.index', $filters))
            ->assertSessionHas('lto_create_blocked');
        Storage::fake('local');
        $dealer = $this->dealerWithBusinessPlan();
        $this->get($create)->assertOk()->assertSee($dealer->reference_code);
        $this->get(route('sales-support.applications.create', ['dealer' => $dealer->reference_code]))
            ->assertOk()
            ->assertSee('MAIRDOE account number')
            ->assertDontSee('Date Created')
            ->assertDontSee('aria-label="LTO workflow"', false)
            ->assertDontSee('id="lto-confirmation"', false)
            ->assertSee('id="lto-signed-form"', false)
            ->assertDontSee('unsold-unit list')
            ->assertSee($applications);
        $this->get($renewals)
            ->assertOk()
            ->assertSee('Showing 0 of 0 entries')
            ->assertDontSee('Register Prior Accreditation')
            ->assertDontSee('Preparation Requirements')
            ->assertDontSee('MAIRDOE account number');
        $this->get(route('dnd.dealer-development.index'))->assertForbidden();
        $this->get(route('dealer-network.index'))->assertForbidden();
        $this->get(route('permits-licenses.dealer-compliance.index'))->assertForbidden();

        $temporaryAccount = User::factory()->mustChangePassword()->create(['system_role' => 'sales_support']);
        $this->actingAs($temporaryAccount)->get($renewals)->assertRedirect(route('password.change.show'));

        $inactiveAccount = User::factory()->inactive()->create(['system_role' => 'sales_support']);
        $this->actingAs($inactiveAccount)->get($renewals)->assertRedirect(route('login'));
    }

    public function test_application_draft_validates_persists_and_protects_attachments(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create(['system_role' => 'sales_support']);
        $dealer = $this->dealerWithBusinessPlan();
        $dealer->site->lease()->create(['site_address' => 'Cebu City']);
        $confirmationUrl = route('sales-support.applications.save', ['item' => 'confirmation', 'dealer' => $dealer->reference_code]);
        $this->actingAs($owner)->postJson($confirmationUrl, [])->assertUnprocessable();
        $this->postJson($confirmationUrl, [
            'version' => 0,
            'fields' => ['account-number' => 'ABC-123'],
            'attachments' => [UploadedFile::fake()->create('proof.pdf', 4, 'application/pdf')],
        ])->assertUnprocessable();
        $this->postJson($confirmationUrl, [
            'version' => 0,
            'fields' => ['account-number' => 'ABC-123', 'created-date' => '2026-12-01'],
        ])->assertOk()->assertJsonPath('version', 1)->assertJsonPath('files', []);
        $this->postJson($confirmationUrl, ['version' => 1, 'fields' => ['account-number' => 'UPDATED']])
            ->assertOk()->assertJsonPath('version', 2)->assertJsonPath('files', [])
            ->assertJsonPath('fields.created-date', '2026-12-01');
        $this->postJson($confirmationUrl, ['version' => 1, 'fields' => ['account-number' => 'STALE']])->assertConflict();
        $this->get(route('sales-support.applications.create', ['dealer' => $dealer->reference_code]))
            ->assertSee('UPDATED')
            ->assertDontSee('Date Created');

        $url = route('sales-support.applications.save', ['item' => 'signed-form', 'dealer' => $dealer->reference_code]);
        $fields = [
            'date' => '2026-12-05',
            'business-name' => 'Gateway LTO Dealer Corp.',
            'business-address' => 'Cebu City',
            'contact-number' => '09171234567',
            'email' => 'dealer@example.com',
            'representative' => 'Juan Dela Cruz',
            'designation' => 'Manager',
        ];
        $this->postJson($url, ['version' => 0, 'fields' => $fields])->assertUnprocessable();
        $response = $this->postJson($url, [
            'version' => 0,
            'fields' => $fields,
            'signed_and_notarized' => true,
            'manual_override' => true,
            'attachments' => [UploadedFile::fake()->create('form.pdf', 4, 'application/pdf')],
        ])->assertOk()->assertJsonPath('version', 1);
        $file = $response->json('files.0.url');
        $this->get($file)->assertOk()->assertDownload('form.pdf');
        $this->get($file.'&preview=1')->assertOk()->assertHeader('Content-Disposition', 'inline; filename=form.pdf');
        $this->postJson($url, ['version' => 1, 'fields' => [...$fields, 'designation' => 'Director']])
            ->assertOk()->assertJsonPath('files.0.name', 'form.pdf');
        $this->postJson($url, [
            'version' => 2,
            'signed_and_notarized' => true,
            'manual_override' => true,
            'attachments' => [UploadedFile::fake()->create('replacement.pdf', 4, 'application/pdf')],
        ])->assertOk()->assertJsonPath('files.0.name', 'replacement.pdf')
            ->assertJsonPath('fields.designation', 'DIRECTOR');
        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']))->get($file)->assertNotFound();
        $this->actingAs(User::factory()->dnd()->create())->postJson($url)->assertForbidden();
    }

    public function test_attachment_removal_checks_version_keeps_other_files_and_updates_saved_progress(): void
    {
        $disk = Storage::fake('local');
        $dealer = $this->dealerWithBusinessPlan();
        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']));
        $url = route('sales-support.applications.save', ['item' => 'showroom', 'dealer' => $dealer->reference_code]);
        $response = $this->postJson($url, ['version' => 0, 'attachments' => [
            UploadedFile::fake()->image('front.jpg'), UploadedFile::fake()->image('rear.jpg'),
        ]])->assertOk();
        $originalUrl = $response->json('files.0.url');
        $paths = array_column(LtoDraftItem::where('item_key', 'showroom')->firstOrFail()->files, 'path');

        $this->postJson($url, ['version' => 1, 'remove_indices' => [0, 2]])
            ->assertUnprocessable()->assertJsonValidationErrors('remove_indices');
        $this->postJson($url, [
            'version' => 1, 'remove_indices' => [0], 'attachments' => [UploadedFile::fake()->image('new.jpg')],
        ])->assertUnprocessable()->assertJsonValidationErrors('remove_indices');
        $this->get($originalUrl)->assertOk();
        $this->postJson($url, ['version' => 1, 'remove_indices' => [0]])
            ->assertOk()->assertJsonPath('version', 2)->assertJsonCount(1, 'files')->assertJsonPath('files.0.name', 'rear.jpg');
        $disk->assertMissing($paths[0]);
        $disk->assertExists($paths[1]);
        $this->get($originalUrl)->assertNotFound();
        $this->postJson($url, ['version' => 1, 'remove_indices' => [0]])->assertConflict();
        $disk->assertExists($paths[1]);
        $this->postJson($url, ['version' => 2, 'remove_indices' => [0]])
            ->assertOk()->assertJsonPath('version', 3)->assertJsonPath('files', []);
        $disk->assertMissing($paths[1]);
        $this->get(route('sales-support.applications.index'))->assertOk()
            ->assertViewHas('applications', fn ($rows) => $rows[$dealer->reference_code]['progress']['Photos'] === 'Not Started');
        $this->postJson($url, ['version' => 3])->assertUnprocessable()->assertJsonValidationErrors('attachments');
        $this->postJson($url, ['version' => 3, 'attachments' => [UploadedFile::fake()->image('new.jpg')]])
            ->assertOk()->assertJsonPath('version', 4);
    }

    public function test_document_panels_render_one_shared_upload_action(): void
    {
        Storage::fake('local');
        $dealer = $this->dealerWithBusinessPlan();
        $response = $this->actingAs(User::factory()->create(['system_role' => 'sales_support']))
            ->get(route('sales-support.applications.create', ['dealer' => $dealer->reference_code]))
            ->assertOk();

        $document = new \DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);

        foreach ($xpath->query("//*[@x-data and contains(@x-data, 'ltoItem(')]") as $item) {
            $this->assertStringNotContainsString('@js(', $item->getAttribute('x-data'));
        }

        foreach (['documents-ids' => 5, 'photos' => 4] as $section => $fileCount) {
            $panel = "//*[@id='section-{$section}']";
            $this->assertSame($fileCount, $xpath->query("{$panel}//input[@type='file']")->length);
            $this->assertSame($fileCount, $xpath->query("{$panel}//*[contains(@class, 'dd-dealer-document-upload')]")->length);
            $this->assertSame(0, $xpath->query("{$panel}//button[@type='submit']")->length);
            $this->assertSame(1, $xpath->query("{$panel}//button[normalize-space(.)='Save & Upload']")->length);
            $this->assertSame(1, $xpath->query("{$panel}//button[normalize-space(.)='Edit']")->length);
        }
        $this->assertSame(1, $xpath->query("//*[@data-lifecycle-step='documents-ids']")->length);
        $this->assertSame(0, $xpath->query("//*[@data-lifecycle-step='documents-ids']//li")->length);
        $this->assertSame(1, $xpath->query("//*[@data-lifecycle-step='business-permit']//*[@data-business-permit-validity and @data-validity-state='undated']")->length);
        $this->assertSame(5, $xpath->query("//*[@id='section-documents-ids']//*[contains(@class, 'dd-document-empty')]")->length);
        $this->assertSame(5, $xpath->query("//*[@id='section-documents-ids']//button[starts-with(@aria-label, 'Replace ')]")->length);
        $this->assertSame(5, $xpath->query("//*[@id='section-documents-ids']//button[contains(@class, 'dd-dropzone-remove')]")->length);

        $permitPanel = "//*[@id='section-business-permit']";
        $this->assertSame(0, $xpath->query("{$permitPanel}//input[@type='file']")->length);
        $this->assertSame(0, $xpath->query("{$permitPanel}//button[normalize-space(.)='Save & Upload']")->length);
        $this->assertSame(0, $xpath->query("{$permitPanel}//button[normalize-space(.)='Edit']")->length);
        $this->assertSame(0, $xpath->query("{$permitPanel}//table")->length);
        $this->assertSame(2, $xpath->query("{$permitPanel}//*[@data-business-permit-doc]//*[contains(@class, 'dd-company-document-label')]")->length);
        $this->assertSame(2, $xpath->query("{$permitPanel}//*[@data-business-permit-doc]//*[contains(@class, 'ui-badge')]")->length);
        $response->assertSee('id="gw-feedback"', false)
            ->assertSee('id="ltoRemoveDocumentDialog"', false)
            ->assertSee('id="ltoShowroomPhotosDialog"', false)
            ->assertSee('Upload Photos')
            ->assertDontSee('Unsaved changes')
            ->assertSee('requestRemoveAttachment(', false);
    }

    public function test_representative_presets_are_validated_and_private_to_the_account(): void
    {
        $user = User::factory()->create(['system_role' => 'sales_support']);
        $other = User::factory()->create(['system_role' => 'sales_support']);
        $url = route('sales-support.representative-presets.store');
        $preset = ['representative' => 'Jane Doe', 'designation' => 'Manager', 'residential_address' => '123 Main Street'];
        $this->actingAs($user)->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors(['representative', 'designation', 'residential_address']);
        $created = $this->postJson($url, $preset)->assertCreated()->assertJsonFragment($preset);
        $presetId = $created->json('id');

        // Duplicate name for same user is rejected
        $this->postJson($url, ['representative' => 'jane doe', 'designation' => 'VP', 'residential_address' => '456 Oak Ave'])
            ->assertUnprocessable()->assertJsonValidationErrors('representative');

        $this->getJson(route('sales-support.representative-presets.index'))->assertOk()->assertJsonCount(1)->assertJsonFragment($preset);
        $this->actingAs($other)->getJson(route('sales-support.representative-presets.index'))->assertOk()->assertJsonCount(0);

        // Other user cannot update or delete this user's preset
        $updateUrl = route('sales-support.representative-presets.update', $presetId);
        $destroyUrl = route('sales-support.representative-presets.destroy', $presetId);
        $this->actingAs($other)->putJson($updateUrl, ['representative' => 'Hacked', 'designation' => 'CEO', 'residential_address' => 'Nowhere'])->assertNotFound();
        $this->actingAs($other)->deleteJson($destroyUrl)->assertNotFound();

        // Owner can update and delete preset
        $updated = ['representative' => 'Jane M. Doe', 'designation' => 'Director', 'residential_address' => '789 Pine Road'];
        $this->actingAs($user)->putJson($updateUrl, $updated)->assertOk()->assertJsonFragment($updated);
        $this->actingAs($user)->deleteJson($destroyUrl)->assertOk()->assertJsonPath('deleted', [$presetId]);
        $this->actingAs($user)->getJson(route('sales-support.representative-presets.index'))->assertOk()->assertJsonCount(0);

        // Bulk delete only removes presets owned by the signed-in user
        $mineId = $this->actingAs($user)->postJson($url, $preset)->assertCreated()->json('id');
        $otherId = $this->actingAs($other)->postJson($url, ['representative' => 'Other Rep', 'designation' => 'Lead', 'residential_address' => 'Cebu'])->assertCreated()->json('id');
        $this->actingAs($user)->deleteJson(route('sales-support.representative-presets.destroy-many'), ['ids' => [$mineId, $otherId]])
            ->assertOk()->assertJsonPath('deleted', [$mineId]);
        $this->actingAs($other)->getJson(route('sales-support.representative-presets.index'))->assertOk()->assertJsonCount(1);
    }

    public function test_business_permit_section_auto_reflects_permits_uploads_and_blocks_direct_upload(): void
    {
        Storage::fake('local');
        $dealer = $this->dealerWithBusinessPlan();
        $user = User::factory()->create(['system_role' => 'sales_support']);
        $createUrl = route('sales-support.applications.create', ['dealer' => $dealer->reference_code]);

        $this->actingAs($user)->get($createUrl)
            ->assertOk()
            ->assertSeeInOrder([
                'Business Permit CTC', 'Waiting for Permits & Licenses Team to upload',
                'Business Permit Receipt', 'Waiting for Permits & Licenses Team to upload',
            ]);

        Storage::disk('local')->put('compliance-evidence/business-permits/ctc.pdf', "%PDF-1.4\nCTC\n%%EOF");
        Storage::disk('local')->put('compliance-evidence/business-permits/receipt.pdf', "%PDF-1.4\nReceipt\n%%EOF");
        Storage::disk('local')->put('compliance-evidence/business-permits/issued.pdf', "%PDF-1.4\nPermit\n%%EOF");

        $permit = BusinessPermitApplication::create([
            'site_id' => $dealer->site_id,
            'application_reference' => 'BP-2026-0099',
            'permit_year' => 2026,
            'application_type' => BusinessPermitApplication::TYPE_NEW,
            'status' => BusinessPermitApplication::STATUS_ISSUED,
            'confirmed_expiry_date' => today('Asia/Manila')->addYear(),
            'address_check_status' => 'not_applicable',
            'permit_file_path' => 'compliance-evidence/business-permits/issued.pdf',
            'receipt_number' => 'OR-2026-0099',
            'receipt_file_path' => 'compliance-evidence/business-permits/receipt.pdf',
            'receipt_original_file_name' => 'official-receipt.pdf',
            'ctc_status' => BusinessPermitApplication::CTC_OBTAINED,
            'ctc_file_path' => 'compliance-evidence/business-permits/ctc.pdf',
            'ctc_original_file_name' => 'business-permit-ctc.pdf',
        ]);

        $ctcDownload = route('sales-support.business-permits.file', [$dealer->site_id, 'ctc']);
        $receiptDownload = route('sales-support.business-permits.file', [$dealer->site_id, 'receipt']);

        $this->get($createUrl)
            ->assertOk()
            ->assertSee('data-business-permit-validity data-validity-state="current"', false)
            ->assertSee('datetime="'.today('Asia/Manila')->addYear()->toDateString().'"', false)
            ->assertSee('aria-label="View Business Permit CTC"', false)
            ->assertSee('aria-label="Download Business Permit CTC"', false)
            ->assertSee('aria-label="View Business Permit Receipt"', false)
            ->assertSee('aria-label="Download Business Permit Receipt"', false)
            ->assertSee($ctcDownload, false)
            ->assertSee($receiptDownload, false);

        $this->get($ctcDownload)->assertOk()->assertDownload('business-permit-ctc.pdf');
        $this->get($ctcDownload.'?preview=1')->assertOk()->assertHeader('Content-Disposition', 'inline; filename="business-permit-ctc.pdf"');
        $this->get($receiptDownload)->assertOk()->assertDownload('official-receipt.pdf');

        $permit->update(['confirmed_expiry_date' => today('Asia/Manila')->subDay()]);
        $this->get($createUrl)->assertOk()->assertSee('data-business-permit-validity data-validity-state="expired"', false);
        Storage::disk('local')->delete($permit->permit_file_path);
        $this->get($createUrl)->assertOk()->assertSee('data-business-permit-validity data-validity-state="undated"', false);

        $this->postJson(route('sales-support.applications.save', ['item' => 'business_permit_ctc', 'dealer' => $dealer->reference_code]), [
            'version' => 0,
            'attachments' => [UploadedFile::fake()->create('ctc.pdf', 4, 'application/pdf')],
        ])->assertForbidden();
    }

    public function test_permits_uploading_business_permit_ctc_and_receipt_notifies_active_sales_support(): void
    {
        Storage::fake('local');
        $dealer = $this->dealerWithBusinessPlan();
        $permitsUser = User::factory()->permitsLicenses()->create();
        $activeSalesSupport = User::factory()->create(['system_role' => 'sales_support']);
        $inactiveSalesSupport = User::factory()->inactive()->create(['system_role' => 'sales_support']);
        $dndUser = User::factory()->dnd()->create();

        $application = BusinessPermitApplication::create([
            'site_id' => $dealer->site_id,
            'application_reference' => 'BP-2026-0201',
            'permit_year' => 2026,
            'application_type' => BusinessPermitApplication::TYPE_NEW,
            'status' => BusinessPermitApplication::STATUS_ISSUED,
            'issued_permit_number' => 'BP-ISSUED-201',
        ]);

        $this->actingAs($permitsUser)
            ->post(route('permits-licenses.sites.business-permits.receipt', [$dealer->site_id, $application]), [
                'receipt_number' => 'OR-2026-0201',
                'receipt_file' => UploadedFile::fake()->createWithContent('receipt.pdf', "%PDF-1.4\nReceipt\n%%EOF"),
            ])->assertRedirect();

        $this->actingAs($permitsUser)
            ->post(route('permits-licenses.sites.business-permits.ctc', [$dealer->site_id, $application]), [
                'ctc_status' => BusinessPermitApplication::CTC_OBTAINED,
                'ctc_file' => UploadedFile::fake()->createWithContent('ctc.pdf', "%PDF-1.4\nCTC\n%%EOF"),
            ])->assertRedirect();

        $notifications = $activeSalesSupport->fresh()->notifications;
        $this->assertCount(2, $notifications);
        $this->assertTrue($notifications->every(fn ($n) => $n->type === SalesSupportBusinessPermitNotification::class));

        $titles = $notifications->pluck('data.title')->all();
        $this->assertContains('Business Permit Receipt received', $titles);
        $this->assertContains('Business Permit CTC received', $titles);

        $expectedUrl = route('sales-support.applications.create', ['dealer' => $dealer->reference_code]).'#section-business-permit';
        $this->assertSame($expectedUrl, $notifications->first()->data['action_url']);
        $this->actingAs($activeSalesSupport)->get($expectedUrl)->assertOk()
            ->assertSee('data-document-read="'.route('notifications.item-read', $notifications->first()->id).'"', false)
            ->assertSee('business_permit_ctc')->assertSee('business_permit_receipt');

        $this->assertCount(0, $inactiveSalesSupport->fresh()->notifications);
        $this->assertCount(0, $dndUser->fresh()->notifications);

        $this->actingAs($activeSalesSupport)->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Business Permit CTC received')
            ->assertSee('Business Permit Receipt received')
            ->assertSeeInOrder(['Receive Documents', $dealer->site->operating_name]);
        $this->get(route('sales-support.business-permits.file', [$dealer->site, 'ctc', 'preview' => 1]))->assertOk();
        $this->assertSame('Business Permit Receipt received', $activeSalesSupport->unreadNotifications()->sole()->data['title']);
    }

    public function test_lto_accreditation_section_is_locked_until_checklist_is_complete_and_syncs_record(): void
    {
        $now = Carbon::parse('2026-12-09 01:00:00 Asia/Manila');
        $this->travelTo($now);
        Storage::fake('local');
        $dealer = $this->dealerWithBusinessPlan();
        $user = User::factory()->create(['system_role' => 'sales_support']);
        $createUrl = route('sales-support.applications.create', ['dealer' => $dealer->reference_code]);
        $accUrl = route('sales-support.applications.save', ['item' => LtoDraftItem::ACCREDITATION_KEY, 'dealer' => $dealer->reference_code]);

        // Initially locked on both the top panel and the lifecycle rail.
        $this->actingAs($user)->get($createUrl)
            ->assertOk()
            ->assertSeeInOrder(['section-lto-accreditation', 'section-mairdoe'], false)
            ->assertSee('data-lto-accreditation-locked="true"', false)
            ->assertSee('data-lifecycle-step="lto-accreditation"', false)
            ->assertSeeInOrder(['LTO Accreditation</span>', '>Validity</span>', 'data-lto-accreditation-validity', 'No validity date', '—'], false)
            ->assertSee('class="dd-part-grid-2" x-show="!accreditationLocked"  x-cloak', false)
            ->assertSee('dd-company-document dd-dropzone-locked', false)
            ->assertDontSee('data-lto-accreditation-locked-info', false)
            ->assertSee('LTO Accreditation Number')
            ->assertSee('Validity Date')
            ->assertSee('Upload LTO Accreditation Certificate');

        // Server rejects saving accreditation while checklist is incomplete.
        $this->postJson($accUrl, [
            'version' => 0,
            'fields' => [
                'accreditation-number' => 'LTO-ACC-2026-0099',
                'validity-date' => '2027-12-31',
            ],
            'attachments' => [UploadedFile::fake()->create('accreditation.pdf', 4, 'application/pdf')],
        ])->assertForbidden();

        // Complete all 7 checklist sections (5 Sales Support sections + Business Permit from Permits & Licenses).
        foreach (['issued', 'ctc', 'receipt'] as $file) {
            Storage::disk('local')->put("compliance-evidence/bp/{$file}.pdf", "%PDF-1.4\n{$file}\n%%EOF");
        }
        $permit = BusinessPermitApplication::create([
            'site_id' => $dealer->site_id,
            'application_reference' => 'BP-2026-0300',
            'permit_year' => 2026,
            'confirmed_expiry_date' => today('Asia/Manila')->toDateString(),
            'application_type' => BusinessPermitApplication::TYPE_NEW,
            'status' => BusinessPermitApplication::STATUS_ISSUED,
            'address_check_status' => 'not_applicable',
            'permit_file_path' => 'compliance-evidence/bp/issued.pdf',
            'receipt_number' => 'OR-2026-0300',
            'receipt_file_path' => 'compliance-evidence/bp/receipt.pdf',
            'ctc_status' => BusinessPermitApplication::CTC_OBTAINED,
            'ctc_file_path' => 'compliance-evidence/bp/ctc.pdf',
        ]);
        $items = collect(LtoDraftItem::sections())
            ->except('business-permit')
            ->flatMap(fn ($section) => collect($section['items'])->pluck('key'));
        foreach ($items as $itemKey) {
            if ($itemKey !== 'confirmation') {
                Storage::disk('local')->put('sales-support/lto/'.$itemKey.'.pdf', 'Checklist evidence');
            }
            LtoDraftItem::create([
                'user_id' => $user->id,
                'reference' => $dealer->reference_code,
                'item_key' => $itemKey,
                'fields' => [],
                'files' => $itemKey === 'confirmation' ? [] : [['name' => $itemKey.'.pdf', 'path' => 'sales-support/lto/'.$itemKey.'.pdf']],
                'version' => 1,
            ]);
        }

        foreach ([
            ['status' => BusinessPermitApplication::STATUS_SUBMITTED],
            ['address_check_status' => 'material_mismatch'],
            ['ctc_file_path' => 'compliance-evidence/bp/missing-ctc.pdf'],
            ['permit_file_path' => 'compliance-evidence/bp/missing-permit.pdf'],
        ] as $unready) {
            $original = $permit->only(array_keys($unready));
            $permit->update($unready);
            $this->get($createUrl)->assertOk()->assertSee('data-lto-accreditation-locked="true"', false);
            $this->postJson($accUrl, [
                'version' => 0,
                'fields' => ['accreditation-number' => 'LTO-ACC-2026-0099', 'validity-date' => '2027-12-31'],
                'attachments' => [UploadedFile::fake()->create('accreditation.pdf', 4, 'application/pdf')],
            ])->assertForbidden();
            $permit->update($original);
        }

        $this->travel(1)->day();
        $this->get($createUrl)->assertOk()
            ->assertSee('data-lto-accreditation-locked="true"', false)
            ->assertSee('data-business-permit-validity data-validity-state="expired"', false)
            ->assertSee('Business Permit CTC')->assertSee('Business Permit Receipt');
        $this->postJson($accUrl, [
            'version' => 0,
            'fields' => ['accreditation-number' => 'UPDATED', 'validity-date' => '2027-12-31'],
            'attachments' => [UploadedFile::fake()->create('accreditation.pdf', 4, 'application/pdf')],
        ])->assertForbidden();
        $this->assertDatabaseCount('lto_accreditations', 0);
        $this->travelTo($now);

        Storage::disk('local')->delete('sales-support/lto/secretary_certificate.pdf');
        $this->get($createUrl)->assertOk()->assertSee('data-lto-accreditation-locked="true"', false);
        $this->postJson($accUrl, [
            'version' => 0,
            'fields' => ['accreditation-number' => 'LTO-ACC-2026-0099', 'validity-date' => '2027-12-31'],
            'attachments' => [UploadedFile::fake()->create('accreditation.pdf', 4, 'application/pdf')],
        ])->assertForbidden();
        $this->postJson(route('sales-support.applications.save', ['item' => 'secretary_certificate', 'dealer' => $dealer->reference_code]), [
            'version' => 1,
            'attachments' => [UploadedFile::fake()->create('restored-certificate.pdf', 4, 'application/pdf')],
        ])->assertOk();

        // Now unlocked on the page and accepted by the server.
        $this->get($createUrl)
            ->assertOk()
            ->assertSee('data-lto-accreditation-locked="false"', false)
            ->assertDontSee('class="dd-part-grid-2" x-show="!accreditationLocked"  x-cloak', false)
            ->assertSee('class="dd-part-grid-2" x-show="!accreditationLocked"', false)
            ->assertSeeInOrder(['data-lto-accreditation-validity', 'No validity date', '—'], false);

        $this->postJson($accUrl, [
            'version' => 0,
            'fields' => [
                'accreditation-number' => 'LTO-ACC-2026-0099',
                'validity-date' => '2027-12-31',
            ],
            'attachments' => [UploadedFile::fake()->create('accreditation.pdf', 4, 'application/pdf')],
        ])->assertOk()
            ->assertJsonPath('version', 1)
            ->assertJsonPath('fields.accreditation-number', 'LTO-ACC-2026-0099')
            ->assertJsonPath('fields.validity-date', '2027-12-31')
            ->assertJsonPath('validity', ['date' => '2027-12-31', 'state' => 'current', 'label' => '1 year 22 days left'])
            ->assertJsonPath('files.0.name', 'accreditation.pdf');

        $this->get($createUrl)->assertOk()
            ->assertSeeInOrder(['data-lto-accreditation-validity', 'datetime="2027-12-31"', '1 year 22 days left'], false);

        $this->assertDatabaseHas('lto_accreditations', [
            'site_id' => $dealer->site_id,
            'accreditation_number' => 'LTO-ACC-2026-0099',
            'expires_on' => '2027-12-31 00:00:00',
        ]);

        // Completed LTO Accreditation immediately reflects on the LTO Renewal page.
        $this->get(route('sales-support.renewals.index'))
            ->assertOk()
            ->assertSee('LTO-ACC-2026-0099')
            ->assertSee('Active');

        $this->postJson($accUrl, [
            'version' => 1,
            'fields' => ['accreditation-number' => 'LTO-ACC-2026-0099', 'validity-date' => '2028-12-31'],
            'attachments' => [UploadedFile::fake()->create('replacement-accreditation.pdf', 4, 'application/pdf')],
        ])->assertOk()
            ->assertJsonPath('files.0.name', 'replacement-accreditation.pdf')
            ->assertJsonPath('document_history.0.name', 'accreditation.pdf')
            ->assertJsonPath('document_history.0.validity_date', '2027-12-31')
            ->assertJsonPath('document_history.0.status', 'Superseded');

        $this->postJson($accUrl, [
            'version' => 2,
            'fields' => ['accreditation-number' => 'LTO-ACC-2026-0099', 'validity-date' => '2028-11-30'],
        ])->assertOk()->assertJsonCount(1, 'document_history');

        $this->get($createUrl)->assertOk()
            ->assertSeeInOrder(['id="lto-lto_accreditation"', 'Document History', 'Validity End Date'], false)
            ->assertSee('accreditation.pdf');

    }

    public function test_signed_form_upload_requires_confirmation_and_a_file_but_no_printable_fields(): void
    {
        Storage::fake('local');
        $dealer = $this->dealerWithBusinessPlan();
        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']));
        $this->get(route('sales-support.applications.create', ['dealer' => $dealer->reference_code]))
            ->assertOk()
            ->assertSee('data-dialog-open="ltoSignedFormDialog"', false)
            ->assertSee('I confirm that this document is signed and notarized.');

        $url = route('sales-support.applications.save', ['item' => 'signed-form', 'dealer' => $dealer->reference_code]);
        $this->postJson($url, ['version' => 0, 'signed_and_notarized' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('attachments');
        $this->postJson($url, [
            'version' => 0,
            'attachments' => [UploadedFile::fake()->create('signed.pdf', 4, 'application/pdf')],
        ])->assertUnprocessable()->assertJsonValidationErrors('signed_and_notarized');
        $this->assertDatabaseMissing('lto_draft_items', ['item_key' => 'signed-form']);

        // Unreadable/mismatched file returns 422 mismatch until manually approved.
        $this->postJson($url, [
            'version' => 0,
            'signed_and_notarized' => '1',
            'attachments' => [UploadedFile::fake()->create('signed.pdf', 4, 'application/pdf')],
        ])->assertUnprocessable()->assertJsonPath('mismatch', true);

        // Manual override approves the file anyway.
        $this->postJson($url, [
            'version' => 0,
            'signed_and_notarized' => '1',
            'manual_override' => '1',
            'attachments' => [UploadedFile::fake()->create('signed.pdf', 4, 'application/pdf')],
        ])->assertOk()
            ->assertJsonPath('files.0.name', 'signed.pdf')
            ->assertJsonPath('manual_override', true)
            ->assertJsonPath('fields', []);

        // Removing the signed form file clears files and saved fields so the form resets.
        $this->postJson($url, ['version' => 1, 'remove_indices' => [0]])
            ->assertOk()
            ->assertJsonPath('version', 2)
            ->assertJsonPath('files', [])
            ->assertJsonPath('fields', []);
    }

    public function test_dnd_lease_site_address_is_used_for_both_lto_workflows(): void
    {
        Storage::fake('local');
        $dealer = $this->dealerWithBusinessPlan();
        $dealer->update(['proposed_location' => 'Former Dealer Location']);
        $dealer->site->update(['lease_reference_address' => 'Former Dealer Location']);
        $accreditation = LtoAccreditation::create([
            'site_id' => $dealer->site_id,
            'accreditation_number' => 'ACC-2026-0001',
            'expires_on' => today()->addDays(30),
        ]);
        $applicationUrl = route('sales-support.applications.create', ['dealer' => $dealer->reference_code]);
        $renewalUrl = route('sales-support.renewals.show', $accreditation);
        $sales = User::factory()->create(['system_role' => 'sales_support']);

        $this->actingAs($sales);
        foreach ([$applicationUrl, $renewalUrl] as $url) {
            $this->get($url)->assertOk()
                ->assertViewHas('dealership', fn (array $details) => blank($details['address']))
                ->assertDontSee('Former Dealer Location');
        }

        $this->actingAs(User::factory()->dnd()->create())
            ->postJson(route('dnd.dealer-development.update', $dealer), [
                'submit_action' => 'progress',
                'section' => 'lease-details',
                'lease' => ['site_address' => '45 Lease Avenue, Cebu City'],
            ])->assertOk();
        $this->assertSame('Former Dealer Location', $dealer->fresh()->proposed_location);
        $this->assertSame('45 Lease Avenue, Cebu City', $dealer->site->fresh()->lease_reference_address);
        $dealer->site->update(['lease_reference_address' => 'Stale Site Reference']);

        $this->actingAs($sales);
        foreach ([$applicationUrl, $renewalUrl] as $url) {
            $this->get($url)->assertOk()
                ->assertViewHas('dealership', fn (array $details) => $details['address'] === '45 Lease Avenue, Cebu City')
                ->assertSee('45 Lease Avenue, Cebu City')
                ->assertDontSee('Stale Site Reference');
        }
    }

    public function test_printable_form_validates_and_leaves_the_signed_requirement_pending_until_upload(): void
    {
        Storage::fake('local');
        $dealer = $this->dealerWithBusinessPlan();
        $dealer->site->lease()->create(['site_address' => '45 Lease Avenue, Cebu City']);
        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']));
        $reference = ['dealer' => $dealer->reference_code];
        $create = route('sales-support.applications.create', $reference);
        $export = route('sales-support.applications.printable-form', $reference);
        $this->get($create)->assertOk()->assertSeeInOrder([
            'Residential Address', 'Export Printable PDF', 'Upload Signed &amp; Notarized Form',
        ], false)->assertSee('id="signed-form-business-name"', false)
            ->assertDontSee('signed-form-business-name-hint', false)
            ->assertSee('id="signed-form-business-address"', false)
            ->assertDontSee('signed-form-business-address-hint', false)
            ->assertDontSee('signed-form-residential-address-hint', false)
            ->assertDontSee('Dealer Vehicle Types')->assertDontSee('Documentary Requirements to Mark')
            ->assertDontSee('I confirm that the representative can sign');
        $fields = [
            'date' => '2026-12-05',
            'business-name' => 'Example Motor Corporation',
            'business-address' => '12 Example Drive, Cebu City',
            'contact-number' => '09170000000',
            'email' => 'Dealer@example.test',
            'representative' => 'René Peña',
            'designation' => 'President',
        ];
        $this->postJson($export, ['fields' => $fields])
            ->assertUnprocessable()->assertJsonValidationErrors('fields.residential-address');

        $fields['residential-address'] = '18 Residential Lane, Cebu City';
        $this->postJson($export, ['fields' => [...$fields, 'vehicle-types' => ['other'], 'document-checks' => []]])
            ->assertUnprocessable()->assertJsonValidationErrors('fields');
        $response = $this->postJson($export, ['fields' => $fields])
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertSame(2, preg_match_all('~/Type /Page\b~', $response->getContent()));
        $this->assertDatabaseMissing('lto_draft_items', ['item_key' => 'signed-form']);

        // Uploading the generated PDF automatically reads and fills all fields from date to residential-address.
        $this->postJson(route('sales-support.applications.save', ['item' => 'signed-form', ...$reference]), [
            'version' => 0,
            'signed_and_notarized' => true,
            'attachments' => [UploadedFile::fake()->createWithContent('signed-form.pdf', $response->getContent())],
        ])->assertOk()
            ->assertJsonPath('matched', true)
            ->assertJsonPath('files.0.name', 'signed-form.pdf')
            ->assertJsonPath('fields.date', '2026-12-05')
            ->assertJsonPath('fields.business-name', 'GATEWAY LTO DEALER CORP.')
            ->assertJsonPath('fields.business-address', '12 EXAMPLE DRIVE, CEBU CITY')
            ->assertJsonPath('fields.contact-number', '09170000000')
            ->assertJsonPath('fields.residential-address', '18 RESIDENTIAL LANE, CEBU CITY')
            ->assertJsonPath('fields.representative', 'RENÉ PEÑA')
            ->assertJsonPath('fields.designation', 'PRESIDENT')
            ->assertJsonPath('fields.email', 'Dealer@example.test');
        $this->assertDatabaseHas('lto_draft_items', ['item_key' => 'signed-form', 'reference' => $dealer->reference_code]);

        $this->actingAs(User::factory()->dnd()->create())->postJson($export, [
            'fields' => $fields,
        ])->assertForbidden();
    }

    public function test_application_list_filters_owned_drafts_and_displays_saved_progress(): void
    {
        $owner = User::factory()->create(['system_role' => 'sales_support']);
        $list = route('sales-support.applications.index');
        $this->actingAs($owner);

        $this->get($list)->assertDontSee(LtoDraftItem::REFERENCE);

        $record = [
            'user_id' => $owner->id,
            'reference' => LtoDraftItem::REFERENCE,
            'fields' => [],
            'files' => [['name' => 'proof.pdf', 'path' => 'proof.pdf']],
            'version' => 1,
        ];
        Storage::fake('local');
        Storage::disk('local')->put('proof.pdf', 'Checklist evidence');
        LtoDraftItem::create($record + ['item_key' => 'confirmation']);

        $this->get(route('sales-support.applications.index', [
            'search' => 'cebu south', 'company' => 'legacy', 'stage' => 'application-form', 'status' => 'in-progress',
        ]))->assertOk()
            ->assertSeeInOrder([
                'Dealer Status',
                'Dealer &amp; Company',
                'Receive Documents',
                'Last Updated',
                'LTO Application Progress',
            ], false)
            ->assertSeeInOrder([
                LtoDraftItem::REFERENCE,
                'Gateway Motors Cebu South',
                '2 Pending',
                'Business Permit',
                'CTC Business Permit',
                'Pending',
                'Business Permit Receipt',
                'Pending',
                'MAIRDOE Account',
                'Completed',
                'Application Form',
                'Not Started',
                'Documents &amp; IDs',
                'Not Started',
                'Business Permit',
                'Not Started',
                'Photos',
                'Not Started',
            ], false)
            ->assertSee(route('sales-support.applications.create', ['dealer' => LtoDraftItem::REFERENCE]))
            ->assertSee(route('sales-support.applications.create', ['dealer' => LtoDraftItem::REFERENCE]).'#section-business-permit', false);

        LtoDraftItem::create($record + ['item_key' => 'business_permit_ctc']);
        $this->get(route('sales-support.applications.index'))
            ->assertOk()
            ->assertSeeInOrder([
                '1 Pending',
                'Business Permit',
                'CTC Business Permit',
                'Complete',
                'Business Permit Receipt',
                'Pending',
                'Business Permit',
                'In Progress',
            ]);

        foreach (['search' => 'missing dealer', 'stage' => 'photos', 'status' => 'ready'] as $filter => $value) {
            $this->get(route('sales-support.applications.index', [$filter => $value]))
                ->assertOk()->assertSee('No applications match your filters.')
                ->assertViewHas('applications', fn ($rows) => $rows->isEmpty());
        }

        $remaining = collect(LtoDraftItem::sections())
            ->flatMap(fn ($section) => collect($section['items'])->pluck('key'))
            ->reject(fn ($key) => in_array($key, ['confirmation', 'business_permit_ctc'], true));
        foreach ($remaining as $key) {
            LtoDraftItem::create($record + ['item_key' => $key]);
        }
        $this->get(route('sales-support.applications.index', ['status' => 'ready']))
            ->assertOk()
            ->assertSeeInOrder([
                LtoDraftItem::REFERENCE,
                'MAIRDOE Account',
                'Completed',
                'Business Permit',
                'Completed',
            ])
            ->assertDontSee('0 files');
        $pendingUrl = route('sales-support.applications.index', ['progress' => 'pending']);
        $completedUrl = route('sales-support.applications.index', ['progress' => 'completed']);
        $this->get(route('dashboard'))->assertOk()->assertSee($pendingUrl)->assertSee($completedUrl)
            ->assertViewHas('workflowCounts.applications', ['pending' => 1, 'completed' => 0]);
        $this->get($pendingUrl)->assertOk()->assertSee(LtoDraftItem::REFERENCE);
        $this->get($completedUrl)->assertOk()->assertViewHas('applications', fn ($rows) => $rows->isEmpty());
        LtoDraftItem::create($record + ['item_key' => LtoDraftItem::ACCREDITATION_KEY]);
        $this->get(route('dashboard'))->assertOk()
            ->assertViewHas('workflowCounts.applications', ['pending' => 0, 'completed' => 1]);
        $this->get($pendingUrl)->assertOk()->assertViewHas('applications', fn ($rows) => $rows->isEmpty());
        $this->get($completedUrl)->assertOk()->assertSee(LtoDraftItem::REFERENCE);
        $this->get(route('sales-support.applications.index', ['dealer' => LtoDraftItem::REFERENCE, 'progress' => 'completed']))
            ->assertOk()->assertSee('id="lto-filter-receive-documents"', false)->assertSee('id="lto-filter-updated"', false)
            ->assertViewHas('applications', fn ($rows) => $rows->sole()['reference_code'] === LtoDraftItem::REFERENCE);
        $this->get(route('sales-support.applications.index', ['updated' => 'custom', 'updated_from' => '2000-01-01', 'updated_to' => '2000-01-02']))
            ->assertOk()->assertViewHas('applications', fn ($rows) => $rows->isEmpty());
        $this->get(route('sales-support.applications.index', ['search' => ['invalid'], 'status' => 'unknown']))
            ->assertOk()->assertSee(LtoDraftItem::REFERENCE);

        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']))->get($list)
            ->assertOk()->assertSee('No LTO applications yet.')->assertDontSee(LtoDraftItem::REFERENCE);
    }

    public function test_new_draft_requires_a_saved_approved_dnd_business_plan_and_confirmed_notice_of_award(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $sales = User::factory()->create(['system_role' => 'sales_support']);
        $company = Company::create(['legal_name' => 'Gateway LTO Integration Corp.', 'legal_address' => 'Cebu City']);

        $this->actingAs($dnd)->postJson(route('dnd.dealer-development.store'), [
            'company_id' => (string) $company->id,
            'company_name' => $company->legal_name,
            'dealer_name' => 'Gateway LTO Integration Dealer',
            'facility_classification' => '3S (Sales, Service, Spare Parts)',
            'facility_type' => 'Main Dealership',
            'facility_hub' => 'Standalone',
            'section' => 'dealer-information',
            'submit_action' => 'draft',
        ])->assertOk();
        $dealer = DealerApplication::sole();

        $list = route('sales-support.applications.index');
        $create = route('sales-support.applications.create', ['dealer' => $dealer->reference_code]);
        $save = route('sales-support.applications.save', ['item' => 'invoice', 'dealer' => $dealer->reference_code]);
        $payload = fn () => ['version' => 0, 'attachments' => [UploadedFile::fake()->create('invoice.pdf', 4, 'application/pdf')]];

        $this->actingAs($sales)->get($create)->assertForbidden();
        $this->get($list)->assertDontSee($dealer->reference_code);
        $this->postJson($save, $payload())->assertForbidden();
        $this->postJson(route('sales-support.applications.save', 'invoice'), $payload())->assertForbidden();
        $dealer->update(['bp_status' => 'approved']);
        $this->postJson($save, $payload())->assertForbidden();

        $this->actingAs($dnd)->post(route('dnd.dealer-development.update', $dealer), [
            'payload' => json_encode([
                'submit_action' => 'progress',
                'section' => 'documents',
                'documents' => ['business_plan' => ['status' => 'approved']],
            ], JSON_THROW_ON_ERROR),
            'files' => ['bp_final_file_input' => UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\nPlan\n%%EOF")],
        ], ['Accept' => 'application/json'])->assertOk();
        $dealer->refresh()->update(['bp_status' => 'submitted']);

        $this->actingAs($sales)->get($create)->assertForbidden();
        $this->get($list)->assertDontSee($dealer->reference_code);
        $this->postJson($save, $payload())->assertForbidden();
        $dealer->update(['bp_status' => 'approved']);
        $plan = $dealer->bpFile;
        $planContents = Storage::disk('local')->get($plan->file_path);
        Storage::disk('local')->delete($plan->file_path);
        $this->get($create)->assertForbidden();
        $this->get($list)->assertDontSee($dealer->reference_code);
        $this->postJson($save, $payload())->assertForbidden();
        $this->get(route('sales-support.applications.create'))->assertRedirect($list)->assertSessionHas('lto_create_blocked');
        $this->assertDatabaseCount('lto_draft_items', 0);

        Storage::disk('local')->put($plan->file_path, $planContents);
        $this->get($list)->assertDontSee($dealer->reference_code);
        $this->postJson($save, $payload())->assertForbidden();

        $this->actingAs($dnd)->post(route('dnd.dealer-development.update', $dealer), [
            'payload' => json_encode(['submit_action' => 'progress', 'section' => 'documents']),
            'files' => ['noa_award_file_input' => UploadedFile::fake()->createWithContent('award.pdf', "%PDF-1.4\nAward\n%%EOF")],
        ], ['Accept' => 'application/json'])->assertOk();
        $this->actingAs($sales)->get($list)->assertDontSee($dealer->reference_code);
        $this->get($create)->assertForbidden();

        $this->actingAs($dnd)->postJson(route('dnd.dealer-development.update', $dealer), [
            'submit_action' => 'progress',
            'section' => 'documents',
            'documents' => ['notice_of_award' => ['status' => 'signed_and_notarized']],
        ])->assertOk();
        $this->postJson(route('dnd.dealer-development.update', $dealer), [
            'submit_action' => 'progress',
            'section' => 'lease-details',
            'lease' => ['site_address' => 'Cebu LTO Integration Address'],
        ])->assertOk();

        $this->actingAs($sales)->get(route('sales-support.applications.index', ['status' => 'not-started']))
            ->assertOk()
            ->assertSeeInOrder([
                $dealer->reference_code,
                'Gateway LTO Integration Dealer',
                'MAIRDOE Account',
                'Not Started',
                'Photos',
                'Not Started',
            ])
            ->assertDontSee('Create LTO Application')
            ->assertDontSee('Business Permit for LTO')
            ->assertDontSee('<th scope="col">Application</th>', false)
            ->assertSee('href="'.e($create).'">'.e($dealer->site->operating_name).'</a>', false);

        foreach (['issued', 'ctc', 'receipt'] as $file) {
            Storage::disk('local')->put("compliance-evidence/permits/{$file}.pdf", "%PDF-1.4\n{$file}\n%%EOF");
        }
        BusinessPermitApplication::create([
            'site_id' => $dealer->site_id,
            'application_reference' => 'BP-2026-0001',
            'permit_year' => 2026,
            'application_type' => BusinessPermitApplication::TYPE_NEW,
            'status' => BusinessPermitApplication::STATUS_ISSUED,
            'confirmed_expiry_date' => today('Asia/Manila')->addYear(),
            'address_check_status' => 'not_applicable',
            'permit_file_path' => 'compliance-evidence/permits/issued.pdf',
            'receipt_number' => 'OR-2026-0001',
            'receipt_file_path' => 'compliance-evidence/permits/receipt.pdf',
            'ctc_status' => BusinessPermitApplication::CTC_OBTAINED,
            'ctc_file_path' => 'compliance-evidence/permits/ctc.pdf',
        ]);
        $this->get(route('sales-support.applications.index', ['status' => 'not-started']))
            ->assertOk()
            ->assertSeeInOrder([
                $dealer->reference_code,
                'Business Permit',
                'Completed',
            ])
            ->assertDontSee('0 files');
        $this->get(route('sales-support.applications.create'))->assertSee($dealer->reference_code);
        $this->get($create)->assertOk()->assertSee('Gateway LTO Integration Dealer')->assertSee('Cebu LTO Integration Address');
        $reopened = $this->postJson($save, $payload())->assertOk();
        $this->get($list)->assertSee($dealer->reference_code)
            ->assertSee('href="'.e($create).'">'.e($dealer->site->operating_name).'</a>', false)
            ->assertViewHas('applications', fn ($applications) => $applications->count() === 1);
        $this->get(route('sales-support.applications.index', ['status' => 'not-started']))
            ->assertViewHas('applications', fn ($rows) => $rows->isEmpty());
        $this->get(route('sales-support.applications.create'))->assertRedirect($list)->assertSessionHas('lto_create_blocked');

        $dealer->update(['bp_status' => 'submitted']);
        $this->get($create)->assertOk()->assertSee('invoice.pdf');
        $secondDealer = $this->dealerWithBusinessPlan();
        $secondSave = route('sales-support.applications.save', ['item' => 'invoice', 'dealer' => $secondDealer->reference_code]);
        $this->postJson($secondSave, $payload())->assertOk();
        $this->get(route('sales-support.applications.index'))->assertSee($dealer->reference_code)->assertSee($secondDealer->reference_code);
        $this->get(route('sales-support.applications.index', ['dealer' => $dealer->reference_code, 'status' => 'in-progress']))
            ->assertOk()->assertViewHas('applications', fn ($rows) => $rows->sole()['reference_code'] === $dealer->reference_code);

        $otherUser = User::factory()->create(['system_role' => 'sales_support']);
        $this->actingAs($otherUser)->get($create)->assertForbidden();
        $this->get($reopened->json('files.0.url'))->assertNotFound();
    }

    private function dealerWithBusinessPlan(): DealerApplication
    {
        $site = Site::create([
            'company_id' => Company::firstOrCreate(['legal_name' => 'Gateway LTO Dealer Corp.'], ['legal_address' => 'Cebu City'])->id,
            'reference_code' => Site::nextReferenceCode(),
            'operating_name' => 'Gateway LTO Dealer',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
        ]);
        $path = 'dnd/plan-'.$site->id.'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\nPlan\n%%EOF");
        $file = SiteFile::create([
            'site_id' => $site->id,
            'context' => 'bp_final_file_input',
            'original_file_name' => 'plan.pdf',
            'file_path' => $path,
        ]);

        $award = $file->replicate();
        $award->fill(['context' => 'noa_award_file_input', 'original_file_name' => 'award.pdf'])->save();

        return DealerApplication::create([
            'reference_code' => $site->reference_code,
            'site_id' => $site->id,
            'bp_status' => 'approved',
            'bp_file_id' => $file->id,
            'noa_status' => 'signed_and_notarized',
            'noa_file_id' => $award->id,
        ]);
    }

    public function test_application_list_sorts_last_updated_across_pages_and_preserves_filters(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']));
        $references = [];
        foreach (range(1, 26) as $index) {
            $dealer = $this->dealerWithBusinessPlan();
            $references[] = $dealer->reference_code;
            DB::table('dealer_applications')->where('id', $dealer->id)
                ->update(['updated_at' => now()->startOfDay()->addMinutes($index)]);
        }

        $base = ['search' => 'Gateway'];
        $url = fn (array $query = []) => route('sales-support.applications.index', $base + $query);
        $this->get($url())->assertOk()->assertSee('aria-sort="descending"', false)
            ->assertViewHas('applications', fn ($rows) => $rows->keys()->first() === $references[25]);
        $this->get($url(['sort' => 'asc']))->assertOk()->assertSee('aria-sort="ascending"', false)
            ->assertSee('name="sort" value="asc"', false)
            ->assertSee($url(['sort' => 'asc', 'page' => 2]))
            ->assertViewHas('applications', fn ($rows) => $rows->keys()->first() === $references[0]);
        $this->get($url(['sort' => 'asc', 'page' => 2]))->assertOk()
            ->assertViewHas('applications', fn ($rows) => $rows->keys()->all() === array_slice($references, 10, 10));
        $this->get($url(['sort' => 'invalid']))->assertOk()->assertSee('aria-sort="descending"', false)
            ->assertViewHas('applications', fn ($rows) => $rows->keys()->first() === $references[25]);
        foreach (['dealer_status', 'dealer', 'requests', 'updated', 'progress'] as $column) {
            $this->get($url(['sort_by' => $column, 'sort' => 'asc']))->assertOk()->assertSee('aria-sort="ascending"', false)
                ->assertViewHas('pagination', fn ($page) => str_contains($page->nextPageUrl(), 'sort_by='.$column));
        }
    }

    public function test_application_renewal_and_activity_tables_keep_filters_across_pages(): void
    {
        Storage::fake('local');
        $sales = User::factory()->create(['system_role' => 'sales_support']);
        foreach (range(1, 26) as $index) {
            $dealer = $this->dealerWithBusinessPlan();
            LtoAccreditation::create([
                'site_id' => $dealer->site_id,
                'accreditation_number' => 'TEST-'.$index,
                'expires_on' => today('Asia/Manila')->addDays(15),
            ]);
        }
        $this->actingAs($sales);

        $cases = [
            ['sales-support.applications.index', ['search' => 'Gateway'], 'applications'],
            ['sales-support.renewals.index', ['status' => 'expiring'], 'rows'],
            ['dashboard', ['activity' => 'applications'], 'activityRows'],
        ];
        foreach ($cases as [$route, $filters, $key]) {
            $fragment = $route === 'dashboard' ? '#recent-activity' : '';
            $this->get(route($route, $filters))->assertOk()
                ->assertViewHas($key, fn ($rows) => $rows->count() === ($route === 'dashboard' ? 5 : 10))
                ->assertViewHas('pagination', fn ($page) => $page->total() === 26)
                ->assertSee(route($route, $filters + ['page' => 2]).$fragment);
            $this->get(route($route, $filters + ['page' => 100]))->assertOk()
                ->assertViewHas($key, fn ($rows) => $rows->count() === ($route === 'dashboard' ? 1 : 6))
                ->assertViewHas('pagination', fn ($page) => $page->currentPage() === ($route === 'dashboard' ? 6 : 3));
        }
    }

    public function test_showroom_saves_multiple_images_and_rejects_documents(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']));
        $dealer = $this->dealerWithBusinessPlan();
        $url = route('sales-support.applications.save', ['item' => 'showroom', 'dealer' => $dealer->reference_code]);
        $files = UploadedFile::fake();
        $this->postJson($url, ['version' => 0, 'attachments' => [$files->create('bad.pdf', 4, 'application/pdf')]])
            ->assertUnprocessable();
        $first = $this->postJson($url, ['version' => 0, 'attachments' => [
            $files->create('left.jpg', 4, 'image/jpeg'), $files->create('right.jpg', 4, 'image/jpeg'),
        ]])->assertOk()->assertJsonCount(2, 'files');

        $appended = $this->postJson($url, [
            'version' => $first->json('version'),
            'append_attachments' => '1',
            'attachments' => [$files->create('center.jpg', 4, 'image/jpeg')],
        ])->assertOk()->assertJsonCount(3, 'files');

        $replaced = $this->postJson($url, [
            'version' => $appended->json('version'),
            'append_attachments' => '1',
            'remove_indices' => [0],
            'attachments' => [$files->create('angle-new.jpg', 4, 'image/jpeg')],
        ])->assertOk()->assertJsonCount(3, 'files');

        $this->assertSame(
            ['right.jpg', 'center.jpg', 'angle-new.jpg'],
            array_column($replaced->json('files'), 'name')
        );
    }

    public function test_missing_lto_attachment_returns_not_found_for_its_owner(): void
    {
        $disk = Storage::fake('local');
        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']));
        $dealer = $this->dealerWithBusinessPlan();
        $saved = $this->postJson(route('sales-support.applications.save', ['item' => 'invoice', 'dealer' => $dealer->reference_code]), [
            'version' => 0,
            'attachments' => [UploadedFile::fake()->create('invoice.pdf', 4, 'application/pdf')],
        ])->assertOk();
        $draft = LtoDraftItem::query()->sole();
        $disk->delete($draft->files[0]['path']);

        $this->get($saved->json('files.0.url'))->assertNotFound();
        $this->get($saved->json('files.0.url').'&preview=1')->assertNotFound();
    }

    public function test_feature_flag_hides_and_blocks_lto_workspace(): void
    {
        config(['compliance.features.sales_support' => false]);
        $salesSupport = User::factory()->create(['system_role' => 'sales_support']);

        $this->actingAs($salesSupport)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Sales Support Dashboard')
            ->assertDontSee('Recent Activity')
            ->assertDontSee(route('sales-support.applications.index'));
        $this->get(route('sales-support.applications.index'))->assertNotFound();
        $this->get(route('sales-support.applications.create'))->assertNotFound();
        $this->get(route('profile.edit'))->assertOk();
    }

    public function test_administrator_can_provision_a_sales_support_user(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.users.index'))->assertSee('Sales Support');

        $this->post(route('admin.users.store'), [
            'name' => 'Sales Support Staff',
            'username' => 'sales-staff',
            'system_role' => 'sales_support',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('users', [
            'username' => 'sales-staff',
            'system_role' => 'sales_support',
            'department' => 'Sales Support',
            'must_change_password' => true,
        ]);
    }

    public function test_bootstrap_account_retains_its_password_when_reseeded(): void
    {
        config([
            'auth.admin_bootstrap_password' => 'admin-test-password',
            'auth.permits_licenses_bootstrap_password' => null,
            'auth.bir_bootstrap_password' => null,
            'auth.sales_support_bootstrap_password' => 'initial-test-password',
        ]);
        $this->seed();

        config(['auth.sales_support_bootstrap_password' => 'different-test-password']);
        $this->seed(SalesSupportUserSeeder::class);

        $user = User::where('username', 'sales-support')->sole();
        $this->assertSame('sales_support', $user->system_role);
        $this->assertTrue($user->must_change_password);
        $this->assertTrue(Hash::check('initial-test-password', $user->password));
    }
}
