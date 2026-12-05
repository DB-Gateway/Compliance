<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\SitePermit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DealerDevelopmentCompletedTest extends TestCase
{
    use RefreshDatabase;

    public function test_completed_page_renders_synced_read_only_dossier_without_duplicating_shell(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $company = Company::create([
            'legal_name' => 'Gateway Fairview Motors Corp.',
            'legal_address' => 'Regalado Ave., Quezon City',
            'is_active' => true,
        ]);

        foreach (CorporateDocument::SHARED_TYPES + CorporateDocument::BIR_TYPES as $type => $label) {
            $name = "{$type}_2026.pdf";
            $path = "{$company->id}/{$name}";
            Storage::disk('local')->put($path, "%PDF-1.4\n{$label}\n%%EOF");
            $company->corporateDocuments()->create([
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
                'remarks' => 'Ready for commercial operations.',
            ], JSON_THROW_ON_ERROR),
        ], ['Accept' => 'application/json'])->assertOk();

        $updateUrl = $storeResponse->json('update_url');
        $application = DealerApplication::findOrFail($storeResponse->json('dealer_application_id'));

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
                        'status' => 'received',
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
                            'award_reason' => 'Lowest compliant bidder.',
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
                'pp_soa_statement_0' => $pdf('Contractor_Statement.pdf'),
                'pp_soa_voucher_0' => $pdf('Payment_Voucher.pdf'),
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

        // Sticky pill stepper & Collapse All control
        $response
            ->assertSee('data-step-target="section-dealer-info"', false)
            ->assertSee('data-step-target="section-documents"', false)
            ->assertSee('data-step-target="section-lease"', false)
            ->assertSee('data-step-target="section-project"', false)
            ->assertSee('Collapse All');

        // Section 1: Dealer Information
        $response
            ->assertSee('Verified')
            ->assertSee('Neopolitan Business Center, Regalado Ave., Quezon City')
            ->assertSee('3S (Sales, Service, Spare Parts)')
            ->assertSee('Main Dealership')
            ->assertSee('Ready for commercial operations.');

        // Section 2: Documents (including synced corporate package documents)
        $response
            ->assertSee('8 / 8 Approved')
            ->assertSee('Final_Business_Plan_Fairview.pdf')
            ->assertSee('Notice_of_Award_Fairview.pdf')
            ->assertSee('Secretary_Certificate_Fairview.pdf')
            ->assertSee('sec_registration_2026.pdf')
            ->assertSee('gis_2026.pdf')
            ->assertSee('vat_2303_2026.pdf')
            ->assertSee('financial_statement_2026.pdf')
            ->assertSee('Executed_Dealer_Agreement_Fairview.pdf');

        // Section 3: Lease Details, Annual Rent Schedule, and Property Files
        $response
            ->assertSee('5-Year Term · 4 Files')
            ->assertSee('Neopolitan Business Center Blk 4 Lot 4, Regalado Ave., Lagro, Quezon City')
            ->assertSee('2,450 sqm')
            ->assertSee('Quezon City, NCR District 2')
            ->assertSee('Lease Term &amp; Annual Rent Schedule', false)
            ->assertSee('Year 1')
            ->assertSee('Year 5')
            ->assertSee('₱485,000.00')
            ->assertSee('₱5,820,000.00')
            ->assertSee('₱509,250.00')
            ->assertSee('Lease_Contract_Fairview.pdf')
            ->assertSee('Tax_Declaration_2026.pdf')
            ->assertSee('Real_Property_Tax_Receipt_2026.pdf')
            ->assertSee('Official_Site_Plan_Blueprint.pdf');

        // Section 4: Project Plan & Billing metadata and files
        $response
            ->assertSee('Accepted · 14 Files')
            ->assertSee('Ground-Up Construction')
            ->assertSee('November 10, 2026 – November 22, 2026')
            ->assertSee('November 26, 2026 (Punch list resolved)')
            ->assertSee('Apex Builders Corp.')
            ->assertSee('BP-2026-09112 (November 12, 2026)')
            ->assertSee('OP-2026-01155 (November 25, 2026)')
            ->assertSee('Ocular_Inspection_Report.pdf')
            ->assertSee('Final_Architectural_Plans.pdf')
            ->assertSee('Apex_Bid_Proposal.pdf, Apex_Inspection.pdf')
            ->assertSee('Building_Permit.pdf')
            ->assertSee('Occupancy_Permit.pdf')
            ->assertSee('Engineering Disciplines (5 Plans)')
            ->assertSee('Mechanical, Electrical, Structural, Plumbing, Electronics')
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
            ->assertOk()->assertSee('Contractor_Statement.pdf')->assertSee('Payment_Voucher.pdf')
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
}
