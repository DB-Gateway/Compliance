<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\SitePermit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DealerDevelopmentCompletedTest extends TestCase
{
    use RefreshDatabase;

    public function test_completed_dealer_uses_read_only_development_layout_with_edit_link(): void
    {
        $company = Company::create(['legal_name' => 'Completed Dealer Company', 'legal_address' => 'Manila']);
        $site = Site::create([
            'company_id' => $company->id,
            'reference_code' => Site::nextReferenceCode(),
            'operating_name' => 'Completed Dealer',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'lease_reference_address' => 'Outdated permit address',
        ]);
        $site->lease()->create(['site_address' => '45 Complete Site Road, Manila']);
        $application = DealerApplication::create([
            'reference_code' => $site->reference_code,
            'site_id' => $site->id,
            'status' => 'completed',
        ]);

        $this->actingAs(User::factory()->dnd()->create())
            ->get(route('dnd.dealer-development.completed', $application))
            ->assertOk()
            ->assertViewIs('dnd.dealer-development.create')
            ->assertViewHas('completedView', true)
            ->assertSee('id="section-dealer-information"', false)
            ->assertSee('id="section-documents"', false)
            ->assertSee('id="section-lease-details"', false)
            ->assertSee('id="section-project-plan-billing"', false)
            ->assertSee(route('dnd.dealer-development.edit', $application))
            ->assertSee('Completed Dealer Company')
            ->assertSee('45 Complete Site Road, Manila')
            ->assertDontSee('Outdated permit address')
            ->assertDontSee('Export PDF')
            ->assertDontSee('Track this dealer from proposal to turnover.')
            ->assertDontSee('aria-label="Clear selected company"', false)
            ->assertDontSee('aria-label="Toggle company options"', false)
            ->assertDontSee('id="remarks"', false)
            ->assertDontSee('Add Contractor')
            ->assertDontSee('Add SOA');
    }

    public function test_completed_page_renders_synced_read_only_dossier_without_duplicating_shell(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $company = Company::create([
            'legal_name' => 'Gateway Fairview Motors Corp.',
            'legal_address' => 'Regalado Ave., Quezon City',
            'is_active' => true,
        ]);

        $pdf = fn (string $name): UploadedFile => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n{$name}\n%%EOF");

        $storeResponse = $this->actingAs($dnd)->post(route('dnd.dealer-development.store'), [
            'payload' => json_encode([
                'submit_action' => 'continue',
                'section' => 'dealer-information',
                'company_id' => (string) $company->id,
                'company_name' => $company->legal_name,
                'dealer_name' => 'Gateway Fairview Motors (Quezon City)',
                'proposed_location' => 'Neopolitan Business Center, Regalado Ave., Quezon City',
                'facility_classification' => '3S (Sales, Service, Spare Parts)',
                'facility_type' => 'Main Dealership',
                'facility_hub' => 'Standalone',
                'remarks' => 'Ready for commercial operations.',
            ], JSON_THROW_ON_ERROR),
        ], ['Accept' => 'application/json'])->assertOk();

        $updateUrl = $storeResponse->json('update_url');
        $application = DealerApplication::findOrFail($storeResponse->json('dealer_application_id'));

        foreach (CorporateDocument::SHARED_TYPES + CorporateDocument::BIR_TYPES as $type => $label) {
            $name = "{$type}_2026.pdf";
            $path = "{$company->id}/{$name}";
            Storage::disk('local')->put($path, "%PDF-1.4\n{$label}\n%%EOF");
            $company->corporateDocuments()->create([
                'site_id' => $application->site_id,
                'document_type' => $type,
                'document_label' => $label,
                'file_path' => $path,
                'original_file_name' => $name,
                'mime_type' => 'application/pdf',
                'file_size' => 1024,
                'file_sha256' => hash('sha256', $label),
                'is_current' => true,
            ]);
        }

        $this->post($updateUrl, [
            'payload' => json_encode([
                'submit_action' => 'continue',
                'section' => 'documents',
                'documents' => [
                    'business_plan' => [
                        'status' => 'approved',
                        'date' => '2026-10-12',
                        'final_plan_file' => 'Final_Business_Plan_Fairview.pdf',
                    ],
                    'notice_of_award' => [
                        'status' => 'signed_and_notarized',
                        'date' => '2026-10-18',
                        'award_file' => 'Notice_of_Award_Fairview.pdf',
                    ],
                    'secretary_certificate' => [
                        'notarization_status' => 'notarized',
                    ],
                    'other_documents' => [
                        'dispatched' => 'yes',
                        'dispatched_date' => '2026-10-27',
                    ],
                    'dealer_agreement' => [
                        'status' => 'executed',
                        'date' => '2026-11-04',
                        'executed_file' => 'Executed_Dealer_Agreement_Fairview.pdf',
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
            'files' => [
                'bp_final_file_input' => $pdf('Final_Business_Plan_Fairview.pdf'),
                'noa_award_file_input' => $pdf('Notice_of_Award_Fairview.pdf'),
                'sc_notarized_file_input' => $pdf('Secretary_Certificate_Fairview.pdf'),
                'da_executed_file_input' => $pdf('Executed_Dealer_Agreement_Fairview.pdf'),
            ],
        ], ['Accept' => 'application/json'])->assertOk();

        $this->post($updateUrl, [
            'payload' => json_encode([
                'submit_action' => 'continue',
                'section' => 'lease-details',
                'lease' => [
                    'lease_contract_file' => 'Lease_Contract_Fairview.pdf',
                    'tax_declaration_file' => 'Tax_Declaration_2026.pdf',
                    'rpt_file' => 'Real_Property_Tax_Receipt_2026.pdf',
                    'site_address' => 'Neopolitan Business Center Blk 4 Lot 4, Regalado Ave., Lagro, Quezon City',
                    'lot_area' => '2450',
                    'city' => 'Quezon City',
                    'region' => 'NCR District 2',
                    'site_plan_file' => 'Official_Site_Plan_Blueprint.pdf',
                    'start_date' => '2026-11-01',
                    'end_date' => '2031-10-31',
                    'monthly_rent' => '485000.00',
                    'annual_escalation' => '5',
                ],
            ], JSON_THROW_ON_ERROR),
            'files' => [
                'lease_contract_file_input' => $pdf('Lease_Contract_Fairview.pdf'),
                'tax_declaration_file_input' => $pdf('Tax_Declaration_2026.pdf'),
                'rpt_file_input' => $pdf('Real_Property_Tax_Receipt_2026.pdf'),
                'lease_site_plan_input' => $pdf('Official_Site_Plan_Blueprint.pdf'),
            ],
        ], ['Accept' => 'application/json'])->assertOk();

        $this->get($storeResponse->json('edit_url'))->assertOk()
            ->assertDontSee('lease_site_plan_input', false)
            ->assertDontSee('Official_Site_Plan_Blueprint.pdf');

        $this->post($updateUrl, [
            'payload' => json_encode([
                'submit_action' => 'continue',
                'section' => 'project-plan-billing',
                'project_plan' => [
                    'project_type' => 'ground_up',
                    'gateway_acceptance_status' => 'accepted',
                    'start_date' => '2026-11-10',
                    'actual_end_date' => '2026-11-22',
                    'turnover_date' => '2026-11-26',
                    'punch_list_resolved' => true,
                    'ocular_inspection_status' => 'completed',
                    'ocular_inspection_report_file' => 'Ocular_Inspection_Report.pdf',
                    'architectural_approval_status' => 'approved_gateway',
                    'final_architectural_plan_file' => 'Final_Architectural_Plans.pdf',
                    'contractors' => [
                        [
                            'name' => 'Apex Builders Corp.',
                            'awarded' => 'yes',
                            'total_contract_cost' => '1000.00',
                            'proposal_file' => 'Apex_Bid_Proposal.pdf',
                            'inspection_report_file' => 'Apex_Inspection.pdf',
                        ],
                    ],
                    'soas' => [['date' => '2026-11-10', 'amount' => '100', 'paid' => '100']],
                    'building_permit_number' => 'BP-2026-09112',
                    'building_permit_date' => '2026-11-12',
                    'building_permit_file' => 'Building_Permit.pdf',
                    'occupancy_permit_number' => 'OP-2026-01155',
                    'occupancy_permit_date' => '2026-11-25',
                    'occupancy_permit_file' => 'Occupancy_Permit.pdf',
                ],
            ], JSON_THROW_ON_ERROR),
            'files' => [
                'pp_ocular_inspection_report_input' => $pdf('Ocular_Inspection_Report.pdf'),
                'pp_final_architectural_plan_input' => $pdf('Final_Architectural_Plans.pdf'),
                'pp_contractor_proposal_0' => $pdf('Apex_Bid_Proposal.pdf'),
                'pp_contractor_inspection_0' => $pdf('Apex_Inspection.pdf'),
                'pp_soa_voucher_0' => $pdf('Payment_Voucher.pdf'),
                'pp_soa_statement_0' => $pdf('Statement_of_Account.pdf'),
                'pp_building_permit_file_input' => $pdf('Building_Permit.pdf'),
                'pp_occupancy_permit_file_input' => $pdf('Occupancy_Permit.pdf'),
                'pp_discipline_mechanical_file' => $pdf('Mechanical_Plan.pdf'),
                'pp_discipline_electrical_file' => $pdf('Electrical_Plan.pdf'),
                'pp_discipline_structural_file' => $pdf('Structural_Plan.pdf'),
                'pp_discipline_plumbing_file' => $pdf('Plumbing_Plan.pdf'),
                'pp_discipline_electronics_file' => $pdf('Electronics_Plan.pdf'),
                'pp_certificate_of_completion_input' => $pdf('Certificate_of_Completion.pdf'),
            ],
        ], ['Accept' => 'application/json'])->assertOk();

        $admin = User::factory()->admin()->create();
        $companyFolderUrl = route('permits-licenses.company-documents.index', ['company' => $company->id]);
        $folderParams = ['company' => $company, 'dealerApplication' => $application];
        $dealerFolderUrl = route('permits-licenses.company-documents.dealer', $folderParams);
        Storage::disk('local')->put('permits/dealer-fire.pdf', '%PDF-1.4');
        $application->site->permits()->create([
            'permit_type' => SitePermit::TYPE_BFP_FSIC,
            'file_path' => 'permits/dealer-fire.pdf',
            'original_file_name' => 'dealer-fire.pdf',
            'file_sha256' => hash('sha256', '%PDF-1.4'),
        ]);
        $permits = User::factory()->permitsLicenses()->create();
        $this->actingAs($permits);
        foreach (SitePermit::DND_HANDOFF_TYPES as $type) {
            $this->post(route('permits-licenses.company-documents.store', $company), [
                'document_type' => $type,
                'document_file' => $pdf("company-{$type}.pdf"),
            ])->assertSessionHasNoErrors();
        }
        $this->get($companyFolderUrl)->assertOk()
            ->assertViewHas('folders', fn (array $folders) => empty($folders[0]['dealer_folders']));
        $this->get($dealerFolderUrl)->assertNotFound();

        $this->actingAs($dnd)->postJson(route('dnd.dealer-development.complete', $application))->assertOk();

        $response = $this->get(route('dnd.dealer-development.completed', $application))
            ->assertOk();

        // Uses existing GW-CMS layout without copying Stitch's sidebar or topbar
        $response
            ->assertSee('id="gatewayShell"', false)
            ->assertDontSee('DEALER PORTAL')
            ->assertDontSee('Eduardo Santos')
            ->assertDontSee('Save and Complete');

        // Header card & actions
        $response
            ->assertSee('Gateway Fairview Motors (Quezon City)')
            ->assertSee('Gateway Fairview Motors Corp.')
            ->assertSee($application->reference_code)
            ->assertSee('Completed')
            ->assertSee(route('dnd.dealer-development.edit', $application))
            ->assertSee('Export PDF');

        // Completed dossier sections remain visible in reading order.
        $document = new \DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $sections = $xpath->query('//section[contains(concat(" ", normalize-space(@class), " "), " dossier-section ")]');
        $headings = [];
        foreach ($sections as $section) {
            $this->assertSame(0, $xpath->query('./details | ./summary | ./div[@hidden or @x-show]', $section)->length);
            $headings[$section->getAttribute('id')] = trim($xpath->evaluate('string(.//h2[1])', $section));
        }
        $this->assertSame([
            'section-dealer-info' => 'Dealer Information',
            'section-documents' => 'Dealer Documents',
            'section-lease' => 'Lease Details',
            'section-project' => 'Project Plan & Billing',
        ], $headings);

        // Section 1: Dealer Information
        $response
            ->assertSee('Verified')
            ->assertSee('Neopolitan Business Center, Regalado Ave., Quezon City')
            ->assertSee('3S (Sales, Service, Spare Parts)')
            ->assertSee('Main Branch')
            ->assertSee('Standalone')
            ->assertSee('Ready for commercial operations.');

        // Section 2: Dealer Documents in workflow order
        $response
            ->assertSee('8 / 8 Completed')
            ->assertSee('id="section-corporate-documents"', false)
            ->assertSee('data-corporate-doc="financial_statement"', false)
            ->assertSee('data-corporate-doc="vat_2303"', false)
            ->assertSee('data-corporate-doc="sec_registration"', false)
            ->assertSee('data-corporate-doc="gis"', false)
            ->assertDontSee('class="dd-doc-part-tag"', false)
            ->assertSeeInOrder(['Business Plan', 'Notice of Award', 'Secretary Certificate or Board Resolution', 'Financial Statement', 'VAT Registration (2303)', 'SEC Registration', 'General Information Sheet', 'Requirement Submission to Distributor', 'Dealer Agreement'])
            ->assertSee('Final_Business_Plan_Fairview.pdf')
            ->assertSee('Notice_of_Award_Fairview.pdf')
            ->assertSee('Secretary_Certificate_Fairview.pdf')
            ->assertSee('sec_registration_2026.pdf')
            ->assertSee('gis_2026.pdf')
            ->assertSee('vat_2303_2026.pdf')
            ->assertSee('financial_statement_2026.pdf')
            ->assertSee('Executed_Dealer_Agreement_Fairview.pdf');
        $this->assertSame(0, $xpath->query('//section[@id="section-documents"]//div[@role="listitem"][not(ancestor::section[@id="section-corporate-documents"])]//*[contains(@class, "dd-doc-status-pill") or contains(@class, "dd-doc-meta-item dd-completed-tabular")]')->length);

        // Section 3: Lease Details, Annual Rent Schedule, and Property Files
        $response
            ->assertSee('5-Year Term · 4 Files')
            ->assertSee('Neopolitan Business Center Blk 4 Lot 4, Regalado Ave., Lagro, Quezon City')
            ->assertSee('2,450 sqm')
            ->assertSee('Quezon City, NCR District 2')
            ->assertSee('Rent Escalation Forecast')
            ->assertSee('₱485,000.00')
            ->assertSee('Lease_Contract_Fairview.pdf')
            ->assertSee('Tax_Declaration_2026.pdf')
            ->assertSee('Real_Property_Tax_Receipt_2026.pdf')
            ->assertSee('Official_Site_Plan_Blueprint.pdf');
        $schedule = $response->viewData('dossier')['lease']['schedule_rows'];
        $this->assertSame('Year 1', $schedule[0]['year']);
        $this->assertSame('Year 5', $schedule[4]['year']);
        $this->assertSame('₱5,820,000.00', $schedule[0]['annual_rent']);
        $this->assertSame('₱509,250.00', $schedule[1]['monthly_rent']);

        // Section 5: Project Plan & Billing grouped subsections
        $response
            ->assertSee('Accepted · 14 Files')
            ->assertSee('Ground-Up Construction')
            ->assertSee('November 10, 2026 – November 22, 2026')
            ->assertSee('Completed')
            ->assertSee('November 26, 2026 (Punch list resolved)')
            ->assertSee('Identification Number')
            ->assertSee('Expiry Date')
            ->assertSee('BP-2026-09112')
            ->assertSee('November 12, 2026')
            ->assertSee('OP-2026-01155')
            ->assertSee('November 25, 2026')
            ->assertSee('Building_Permit.pdf')
            ->assertSee('Occupancy_Permit.pdf')
            ->assertSee('SOA')
            ->assertSee('Bidding')
            ->assertSee('Project Award')
            ->assertSee('Total Project Cost')
            ->assertSee('₱1,000.00')
            ->assertSee('Apex Builders Corp.')
            ->assertSee('Apex_Bid_Proposal.pdf')
            ->assertSee('Apex_Inspection.pdf')
            ->assertSee('Engineering Plans')
            ->assertSee('Site Ocular by Gateway / Architect')
            ->assertSee('Ocular_Inspection_Report.pdf')
            ->assertSee('Architectural Plans')
            ->assertSee('Final_Architectural_Plans.pdf')
            ->assertSee('Mechanical Plan')
            ->assertSee('Electrical Plan')
            ->assertSee('Structural Plan')
            ->assertSee('Plumbing Plan')
            ->assertSee('Electronics Plan')
            ->assertSee('Certificate of Completion')
            ->assertSee('Accepted by Gateway')
            ->assertSee('Punch List Resolved')
            ->assertSee('Certificate_of_Completion.pdf')
            ->assertSee('id="uploadedFilePreviewDialog"', false);

        // Verify site file download supports both inline preview and forced attachment download
        $bpFile = $application->fresh()->bpFile;
        $this->get(route('dnd.dealer-development.files.download', $bpFile))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename=Final_Business_Plan_Fairview.pdf');

        $this->get(route('dnd.dealer-development.files.download', [$bpFile, 'download' => 1]))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=Final_Business_Plan_Fairview.pdf');

        foreach ([$admin, $permits] as $reader) {
            $this->actingAs($reader)->get($companyFolderUrl)->assertOk()
                ->assertSee('Completed Dealers')
                ->assertSee('aria-label="Grid view"', false)->assertSee('aria-label="List view"', false)
                ->assertViewHas('folders', function (array $folders) {
                    $this->assertSame([], $folders[0]['categories']);
                    $this->assertEqualsCanonicalizing(SitePermit::DND_HANDOFF_TYPES,
                        array_column($folders[0]['files'], 'document_type'));
                    $this->assertCount(5, $folders[0]['files']);

                    return true;
                })
                ->assertViewHas('folders', fn (array $folders) => $folders[0]['dealer_folders'][0]['url'] === $dealerFolderUrl);
            $this->get($dealerFolderUrl)->assertOk()
                ->assertSee('Gateway Fairview Motors (Quezon City)')
                ->assertSee('aria-label="Grid view"', false)->assertSee('aria-label="List view"', false)
                ->assertSeeInOrder(['Dealer Information', 'Documents', 'Lease Details', 'Project Plan &amp; Billing'], false);

            $documents = $this->get(route('permits-licenses.company-documents.dealer', $folderParams + ['section' => 'documents']))
                ->assertOk()->assertSee('Final_Business_Plan_Fairview.pdf')->assertSee('financial_statement_2026.pdf')
                ->assertSee('dealer-fire.pdf')
                ->assertSee('class="pl-fm-file-card h-full w-full text-left"', false)
                ->assertSeeInOrder(['pl-fm-file-card-top', 'Final_Business_Plan_Fairview.pdf</span>', 'pl-fm-file-card-footer', 'Business Plan</span>'], false)
                ->assertDontSee('pl-fm-dealer-file-list', false)
                ->assertSee('id="viewCurrentFileDialog"', false)
                ->assertSee('company-document-preview', false)
                ->assertSee('aria-label="Grid view"', false)->assertSee('aria-label="List view"', false)
                ->assertSee('aria-label="Preview Final_Business_Plan_Fairview.pdf"', false)
                ->assertDontSee('downloadUploadedFile()', false)
                ->assertDontSee('Lease_Contract_Fairview.pdf')->assertDontSee('Upload document');
            $plan = collect($documents->viewData('files'))->firstWhere('name', $bpFile->original_file_name);
            $this->get($plan['download_url'])->assertDownload($bpFile->original_file_name)
                ->assertStreamedContent(Storage::disk('local')->get($bpFile->file_path));
            $this->assertSame(Storage::disk('local')->get($bpFile->file_path),
                $this->get($plan['preview_url'])->assertOk()->streamedContent());
        }
        Storage::disk('local')->delete($bpFile->file_path);
        $this->get(route('permits-licenses.company-documents.dealer', $folderParams + ['section' => 'documents']))
            ->assertOk()->assertDontSee($bpFile->original_file_name)->assertSee('financial_statement_2026.pdf');
        $this->get(route('permits-licenses.company-documents.dealer', $folderParams + ['section' => 'lease-details']))
            ->assertOk()->assertSee('Lease_Contract_Fairview.pdf')->assertDontSee('Mechanical_Plan.pdf');
        $this->get(route('permits-licenses.company-documents.dealer', $folderParams + ['section' => 'project-plan-billing']))
            ->assertOk()->assertSee('Payment_Voucher.pdf')
            ->assertSee('Mechanical_Plan.pdf')->assertSee('Certificate_of_Completion.pdf')
            ->assertDontSee('Final_Business_Plan_Fairview.pdf');

        $otherCompany = Company::create(['legal_name' => 'Another Legal Company', 'legal_address' => 'Manila']);
        $this->get(route('permits-licenses.company-documents.dealer', ['company' => $otherCompany, 'dealerApplication' => $application]))
            ->assertNotFound();

        $this->actingAs($dnd)->get($companyFolderUrl)->assertOk()
            ->assertViewHas('folders', fn (array $folders) => empty($folders[0]['dealer_folders']));
        $this->get($dealerFolderUrl)->assertForbidden();
    }

    public function test_completed_page_returns_not_found_for_incomplete_application(): void
    {
        $dnd = User::factory()->dnd()->create();
        $company = Company::create([
            'legal_name' => 'Incomplete Test Corp.',
            'legal_address' => 'Manila',
            'is_active' => true,
        ]);

        $response = $this->actingAs($dnd)->postJson(route('dnd.dealer-development.store'), [
            'submit_action' => 'draft',
            'section' => 'dealer-information',
            'company_id' => (string) $company->id,
            'company_name' => $company->legal_name,
            'dealer_name' => 'Draft Dealer',
        ])->assertOk();

        $application = DealerApplication::findOrFail($response->json('dealer_application_id'));

        $this->get(route('dnd.dealer-development.completed', $application))
            ->assertNotFound();
    }

    public function test_completed_project_plan_groups_sections_and_expiry_badges(): void
    {
        Storage::fake('local');
        \Carbon\CarbonImmutable::setTestNow('2026-12-07 10:00:00 Asia/Manila');

        try {
            $dnd = User::factory()->dnd()->create();
            $company = Company::create([
                'legal_name' => 'Gateway Motors Corp.',
                'legal_address' => 'Quezon City',
                'is_active' => true,
            ]);
            $store = $this->actingAs($dnd)->postJson(route('dnd.dealer-development.store'), [
                'submit_action' => 'draft',
                'section' => 'dealer-information',
                'company_id' => (string) $company->id,
                'company_name' => $company->legal_name,
                'dealer_name' => 'Gateway North',
            ])->assertOk();

            $application = DealerApplication::findOrFail($store->json('dealer_application_id'));
            $site = $application->site;
            $application->update(['status' => 'completed']);

            $plan = $site->projectPlan()->updateOrCreate([], [
                'retention_percentage' => '12.50',
                'project_type' => 'ground_up',
                'start_date' => '2026-01-10',
                'target_completion_date' => '2027-01-15',
                'actual_end_date' => null,
                'turnover_date' => '2026-12-01',
                'punch_list_resolved' => true,
                'building_permit_number' => 'BP-2026-777',
                'building_permit_date' => '2027-01-20', // <= 2 months -> Expiring Soon
                'occupancy_permit_number' => 'OP-2026-888',
                'occupancy_permit_date' => '2026-11-30', // past -> Expired
                'gateway_acceptance_status' => 'accepted',
                'soas' => [
                    ['date' => '2026-10-01', 'amount' => 100, 'paid' => 50],
                    ['date' => '2026-10-02', 'amount' => 200, 'paid' => 0],
                    ['date' => '2026-10-03', 'amount' => 300, 'paid' => 0],
                    ['date' => '2026-10-04', 'amount' => 200, 'paid' => 0],
                ],
            ]);
            $winner = $plan->contractors()->create([
                'name' => 'Apex Builders',
                'awarded' => true,
                'award_reason' => 'Lowest compliant bid',
                'sort_order' => 0,
            ]);

            $this->actingAs($dnd)->get(route('dnd.dealer-development.completed', $application))
                ->assertOk()
                ->assertSee('aria-label="Not Yet Billed" aria-expanded="false"', false)
                ->assertSee('Remaining Project Balance')
                ->assertDontSee('Lowest compliant bid');
            $winner->update(['total_contract_cost' => '1000.00']);

            $this->actingAs($dnd)
                ->get(route('dnd.dealer-development.completed', $application))
                ->assertOk()
                ->assertSee('Building Permit')
                ->assertSee('Occupancy Permit')
                ->assertSee('Identification Number')
                ->assertSee('Expiry Date')
                ->assertSee('BP-2026-777')
                ->assertSee('Expiring Soon')
                ->assertSee('OP-2026-888')
                ->assertSee('Expired')
                ->assertSeeInOrder([
                    'Statement of Accounts', 'Total Project Cost', '₱1,000.00',
                    'SOA File', 'CV', 'SOA Amount', 'Gateway Paid', 'Outstanding',
                    'SOA 1', '<th scope="row" colspan="4">Total</th>', '₱800.00', '₱50.00', '₱750.00',
                    'x-bind:inert="!(expanded)"', '<dl class="dd-soa-balance-unbilled">',
                    '<dt>Not Yet Billed</dt>', '₱200.00',
                    'Remaining Project Balance', '₱950.00',
                ], false)
                ->assertSeeInOrder([
                    '<h3 id="completed-pp-contractors-heading" class="dd-completed-subgroup-title">Bidding</h3>',
                    'Bid Comparison Report',
                    'Project Award',
                    'Retention', 'Percentage', '12.5%', 'Retention Amount', '₱125.00',
                ], false)
                ->assertSee('Total Project Cost')
                ->assertSee('₱1,000.00')
                ->assertSee('Apex Builders')
                ->assertSee('Engineering Plans')
                ->assertSee('Site Ocular by Gateway / Architect')
                ->assertSee('Architectural Plans')
                ->assertSee('Mechanical Plan')
                ->assertSee('Electrical Plan')
                ->assertSee('Structural Plan')
                ->assertSee('Plumbing Plan')
                ->assertSee('Electronics Plan')
                ->assertSee('Certificate of Completion')
                ->assertSee('Accepted by Gateway')
                ->assertSee('Punch List Resolved');
        } finally {
            \Carbon\CarbonImmutable::setTestNow();
        }
    }
}
