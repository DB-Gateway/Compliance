<?php

namespace Tests\Feature\PermitsLicenses;

use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SitePermit;
use App\Models\User;
use App\Notifications\BusinessPermitFilesReceived;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SitePermitsSplitViewTest extends TestCase
{
    use RefreshDatabase;

    public function test_document_progress_keeps_authorization_validation_and_the_success_destination(): void
    {
        Storage::fake('local');
        $company = Company::create(['legal_name' => 'Progress Motors', 'legal_address' => 'Lipa']);
        [, $site] = $this->createDndSiteWithFiles(User::factory()->dnd()->create(), $company);
        $url = route('permits-licenses.sites.supporting-documents.store', $site);
        $headers = ['X-Gateway-Upload' => 'progress', 'Accept' => 'application/json'];
        $this->actingAs(User::factory()->inventory()->create())->post($url, [], $headers)->assertForbidden();
        $this->actingAs(User::factory()->permitsLicenses()->create())->post($url, [], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('files');
        $this->post($url, [
            'applicant_company_id' => $company->id,
            'files' => [CorporateDocument::TYPE_GIS => UploadedFile::fake()->createWithContent('gis.pdf', "%PDF-1.4\nGIS\n%%EOF")],
        ], $headers)->assertOk()->assertSessionHas('success')->assertJsonPath(
            'redirect_url', route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'supporting-documents'])
        );
        $this->assertDatabaseCount('corporate_documents', 1);
    }

    public function test_permit_header_shows_the_dealer_operational_status_beside_classification(): void
    {
        config(['compliance.features.dealer_operational_status' => true]);
        $company = Company::create(['legal_name' => 'Status Display Company', 'legal_address' => 'Manila']);
        $site = Site::create(['reference_code' => 'STATUS-001', 'company_id' => $company->id,
            'operating_name' => 'Status Dealer', 'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'facility_type' => Site::FACILITY_TYPE_MAIN, 'facility_classification' => '3S']);
        $this->actingAs(User::factory()->permitsLicenses()->create());
        $url = route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']);
        $this->get($url)->assertOk()->assertSeeInOrder(['3S Dealership', 'dd-dealer-status-chip', 'Active'], false);
        $site->forceFill(['dealer_operational_status' => Site::DEALER_STATUS_CLOSED])->save();
        $this->get($url)->assertOk()->assertSeeInOrder(['3S Dealership', 'dd-dealer-status-chip is-closed', 'Closed'], false);
    }

    public function test_owned_site_omits_lease_contract_from_business_permit_prerequisites(): void
    {
        $company = Company::create(['legal_name' => 'Owned Property Company', 'legal_address' => 'Manila']);
        $site = Site::create(['reference_code' => 'OWNED-001', 'company_id' => $company->id,
            'operating_name' => 'Owned Dealer', 'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'facility_type' => Site::FACILITY_TYPE_MAIN, 'facility_classification' => '3S', 'property_tenure' => Site::TENURE_OWNED]);
        $this->actingAs(User::factory()->permitsLicenses()->create())
            ->get(route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']))
            ->assertOk()->assertViewHas('businessPrerequisites', fn ($items) => ! collect($items)->contains('key', SitePermit::TYPE_LEASE_CONTRACT))
            ->assertViewHas('evaluation', fn ($evaluation) => $evaluation['total_count'] === 11 && $evaluation['resolved_count'] >= 0);
    }

    private function createDndSiteWithFiles(User $dnd, Company $company): array
    {
        $pdfBytes = "%PDF-1.4\nTest DND PDF\n%%EOF";

        $payload = json_encode([
            'submit_action' => 'draft',
            'section' => 'lease-details',
            'company_id' => (string) $company->id,
            'company_name' => $company->legal_name,
            'dealer_name' => 'Gateway Lipa Flagship',
            'proposed_location' => 'Brgy. Marawoy, Lipa City, Batangas',
            'facility_classification' => '3S (Sales, Service, Spare Parts)',
            'facility_type' => 'Main Dealership',
            'facility_hub' => 'Standalone',
            'documents' => [
                'business_plan' => [
                    'status' => 'approved',
                    'final_plan_file' => 'lipa-bp.pdf',
                ],
                'notice_of_award' => [
                    'status' => 'signed_and_notarized',
                    'award_file' => 'lipa-noa.pdf',
                ],
                'secretary_certificate' => [
                    'notarization_status' => 'notarized',
                ],
                'other_documents' => [
                    'dispatched' => 'not_yet',
                ],
            ],
            'lease' => [
                'lease_contract_file' => 'lipa-lease.pdf',
                'tax_declaration_file' => 'lipa-taxdec.pdf',
                'rpt_file' => 'lipa-rpt.pdf',
                'site_address' => 'Km. 72 Laurel Hwy, Brgy. Marawoy, Lipa City 4217',
                'lot_area' => '4500',
                'city' => 'Lipa City',
                'region' => 'South Luzon',
                'start_date' => '2026-01-01',
                'end_date' => '2031-01-01',
                'monthly_rent' => '450000',
            ],
        ], JSON_THROW_ON_ERROR);

        $this->actingAs($dnd)
            ->post(route('dnd.dealer-development.store'), [
                'payload' => $payload,
                'files' => [
                    'bp_final_file_input' => UploadedFile::fake()->createWithContent('lipa-bp.pdf', $pdfBytes),
                    'noa_award_file_input' => UploadedFile::fake()->createWithContent('lipa-noa.pdf', $pdfBytes),
                    'sc_notarized_file_input' => UploadedFile::fake()->createWithContent('lipa-sec-cert.pdf', $pdfBytes),
                    'lease_contract_file_input' => UploadedFile::fake()->createWithContent('lipa-lease.pdf', $pdfBytes),
                ],
            ])
            ->assertRedirect()->assertSessionHasNoErrors();

        $application = DealerApplication::with('site.files', 'site.lease')->latest('id')->firstOrFail();

        return [$application, $application->site, $pdfBytes];
    }

    public function test_dnd_dealer_and_both_request_directions_wait_for_confirmed_notice_of_award(): void
    {
        Storage::fake('local');
        config(['compliance.features.dnd_document_notifications' => true]);
        $company = Company::create(['legal_name' => 'Award Gate Company', 'legal_address' => 'Lipa']);
        $dnd = User::factory()->dnd()->create();
        $permits = User::factory()->permitsLicenses()->create();
        [$dealer, $site] = $this->createDndSiteWithFiles($dnd, $company);
        $awardFileId = $dealer->noa_file_id;
        $dashboard = route('permits-licenses.dashboard');
        $show = route('permits-licenses.dealer-compliance.show', $site);
        foreach ([['pending', $awardFileId], ['signed_and_notarized', null]] as [$status, $fileId]) {
            $dealer->update(['noa_status' => $status, 'noa_file_id' => $fileId]);
            $this->actingAs($permits)->get($dashboard)->assertOk()->assertViewHas('documentRequestCounts', ['received' => 0, 'sent' => 0, 'lto_received' => 0])
                ->assertDontSee($site->operating_name);
            $this->get($show)->assertNotFound();
            foreach (['outgoing', 'incoming'] as $direction) {
                $this->actingAs($dnd)->get(route('dnd.dealer-development.index', ['document_request' => $direction]))
                    ->assertOk()->assertDontSee($site->operating_name);
            }
        }

        $dealer->update(['noa_status' => 'signed_and_notarized', 'noa_file_id' => $awardFileId]);
        foreach (['outgoing', 'incoming'] as $direction) {
            $this->actingAs($dnd)->get(route('dnd.dealer-development.index', ['document_request' => $direction]))
                ->assertOk()->assertSee($site->operating_name);
        }
        $this->actingAs($permits)->get($dashboard)->assertOk()->assertViewHas('documentRequestCounts', ['received' => 1, 'sent' => 1, 'lto_received' => 0]);
        foreach (['received', 'sent'] as $direction) {
            $this->get(route('permits-licenses.dealer-compliance.index', ['document_request' => $direction]))
                ->assertOk()->assertSee($site->operating_name);
        }
        $this->get($show)->assertOk();
    }

    public function test_permits_directory_shows_received_and_sent_document_requests(): void
    {
        Storage::fake('local');
        config(['compliance.features.dnd_document_notifications' => true]);
        $dnd = User::factory()->dnd()->create();
        $permits = User::factory()->permitsLicenses()->create();
        $company = Company::create(['legal_name' => 'Document Request Company', 'legal_address' => 'Lipa']);
        [$dealer, $site, $pdfBytes] = $this->createDndSiteWithFiles($dnd, $company);
        $directory = route('permits-licenses.dealer-compliance.index');
        $upload = route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'supporting-documents']).'#supporting-other-docs-upload';
        $checklist = route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']).'#rail-doc-tax_declaration';

        $response = $this->actingAs($permits)->get($directory)->assertOk()
            ->assertSeeInOrder(['Submit Documents', 'Receive Documents', '3 Pending', 'To DND', '2 Pending', 'From DND'])
            ->assertDontSee('>To Sales Support</p>', false)
            ->assertSee($upload, false)
            ->assertSee($checklist, false)
            ->assertDontSee('data-label="Completion"', false)
            ->assertDontSee('Financial Statement');

        $permitsPage = $this->get(route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']))->assertOk();
        $overview = str($permitsPage->getContent())->after('<header class="dr-overview pl-dealer-overview">')->before('</header>');
        $this->assertStringContainsString($company->legal_name, (string) $overview);
        $this->assertStringContainsString($site->lease->site_address, (string) $overview);

        $page = new \DOMDocument;
        $page->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $xpath = new \DOMXPath($page);
        $receivedCell = $xpath->query('//td[@data-label="Submit Documents"]')->item(0);
        $cell = $xpath->query('//td[@data-label="Receive Documents"]')->item(0);
        $this->assertNotNull($receivedCell);
        $this->assertNotNull($cell);
        $this->assertSame(1.0, $xpath->evaluate('count(.//div[@popover="auto" and @data-permit-request-preview])', $receivedCell));
        $this->assertSame(1.0, $xpath->evaluate('count(.//div[@popover="auto" and @data-permit-request-preview])', $cell));
        $this->assertSame(1.0, $xpath->evaluate('count(.//li[contains(., "Lease Contract") and contains(., "Complete")])', $cell));
        $this->assertSame(2.0, $xpath->evaluate('count(.//li[contains(., "Pending")])', $cell));

        $dashboard = route('permits-licenses.dashboard');
        $received = route('permits-licenses.dealer-compliance.index', ['document_request' => 'received']);
        $sent = route('permits-licenses.dealer-compliance.index', ['document_request' => 'sent']);
        $this->get($dashboard)->assertOk()
            ->assertViewHas('documentRequestCounts', ['received' => 1, 'sent' => 1, 'lto_received' => 0])
            ->assertSee($received, false)
            ->assertSee($sent, false)
            ->assertSee('branch-substat-icon', false)
            ->assertSee(route('permits-licenses.dealer-compliance.index', ['document_request' => 'submit_pending']), false);
        $this->get(route('permits-licenses.dealer-compliance.index', ['document_request' => 'submit_pending']))
            ->assertOk()->assertSee($site->operating_name);
        $this->get($received)->assertOk()
            ->assertSee('id="pl-filter-submit-documents"', false)
            ->assertSee('id="pl-filter-receive-documents"', false)
            ->assertSee('id="pl-filter-updated"', false)
            ->assertSee($site->operating_name);
        $this->get(route('permits-licenses.dealer-compliance.index', ['updated' => 'today']))
            ->assertOk()->assertSee($site->operating_name);
        foreach (['submit_documents', 'receive_documents'] as $direction) {
            $this->get(route('permits-licenses.dealer-compliance.index', [$direction => 'pending']))
                ->assertOk()->assertViewHas('rows', fn ($rows) => $rows->pluck('site.id')->contains($site->id));
        }
        $this->get(route('permits-licenses.dealer-compliance.index', ['updated' => 'custom', 'updated_from' => '2000-01-01', 'updated_to' => '2000-01-02']))
            ->assertOk()->assertViewHas('rows', fn ($rows) => $rows->isEmpty());
        $this->get(route('permits-licenses.dealer-compliance.index', ['dealer' => $site->id, 'document_request' => 'sent']))
            ->assertOk()->assertViewHas('rows', fn ($rows) => $rows->pluck('site.id')->all() === [$site->id]);

        $this->post(route('permits-licenses.sites.supporting-documents.store', $site), [
            'applicant_company_id' => $site->company_id,
            'files' => [CorporateDocument::TYPE_GIS => UploadedFile::fake()->createWithContent('gis.pdf', $pdfBytes)],
        ])->assertSessionHasNoErrors();
        $this->get($directory)->assertOk()
            ->assertSeeInOrder(['2 Pending', 'To DND', '2 Pending', 'From DND']);

        $dealer->update(['other_docs_dispatched' => 'yes']);
        $this->get($dashboard)->assertOk()
            ->assertViewHas('documentRequestCounts', ['received' => 1, 'sent' => 1, 'lto_received' => 0]);
        $this->get(route('permits-licenses.dealer-compliance.index', ['document_request' => 'submit_pending']))
            ->assertOk()->assertSee($site->operating_name);
        $this->get($received)->assertOk()->assertViewHas('rows', fn ($rows) => $rows->pluck('site.id')->all() === [$site->id]);
        $this->get($sent)->assertOk()->assertSee($site->operating_name);
        $this->get($directory)->assertOk()
            ->assertDontSee('0 files')
            ->assertSeeInOrder(['2 Pending', 'From DND']);

        $this->actingAs($dnd)->post(route('dnd.dealer-development.update', $dealer), [
            'submit_action' => 'draft',
            'project_plan' => [
                'building_permit_number' => 'BP-2026-0042',
                'building_permit_date' => '2026-01-20',
            ],
            'files' => [
                'pp_building_permit_file_input' => UploadedFile::fake()->createWithContent('building.pdf', $pdfBytes),
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($permits)->get($directory)->assertOk()
            ->assertDontSee('0 files')
            ->assertSeeInOrder(['1 Pending', 'From DND']);

        $this->post(route('permits-licenses.sites.supporting-documents.store', $site), [
            'applicant_company_id' => $site->company_id,
            'files' => [
                CorporateDocument::TYPE_VAT_2303 => UploadedFile::fake()->createWithContent('vat.pdf', $pdfBytes),
                CorporateDocument::TYPE_SEC_REGISTRATION => UploadedFile::fake()->createWithContent('sec.pdf', $pdfBytes),
            ],
        ])->assertSessionHasNoErrors();
        $this->get($dashboard)->assertViewHas('completedDocumentRequestCounts', ['received' => 1, 'sent' => 0]);
        $this->get(route('permits-licenses.dealer-compliance.index', ['document_request' => 'received_completed']))
            ->assertOk()->assertSee($site->operating_name)->assertSee('<span>Completed</span>', false)->assertDontSee('0 files');
        $this->actingAs($dnd)->get(route('dashboard'))->assertViewHas('workflow', fn ($data) => $data['counts']['sent_requests_completed'] === 1);
        $this->get(route('dnd.dealer-development.index', ['document_request' => 'outgoing_completed']))
            ->assertOk()->assertSee($site->operating_name);
        $this->actingAs(User::factory()->bir()->create())->post(route('bir.supporting-documents.store', $dealer), [
            'applicant_company_id' => $site->company_id,
            'files' => [CorporateDocument::TYPE_FINANCIAL_STATEMENT => UploadedFile::fake()->createWithContent('financial.pdf', $pdfBytes)],
        ])->assertSessionHasNoErrors();
        $this->actingAs($dnd)->get(route('dashboard'))->assertViewHas('workflow', fn ($data) => $data['counts']['sent_requests_completed'] === 2);
        $this->get(route('dnd.dealer-development.index', ['document_request' => 'outgoing_completed']))
            ->assertOk()->assertSee($site->operating_name)
            ->assertSeeInOrder(['<span>Completed</span>', 'From Permits &amp; Licenses', 'From BIR'], false);
        $statement = $company->currentCorporateDocuments()->where('document_type', CorporateDocument::TYPE_FINANCIAL_STATEMENT)->sole();
        Storage::disk('local')->delete($statement->file_path);
        $this->get(route('dashboard'))->assertViewHas('workflow', fn ($data) => $data['counts']['sent_requests_completed'] === 1);
        $this->get(route('dnd.dealer-development.index', ['document_request' => 'outgoing_completed']))
            ->assertSee($site->operating_name);
    }

    public function test_completed_requests_require_at_least_one_applicable_request_and_all_files(): void
    {
        $none = ['documents' => [], 'count' => 0];
        $done = ['documents' => [['passes_gate' => true]], 'count' => 0];
        $open = ['documents' => [['passes_gate' => false]], 'count' => 1];
        $requests = ['received' => $none, 'lto_received' => $none, 'sent' => $none];
        $this->assertFalse(\App\Services\PermitsLicenses\PermitDocumentRequests::completed($requests, ['received', 'lto_received']));
        $requests['received'] = $done;
        $this->assertTrue(\App\Services\PermitsLicenses\PermitDocumentRequests::completed($requests, ['received', 'lto_received']));
        $requests['lto_received'] = $open;
        $this->assertFalse(\App\Services\PermitsLicenses\PermitDocumentRequests::completed($requests, ['received', 'lto_received']));
        $requests['lto_received'] = $done;
        $this->assertTrue(\App\Services\PermitsLicenses\PermitDocumentRequests::completed($requests, ['received', 'lto_received']));
    }

    public function test_dnd_handoff_counts_real_files_and_preserves_the_submitted_version(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $company = Company::create(['legal_name' => 'Handoff Company', 'legal_address' => 'Lipa']);
        [, $site, $bytes] = $this->createDndSiteWithFiles($dnd, $company);
        $evaluator = app(GreenPrerequisiteEvaluator::class);
        $evaluation = $evaluator->evaluate($site);
        $lease = $site->lease->leaseContractFile;
        $this->assertTrue($evaluation['items'][SitePermit::TYPE_LEASE_CONTRACT]['passes_gate']);
        $this->assertFalse($evaluation['items'][SitePermit::TYPE_TAX_DECLARATION]['passes_gate']);

        $snapshot = $evaluator->buildSubmissionSnapshot($site, $evaluation);
        $record = $snapshot['items'][SitePermit::TYPE_LEASE_CONTRACT]['dnd_file'];
        $this->assertSame($lease->id, $record['id']);
        $this->assertSame(hash('sha256', $bytes), $record['file_sha256']);
        Storage::disk('local')->delete($lease->file_path);
        $this->assertFalse($evaluator->evaluate($site->fresh())['items'][SitePermit::TYPE_LEASE_CONTRACT]['passes_gate']);
    }

    public function test_permits_bell_receives_one_business_permit_handoff_per_dnd_upload_submission(): void
    {
        Storage::fake('local');
        config(['compliance.features.dnd_document_notifications' => true]);
        $dnd = User::factory()->dnd()->create();
        $permits = User::factory()->permitsLicenses()->create();
        $second = User::factory()->permitsLicenses()->create();
        $inactive = User::factory()->permitsLicenses()->inactive()->create();
        $company = Company::create(['legal_name' => 'Handoff Company', 'legal_address' => 'Lipa']);
        [$entry, $site, $bytes] = $this->createDndSiteWithFiles($dnd, $company);
        $url = route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits', 'section' => 'business-permit']);
        $notice = $permits->unreadNotifications()->where('type', BusinessPermitFilesReceived::class)->sole();
        $this->assertSame('Lease Contract received', $notice->data['title']);
        $this->assertSame($url, $notice->data['action_url']);
        $this->assertSame(1, $second->unreadNotifications()->where('type', BusinessPermitFilesReceived::class)->count());
        $this->assertFalse($inactive->notifications()->exists());
        $this->assertFalse($dnd->notifications()->exists());

        $update = route('dnd.dealer-development.update', $entry);
        $this->postJson($update, ['submit_action' => 'draft'])->assertOk();
        $this->assertSame(1, $permits->notifications()->where('type', BusinessPermitFilesReceived::class)->count());
        $this->post($update, [
            'submit_action' => 'draft',
            'project_plan' => [
                'building_permit_number' => 'BP-2026-0042',
                'building_permit_date' => '2026-01-20',
                'occupancy_permit_number' => 'OP-2026-0099',
                'occupancy_permit_date' => '2026-11-05',
            ],
            'files' => [
                'pp_building_permit_file_input' => UploadedFile::fake()->createWithContent('building.pdf', $bytes),
                'pp_occupancy_permit_file_input' => UploadedFile::fake()->createWithContent('occupancy.pdf', $bytes),
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(2, $permits->notifications()->where('type', BusinessPermitFilesReceived::class)->count());
        $this->actingAs($permits)->getJson(route('notifications.count'))->assertOk()->assertJsonFragment([
            'title' => '2 requested Business Permit documents received',
            'category' => 'Receive Documents',
            'message' => 'DND uploaded Building Permit and Occupancy Permit for Gateway Lipa Flagship.',
            'action_url' => $url,
        ]);
        $this->get(route('permits-licenses.sites.show', [$site, 'tab' => 'permits']))
            ->assertOk()->assertSee('data-document-read="'.route('notifications.item-read', $notice->id).'"', false)
            ->assertSee('#rail-doc-lease_contract')->assertSee('#rail-doc-building_permit');
        $this->get(route('permits-licenses.sites.files.download', [$site, $site->fresh()->lease->leaseContractFile, 'preview' => 1]))
            ->assertOk();
        $this->assertNotNull($notice->fresh()->read_at);
        $this->assertSame(1, $permits->unreadNotifications()->where('type', BusinessPermitFilesReceived::class)->count());
        $this->assertSame(2, $second->unreadNotifications()->where('type', BusinessPermitFilesReceived::class)->count());
        $this->post(route('notifications.item-read', $notice->id))->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('id="business-permit-heading"', false);
    }

    public function test_dnd_address_edit_rechecks_both_current_and_issued_permits(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $company = Company::create(['legal_name' => 'Address Company', 'legal_address' => 'Lipa']);
        [$application, $site] = $this->createDndSiteWithFiles($dnd, $company);
        $old = $site->lease_reference_address;
        $matched = [
            'printed_address' => $old, 'compared_reference_address' => $old,
            'address_check_status' => SitePermit::ADDRESS_CONFIRMED_SAME_SITE, 'address_reviewed_by' => $dnd->id,
        ];
        $permit = $site->permits()->create($matched + [
            'permit_type' => SitePermit::TYPE_BFP_FSIC, 'permit_number' => 'F01', 'file_path' => 'fire.pdf',
            'original_file_name' => 'fire.pdf', 'file_sha256' => hash('sha256', 'fire'),
        ]);
        $issued = $site->businessPermitApplications()->create($matched + [
            'application_reference' => 'BP-TEST-001', 'application_type' => 'new', 'permit_year' => 2026, 'status' => 'issued',
        ]);
        $this->postJson(route('dnd.dealer-development.update', $application), [
            'submit_action' => 'draft', 'lease' => ['site_address' => '99 New Avenue'],
        ])->assertOk();
        foreach ([$permit->fresh(), $issued->fresh()] as $updated) {
            $this->assertSame('99 New Avenue', $updated->compared_reference_address);
            $this->assertSame(SitePermit::ADDRESS_MATERIAL_MISMATCH, $updated->address_check_status);
            $this->assertNull($updated->address_reviewed_by);
        }
        $this->actingAs(User::factory()->permitsLicenses()->create());
        foreach ([
            route('permits-licenses.sites.permits.confirm-address', [$site, $permit]),
            route('permits-licenses.sites.business-permits.confirm-address', [$site, $issued]),
        ] as $url) {
            $this->post($url, ['reviewed_reference_address' => $old, 'reason' => 'Previously confirmed against the old address.'])
                ->assertSessionHasErrors('reason');
        }
        $permit->refresh()->update($matched);
        $issued->refresh()->update(['address_check_status' => SitePermit::ADDRESS_CONFIRMED_SAME_SITE, 'address_reviewed_by' => $dnd->id]);
        $repair = require database_path('migrations/2026_12_02_000001_recheck_dnd_site_permit_addresses.php');
        $repair->up();
        $this->assertSame(SitePermit::ADDRESS_MATERIAL_MISMATCH, $permit->fresh()->address_check_status);
        $this->assertSame(SitePermit::ADDRESS_CONFIRMED_SAME_SITE, $issued->fresh()->address_check_status);
    }

    public function test_dnd_documents_tab_only_displays_the_three_corporate_uploads(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $permits = User::factory()->permitsLicenses()->create();
        $company = Company::create([
            'legal_name' => 'Gateway South Luzon Motors Corp.',
            'legal_address' => 'Lipa City, Batangas',
            'document_acronym' => 'GSLMC',
        ]);

        [$application, $site, $pdfBytes] = $this->createDndSiteWithFiles($dnd, $company);

        $leaseFile = $site->lease->files()->where('context', 'lease_contract_file_input')->firstOrFail();
        $this->actingAs($permits)
            ->get(route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'supporting-documents']))
            ->assertOk()
            ->assertSee('<span>DND Documents</span>', false)
            ->assertSee('Permits')
            ->assertSee('id="required-dnd-documents-title"', false)
            ->assertSee('dd-document-upload-action')
            ->assertSeeInOrder(['Upload only documents related to', $site->operating_name, 'and its registered company,', $company->legal_name, 'Upload Selected Documents'], false)
            ->assertSee('id="supporting-other-docs-upload"', false)
            ->assertDontSee('Dealer Information')
            ->assertDontSee('Dealer Documents')
            ->assertDontSee('Lease Details')
            ->assertDontSee('Project Plan & Billing')
            ->assertSee('Pending')
            ->assertDontSee('lipa-lease.pdf')
            ->assertDontSee('lipa-taxdec.pdf')
            ->assertDontSee('Dealer Development Requirements')
            ->assertDontSee('Part D. Other Documents')
            ->assertDontSee('dealerDevelopmentEntry(', false)
            ->assertDontSee('Financial Statement')
            ->assertSee('VAT Registration (Form 2303)')
            ->assertSee('SEC Registration')
            ->assertSee('General Information Sheet (GIS)')
            ->assertSee('name="files[vat_2303]"', false)
            ->assertSee('name="files[sec_registration]"', false)
            ->assertSee('name="files[gis]"', false)
            ->assertDontSee('Save and Continue')
            ->assertDontSee('Register New Company')
            ->assertDontSee('id="bp_final_file_input"', false)
            ->assertDontSee('id="lease_contract_file_input"', false);

        // Permits user can preview & download DND-uploaded SiteFile belonging to this site
        $this->actingAs($permits)
            ->get(route('permits-licenses.sites.files.download', [$site, $leaseFile, 'preview' => 1]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertStreamedContent($pdfBytes);

        // Cross-site SiteFile access is rejected with 404
        $otherSite = Site::create([
            'reference_code' => 'SITE-2026-999',
            'company_id' => $company->id,
            'operating_name' => 'Other Site',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'facility_type' => Site::FACILITY_TYPE_MAIN,
            'facility_classification' => '3S',
            'lease_reference_address' => 'Elsewhere',
        ]);
        $this->actingAs($permits)
            ->get(route('permits-licenses.sites.files.download', [$otherSite, $leaseFile]))
            ->assertNotFound();

        // Missing corporate documents make DND Documents the default tab.
        $this->actingAs($permits)
            ->get(route('permits-licenses.sites.show', $site))
            ->assertOk()
            ->assertViewHas('activeTab', 'supporting-documents')
            ->assertViewHas('lackingSupportingDocKeys', ['vat_2303', 'sec_registration', 'gis'])
            ->assertSee('0/3')
            ->assertDontSee('lackingToastOpen', false);

        // Uploading only VAT 2303 leaves only SEC Registration and GIS marked lacking
        $vatBytes = "%PDF-1.4\nVAT 2303\n%%EOF";
        $this->actingAs($permits)
            ->followingRedirects()
            ->post(route('permits-licenses.sites.supporting-documents.store', $site), [
                'applicant_company_id' => $site->company_id,
                'files' => [
                    'vat_2303' => UploadedFile::fake()->createWithContent('vat2303.pdf', $vatBytes),
                ],
            ])
            ->assertOk()
            ->assertSee('data-ui-toast', false)
            ->assertSee('data-toast-variant="success"', false)
            ->assertSee('Uploaded VAT Registration (Form 2303) for Gateway South Luzon Motors Corp.')
            ->assertDontSee('(v1)')
            ->assertDontSee('On File · v1');

        $this->actingAs($permits)
            ->get(route('permits-licenses.sites.show', $site))
            ->assertOk()
            ->assertViewHas('activeTab', 'supporting-documents')
            ->assertViewHas('lackingSupportingDocKeys', ['sec_registration', 'gis'])
            ->assertSee('1/3')
            ->assertSee('On File')
            ->assertDontSee('On File · v1')
            ->assertSee('dd-replaceable-upload', false)
            ->assertSee('dd-attached-file', false)
            ->assertSee('vat2303.pdf')
            ->assertSee('aria-label="Replace VAT Registration (Form 2303)"', false);

        // Re-uploading VAT 2303 does not display v2 versioning anywhere
        $this->actingAs($permits)
            ->followingRedirects()
            ->post(route('permits-licenses.sites.supporting-documents.store', $site), [
                'applicant_company_id' => $site->company_id,
                'files' => [
                    'vat_2303' => UploadedFile::fake()->createWithContent('vat2303-updated.pdf', $vatBytes),
                ],
            ])
            ->assertOk()
            ->assertSee('data-ui-toast', false)
            ->assertSee('data-toast-variant="success"', false)
            ->assertSee('vat2303-updated.pdf')
            ->assertDontSee('(v2)')
            ->assertDontSee('On File · v2');

        // Upload remaining 2 supporting docs -> all 3 complete
        $secBytes = "%PDF-1.4\nSEC Reg\n%%EOF";
        $gisBytes = "%PDF-1.4\nGIS 2026\n%%EOF";

        $this->actingAs($permits)
            ->post(route('permits-licenses.sites.supporting-documents.store', $site), [
                'applicant_company_id' => $site->company_id,
                'files' => [
                    'sec_registration' => UploadedFile::fake()->createWithContent('sec.pdf', $secBytes),
                    'gis' => UploadedFile::fake()->createWithContent('gis.pdf', $gisBytes),
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'supporting-documents']));

        $this->assertSame(3, CorporateDocument::where('company_id', $company->id)->where('is_current', true)->count());

        // Reloading Supporting Documents shows all 3 as On File (3/3) without version labels and none marked lacking
        $this->actingAs($permits)
            ->get(route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'supporting-documents']))
            ->assertOk()
            ->assertSee('On File')
            ->assertDontSee('On File · v1')
            ->assertDontSee('On File · v2')
            ->assertSee('3/3')
            ->assertViewHas('lackingSupportingDocKeys', [])
            ->assertDontSee('data-lacking-upload=', false);

        // Validation errors on supporting documents render the existing error toast for Permits accounts
        $this->actingAs($permits)
            ->from(route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'supporting-documents']))
            ->followingRedirects()
            ->post(route('permits-licenses.sites.supporting-documents.store', $site), [
                'applicant_company_id' => $site->company_id,
                'files' => [
                    'vat_2303' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
                ],
            ])
            ->assertOk()
            ->assertSee('data-ui-toast', false)
            ->assertSee('data-toast-variant="error"', false)
            ->assertSee('Upload could not be completed');

        // Clicking dealer now that supporting docs are complete auto-opens Permits tab on the Compliance checklist
        $this->actingAs($permits)
            ->get(route('permits-licenses.sites.show', $site))
            ->assertOk()
            ->assertViewHas('activeTab', 'permits')
            ->assertSee('id="business-permit-heading"', false)
            ->assertSee('class="pl-part-toast"', false)
            ->assertSee('<template x-ref="validationToast">', false)
            ->assertDontSee('lackingToastOpen', false)
            ->assertSee('id="permit-number-bfp_fsic"', false);

        // DND edit page now sees the 3 uploaded corporate documents for that company
        $this->actingAs($dnd)
            ->get(route('dnd.dealer-development.edit', $application))
            ->assertOk()
            ->assertViewHas('companyDocumentsByCompany', fn (array $map): bool => count($map[$company->id] ?? []) === 3);
    }

    public function test_dnd_documents_tab_uses_dealer_document_controls_for_uploads_and_saved_files(): void
    {
        Storage::fake('local');
        $company = Company::create(['legal_name' => 'Gateway Document Controls Corp.', 'legal_address' => 'Manila']);
        $site = Site::create([
            'reference_code' => 'SITE-2026-951',
            'company_id' => $company->id,
            'operating_name' => 'Gateway Document Controls',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'facility_type' => Site::FACILITY_TYPE_MAIN,
            'facility_classification' => '3S',
            'lease_reference_address' => 'Manila',
        ]);
        $tabUrl = route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'supporting-documents']);

        $this->actingAs(User::factory()->permitsLicenses()->create())
            ->get($tabUrl)
            ->assertOk()
            ->assertSee('dd-parts-stack dd-company-document-list', false)
            ->assertSee('dd-dealer-document-upload', false)
            ->assertSee('Upload File')
            ->assertSeeInOrder(['VAT Registration (Form 2303)', 'SEC Registration', 'General Information Sheet (GIS)']);

        $this->post(route('permits-licenses.sites.supporting-documents.store', $site), [
            'applicant_company_id' => $site->company_id,
            'files' => ['vat_2303' => UploadedFile::fake()->createWithContent('site-vat.pdf', "%PDF-1.4\nTest\n%%EOF")],
        ])->assertSessionHasNoErrors()->assertRedirect($tabUrl);

        $this->get($tabUrl)->assertOk()
            ->assertSee('site-vat.pdf')
            ->assertSee('aria-label="Download VAT Registration (Form 2303)"', false)
            ->assertSee('aria-label="Replace VAT Registration (Form 2303)"', false);

        $company->update(['is_active' => false]);
        $this->get($tabUrl)->assertOk()
            ->assertSee('This company is archived.')
            ->assertSee('aria-label="Download VAT Registration (Form 2303)"', false)
            ->assertDontSee('name="files[vat_2303]"', false)
            ->assertDontSee('Upload Selected Documents');
    }

    public function test_supporting_documents_upload_enforces_roles_allowed_keys_and_active_company(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $permits = User::factory()->permitsLicenses()->create();
        $company = Company::create([
            'legal_name' => 'Archived Corp.',
            'legal_address' => 'Manila',
        ]);
        $site = Site::create([
            'reference_code' => 'SITE-2026-950',
            'company_id' => $company->id,
            'operating_name' => 'Gateway Archive Test',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'facility_type' => Site::FACILITY_TYPE_MAIN,
            'facility_classification' => '3S',
            'lease_reference_address' => 'Manila',
        ]);
        $pdf = UploadedFile::fake()->createWithContent('doc.pdf', "%PDF-1.4\nTest\n%%EOF");

        // DND user cannot post to Permits supporting-documents upload
        $this->actingAs($dnd)
            ->post(route('permits-licenses.sites.supporting-documents.store', $site), [
                'applicant_company_id' => $site->company_id,
                'files' => ['vat_2303' => $pdf],
            ])
            ->assertForbidden();

        // Non-shared document key (secretary_certificate) is rejected
        $this->actingAs($permits)
            ->post(route('permits-licenses.sites.supporting-documents.store', $site), [
                'applicant_company_id' => $site->company_id,
                'files' => ['secretary_certificate' => $pdf],
            ])
            ->assertSessionHasErrors('files.secretary_certificate', null, 'uploadSupportingDocuments');

        // Archived company cannot receive uploads
        $company->update(['is_active' => false]);
        $this->actingAs($permits)
            ->post(route('permits-licenses.sites.supporting-documents.store', $site), [
                'applicant_company_id' => $site->company_id,
                'files' => ['vat_2303' => $pdf],
            ])
            ->assertSessionHasErrors('files', null, 'uploadSupportingDocuments');

        $this->assertDatabaseCount('corporate_documents', 0);
    }

    public function test_permits_tab_opens_the_business_permit_checklist_first_and_keeps_inline_uploads(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $permits = User::factory()->permitsLicenses()->create();
        $company = Company::create([
            'legal_name' => 'Gateway Permits Layout Corp.',
            'legal_address' => 'Lipa City, Batangas',
        ]);

        [, $site] = $this->createDndSiteWithFiles($dnd, $company);

        // All permit panels remain accessible while the Business Permit form is locked.
        $permitsPage = $this->actingAs($permits)
            ->get(route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']))
            ->assertOk()
            ->assertSee('id="permits-lifecycle-rail"', false)
            ->assertSeeInOrder(['id="sanitary-heading"', 'Set as optional — Sanitary Permit', 'id="permit-panel-actions-sanitary"'], false)
            ->assertSeeInOrder(['id="permits-lifecycle-rail"', 'Compliance checklist', 'Requirements from DND', 'Lease Contract', 'Business Permit', 'BFP Certificate', 'Sanitary Permit', 'Not Started'], false)
            ->assertSeeInOrder(['Requirements from DND', 'Validity', 'id="rail-doc-lease_contract"', 'dd-repo-check', 'aria-label="Preview Lease Contract"', '>n/a</span>', 'id="rail-doc-tax_declaration"'], false)
            ->assertDontSee('aria-label="Download Lease Contract"', false)
            ->assertDontSee('Processing Lifecycle')
            ->assertDontSee('Step 1:')
            ->assertDontSee('class="ui-sticky-stepper-wrap"', false)
            ->assertSeeInOrder(['id="section-business-permit"', 'id="bp-record-controls"', 'id="section-bfp"', 'id="permits-lifecycle-rail"', 'Requirements from DND', 'aria-label="Preview Lease Contract"'], false)
            ->assertDontSee('id="bp-checklist"', false)
            ->assertSee('data-bp-locked-node', false)
            ->assertSee('data-bp-locked-card', false)
            ->assertDontSee('>Required<', false)
            ->assertDontSee('aria-label="View Tax Declaration"', false)
            ->assertDontSee('id="section-prerequisites"', false)
            ->assertSee('data-bp-locked="true"', false)
            ->assertSee('<fieldset class="pl-permit-fieldset" disabled :disabled="!packageReady">', false)
            ->assertSee('id="bp-section-permit"', false)
            ->assertSee('id="bp-section-receipt"', false)
            ->assertSee('id="bp-section-ctc"', false)
            ->assertSee('id="bp-package-number"', false)
            ->assertSee('Is CTC Business Permit Secured?')
            ->assertSeeInOrder(['id="bfp-heading"', 'BFP Certificate', 'id="section-sanitary"'], false)
            ->assertSee('Sanitary Permit')
            ->assertSee('Building Inspection Certificate')
            ->assertSee('DTI Permit')
            ->assertDontSee('DTI Permit &amp; Accreditation Rating', false)
            ->assertSeeInOrder(['id="insurance-heading"', 'Insurance', 'data-lifecycle-step="insurance"', 'class="pl-lifecycle-step-title">Insurance</span>'], false)
            ->assertSeeInOrder(['id="bir-heading"', 'BIR Registration', 'id="section-denr"'], false)
            ->assertSee('DENR')
            ->assertSee('Business Permit')
            ->assertSee('lipa-lease.pdf')
            ->assertSee('dd-replaceable-upload', false)
            ->assertSeeInOrder(['id="section-bfp"', 'pl-permit-entry-row', 'BFP / FSIC Number', 'Validity Date', 'Certificate File', 'Upload File', 'View file'], false)
            ->assertSee('Upload BFP / FSIC')
            ->assertSee('Upload DTI Permit')
            ->assertSee('Official Certificate Number (OCN)')
            ->assertDontSee('BIR Official Certificate Number (OCN)')
            ->assertDontSee('data-checklist-target=', false)
            ->assertDontSee('data-step-trigger=', false)
            ->assertDontSee('class="ui-disclosure"', false)
            ->assertDontSee('aria-controls="business-permit-content"', false)
            ->assertDontSee('aria-controls="bfp-content"', false)
            ->assertDontSee('aria-controls="denr-content"', false)
            ->assertSee('id="permit-number-pco_denr_accreditation"', false)
            ->assertSee('id="business-permit-heading"', false)
            ->assertSee('class="pl-part-toast"', false)
            ->assertSee('<template x-ref="validationToast">', false)
            ->assertDontSee('lackingToastOpen', false)
            ->assertSee('id="permit-number-bfp_fsic"', false);

        $page = new \DOMDocument;
        $page->loadHTML($permitsPage->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $xpath = new \DOMXPath($page);
        $this->assertSame(1.0, $xpath->evaluate(
            'count(//*[@id="rail-doc-tax_declaration"]/div[@class="pl-checklist-label"]/span[not(@x-cloak)]/svg/polyline[@points="12 6 12 12 16 14"])'
        ));

        // Inline upload of BFP FSIC persists and redirects back to the BFP section on the Permits tab
        $this->actingAs($permits)
            ->post(route('permits-licenses.sites.permits.store', $site), [
                'permit_type' => SitePermit::TYPE_BFP_FSIC,
                'permit_number' => 'FSIC-LIPA-2026-01',
                'current_permit_id' => 0,
                'expiry_date' => now('Asia/Manila')->addMonths(9)->toDateString(),
                'permit_file' => UploadedFile::fake()->createWithContent('bfp-fsic.pdf', "%PDF-1.4\nFSIC\n%%EOF"),
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('permits-licenses.sites.show', [
                'site' => $site,
                'tab' => 'permits',
                'section' => 'bfp',
            ]));

        $this->get(route('permits-licenses.dealer-compliance.index', [
            'stage' => 'bfp',
            'status' => 'completed',
            'dealer' => $site->id,
            'company' => $company->id,
            'search' => 'Lipa',
            'document_request' => 'sent',
        ]))->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('site.id')->all() === [$site->id]);

        // The upload return URL keeps the full page visible, renders the mint uploaded strip, and syncs the right lifecycle rail.
        $this->actingAs($permits)
            ->get(route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits', 'section' => 'bfp']))
            ->assertOk()
            ->assertSee('FSIC-LIPA-2026-01')
            ->assertSee('bfp-fsic.pdf')
            ->assertSee('dd-attached-file', false)
            ->assertSee('aria-label="Preview Lease Contract"', false)
            ->assertDontSee('aria-label="Download Lease Contract"', false)
            ->assertSeeInOrder(['data-lifecycle-step="bfp"', 'BFP Certificate', 'aria-label="Preview BFP / FSIC"', '<time datetime='], false)
            ->assertDontSee('aria-label="Download BFP / FSIC"', false)
            ->assertDontSee('aria-label="View '.e(SitePermit::TYPES[SitePermit::TYPE_BFP_FSIC]).'"', false)
            ->assertDontSee('aria-label="Download '.e(SitePermit::TYPES[SitePermit::TYPE_BFP_FSIC]).'"', false)
            ->assertDontSee('Uploaded Verification Documents')
            ->assertSee('id="permit-number-bfp_fsic"', false)
            ->assertSee('id="permit-number-sanitary_permit"', false)
            ->assertDontSee('aria-controls="bfp-content"', false);

        // Metadata-only update with keep_existing_file=1 preserves the existing stored file and versions the record.
        $this->actingAs($permits)
            ->post(route('permits-licenses.sites.permits.store', $site), [
                'permit_type' => SitePermit::TYPE_BFP_FSIC,
                'permit_number' => 'FSIC-LIPA-2026-02',
                'expiry_date' => now('Asia/Manila')->addMonths(10)->toDateString(),
                'current_permit_id' => $site->currentPermit(SitePermit::TYPE_BFP_FSIC)->id,
                'keep_existing_file' => '1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('permits-licenses.sites.show', [
                'site' => $site,
                'tab' => 'permits',
                'section' => 'bfp',
            ]));

        $updatedBfp = $site->fresh()->currentPermit(SitePermit::TYPE_BFP_FSIC);
        $this->assertNotNull($updatedBfp);
        $this->assertSame('FSIC-LIPA-2026-02', $updatedBfp->permit_number);
        $this->assertSame('bfp-fsic.pdf', $updatedBfp->original_file_name);
        $this->assertSame(2, $updatedBfp->version_number);

        // Missing file without keep_existing_file (or when no prior permit exists) is still rejected server-side.
        $this->actingAs($permits)
            ->post(route('permits-licenses.sites.permits.store', $site), [
                'permit_type' => SitePermit::TYPE_SANITARY_PERMIT,
                'permit_number' => 'SAN-NO-FILE',
                'current_permit_id' => 0,
                'expiry_date' => now('Asia/Manila')->addMonths(8)->toDateString(),
                'keep_existing_file' => '1',
            ])
            ->assertSessionHasErrors('permit_file', null, 'uploadSitePermit');

        $this->actingAs($permits)
            ->get(route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']))
            ->assertOk()
            ->assertSee('id="business-permit-heading"', false)
            ->assertSee('id="permit-number-sanitary_permit"', false)
            ->assertSee('Save Changes')
            ->assertDontSee('Previous versions')
            ->assertDontSee('Download v2');
    }
}
