<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\LtoDraftItem;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\User;
use Database\Seeders\SalesSupportUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
            ->assertSeeInOrder(['All Activity', 'New LTO Application', 'LTO Renewal', 'Recent Activity'])
            ->assertSee('No LTO activity yet.')
            ->assertDontSee('View LTO Applications')
            ->assertDontSee('View LTO Renewals')
            ->assertSee('LTO Accreditation')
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
            ->assertSee('Create LTO Application')
            ->assertSee($create)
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
            ->assertDontSee('aria-label="LTO workflow"', false)
            ->assertDontSee('id="lto-confirmation"', false)
            ->assertSee('id="lto-signed-form"', false)
            ->assertDontSee('unsold-unit list')
            ->assertSee($applications);
        $this->get($renewals)
            ->assertOk()
            ->assertSee('Accreditations Due for Renewal')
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
        \Illuminate\Support\Facades\Storage::fake('local');
        $owner = User::factory()->create(['system_role' => 'sales_support']);
        $dealer = $this->dealerWithBusinessPlan();
        $confirmationUrl = route('sales-support.applications.save', ['item' => 'confirmation', 'dealer' => $dealer->reference_code]);
        $this->actingAs($owner)->postJson($confirmationUrl, [])->assertUnprocessable();
        $this->postJson($confirmationUrl, [
            'version' => 0,
            'fields' => ['account-number' => 'ABC-123'],
            'attachments' => [\Illuminate\Http\UploadedFile::fake()->create('proof.pdf', 4, 'application/pdf')],
        ])->assertUnprocessable();
        $this->postJson($confirmationUrl, [
            'version' => 0,
            'fields' => ['account-number' => 'ABC-123'],
        ])->assertOk()->assertJsonPath('version', 1)->assertJsonPath('files', []);
        $this->postJson($confirmationUrl, ['version' => 1, 'fields' => ['account-number' => 'UPDATED']])
            ->assertOk()->assertJsonPath('version', 2)->assertJsonPath('files', []);
        $this->postJson($confirmationUrl, ['version' => 1, 'fields' => ['account-number' => 'STALE']])->assertConflict();
        $this->get(route('sales-support.applications.create', ['dealer' => $dealer->reference_code]))->assertSee('UPDATED');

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
            'attachments' => [\Illuminate\Http\UploadedFile::fake()->create('form.pdf', 4, 'application/pdf')],
        ])->assertOk()->assertJsonPath('version', 1);
        $file = $response->json('files.0.url');
        $this->get($file)->assertOk()->assertDownload('form.pdf');
        $this->get($file.'&preview=1')->assertOk()->assertHeader('Content-Disposition', 'inline; filename=form.pdf');
        $this->postJson($url, ['version' => 1, 'fields' => [...$fields, 'designation' => 'Director']])
            ->assertOk()->assertJsonPath('files.0.name', 'form.pdf');
        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']))->get($file)->assertNotFound();
        $this->actingAs(User::factory()->dnd()->create())->postJson($url)->assertForbidden();
    }

    public function test_multi_document_panels_render_one_shared_upload_action(): void
    {
        Storage::fake('local');
        $dealer = $this->dealerWithBusinessPlan();
        $response = $this->actingAs(User::factory()->create(['system_role' => 'sales_support']))
            ->get(route('sales-support.applications.create', ['dealer' => $dealer->reference_code]))
            ->assertOk();

        $document = new \DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);

        foreach (['secretary-certificate' => 3, 'business-permit' => 2, 'photos' => 4] as $section => $fileCount) {
            $panel = "//*[@id='section-{$section}']";
            $this->assertSame($fileCount, $xpath->query("{$panel}//input[@type='file']")->length);
            $this->assertSame(0, $xpath->query("{$panel}//button[@type='submit']")->length);
            $this->assertSame(1, $xpath->query("{$panel}//button[normalize-space(.)='Save & Upload']")->length);
        }
    }

    public function test_printable_form_validates_and_leaves_the_signed_requirement_pending_until_upload(): void
    {
        Storage::fake('local');
        $dealer = $this->dealerWithBusinessPlan();
        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']));
        $reference = ['dealer' => $dealer->reference_code];
        $create = route('sales-support.applications.create', $reference);
        $export = route('sales-support.applications.printable-form', $reference);
        $this->get($create)->assertOk()->assertSeeInOrder([
            'Affiant Residential Address', 'Export Printable PDF', 'Upload Signed &amp; Notarized Form',
        ], false)->assertDontSee('Dealer Vehicle Types')->assertDontSee('Documentary Requirements to Mark')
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

        $this->postJson(route('sales-support.applications.save', ['item' => 'signed-form', ...$reference]), [
            'version' => 0,
            'fields' => json_encode($fields, JSON_THROW_ON_ERROR),
            'attachments' => [UploadedFile::fake()->create('signed-form.pdf', 4, 'application/pdf')],
        ])->assertOk()->assertJsonPath('files.0.name', 'signed-form.pdf')
            ->assertJsonPath('fields.residential-address', '18 RESIDENTIAL LANE, CEBU CITY')
            ->assertJsonPath('fields.representative', 'RENÉ PEÑA')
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
        LtoDraftItem::create($record + ['item_key' => 'confirmation']);

        $this->get(route('sales-support.applications.index', [
            'search' => 'cebu south', 'company' => 'legacy', 'stage' => 'application-form', 'status' => 'in-progress',
        ]))->assertOk()->assertSeeInOrder([
            LtoDraftItem::REFERENCE, 'Gateway Motors Cebu South', 'Application Form', 'In progress', '1/7',
        ])->assertSee(route('sales-support.applications.create', ['dealer' => LtoDraftItem::REFERENCE]));

        foreach (['search' => 'missing dealer', 'stage' => 'invoice', 'status' => 'ready'] as $filter => $value) {
            $this->get(route('sales-support.applications.index', [$filter => $value]))
                ->assertOk()->assertSee('No applications match your filters.')->assertDontSee(LtoDraftItem::REFERENCE);
        }

        $remaining = collect(LtoDraftItem::sections())
            ->flatMap(fn ($section) => collect($section['items'])->pluck('key'))->reject(fn ($key) => $key === 'confirmation');
        foreach ($remaining as $key) {
            LtoDraftItem::create($record + ['item_key' => $key]);
        }
        $this->get(route('sales-support.applications.index', ['status' => 'ready']))
            ->assertOk()->assertSeeInOrder([LtoDraftItem::REFERENCE, 'Requirements complete', 'Ready', '7/7']);
        $this->get(route('sales-support.applications.index', ['search' => ['invalid'], 'status' => 'unknown']))
            ->assertOk()->assertSee(LtoDraftItem::REFERENCE);

        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']))->get($list)
            ->assertOk()->assertSee('No LTO applications yet.')->assertDontSee(LtoDraftItem::REFERENCE);
    }

    public function test_new_draft_requires_a_saved_approved_dnd_business_plan(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $sales = User::factory()->create(['system_role' => 'sales_support']);
        $company = Company::create(['legal_name' => 'Gateway LTO Integration Corp.', 'legal_address' => 'Cebu City']);

        $this->actingAs($dnd)->postJson(route('dnd.dealer-development.store'), [
            'company_id' => (string) $company->id,
            'company_name' => $company->legal_name,
            'dealer_name' => 'Gateway LTO Integration Dealer',
            'proposed_location' => 'Cebu LTO Integration Address',
            'facility_classification' => '3S (Sales, Service, Spare Parts)',
            'facility_type' => 'Main Dealership',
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
        $this->get(route('sales-support.applications.index', ['status' => 'not-started']))
            ->assertOk()
            ->assertSeeInOrder([$dealer->reference_code, 'Gateway LTO Integration Dealer', 'Not started', '0/7 sections'])
            ->assertDontSee('<th scope="col">Application</th>', false)
            ->assertSee('href="'.e($create).'">'.e($dealer->reference_code).'</a>', false);
        $this->get(route('sales-support.applications.create'))->assertSee($dealer->reference_code);
        $this->get($create)->assertOk()->assertSee('Gateway LTO Integration Dealer')->assertSee('Cebu LTO Integration Address');
        $reopened = $this->postJson($save, $payload())->assertOk();
        $this->get($list)->assertSee($dealer->reference_code)
            ->assertSee('href="'.e($create).'">'.e($dealer->reference_code).'</a>', false)
            ->assertViewHas('applications', fn ($applications) => $applications->count() === 1);
        $this->get(route('sales-support.applications.index', ['status' => 'not-started']))
            ->assertDontSee($dealer->reference_code);
        $this->get(route('sales-support.applications.create'))->assertRedirect($list)->assertSessionHas('lto_create_blocked');

        $dealer->update(['bp_status' => 'submitted']);
        $this->get($create)->assertOk()->assertSee('invoice.pdf');
        $secondDealer = $this->dealerWithBusinessPlan();
        $secondSave = route('sales-support.applications.save', ['item' => 'invoice', 'dealer' => $secondDealer->reference_code]);
        $this->postJson($secondSave, $payload())->assertOk();
        $this->get(route('sales-support.applications.index'))->assertSee($dealer->reference_code)->assertSee($secondDealer->reference_code);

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

        return DealerApplication::create([
            'reference_code' => DealerApplication::nextReferenceCode(),
            'site_id' => $site->id,
            'bp_status' => 'approved',
            'bp_file_id' => $file->id,
        ]);
    }

    public function test_showroom_saves_multiple_images_and_rejects_documents(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']));
        $dealer = $this->dealerWithBusinessPlan();
        $url = route('sales-support.applications.save', ['item' => 'showroom', 'dealer' => $dealer->reference_code]);
        $files = \Illuminate\Http\UploadedFile::fake();
        $this->postJson($url, ['version' => 0, 'attachments' => [$files->create('bad.pdf', 4, 'application/pdf')]])
            ->assertUnprocessable();
        $this->postJson($url, ['version' => 0, 'attachments' => [
            $files->create('left.jpg', 4, 'image/jpeg'), $files->create('right.jpg', 4, 'image/jpeg'),
        ]])->assertOk()->assertJsonCount(2, 'files');
    }

    public function test_missing_lto_attachment_returns_not_found_for_its_owner(): void
    {
        $disk = \Illuminate\Support\Facades\Storage::fake('local');
        $this->actingAs(User::factory()->create(['system_role' => 'sales_support']));
        $dealer = $this->dealerWithBusinessPlan();
        $saved = $this->postJson(route('sales-support.applications.save', ['item' => 'invoice', 'dealer' => $dealer->reference_code]), [
            'version' => 0,
            'attachments' => [\Illuminate\Http\UploadedFile::fake()->create('invoice.pdf', 4, 'application/pdf')],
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
