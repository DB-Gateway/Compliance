<?php

namespace Tests\Feature\PermitsLicenses;

use App\Models\BusinessPermitApplication;
use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\LtoAccreditation;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SitePermit;
use App\Models\SitePrerequisiteDecision;
use App\Models\User;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BusinessPermitLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_support_request_follows_business_permit_checklist_unlock_on_both_accounts(): void
    {
        $permits = User::factory()->permitsLicenses()->create();
        $sales = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $site = $this->createReadySite($permits);
        $site->update(['origin_type' => Site::ORIGIN_DND_PROPOSAL]);
        $fileIds = [];
        foreach (['business-plan', 'award'] as $name) {
            $path = "dnd-sites/{$site->id}/{$name}.pdf";
            Storage::disk('local')->put($path, 'evidence');
            $fileIds[] = SiteFile::create(['site_id' => $site->id, 'context' => $name, 'original_file_name' => "{$name}.pdf", 'file_path' => $path, 'mime_type' => 'application/pdf', 'file_size' => 8, 'uploaded_by' => $permits->id])->id;
        }
        DealerApplication::create(['site_id' => $site->id, 'reference_code' => 'DD-2026-555', 'bp_status' => 'approved', 'bp_file_id' => $fileIds[0], 'noa_status' => 'signed_and_notarized', 'noa_file_id' => $fileIds[1]]);
        $sanitaryPath = $site->currentPermits()->where('permit_type', SitePermit::TYPE_SANITARY_PERMIT)->sole()->file_path;
        Storage::disk('local')->delete($sanitaryPath);
        $salesList = route('sales-support.applications.index');
        $permitsList = route('permits-licenses.dealer-compliance.index');
        $dashboard = route('permits-licenses.dashboard');

        $this->actingAs($sales)->get($salesList)->assertOk()->assertDontSee('Business Permit for LTO');
        $this->get(route('dashboard'))->assertViewHas('sentRequestCounts', ['permits' => 0, 'inventory' => 0, 'completed' => 0]);
        $this->actingAs($permits)->get($permitsList)->assertOk()->assertDontSee('>To Sales Support</p>', false);
        $this->get($dashboard)->assertViewHas('documentRequestCounts', fn ($counts) => $counts['lto_received'] === 0);
        $this->get($dashboard)->assertViewHas('completedDocumentRequestCounts', ['received' => 0, 'sent' => 1]);
        $this->get(route('permits-licenses.dealer-compliance.index', ['document_request' => 'sent_completed']))
            ->assertOk()->assertSee($site->operating_name)->assertSee('<span>Completed</span>', false)->assertDontSee('0 files');
        $this->actingAs(User::factory()->dnd()->create())->get(route('dashboard'))
            ->assertViewHas('workflow', fn ($data) => $data['counts']['received_requests_completed'] === 1);
        $this->get(route('dnd.dealer-development.index', ['document_request' => 'incoming_completed']))
            ->assertOk()->assertSee($site->operating_name)->assertSee('<span>Completed</span>', false);

        Storage::disk('local')->put($sanitaryPath, 'sanitary');
        $evaluation = app(GreenPrerequisiteEvaluator::class)->evaluate($site->fresh());
        $this->assertTrue($evaluation['ready_for_business_permit'], json_encode($evaluation['blocking_reasons']));
        $this->actingAs($sales)->get($salesList)->assertOk()->assertSeeInOrder(['2 Pending', 'Business Permit for LTO']);
        $this->get(route('dashboard'))->assertViewHas('sentRequestCounts', ['permits' => 1, 'inventory' => 0, 'completed' => 0]);
        $this->get(route('dashboard', ['activity' => 'request_permits']))->assertSee($site->operating_name);
        $this->actingAs($permits)->get($permitsList)->assertOk()->assertSeeInOrder(['5 Pending', 'To DND', 'To Sales Support']);
        $this->get($dashboard)->assertViewHas('documentRequestCounts', fn ($counts) => $counts['lto_received'] === 1);
        $this->get($dashboard)->assertViewHas('completedDocumentRequestCounts', ['received' => 0, 'sent' => 1]);

        foreach (['permit', 'ctc', 'receipt'] as $name) {
            Storage::disk('local')->put("compliance-evidence/{$name}.pdf", 'file');
        }
        BusinessPermitApplication::create([
            'site_id' => $site->id, 'application_reference' => 'BP-TEST-555', 'permit_year' => now()->year,
            'application_type' => BusinessPermitApplication::TYPE_NEW, 'status' => BusinessPermitApplication::STATUS_ISSUED,
            'confirmed_expiry_date' => today('Asia/Manila')->addYear(), 'address_check_status' => 'not_applicable',
            'permit_file_path' => 'compliance-evidence/permit.pdf', 'receipt_number' => 'OR-555',
            'receipt_file_path' => 'compliance-evidence/receipt.pdf', 'ctc_status' => BusinessPermitApplication::CTC_OBTAINED,
            'ctc_file_path' => 'compliance-evidence/ctc.pdf',
        ]);
        $accreditation = LtoAccreditation::create(['site_id' => $site->id, 'expires_on' => today('Asia/Manila')->addDays(5)]);
        $this->actingAs($sales)->post(route('sales-support.renewals.notify-inventory', $accreditation))->assertRedirect();
        $this->get(route('dashboard'))->assertViewHas('sentRequestCounts', ['permits' => 0, 'inventory' => 1, 'completed' => 1]);
        $salesComplete = $this->get($salesList)->assertSee('<span>Completed</span>', false)->assertDontSee('0 files');
        $salesDom = new \DOMDocument;
        $salesDom->loadHTML($salesComplete->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $salesXpath = new \DOMXPath($salesDom);
        $this->assertSame(1, $salesXpath->query('//td[@data-label="Receive Documents"]//button[contains(@class, "ui-badge-resolved")]')->length);
        $permitComplete = $this->actingAs($permits)->get($permitsList)->assertSeeInOrder(['<span>3 Pending</span>', 'To DND', 'To Sales Support', '<span>Completed</span>', 'From DND'], false)->assertDontSee('0 files');
        $this->get($dashboard)->assertViewHas('completedDocumentRequestCounts', ['received' => 1, 'sent' => 1]);
        $this->get(route('permits-licenses.dealer-compliance.index', ['document_request' => 'received_completed']))->assertSee($site->operating_name);
        foreach (['', SitePermit::TYPE_BFP_FSIC] as $type) {
            $this->get(route('permits-licenses.renewals.index', ['document_request' => 'received_completed', 'permit_type' => $type]))
                ->assertOk()->assertViewHas('rows', fn ($rows) => $rows->pluck('site_id')->unique()->values()->all() === [$site->id]);
            $this->get(route('permits-licenses.renewals.index', ['document_request' => 'lto_received', 'permit_type' => $type]))
                ->assertOk()->assertViewHas('rows', fn ($rows) => $rows->isEmpty());
        }
        $permitDom = new \DOMDocument;
        $permitDom->loadHTML($permitComplete->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $permitXpath = new \DOMXPath($permitDom);
        $this->assertSame(1, $permitXpath->query('//td[@data-label="Submit Documents"]//*[@data-permit-request-trigger]')->length);
        $this->assertSame(1, $permitXpath->query('//td[@data-label="Submit Documents"]//p[normalize-space(.)="To DND"]')->length);
        $this->assertSame(1, $permitXpath->query('//td[@data-label="Submit Documents"]//p[normalize-space(.)="To Sales Support"]')->length);
        $this->assertSame(1, $permitXpath->query('//td[@data-label="Submit Documents" or @data-label="Receive Documents"]//*[contains(@class, "ui-badge-resolved")]')->length);
        $this->actingAs($sales);
        $task = $accreditation->inventoryTask()->sole();
        Storage::disk('local')->put('signed-unsold.pdf', 'signed');
        $task->update(['completed_at' => now(), 'signed_path' => 'signed-unsold.pdf']);
        $this->get(route('dashboard'))->assertViewHas('sentRequestCounts', ['permits' => 0, 'inventory' => 0, 'completed' => 2]);
        $this->get(route('dashboard', ['activity' => 'request_completed']))->assertViewHas('pagination', fn ($page) => $page->total() === 2);

        Storage::disk('local')->delete($sanitaryPath);
        $this->actingAs($sales)->get($salesList)->assertDontSee('Business Permit for LTO');
        $this->actingAs($permits)->get($permitsList)->assertDontSee('>To Sales Support</p>', false);
    }

    public function test_draft_handoff_files_notify_sales_support_when_issued(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15 12:00', 'Asia/Manila'));
        config(['compliance.features.sales_support' => true]);
        $officer = User::factory()->permitsLicenses()->create();
        $sales = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $site = $this->createReadySite($officer);
        $route = route('permits-licenses.sites.business-permits.record', $site);
        $data = ['save_progress' => 1, 'ctc_status' => BusinessPermitApplication::CTC_OBTAINED, 'receipt_number' => 'OR-12'];
        $pdf = fn ($name) => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\nPermit\n%%EOF");

        $this->actingAs($officer)->post($route, $data + [
            'receipt_file' => $pdf('receipt.pdf'),
            'ctc_file' => $pdf('ctc.pdf'),
        ])->assertSessionHasNoErrors();

        $draft = $site->businessPermitApplications()->sole();
        $this->assertFalse($draft->isIssued());
        $this->assertSame(0, $sales->notifications()->count());

        $this->post($route, $data + [
            'draft_id' => $draft->id,
            'issued_permit_number' => 'BP-12',
            'permit_file' => $pdf('permit.pdf'),
        ])->assertSessionHasNoErrors();

        $this->assertTrue($draft->fresh()->isLtoBusinessPermitReady());
        $this->assertSame(['ctc', 'receipt'], $sales->notifications()->sole()->data['document_types']);

        $issuedData = $data + ['issued_id' => $draft->id, 'issued_permit_number' => 'BP-12'];
        $this->post($route, $issuedData)->assertSessionHasNoErrors();
        $this->assertSame(1, $sales->notifications()->count());

        $this->travel(1)->seconds();
        $this->post($route, $issuedData + ['receipt_file' => $pdf('replacement.pdf')])->assertSessionHasNoErrors();
        $this->assertSame(2, $sales->notifications()->count());
        $this->assertSame(['receipt'], $sales->notifications()->latest()->firstOrFail()->data['document_types']);
    }

    public function test_permit_expiry_uses_manila_calendar_days_including_cutoff(): void
    {
        $asOf = CarbonImmutable::parse('2026-12-14 16:30', 'UTC');
        foreach ([
            new SitePermit(['expiry_date' => '2027-02-15']),
            new BusinessPermitApplication(['status' => BusinessPermitApplication::STATUS_ISSUED, 'confirmed_expiry_date' => '2027-02-15']),
        ] as $permit) {
            $this->assertTrue($permit->isExpiringWithinMonths(2, $asOf));
            $this->assertFalse($permit->isExpiringWithinMonths(2, $asOf->subDay()));
            $expiresToday = CarbonImmutable::parse('2027-02-14 16:30', 'UTC');
            $this->assertFalse($permit->isExpired($expiresToday));
            $this->assertTrue($permit->isExpired($expiresToday->addDay()));
        }
    }

    public function test_permit_package_removes_only_explicitly_cleared_draft_files(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $site = $this->createReadySite($user);
        $disk = Storage::disk('local');
        $record = route('permits-licenses.sites.business-permits.record', $site);
        $data = ['save_progress' => 1, 'ctc_status' => 'obtained'];
        $pdf = fn () => UploadedFile::fake()->createWithContent('file.pdf', "%PDF-1.4\nPermit\n%%EOF");
        $this->actingAs($user)->post($record, $data + [
            'permit_file' => $pdf(), 'receipt_file' => $pdf(), 'ctc_file' => $pdf(),
        ])->assertSessionHasNoErrors();
        $draft = $site->businessPermitApplications()->sole();
        $this->post($record, $data + ['draft_id' => $draft->id, 'remove_files' => ['permit', 'receipt']])
            ->assertSessionHasNoErrors();
        $disk->assertMissing([$draft->permit_file_path, $draft->receipt_file_path]);
        $disk->assertExists($draft->ctc_file_path);
        $this->assertNull($draft->refresh()->permit_file_path);
        $this->assertNull($draft->receipt_file_path);
        $this->post($record, $data + ['draft_id' => $draft->id, 'remove_files' => ['ctc']])->assertSessionHasNoErrors();
        $disk->assertMissing($draft->ctc_file_path);
    }

    public function test_partial_package_keeps_files_when_reopened_and_completed(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $site = $this->createReadySite($user);
        $record = route('permits-licenses.sites.business-permits.record', $site);
        $show = route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']);
        $data = ['save_progress' => 1, 'ctc_status' => 'pending'];
        $pdf = fn ($name) => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\nPermit\n%%EOF");
        $plannedExpiry = now('Asia/Manila')->endOfYear()->subDay()->toDateString();
        $this->actingAs($user)->post($record, $data + [
            'permit_file' => $pdf('early.pdf'),
            'printed_expiry_date' => $plannedExpiry,
        ])->assertSessionHasNoErrors();
        $draft = $site->businessPermitApplications()->sole();
        $this->assertSame(BusinessPermitApplication::STATUS_PREPARING, $draft->status);
        $dashboard = route('permits-licenses.dashboard');
        $directory = fn (string $status) => route('permits-licenses.dealer-compliance.index', [
            'stage' => 'business-permit', 'status' => $status,
        ]);
        $this->get($dashboard)->assertOk()
            ->assertViewHas('businessPermitStatusCounts', ['pending' => 1, 'completed' => 0]);
        $this->get($directory('pending'))->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('site.id')->all() === [$site->id]);
        $this->get($directory('completed'))->assertOk()->assertViewHas('rows', fn ($rows) => $rows->isEmpty());
        $bfp = $site->currentPermit(SitePermit::TYPE_BFP_FSIC);
        $bfpExpiry = $bfp->expiry_date;
        $bfp->update(['expiry_date' => now('Asia/Manila')->subDay()]);
        $this->get($show)->assertOk()
            ->assertSee('early.pdf')->assertSee('name="draft_id"', false)
            ->assertSeeInOrder(['data-lifecycle-step="bfp"', 'data-lifecycle-step="business-permit"', 'data-bp-locked-card', 'No validity date'], false)
            ->assertDontSee('datetime="'.$plannedExpiry.'"', false)
            ->assertDontSee('Planned validity');
        $bfp->update(['expiry_date' => $bfpExpiry]);
        $this->post($record, $data + ['draft_id' => $draft->id, 'issued_permit_number' => 'BP-12',
            'receipt_number' => 'OR-12', 'receipt_file' => $pdf('receipt.pdf')])->assertSessionHasNoErrors();
        $this->assertTrue($draft->fresh()->isIssued());
        $this->get($dashboard)->assertOk()
            ->assertViewHas('businessPermitStatusCounts', ['pending' => 0, 'completed' => 1]);
        $this->get($directory('pending'))->assertOk()->assertViewHas('rows', fn ($rows) => $rows->isEmpty());
        $this->get($directory('completed'))->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('site.id')->all() === [$site->id]);
        $this->assertSame($draft->permit_file_path, $draft->fresh()->permit_file_path);
        $this->get(route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']))
            ->assertOk()->assertSee('name="issued_id"', false)->assertSee('Save Changes')->assertSee('BP-12')
            ->assertSee('data-business-permit-status="issued"', false)
            ->assertSee('aria-label="Preview Business Permit"', false)
            ->assertDontSee('Planned validity')
            ->assertSeeInOrder(['id="rail-doc-business-permit-permit"', 'datetime=', 'id="rail-doc-business-permit-receipt"', 'aria-label="Preview Official Receipt"', '>n/a</span>'], false)
            ->assertDontSee('Saved file ·')
            ->assertSee('savedFiles.receipt?.url', false);
        $site->currentPermits()->where('permit_type', SitePermit::TYPE_BFP_FSIC)->update(['expiry_date' => now()->subDay()]);
        $this->post($record, $data + ['issued_id' => $draft->id, 'issued_permit_number' => 'BP-13',
            'receipt_number' => 'OR-12'])->assertSessionHasNoErrors();
        $updated = $site->businessPermitApplications()->sole();
        $this->assertSame('BP-13', $updated->issued_permit_number);
        $this->assertSame($draft->permit_file_path, $updated->permit_file_path);
        $this->assertTrue($updated->isIssued());
        $this->post($record, $data + ['issued_permit_number' => 'BP-14', 'receipt_number' => 'OR-12',
            'printed_expiry_date' => ($updated->permit_year + 1).'-12-31'])->assertSessionHasNoErrors();
        $current = $site->businessPermitApplications()->sole();
        $this->assertSame($updated->permit_year, $current->permit_year);
        $this->assertSame('BP-14', $current->issued_permit_number);
        $this->get(route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits', 'new_year' => 1]))
            ->assertOk()->assertSee('BP-14')->assertDontSee('Record another year');
    }

    public function test_checklist_unlocks_recording_and_rechecks_documents_when_saving(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $site = $this->createReadySite($user);
        $show = route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']);
        $record = route('permits-licenses.sites.business-permits.record', $site);
        $this->actingAs($user)->get($show)->assertOk()
            ->assertSee('id="bp-package-number"', false)
            ->assertSee('data-bp-locked="false"', false)
            ->assertDontSee('Confirm required')
            ->assertSee('Is CTC Business Permit Secured?')
            ->assertSee('Upload Business Permit Receipt')
            ->assertSee('Upload CTC Business Permit');

        $pdf = fn ($name) => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\nPermit\n%%EOF");
        $data = [
            'issued_permit_number' => 'BUS-1638',
            'issued_date' => '2026-03-24',
            'printed_address' => $site->lease_reference_address,
            'permit_file' => $pdf('permit.pdf'),
            'receipt_number' => 'OR-628',
            'receipt_file' => $pdf('receipt.pdf'),
            'ctc_status' => 'obtained',
            'ctc_file' => $pdf('copy.pdf'),
        ];
        $this->actingAs(User::factory()->dnd()->create())->post($record, $data)->assertForbidden();
        $this->actingAs($user);
        $bfp = $site->currentPermits()->where('permit_type', SitePermit::TYPE_BFP_FSIC)->firstOrFail();
        $bfp->update(['expiry_date' => now()->subDay()]);
        $this->post($record, $data)->assertSessionHasErrors('business_permit', null, 'recordBusinessPermit');
        $this->assertDatabaseCount('business_permit_applications', 0);
        $this->assertEmpty(Storage::disk('local')->allFiles('compliance-evidence/business-permits'));

        $bfp->update(['expiry_date' => now()->addMonth()]);
        $this->post($record, [...$data, 'ctc_file' => null, 'receipt_file' => null])
            ->assertSessionHasErrors(['ctc_file', 'receipt_file'], null, 'recordBusinessPermit');
        $this->post($record, $data)->assertSessionHasNoErrors();
        $application = $site->businessPermitApplications()->sole();
        $this->assertTrue($application->isIssued());
        $this->assertTrue($application->hasReceipt());
        $this->assertTrue($application->hasCtc());
        $this->assertSame('2026-12-31', $application->confirmed_expiry_date->toDateString());
        foreach ([$application->permit_file_path, $application->receipt_file_path, $application->ctc_file_path] as $path) {
            Storage::disk('local')->assertExists($path);
        }
        $this->post($record, $data)->assertSessionHasErrors('business_permit', null, 'recordBusinessPermit');
        $this->assertCount(3, Storage::disk('local')->allFiles('compliance-evidence/business-permits'));
        $this->get($show)->assertOk()->assertSee('BUS-1638')->assertSee('OR-628');
    }

    public function test_direct_recording_accepts_a_confirmed_printed_date_and_pending_receipt_and_ctc(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $site = $this->createReadySite($user);
        $record = route('permits-licenses.sites.business-permits.record', $site);
        $data = [
            'issued_permit_number' => 'BUS-924',
            'printed_expiry_date' => '2027-03-14',
            'permit_file' => UploadedFile::fake()->createWithContent('permit.pdf', "%PDF-1.4\nPermit\n%%EOF"),
            'ctc_status' => 'pending',
        ];
        $this->actingAs($user)->post($record, $data)->assertSessionHasNoErrors();
        $application = $site->businessPermitApplications()->sole();
        $this->assertSame('2027-03-14', $application->confirmed_expiry_date->toDateString());
        $this->assertNull($application->issued_date);
        $this->assertNull($application->printed_address);
        $this->assertSame(2027, $application->permit_year);
        $this->assertTrue($application->expiry_override_confirmed);
        $this->assertFalse($application->hasReceipt());
        $this->assertFalse($application->hasCtc());
    }

    public function test_optional_document_can_unlock_the_form_and_be_made_required_again(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $site = $this->createReadySite($user);
        $site->permits()->where('permit_type', SitePermit::TYPE_SANITARY_PERMIT)->delete();
        $show = route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits', 'section' => 'business-permit']);
        $update = route('permits-licenses.sites.prerequisites.update', [$site, SitePermit::TYPE_SANITARY_PERMIT]);
        $optional = ['applicability' => 'not_applicable', 'not_applicable_reason' => 'Marked optional in the Compliance checklist.', 'return_section' => 'business-permit'];
        $this->actingAs($user)->get($show)->assertOk()
            ->assertSeeInOrder(['id="sanitary-heading"', 'Set as optional — Sanitary Permit', 'id="permit-panel-actions-sanitary"'], false)
            ->assertDontSee('Confirm required')
            ->assertSee('data-bp-locked="true"', false)
            ->assertSee('<fieldset class="pl-permit-fieldset" disabled :disabled="!packageReady">', false)
            ->assertSee('id="bp-package-number"', false)
            ->assertSee('id="bp-package-validity"', false)
            ->assertSee('id="bp-package-file"', false)
            ->assertSee('id="bp-package-receipt-file"', false)
            ->assertSee('Is CTC Business Permit Secured?')
            ->assertSee('id="bp-package-ctc"', false)
            ->assertSee('id="bp-package-ctc-file"', false)
            ->assertSee('Complete the Compliance checklist to unlock Business Permit fields.');
        $this->put(route('permits-licenses.sites.prerequisites.update', [$site, SitePermit::TYPE_BFP_FSIC]), $optional)
            ->assertSessionHasErrors('applicability');
        $this->put($update, $optional)->assertSessionHasNoErrors()->assertRedirect($show);
        $this->assertDatabaseHas('site_prerequisite_decisions', [
            'site_id' => $site->id,
            'prerequisite_key' => SitePermit::TYPE_SANITARY_PERMIT,
            'applicability' => SitePrerequisiteDecision::NOT_APPLICABLE,
            'not_applicable_reason' => $optional['not_applicable_reason'],
            'decided_by' => $user->id,
        ]);
        $this->get($show)->assertOk()
            ->assertSee('Set as required — Sanitary Permit')
            ->assertSee('data-lifecycle-step="sanitary"', false)
            ->assertDontSee('data-bp-locked-node', false)
            ->assertDontSee('data-bp-locked-card', false)
            ->assertSee('data-bp-locked="false"', false)
            ->assertSee('<fieldset class="pl-permit-fieldset"  :disabled="!packageReady">', false)
            ->assertSee('id="bp-package-number"', false)
            ->assertSee('data-bp-ctc-upload', false)
            ->assertSee('x-bind:disabled="!packageReady || !businessPermitComplete || ctc !== \'obtained\'"', false);
        $this->put($update, ['applicability' => 'applicable', 'return_section' => 'business-permit'])
            ->assertSessionHasNoErrors()->assertRedirect($show);
        $this->get($show)->assertOk()
            ->assertSee('data-bp-locked="true"', false)
            ->assertSee('<fieldset class="pl-permit-fieldset" disabled :disabled="!packageReady">', false)
            ->assertSee('id="bp-package-number"', false);
    }

    public function test_business_permit_fields_are_visible_and_locked_until_checklist_completes(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $site = $this->createReadySite($user);
        $site->permits()->where('permit_type', SitePermit::TYPE_SANITARY_PERMIT)->delete();
        $show = route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits', 'section' => 'business-permit']);

        // Locked state: all three sections show a single-line locked notice while fields stay hidden until checklist completes.
        $this->actingAs($user)->get($show)->assertOk()
            ->assertSee('data-bp-locked="true"', false)
            ->assertSeeInOrder(['data-lifecycle-step="bfp"', 'data-lifecycle-step="business-permit"', 'data-bp-locked-card', 'No validity date'], false)
            ->assertDontSee('Planned validity')
            ->assertSee('<fieldset class="pl-permit-fieldset" disabled :disabled="!packageReady">', false)
            ->assertSee('id="bp-section-permit"', false)
            ->assertSee('id="bp-section-receipt"', false)
            ->assertSee('id="bp-section-ctc"', false)
            ->assertSee('Business Permit Receipt')
            ->assertSee('CTC Business Permit')
            ->assertSee('Complete the Compliance checklist to unlock Business Permit fields.')
            ->assertSee('Complete the Compliance checklist to unlock Business Permit Receipt fields.')
            ->assertSee('Complete the Compliance checklist to unlock CTC Business Permit fields.')
            ->assertSee('class="pl-permit-form" x-show="packageReady" x-transition.opacity.duration.200ms  x-cloak', false)
            ->assertSee('Business Permit Number')
            ->assertSee('id="bp-package-number"', false)
            ->assertSee('Validity Date')
            ->assertSee('id="bp-package-validity"', false)
            ->assertSee('Upload Business Permit')
            ->assertSee('id="bp-package-file"', false)
            ->assertSee('Upload Business Permit Receipt')
            ->assertSee('id="bp-package-receipt-file"', false)
            ->assertSee('Is CTC Business Permit Secured?')
            ->assertSee('id="bp-package-ctc"', false)
            ->assertSee('Upload CTC Business Permit')
            ->assertSee('id="bp-package-ctc-file"', false)
            ->assertSee('data-bp-ctc-upload', false);

        // Completing the checklist unlocks the Business Permit form while keeping CTC upload locked until Yes is selected.
        $this->put(route('permits-licenses.sites.prerequisites.update', [$site, SitePermit::TYPE_SANITARY_PERMIT]), [
            'applicability' => 'not_applicable',
            'not_applicable_reason' => 'Marked optional in the Compliance checklist.',
            'return_section' => 'business-permit',
        ])->assertSessionHasNoErrors();

        $this->get($show)->assertOk()
            ->assertSee('data-bp-locked="false"', false)
            ->assertSee('<fieldset class="pl-permit-fieldset"  :disabled="!packageReady">', false)
            ->assertSee('data-business-permit-status="not-started"', false)
            ->assertDontSee('Ready to record')
            ->assertSee('id="bp-section-permit"', false)
            ->assertSee('id="bp-section-receipt"', false)
            ->assertSee('id="bp-section-ctc"', false)
            ->assertSee('id="bp-package-number"', false)
            ->assertSee('Is CTC Business Permit Secured?')
            ->assertSee('Select Yes to unlock the upload.')
            ->assertSee('x-bind:disabled="!packageReady || !businessPermitComplete || ctc !== \'obtained\'"', false);
    }

    public function test_expiring_business_permit_appears_in_dashboard_and_filtered_sites(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $site = $this->createReadySite($user);
        $site->businessPermitApplications()->create([
            'application_reference' => 'BP-TEST-001',
            'application_type' => BusinessPermitApplication::TYPE_NEW,
            'permit_year' => now()->year,
            'status' => BusinessPermitApplication::STATUS_ISSUED,
            'confirmed_expiry_date' => now()->addWeek()->toDateString(),
        ]);
        $this->actingAs($user)->get(route('dashboard'))->assertViewHas('metrics', fn ($metrics) => $metrics['expiring_total'] === 1);
        $directory = route('permits-licenses.dealer-compliance.index', ['readiness' => 'expiring']);
        $this->get(route('permits-licenses.sites.index', ['readiness' => 'expiring']))->assertRedirect($directory);
        $this->get($directory)
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('site.id')->all() === [$site->id]);
    }

    public function test_stale_correction_request_cannot_reopen_an_issued_permit(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $site = $this->createReadySite($user);
        $application = $site->businessPermitApplications()->create([
            'application_reference' => 'BP-TEST-002',
            'application_type' => BusinessPermitApplication::TYPE_NEW,
            'permit_year' => now()->year,
            'status' => BusinessPermitApplication::STATUS_SUBMITTED,
        ]);

        // Model the competing issuance committing immediately after route binding.
        $issued = false;
        BusinessPermitApplication::retrieved(function ($bound) use ($application, &$issued): void {
            if (! $issued && $bound->is($application)) {
                $issued = true;
                BusinessPermitApplication::whereKey($bound->id)->update(['status' => BusinessPermitApplication::STATUS_ISSUED]);
            }
        });
        $this->actingAs($user)->post(route('permits-licenses.sites.business-permits.lgu-correction', [$site, $application]), [
            'lgu_correction_notes' => 'Review the corrected filing.',
        ])->assertSessionHasErrors('business_permit');
        $this->assertTrue($application->fresh()->isIssued());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'business_permit_lgu_correction_flagged']);
    }

    public function test_address_repair_preserves_reviews_against_the_current_reference(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $site = $this->createReadySite($user);
        $attributes = [
            'application_reference' => 'BP-TEST-003',
            'application_type' => BusinessPermitApplication::TYPE_NEW,
            'permit_year' => now()->year,
            'status' => BusinessPermitApplication::STATUS_ISSUED,
            'printed_address' => 'Old Street, Manila',
            'compared_reference_address' => 'Old Street, Manila',
            'address_check_status' => SitePermit::ADDRESS_MATCHED,
        ];
        $stale = $site->businessPermitApplications()->create($attributes);
        $reviewed = $site->businessPermitApplications()->create([
            ...$attributes,
            'application_reference' => 'BP-TEST-004',
            'compared_reference_address' => $site->lease_reference_address,
            'address_check_status' => SitePermit::ADDRESS_CONFIRMED_SAME_SITE,
            'address_reviewed_by' => $user->id,
        ]);

        $migration = require database_path('migrations/2026_11_28_000001_recheck_issued_permit_addresses.php');
        $migration->up();
        $this->assertSame(SitePermit::ADDRESS_MATERIAL_MISMATCH, $stale->fresh()->address_check_status);
        $this->assertSame($site->lease_reference_address, $stale->fresh()->compared_reference_address);
        $this->assertSame(SitePermit::ADDRESS_CONFIRMED_SAME_SITE, $reviewed->fresh()->address_check_status);
        $this->assertEquals($user->id, $reviewed->fresh()->address_reviewed_by);
    }

    public function test_references_continue_beyond_display_width_and_reserve_distinct_numbers(): void
    {
        $site = $this->createReadySite(User::factory()->permitsLicenses()->create());
        $year = now('Asia/Manila')->year;
        foreach ([999, 1000] as $number) {
            $copy = $site->replicate();
            $copy->reference_code = "DEALER-{$year}-{$number}";
            $copy->save();
        }
        foreach ([9999, 10000] as $number) {
            $site->businessPermitApplications()->create([
                'application_reference' => "BP-{$year}-{$number}",
                'permit_year' => $year,
                'application_type' => BusinessPermitApplication::TYPE_NEW,
            ]);
        }

        $this->assertSame("DEALER-{$year}-1001", Site::nextReferenceCode());
        $this->assertSame("DEALER-{$year}-1002", Site::nextReferenceCode());
        $this->assertSame("BP-{$year}-10001", BusinessPermitApplication::nextReference($year));
        $this->assertSame("BP-{$year}-10002", BusinessPermitApplication::nextReference($year));
        $nextYear = $year + 1;
        $this->assertSame("BP-{$nextYear}-0001", BusinessPermitApplication::nextReference($nextYear));
    }

    private function createReadySite(User $actor): Site
    {
        Storage::fake('local');

        $company = Company::create([
            'legal_name' => 'Gateway Motors Philippines Inc.',
            'legal_address' => '1188 EDSA Balintawak, Quezon City 1106',
        ]);

        $site = Site::create([
            'reference_code' => 'SITE-2026-500',
            'company_id' => $company->id,
            'operating_name' => 'Gateway Manila Flagship',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'facility_type' => Site::FACILITY_TYPE_MAIN,
            'facility_classification' => '3S',
            'has_workshop' => true,
            'project_type' => Site::PROJECT_GROUND_UP,
            'lease_reference_address' => '1520 Paz St., Paco, Manila 1007',
        ]);

        $future = now('Asia/Manila')->addMonths(8)->toDateString();

        // Upload mandatory DND/baseline + BFP + Sanitary + DTI
        foreach ([
            SitePermit::TYPE_LEASE_CONTRACT => null,
            SitePermit::TYPE_TAX_DECLARATION => null,
            SitePermit::TYPE_RPT_DOCUMENT => $future,
            SitePermit::TYPE_BUILDING_PERMIT => null,
            SitePermit::TYPE_OCCUPANCY_PERMIT => null,
            SitePermit::TYPE_BFP_FSIC => $future,
            SitePermit::TYPE_SANITARY_PERMIT => $future,
            SitePermit::TYPE_DTI_PERMIT => $future,
        ] as $type => $expiry) {
            $path = "compliance-evidence/site-permits/{$type}.pdf";
            Storage::disk('local')->put($path, $type);
            SitePermit::create([
                'site_id' => $site->id,
                'permit_type' => $type,
                'version_number' => 1,
                'is_current' => true,
                'permit_number' => strtoupper($type).'-2026-01',
                'issued_date' => now('Asia/Manila')->subMonth()->toDateString(),
                'expiry_date' => $expiry,
                'dti_star_rating' => $type === SitePermit::TYPE_DTI_PERMIT ? 4 : null,
                'file_path' => $path,
                'original_file_name' => "{$type}.pdf",
                'mime_type' => 'application/pdf',
                'file_size' => 1024,
                'file_sha256' => hash('sha256', $type),
                'printed_address' => in_array($type, SitePermit::ADDRESS_CHECKED_TYPES, true) ? $site->lease_reference_address : null,
                'compared_reference_address' => in_array($type, SitePermit::ADDRESS_CHECKED_TYPES, true) ? $site->lease_reference_address : null,
                'address_check_status' => in_array($type, SitePermit::ADDRESS_CHECKED_TYPES, true) ? SitePermit::ADDRESS_MATCHED : SitePermit::ADDRESS_NOT_APPLICABLE,
                'uploaded_by' => $actor->id,
            ]);
        }

        foreach ([
            SitePermit::TYPE_DEALER_DENR,
            SitePermit::TYPE_PCO_DENR_ACCREDITATION,
            SitePermit::TYPE_DEALER_HWGR,
        ] as $naKey) {
            SitePrerequisiteDecision::create([
                'site_id' => $site->id,
                'prerequisite_key' => $naKey,
                'applicability' => SitePrerequisiteDecision::NOT_APPLICABLE,
                'not_applicable_reason' => 'Not required by local city hall for this business permit cycle.',
                'decided_by' => $actor->id,
                'decided_at' => now(),
            ]);
        }

        return $site;
    }

    public function test_missing_prerequisite_file_blocks_recording_an_issued_business_permit(): void
    {
        $officer = User::factory()->permitsLicenses()->create();
        $site = $this->createReadySite($officer);
        $path = $site->currentPermits()->where('permit_type', SitePermit::TYPE_BFP_FSIC)->sole()->file_path;
        Storage::disk('local')->delete($path);

        $item = app(GreenPrerequisiteEvaluator::class)->evaluate($site)['items'][SitePermit::TYPE_BFP_FSIC];
        $this->assertSame('missing', $item['status']);
        $this->assertFalse($item['passes_gate']);

        $this->actingAs($officer)->post(route('permits-licenses.sites.business-permits.record', $site), [
            'issued_permit_number' => 'BP-101',
            'permit_file' => UploadedFile::fake()->createWithContent('permit.pdf', "%PDF-1.4\nPermit\n%%EOF"),
            'ctc_status' => BusinessPermitApplication::CTC_PENDING,
        ])->assertSessionHasErrors('business_permit', null, 'recordBusinessPermit');
        $this->assertDatabaseMissing('business_permit_applications', ['site_id' => $site->id]);
    }

    public function test_submission_rejects_prerequisite_bytes_that_do_not_match_the_uploaded_version(): void
    {
        $officer = User::factory()->permitsLicenses()->create();
        $site = $this->createReadySite($officer);
        $this->actingAs($officer)->post(route('permits-licenses.sites.business-permits.store', $site), [
            'application_type' => BusinessPermitApplication::TYPE_NEW,
            'permit_year' => now('Asia/Manila')->year,
        ])->assertSessionHasNoErrors();
        $application = $site->businessPermitApplications()->sole();
        $path = $site->currentPermits()->where('permit_type', SitePermit::TYPE_BFP_FSIC)->sole()->file_path;
        Storage::disk('local')->put($path, 'Different document contents');

        $this->post(route('permits-licenses.sites.business-permits.submit', [$site, $application]), [
            'submitted_at' => now()->toDateString(),
        ])->assertSessionHasErrors('business_permit');

        $this->assertSame(BusinessPermitApplication::STATUS_PREPARING, $application->fresh()->status);
        $this->assertFalse($application->submissions()->exists());
    }

    public function test_business_permit_submission_captures_all_five_dnd_uploads_and_rechecks_the_lease_term(): void
    {
        $permits = User::factory()->permitsLicenses()->create();
        $site = $this->createReadySite($permits);
        $site->permits()->whereIn('permit_type', SitePermit::DND_HANDOFF_TYPES)->delete();
        $dnd = User::factory()->dnd()->create();
        $fileIds = [];
        foreach (['business-plan', 'award'] as $name) {
            $path = "dnd-sites/{$site->id}/{$name}.pdf";
            $bytes = "%PDF-1.4\n$name\n%%EOF";
            Storage::disk('local')->put($path, $bytes);
            $fileIds[$name] = $site->files()->create([
                'context' => $name,
                'original_file_name' => "$name.pdf",
                'file_path' => $path,
                'mime_type' => 'application/pdf',
                'file_size' => strlen($bytes),
                'uploaded_by' => $dnd->id,
            ])->id;
        }
        $dealer = DealerApplication::create([
            'reference_code' => 'DD-TEST-001',
            'site_id' => $site->id,
            'bp_status' => 'approved',
            'bp_file_id' => $fileIds['business-plan'],
            'noa_status' => 'signed_and_notarized',
            'noa_file_id' => $fileIds['award'],
        ]);
        $slots = [
            'lease_contract_file_input' => SitePermit::TYPE_LEASE_CONTRACT,
            'tax_declaration_file_input' => SitePermit::TYPE_TAX_DECLARATION,
            'rpt_file_input' => SitePermit::TYPE_RPT_DOCUMENT,
            'pp_building_permit_file_input' => SitePermit::TYPE_BUILDING_PERMIT,
            'pp_occupancy_permit_file_input' => SitePermit::TYPE_OCCUPANCY_PERMIT,
        ];
        $uploads = [];
        foreach ($slots as $slot => $type) {
            $uploads[$slot] = UploadedFile::fake()->createWithContent("$type.pdf", "%PDF-1.4\n$type\n%%EOF");
        }
        $this->actingAs($dnd)->post(route('dnd.dealer-development.update', $dealer), [
            'payload' => json_encode([
                'submit_action' => 'draft', 'lease' => ['site_address' => $site->lease_reference_address],
                'project_plan' => [
                    'project_type' => Site::PROJECT_GROUND_UP,
                    'building_permit_number' => 'BP-2026-0042',
                    'building_permit_date' => '2026-01-20',
                    'occupancy_permit_number' => 'OP-2026-0099',
                    'occupancy_permit_date' => '2026-11-05',
                ],
            ]), 'files' => $uploads,
        ], ['Accept' => 'application/json'])->assertOk();
        $this->actingAs($permits)->post(route('permits-licenses.sites.business-permits.store', $site), [
            'application_type' => BusinessPermitApplication::TYPE_NEW, 'permit_year' => now()->year,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $application = $site->businessPermitApplications()->sole();
        $submit = route('permits-licenses.sites.business-permits.submit', [$site, $application]);
        // DND assigned current_lease_id on a separate instance during the upload.
        $lease = $site->refresh()->lease()->firstOrFail();
        $lease->update(['end_date' => now('Asia/Manila')->subDay()->toDateString()]);
        $this->post($submit)->assertSessionHasErrors('business_permit');
        $this->assertSame(0, $application->submissions()->count());
        $lease->update(['end_date' => now('Asia/Manila')->toDateString()]);
        $this->post($submit)->assertSessionHasNoErrors();
        $items = $application->submissions()->sole()->checklist_snapshot['items'];
        foreach ($slots as $type) {
            $this->assertSame("$type.pdf", $items[$type]['dnd_file']['original_file_name']);
            $this->assertSame(hash('sha256', "%PDF-1.4\n$type\n%%EOF"), $items[$type]['dnd_file']['file_sha256']);
        }
    }

    public function test_business_permit_start_blocked_until_green_gate_clears(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $site = $this->createReadySite($user);

        // Restore the default requirement for DENR while its document is missing.
        SitePrerequisiteDecision::where('site_id', $site->id)
            ->where('prerequisite_key', SitePermit::TYPE_DEALER_DENR)
            ->delete();

        $this->actingAs($user)
            ->post(route('permits-licenses.sites.business-permits.store', $site), [
                'application_type' => BusinessPermitApplication::TYPE_NEW,
                'permit_year' => 2026,
            ])
            ->assertSessionHasErrors('green_gate', null, 'startBusinessPermit');

        $this->assertDatabaseCount('business_permit_applications', 0);
    }

    public function test_full_lifecycle_expiry_during_prep_immutable_snapshots_resubmission_issuance_and_lto_readiness(): void
    {
        Storage::fake('local');
        $user = User::factory()->permitsLicenses()->create();
        $site = $this->createReadySite($user);

        // 1. Start application (all green prerequisites cleared)
        $this->actingAs($user)
            ->post(route('permits-licenses.sites.business-permits.store', $site), [
                'application_type' => BusinessPermitApplication::TYPE_RENEWAL,
                'permit_year' => 2026,
            ])
            ->assertRedirect();

        $app = BusinessPermitApplication::firstOrFail();
        $this->assertSame(BusinessPermitApplication::STATUS_PREPARING, $app->status);

        // 2. Simulate BFP FSIC expiring DURING preparation -> retains application & blocks submission
        $bfp = $site->currentPermit(SitePermit::TYPE_BFP_FSIC);
        $bfp->update(['expiry_date' => now('Asia/Manila')->subDay()->toDateString()]);

        $this->actingAs($user)
            ->post(route('permits-licenses.sites.business-permits.submit', [$site, $app]), [
                'lgu_reference_number' => 'LGU-TRACK-001',
            ])
            ->assertSessionHasErrors('business_permit');

        $this->assertSame(BusinessPermitApplication::STATUS_PREPARING, $app->fresh()->status);
        $this->assertDatabaseCount('business_permit_submissions', 0);

        // 3. Replace expired BFP FSIC -> unlocks submission #1 with immutable snapshot
        $this->actingAs($user)
            ->post(route('permits-licenses.sites.permits.store', $site), [
                'permit_type' => SitePermit::TYPE_BFP_FSIC,
                'permit_number' => 'FSIC-2026-RENEWED',
                'current_permit_id' => $bfp->id,
                'expiry_date' => now('Asia/Manila')->addMonths(11)->toDateString(),
                'printed_address' => $site->lease_reference_address,
                'permit_file' => UploadedFile::fake()->create('fsic_v2.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $this->actingAs($user)
            ->post(route('permits-licenses.sites.business-permits.submit', [$site, $app]), [
                'lgu_reference_number' => 'LGU-TRACK-001',
                'submission_notes' => 'Initial city hall filing.',
            ])
            ->assertRedirect();

        $app->refresh();
        $this->assertSame(BusinessPermitApplication::STATUS_SUBMITTED, $app->status);
        $sub1 = $app->submissions()->where('submission_number', 1)->firstOrFail();
        $this->assertSame('FSIC-2026-RENEWED', $sub1->checklist_snapshot['items'][SitePermit::TYPE_BFP_FSIC]['permit']['permit_number']);

        // 4. Flag LGU correction -> replace Sanitary Permit -> Resubmit (#2) under same application
        $this->actingAs($user)
            ->post(route('permits-licenses.sites.business-permits.lgu-correction', [$site, $app]), [
                'lgu_correction_notes' => 'City Health requires updated Sanitary Permit seal.',
            ])
            ->assertRedirect();

        $this->assertSame(BusinessPermitApplication::STATUS_LGU_CORRECTION, $app->fresh()->status);

        $this->actingAs($user)
            ->post(route('permits-licenses.sites.permits.store', $site), [
                'permit_type' => SitePermit::TYPE_SANITARY_PERMIT,
                'permit_number' => 'SAN-2026-STAMPED',
                'current_permit_id' => $site->currentPermit(SitePermit::TYPE_SANITARY_PERMIT)->id,
                'expiry_date' => now('Asia/Manila')->addMonths(10)->toDateString(),
                'printed_address' => $site->lease_reference_address,
                'permit_file' => UploadedFile::fake()->create('sanitary_v2.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $this->actingAs($user)
            ->post(route('permits-licenses.sites.business-permits.submit', [$site, $app]), [
                'lgu_reference_number' => 'LGU-TRACK-002',
                'submission_notes' => 'Resubmitted with updated Sanitary Permit.',
            ])
            ->assertRedirect();

        $sub2 = $app->submissions()->where('submission_number', 2)->firstOrFail();
        // Verify snapshot #1 was NOT mutated by later permit upload!
        $this->assertSame('SANITARY_PERMIT-2026-01', $sub1->fresh()->checklist_snapshot['items'][SitePermit::TYPE_SANITARY_PERMIT]['permit']['permit_number']);
        $this->assertSame('SAN-2026-STAMPED', $sub2->checklist_snapshot['items'][SitePermit::TYPE_SANITARY_PERMIT]['permit']['permit_number']);

        // 5. Issuance: differing printed expiry date requires explicit confirmation
        $this->actingAs($user)
            ->post(route('permits-licenses.sites.business-permits.issue', [$site, $app]), [
                'issued_permit_number' => 'MP-MNL-2026-7788',
                'issued_date' => '2026-01-20',
                'printed_expiry_date' => '2027-01-19', // differs from 2026-12-31
                'expiry_override_confirmed' => false,
                'printed_address' => $site->lease_reference_address,
                'permit_file' => UploadedFile::fake()->create('mayors_permit.pdf', 150, 'application/pdf'),
            ])
            ->assertSessionHasErrors('expiry_override_confirmed');

        // Confirm custom printed expiry -> permit issued while Receipt & CTC remain pending
        $this->actingAs($user)
            ->post(route('permits-licenses.sites.business-permits.issue', [$site, $app]), [
                'issued_permit_number' => 'MP-MNL-2026-7788',
                'issued_date' => '2026-01-20',
                'printed_expiry_date' => '2027-01-19',
                'expiry_override_confirmed' => true,
                'printed_address' => $site->lease_reference_address,
                'permit_file' => UploadedFile::fake()->create('mayors_permit.pdf', 150, 'application/pdf'),
            ])
            ->assertRedirect();

        $app->refresh();
        $this->assertSame(BusinessPermitApplication::STATUS_ISSUED, $app->status);
        $this->assertSame('2027-01-19', $app->confirmed_expiry_date->toDateString());
        $this->assertTrue($app->expiry_override_confirmed);
        $this->assertFalse($app->hasReceipt());
        $this->assertFalse($app->hasCtc());
        $this->assertFalse($app->isLtoBusinessPermitReady());

        // 6. Record Receipt separately -> still not LTO ready until CTC obtained
        $this->actingAs($user)
            ->post(route('permits-licenses.sites.business-permits.receipt', [$site, $app]), [
                'receipt_number' => 'OR-2026-55441',
                'receipt_file' => UploadedFile::fake()->create('receipt.pdf', 80, 'application/pdf'),
            ])
            ->assertRedirect();

        $app->refresh();
        $this->assertTrue($app->hasReceipt());
        $this->assertFalse($app->isLtoBusinessPermitReady());

        // 7. Record CTC obtained -> LTO Business Permit readiness unlocks!
        $this->actingAs($user)
            ->post(route('permits-licenses.sites.business-permits.ctc', [$site, $app]), [
                'ctc_status' => BusinessPermitApplication::CTC_OBTAINED,
                'ctc_file' => UploadedFile::fake()->create('ctc.pdf', 90, 'application/pdf'),
            ])
            ->assertRedirect();

        $app->refresh();
        $this->assertTrue($app->hasCtc());
        $this->assertTrue($app->isLtoBusinessPermitReady());

        $this->put(route('permits-licenses.sites.update', $site), [
            ...$site->only(['company_id', 'operating_name', 'facility_type', 'facility_classification']),
            'lease_reference_address' => '45 Different Street, Manila',
        ])->assertSessionHasNoErrors();
        $this->assertSame(SitePermit::ADDRESS_MATERIAL_MISMATCH, $app->fresh()->address_check_status);
        $this->assertFalse($app->fresh()->isLtoBusinessPermitReady());

        // Downloads succeed for permit, receipt, and ctc
        $this->actingAs($user)->get(route('permits-licenses.sites.business-permits.download', [$site, $app, 'permit']))->assertOk();
        $this->actingAs($user)->get(route('permits-licenses.sites.business-permits.download', [$site, $app, 'receipt']))->assertOk();
        $this->actingAs($user)->get(route('permits-licenses.sites.business-permits.download', [$site, $app, 'ctc']))->assertOk();
        $permit = $site->currentPermits()->where('permit_type', SitePermit::TYPE_DTI_PERMIT)->firstOrFail();
        $bytes = "%PDF-1.4\nDTI permit\n%%EOF";
        Storage::disk('local')->put($permit->file_path, $bytes);
        $this->actingAs(User::factory()->dnd()->create())
            ->get(route('permits-licenses.sites.permits.download', [$site, $permit, 'preview' => 1]))
            ->assertOk()->assertStreamedContent($bytes);
        foreach (['permit', 'receipt', 'ctc'] as $type) {
            $this->get(route('permits-licenses.sites.business-permits.download', [$site, $app, $type]))
                ->assertOk()->assertDownload();
        }
        $this->post(route('permits-licenses.sites.permits.store', $site), [])->assertForbidden();
    }
}
