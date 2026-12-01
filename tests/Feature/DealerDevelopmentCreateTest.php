<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DealerDevelopmentCreateTest extends TestCase
{
    use RefreshDatabase;

    private function createCompany(string $name = 'Gateway North Luzon Automotive Corp.'): Company
    {
        return Company::create([
            'legal_name' => $name,
            'legal_address' => 'McArthur Highway, San Fernando, Pampanga',
            'is_active' => true,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function identityPayload(Company $company, string $dealerName = 'Gateway Lipa Outlet'): array
    {
        return [
            'company_id' => (string) $company->id,
            'company_name' => $company->legal_name,
            'dealer_name' => $dealerName,
        ];
    }

    public function test_new_and_resumed_entries_render_four_initially_collapsed_sections(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        foreach ([[], ['dealer_name' => 'Existing draft']] as $draft) {
            $page = $this->withSession(['dnd_dealer_development_draft' => $draft])
                ->get(route('dnd.dealer-development.create'))->assertOk();
            foreach (['dealer-information', 'documents', 'lease-details', 'project-plan-billing'] as $section) {
                $page->assertSee('aria-controls="'.$section.'-content" aria-expanded="false"', false);
            }
        }
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('dnd.dealer-development.create'))
            ->assertRedirect(route('login'));
    }

    public function test_inactive_dnd_user_cannot_access_dealer_development_create_page(): void
    {
        $inactive = User::factory()->dnd()->inactive()->create();

        $this->actingAs($inactive)
            ->get(route('dnd.dealer-development.create'))
            ->assertRedirect(route('login'));
    }

    public function test_dnd_user_can_view_create_new_entry_page_with_dealer_info_and_spec_002_documents_section(): void
    {
        $dnd = User::factory()->dnd()->create();

        $response = $this->actingAs($dnd)
            ->get(route('dnd.dealer-development.create'))
            ->assertOk();

        // Topbar header (no subtitle or breadcrumbs)
        $response
            ->assertSee('<h1 class="gateway-topbar-title dd-entry-title">Create New Entry</h1>', false)
            ->assertDontSee('aria-label="Breadcrumb"', false)
            ->assertDontSee('Create an initial dealer development record and complete the required sections progressively.');

        // Sticky horizontal stepper with 4 available sections and 1 upcoming
        $response
            ->assertSeeInOrder([
                'Dealer Information',
                'Documents',
                'Lease Details',
                'Project Plan &amp; Billing',
                'Review',
            ], false)
            ->assertSee('of 4 available sections completed')
            ->assertSee('0%');

        // Existing Dealer Information fields remain intact (without hint texts)
        $response
            ->assertDontSee('id="remarks"', false)
            ->assertSeeInOrder([
                'Company Name',
                'Register New Company',
                'Proposed Dealer Name',
                'Proposed Location',
                'Facility Classification',
                'Facility Type',
            ], false)
            ->assertDontSee('ui-field-hint')
            ->assertSee('3S (Sales, Service, Spare Parts)')
            ->assertSee('Main Dealership');

        // Documents section (Parts A–E)
        $response
            ->assertSee('id="section-documents"', false)
            ->assertSeeInOrder([
                'Part A. Business Plan',
                'Business Plan status',
                'Submitted',
                'Revise',
                'Approved',
                'Upload Final Business Plan',
                'Part B. Notice of Award',
                'Notice of Award status',
                'Pending Receipt',
                '<label for="noa_date" class="ui-field-label">Date &amp; Time</label>',
                'Upload Notice of Award',
                'Part C. Secretary Certificate',
                'Authorized Signatory Name',
                'Applying Company',
                '<label for="sc_status" class="ui-field-label">Status</label>',
                '<option value="draft_generated">Create</option>',
                '<option value="pending_notarization" selected>Pending</option>',
                'Signed &amp; notarized</option>',
                '<label for="sc_date" class="ui-field-label">Date &amp; Time</label>',
                'Secretary Certificate Template.pdf',
                'Preview',
                'Download',
                'Upload Notarized Document',
                'Part D. Other Documents',
                'Have all corporate documents been dispatched to the Distributor?',
                'Part E. Dealer Agreement',
                'Upload Executed Dealer Agreement',
            ], false)
            ->assertDontSee('Business Plan Copy Sent')
            ->assertDontSee('Receiving Distributor')
            ->assertDontSee('Download Word Template');

        $this->assertSame(21, substr_count($response->getContent(), 'class="dd-dropzone-input"'));
        $this->assertSame(21, substr_count($response->getContent(), 'class="dd-dropzone-file-trigger"'));
        $response->assertDontSee('class="dd-inline-upload"', false);
        $response->assertDontSee('class="dd-lease-doc-card"', false);
        $response->assertDontSee('class="dd-blueprint-card"', false);
        $response
            ->assertSee('id="uploadedFilePreviewDialog"', false)
            ->assertSee('id="uploadedFilePreviewDialog-title"', false)
            ->assertSee('dd-preview-header-row', false)
            ->assertSee('dd-preview-header-size', false)
            ->assertSee('dd-file-preview-frame', false)
            ->assertSee('printUploadedFile()', false)
            ->assertSee('downloadUploadedFile()', false)
            ->assertSee('closeUploadedFileModal()', false);
        $this->assertSame(3, substr_count($response->getContent(), 'dd-file-preview-dialog'));

        // Lease Details section (Section 3)
        $response
            ->assertSee('id="section-lease-details"', false)
            ->assertSee('href="#section-lease-details"', false)
            ->assertSeeInOrder([
                'Primary Property Documents',
                'Lease Contract',
                'Tax Declaration',
                'Real Property Tax',
                'Physical Site Address',
                'Total Lot Area (sqm)',
                'City / Municipality',
                'Region',
                'Official Site Plan Blueprint',
                'Lease Term &amp; Commercial Terms',
                'Lease Start Date',
                'Lease End Date',
                'Starting Monthly Rent (PHP)',
                'Annual Escalation (%)',
                'Calculated automatically',
                'Total Agreed Term',
                'Remaining Period',
                'Save &amp; Continue',
            ], false)
            ->assertSee('South Luzon')
            ->assertSee('NCR District 1');

        // Project Plan section (Section 4 — SPEC-001 Construction / Project Plan)
        $response
            ->assertSee('id="section-project-plan-billing"', false)
            ->assertSee('href="#section-project-plan-billing"', false)
            ->assertSeeInOrder([
                'Project Plan',
                '1. Project Timeline &amp; Scope',
                'Project Type',
                'Project Status',
                'Project Start Date',
                'Target Turnover Date',
                '2. Site Inspection &amp; Architectural Plans',
                'Ocular Inspection Status',
                'Inspection Report Upload',
                'Architectural Design Approval',
                'Final Architectural Blueprint',
                '3. General Contractors &amp; Bidding',
                'Add Contractor',
                'Contractor Name',
                'Awarded Winning Bid?',
                'Reason for Award / Note',
                '4. Government Permits &amp; Engineering Disciplines',
                'Building Permit Number',
                'Occupancy Permit Number',
                'Mechanical',
                'Electrical',
                'Structural',
                'Plumbing',
                'Electronics',
                'Accepted by Gateway?',
                'Certificate of Completion',
                'Save Project Plan',
            ], false);

        // Upcoming section is informational only.
        $response
            ->assertDontSee('id="section-review"', false)
            ->assertSee('Upcoming')
            ->assertDontSee('href="#section-review"', false)
            ->assertSee('Business Plan status');
    }

    public function test_system_admin_can_also_access_dealer_development_create_page(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('dnd.dealer-development.create'))
            ->assertOk()
            ->assertSee('Dealer Information')
            ->assertSee('Documents');
    }

    public function test_save_as_draft_allows_incomplete_data(): void
    {
        $dnd = User::factory()->dnd()->create();
        $company = $this->createCompany();

        $response = $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.store'), [
                'submit_action' => 'draft',
                'section' => 'dealer-information',
                'company_id' => (string) $company->id,
                'company_name' => $company->legal_name,
                'dealer_name' => 'Gateway Partial Dealer',
                'proposed_location' => '',
                'facility_classification' => '',
                'facility_type' => '',
                'remarks' => 'Early draft note',
            ])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'action' => 'draft',
                'status' => 'draft',
                'dealer_information_completed' => false,
                'completed_count' => 0,
                'completion_percent' => 0,
            ]);

        $editUrl = $response->json('edit_url');
        $this->assertNotEmpty($editUrl);

        $this->actingAs($dnd)
            ->get($editUrl)
            ->assertOk()
            ->assertSee('Gateway Partial Dealer')
            ->assertDontSee('Early draft note');
    }

    public function test_save_and_continue_validates_all_required_dealer_information_fields(): void
    {
        $dnd = User::factory()->dnd()->create();

        $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.store'), [
                'submit_action' => 'continue',
                'section' => 'dealer-information',
                'company_name' => '',
                'dealer_name' => '',
                'proposed_location' => '',
                'facility_classification' => '',
                'facility_type' => '',
                'remarks' => '',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'company_name',
                'dealer_name',
                'proposed_location',
                'facility_classification',
                'facility_type',
            ]);
    }

    public function test_documents_require_a_status_to_save_but_allow_an_incomplete_draft(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        $company = $this->createCompany();
        $identity = $this->identityPayload($company);
        $route = route('dnd.dealer-development.store');
        $draftResponse = $this->postJson($route, $identity + ['section' => 'documents', 'submit_action' => 'draft'])
            ->assertOk();
        $updateUrl = $draftResponse->json('update_url');

        $this->postJson($updateUrl, ['section' => 'documents', 'submit_action' => 'continue'])
            ->assertJsonValidationErrors('documents.business_plan.status');
        $this->postJson($updateUrl, [
            'section' => 'documents',
            'submit_action' => 'continue',
            'documents' => ['business_plan' => ['status' => 'approved']],
        ])->assertOk()->assertJsonPath('documents_completed', false)->assertJsonPath('next_section', 'lease-details');
    }

    public function test_lease_details_validates_on_save_and_allows_incomplete_draft(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        $company = $this->createCompany();
        $identity = $this->identityPayload($company);
        $route = route('dnd.dealer-development.store');

        // Partial draft is allowed without blocking on required lease fields
        $draftResponse = $this->postJson($route, $identity + [
            'section' => 'lease-details',
            'submit_action' => 'draft',
            'lease' => [
                'site_address' => 'Km. 72 Pres. Jose P. Laurel Hwy, Brgy. Marawoy',
                'city' => 'Lipa City',
            ],
        ])->assertOk()
            ->assertJsonPath('status', 'draft')
            ->assertJsonPath('lease_details_completed', false);

        $updateUrl = $draftResponse->json('update_url');

        // Save Lease Details requires site identity, area, region, dates and rent
        $this->postJson($updateUrl, [
            'section' => 'lease-details',
            'submit_action' => 'continue',
            'lease' => [
                'site_address' => '',
                'lot_area' => '0',
                'city' => '',
                'region' => 'Invalid Region',
                'start_date' => '2025-03-01',
                'end_date' => '2025-03-01',
                'monthly_rent' => '-100',
                'annual_escalation' => '150',
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors([
                'lease.site_address',
                'lease.lot_area',
                'lease.city',
                'lease.region',
                'lease.end_date',
                'lease.monthly_rent',
                'lease.annual_escalation',
            ]);

        // Valid commercial/site fields save cleanly even before property documents are uploaded
        $this->postJson($updateUrl, [
            'section' => 'lease-details',
            'submit_action' => 'continue',
            'lease' => [
                'site_address' => 'Km. 72 Pres. Jose P. Laurel Hwy, Brgy. Marawoy',
                'lot_area' => '4500',
                'city' => 'Lipa City',
                'region' => 'South Luzon',
                'start_date' => '2025-03-01',
                'end_date' => '2035-02-28',
                'monthly_rent' => '450000.00',
                'annual_escalation' => '5.0',
            ],
        ])->assertOk()
            ->assertJsonPath('lease_details_completed', false)
            ->assertJsonPath('next_section', 'project-plan-billing');
    }

    public function test_project_plan_enforces_spec_001_prerequisites_and_allows_incomplete_draft(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        $company = $this->createCompany();
        $identity = $this->identityPayload($company);
        $route = route('dnd.dealer-development.store');

        // Partial draft is allowed without blocking on required project plan fields
        $draftResponse = $this->postJson($route, $identity + [
            'section' => 'project-plan-billing',
            'submit_action' => 'draft',
            'project_plan' => [
                'project_type' => 'ground_up',
                'building_permit_number' => 'BP-2026-0042',
            ],
        ])->assertOk()
            ->assertJsonPath('status', 'draft')
            ->assertJsonPath('project_plan_completed', false);

        $updateUrl = $draftResponse->json('update_url');

        // Saving Project Plan requires type & status, and enforces construction start, revision, turnover, and acceptance gates
        $this->postJson($updateUrl, [
            'section' => 'project-plan-billing',
            'submit_action' => 'continue',
            'project_plan' => [
                'project_type' => '',
                'project_status' => 'turned_over',
                'revised_target_date' => '2027-06-30',
                'target_revision_reason' => '',
                'turnover_date' => '2027-06-15',
                'actual_end_date' => '',
                'punch_list_resolved' => false,
                'contractors' => [
                    ['name' => 'Alpha Builders', 'awarded' => 'yes', 'award_reason' => '', 'proposal_file' => ''],
                    ['name' => 'Beta Builders', 'awarded' => 'yes', 'award_reason' => 'Second', 'proposal_file' => 'b.pdf'],
                ],
                'building_permit_number' => '',
                'gateway_acceptance_status' => 'accepted',
                'certificate_of_completion_file' => '',
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors([
                'project_plan.project_type',
                'project_plan.target_revision_reason',
                'project_plan.contractors',
                'project_plan.building_permit_number',
                'project_plan.building_permit_date',
                'project_plan.building_permit_file',
                'project_plan.target_completion_date',
                'project_plan.actual_end_date',
                'project_plan.punch_list_resolved',
                'project_plan.certificate_of_completion_file',
                'project_plan.gateway_acceptance_status',
            ]);

        // Turnover succeeds with single bid + resolved punch-list even while occupancy permit is still pending
        $this->postJson($updateUrl, [
            'section' => 'project-plan-billing',
            'submit_action' => 'continue',
            'project_plan' => [
                'project_type' => 'ground_up',
                'project_status' => 'turned_over',
                'start_date' => '2026-02-01',
                'target_completion_date' => '2026-10-31',
                'revised_target_date' => '2026-11-15',
                'target_revision_reason' => 'Typhoon weather delay',
                'actual_end_date' => '2026-11-10',
                'punch_list_resolved' => true,
                'turnover_date' => '2026-11-12',
                'contractors' => [
                    [
                        'name' => 'Vanguard BuildCorp',
                        'awarded' => 'yes',
                        'award_reason' => 'Single qualified bidder with proven showroom delivery',
                        'proposal_file' => 'Vanguard_Proposal.pdf',
                        'inspection_report_file' => 'Vanguard_Ocular.pdf',
                    ],
                ],
                'building_permit_number' => 'BP-2026-0042',
                'building_permit_date' => '2026-01-20',
                'building_permit_file' => 'BP_2026_0042.pdf',
                'occupancy_permit_number' => '',
                'occupancy_permit_date' => '',
                'occupancy_permit_file' => '',
                'gateway_acceptance_status' => 'pending',
            ],
        ])->assertOk()
            ->assertJsonPath('project_plan_completed', false)
            ->assertJsonPath('next_section', null);
    }

    public function test_save_and_continue_succeeds_for_dealer_info_documents_and_lease_details_and_updates_completion(): void
    {
        $dnd = User::factory()->dnd()->create();
        $company = $this->createCompany('Gateway South Mobility Holdings Inc.');

        // Step 1: Dealer Information completed (1 of 4 = 25%)
        $step1 = $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.store'), [
                'submit_action' => 'continue',
                'section' => 'dealer-information',
                'company_id' => (string) $company->id,
                'company_name' => $company->legal_name,
                'dealer_name' => 'Gateway Motors Lipa',
                'proposed_location' => 'Km. 72 Pres. Jose P. Laurel Hwy, Lipa City, Batangas',
                'facility_classification' => '3S (Sales, Service, Spare Parts)',
                'facility_type' => 'Main Dealership',
                'remarks' => '',
            ])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'action' => 'continue',
                'section' => 'dealer-information',
                'status' => 'in_progress',
                'dealer_information_completed' => true,
                'documents_completed' => false,
                'lease_details_completed' => false,
                'project_plan_completed' => false,
                'completed_count' => 1,
                'completion_percent' => 25,
                'next_section' => 'documents',
            ]);

        $updateUrl = $step1->json('update_url');
        $editUrl = $step1->json('edit_url');

        // Step 2: Documents milestones completed (2 of 4 = 50%)
        $this->actingAs($dnd)
            ->postJson($updateUrl, [
                'submit_action' => 'continue',
                'section' => 'documents',
                'documents' => [
                    'business_plan' => [
                        'status' => 'approved',
                        'date' => '2026-11-27',
                        'final_plan_file' => 'Final_Business_Plan.pdf',
                    ],
                    'notice_of_award' => [
                        'status' => 'received',
                        'award_file' => 'Notice_of_Award.pdf',
                    ],
                    'secretary_certificate' => [
                        'signatory_name' => 'Roberto M. Villanueva',
                        'notarization_status' => 'notarized',
                        'notarized_file' => 'Secretary_Certificate_Notarized.pdf',
                    ],
                    'other_documents' => [
                        'dispatched' => 'yes',
                        'dispatched_date' => '2026-11-27',
                    ],
                    'dealer_agreement' => [
                        'status' => 'executed',
                        'date' => '2026-11-27',
                        'executed_file' => 'Dealer_Agreement_Executed.pdf',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'action' => 'continue',
                'section' => 'documents',
                'dealer_information_completed' => true,
                'documents_completed' => true,
                'lease_details_completed' => false,
                'project_plan_completed' => false,
                'completed_count' => 2,
                'completion_percent' => 50,
                'next_section' => 'lease-details',
            ]);

        // Step 3: Lease Details completed (3 of 4 = 75%)
        $this->actingAs($dnd)
            ->postJson($updateUrl, [
                'submit_action' => 'continue',
                'section' => 'lease-details',
                'lease' => [
                    'lease_contract_file' => 'Lease_Contract_Lipa_2025.pdf',
                    'tax_declaration_file' => 'Tax_Declaration_Lipa_2025.pdf',
                    'rpt_file' => 'RPT_Receipt_2026.pdf',
                    'site_address' => 'Km. 72 Pres. Jose P. Laurel Hwy, Brgy. Marawoy',
                    'lot_area' => '4500',
                    'city' => 'Lipa City',
                    'region' => 'South Luzon',
                    'site_plan_file' => 'Site_Plan_Lipa_Rev3.pdf',
                    'start_date' => '2025-03-01',
                    'end_date' => '2035-02-28',
                    'monthly_rent' => '450000.00',
                    'annual_escalation' => '5.0',
                ],
            ])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'action' => 'continue',
                'section' => 'lease-details',
                'dealer_information_completed' => true,
                'documents_completed' => true,
                'lease_details_completed' => true,
                'project_plan_completed' => false,
                'completed_count' => 3,
                'completion_percent' => 75,
                'next_section' => 'project-plan-billing',
            ]);

        // Step 4: Project Plan completed (4 of 4 = 100%)
        $this->actingAs($dnd)
            ->postJson($updateUrl, [
                'submit_action' => 'continue',
                'section' => 'project-plan-billing',
                'project_plan' => [
                    'project_type' => 'ground_up',
                    'project_status' => 'completed',
                    'start_date' => '2026-01-15',
                    'target_completion_date' => '2026-10-31',
                    'actual_end_date' => '2026-10-28',
                    'punch_list_resolved' => true,
                    'turnover_date' => '2026-10-30',
                    'ocular_inspection_status' => 'completed_architect',
                    'ocular_inspection_report_file' => 'Ocular_Inspection_Lipa.pdf',
                    'architectural_approval_status' => 'approved_gateway',
                    'final_architectural_plan_file' => 'Final_Arch_Lipa.pdf',
                    'contractors' => [
                        [
                            'name' => 'Vanguard BuildCorp',
                            'awarded' => 'yes',
                            'award_reason' => 'Lowest compliant bid with proven showroom track record',
                            'proposal_file' => 'Vanguard_Bid.pdf',
                            'inspection_report_file' => 'Vanguard_Inspection.pdf',
                        ],
                    ],
                    'building_permit_number' => 'BP-2026-0042',
                    'building_permit_date' => '2026-01-10',
                    'building_permit_file' => 'BP_2026_0042.pdf',
                    'occupancy_permit_number' => 'OP-2026-0099',
                    'occupancy_permit_date' => '2026-11-05',
                    'occupancy_permit_file' => 'OP_2026_0099.pdf',
                    'disciplines' => [
                        'mechanical' => ['status' => 'compliant', 'plan_file' => 'Mech_Plan.pdf'],
                        'electrical' => ['status' => 'compliant', 'plan_file' => 'Elec_Plan.pdf'],
                        'structural' => ['status' => 'compliant', 'plan_file' => 'Struct_Plan.pdf'],
                        'plumbing' => ['status' => 'compliant', 'plan_file' => 'Plumb_Plan.pdf'],
                        'electronics' => ['status' => 'compliant', 'plan_file' => 'Electronics_Plan.pdf'],
                    ],
                    'certificate_of_completion_file' => 'Certificate_of_Completion_Lipa.pdf',
                    'gateway_acceptance_status' => 'accepted',
                ],
            ])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'action' => 'continue',
                'section' => 'project-plan-billing',
                'dealer_information_completed' => true,
                'documents_completed' => true,
                'lease_details_completed' => true,
                'project_plan_completed' => true,
                'completed_count' => 4,
                'completion_percent' => 100,
                'next_section' => null,
            ]);

        $this->actingAs($dnd)
            ->get($editUrl)
            ->assertOk()
            ->assertSee('100%')
            ->assertSee('Gateway Motors Lipa')
            ->assertSee('Km. 72 Pres. Jose P. Laurel Hwy, Brgy. Marawoy')
            ->assertSee('Site_Plan_Lipa_Rev3.pdf')
            ->assertSee('BP-2026-0042');
    }

    public function test_document_dates_follow_status_transitions_in_manila(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        $company = $this->createCompany();
        $identity = $this->identityPayload($company);
        $this->travelTo(Carbon::parse('2026-11-28 01:00:00', 'Asia/Manila'));
        $url = route('dnd.dealer-development.store');
        $base = $identity + ['submit_action' => 'draft', 'section' => 'documents'];
        $first = $this->postJson($url, $base + [
            'documents' => [
                'business_plan' => ['status' => 'approved', 'final_plan_file' => 'Final_Business_Plan.pdf'],
                'notice_of_award' => ['status' => 'received'],
                'secretary_certificate' => ['notarization_status' => 'draft_generated'],
                'other_documents' => ['dispatched' => 'yes'],
                'dealer_agreement' => ['status' => 'executed'],
            ],
            'status_changed_at' => [
                'business_plan' => '2026-11-27T15:59:59.000Z',
                'notice_of_award' => '2026-11-27T15:59:59.000Z',
                'secretary_certificate' => '2026-11-27T15:59:59.000Z',
            ],
        ])->assertOk()
            ->assertJsonPath('document_dates.business_plan', '2026-11-27')
            ->assertJsonPath('document_dates.notice_of_award', '2026-11-27')
            ->assertJsonPath('document_dates.secretary_certificate', '2026-11-27')
            ->assertJsonPath('document_dates.other_documents', '2026-11-28')
            ->assertJsonPath('document_dates.dealer_agreement', '2026-11-28');

        $updateUrl = $first->json('update_url');
        $appId = $first->json('dealer_application_id');

        $this->postJson($updateUrl, $base + ['documents' => [
            'business_plan' => ['status' => 'approved', 'date' => '2000-01-01'],
            'notice_of_award' => ['award_file' => 'Notice_of_Award.pdf'],
            'secretary_certificate' => ['notarization_status' => 'draft_generated', 'date' => '2000-01-01'],
            'other_documents' => ['dispatched' => 'not_yet'],
            'dealer_agreement' => ['status' => 'pending'],
        ]])->assertOk()
            ->assertJsonPath('document_dates.business_plan', '2026-11-27')
            ->assertJsonPath('document_dates.notice_of_award', '2026-11-27')
            ->assertJsonPath('document_dates.secretary_certificate', '2026-11-27')
            ->assertJsonPath('document_dates.other_documents', '')
            ->assertJsonPath('document_dates.dealer_agreement', '');

        $app = DealerApplication::query()->with('noaFile')->findOrFail($appId);
        $this->assertSame('Notice_of_Award.pdf', $app->noaFile?->original_file_name);

        $this->postJson($updateUrl, $base + ['documents' => [
            'notice_of_award' => ['status' => 'pending'],
            'secretary_certificate' => ['notarization_status' => 'pending_notarization'],
        ]])->assertOk()
            ->assertJsonPath('document_dates.notice_of_award', '')
            ->assertJsonPath('document_dates.secretary_certificate', '2026-11-28');
    }

    public function test_notice_of_award_requires_distributor_approval_and_both_receipt_details_to_complete(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        $company = $this->createCompany();
        $identity = $this->identityPayload($company);
        $url = route('dnd.dealer-development.store');
        $base = $identity + ['submit_action' => 'continue', 'section' => 'documents'];

        $this->postJson($url, $base + ['documents' => [
            'business_plan' => ['status' => 'submitted'],
            'notice_of_award' => ['status' => 'received', 'award_file' => 'Notice_of_Award.pdf'],
        ]])->assertJsonValidationErrors('documents.business_plan.status');

        $this->postJson($url, $base + ['documents' => [
            'business_plan' => ['status' => 'approved', 'final_plan_file' => ''],
            'notice_of_award' => ['status' => 'received', 'award_file' => 'Notice_of_Award.pdf'],
        ]])->assertJsonValidationErrors('documents.business_plan.status');

        $first = $this->postJson($url, $base + ['documents' => [
            'business_plan' => ['status' => 'approved', 'final_plan_file' => 'Final_Business_Plan.pdf'],
            'notice_of_award' => ['award_file' => 'Notice_of_Award.pdf'],
            'secretary_certificate' => ['notarization_status' => 'notarized', 'notarized_file' => 'Certificate.pdf'],
            'other_documents' => ['dispatched' => 'yes'],
            'dealer_agreement' => ['status' => 'executed', 'executed_file' => 'Agreement.pdf'],
        ]])->assertOk()->assertJsonPath('documents_completed', false)
            ->assertJsonPath('next_section', 'lease-details');

        $updateUrl = $first->json('update_url');

        $this->postJson($updateUrl, ['submit_action' => 'continue', 'section' => 'documents', 'documents' => [
            'notice_of_award' => ['status' => 'received'],
        ]])->assertOk()->assertJsonPath('documents_completed', true);

        $this->postJson($updateUrl, ['submit_action' => 'continue', 'section' => 'documents', 'documents' => [
            'notice_of_award' => ['award_file' => ''],
        ]])->assertOk()->assertJsonPath('documents_completed', false);
    }

    public function test_secretary_certificate_signed_and_notarized_requires_notarized_file(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        $company = $this->createCompany();
        $identity = $this->identityPayload($company);
        $url = route('dnd.dealer-development.store');
        $base = $identity + ['submit_action' => 'draft', 'section' => 'documents'];

        $this->postJson($url, $base + ['documents' => [
            'secretary_certificate' => [
                'notarization_status' => 'notarized',
                'notarized_file' => '',
            ],
        ]])->assertJsonValidationErrors('documents.secretary_certificate.notarized_file');

        $this->postJson($url, $base + ['documents' => [
            'secretary_certificate' => [
                'notarization_status' => 'notarized',
                'notarized_file' => 'Signed_SecCert.pdf',
            ],
        ]])->assertOk();
    }

    public function test_reused_secretary_certificate_keeps_its_file_under_signed_status(): void
    {
        $dnd = User::factory()->dnd()->create();
        $company = $this->createCompany();
        $identity = $this->identityPayload($company);

        $response = $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.store'), $identity + [
                'submit_action' => 'draft',
                'section' => 'documents',
                'documents' => [
                    'secretary_certificate' => [
                        'notarization_status' => 'reused',
                        'notarized_file' => 'Existing_Certificate.pdf',
                    ],
                ],
            ])
            ->assertOk();

        $app = DealerApplication::query()->with('secCertFile')->findOrFail($response->json('dealer_application_id'));
        $this->assertSame('notarized', $app->sec_cert_status);
        $this->assertSame('Existing_Certificate.pdf', $app->secCertFile?->original_file_name);
        $this->assertNotNull($app->sec_cert_date);

        $this->actingAs($dnd)
            ->postJson($response->json('update_url'), [
                'submit_action' => 'draft',
                'section' => 'documents',
            ])
            ->assertOk()
            ->assertJsonPath('document_dates.secretary_certificate', $app->sec_cert_date->toDateString());
    }

    public function test_add_new_company_validates_and_persists_to_session(): void
    {
        $dnd = User::factory()->dnd()->create();

        $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.companies.store'), [
                'name' => '',
                'address' => '',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.companies.store'), [
                'name' => 'Gateway Iloilo Motors Corp.',
                'address' => 'Diversion Road, Mandurriao, Iloilo City',
            ])
            ->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('company.name', 'Gateway Iloilo Motors Corp.')
            ->assertJsonPath('company.address', 'Diversion Road, Mandurriao, Iloilo City');

        // Duplicate name rejected
        $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.companies.store'), [
                'name' => 'gateway iloilo motors corp.',
                'address' => 'Another Address',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function test_guest_is_redirected_from_dealer_development_main_page(): void
    {
        $this->get(route('dnd.dealer-development.index'))
            ->assertRedirect(route('login'));
    }

    public function test_dnd_user_can_view_dealer_development_main_page_with_filters_table_and_create_button(): void
    {
        $dnd = User::factory()->dnd()->create();

        $this->actingAs($dnd)
            ->get(route('dnd.dealer-development.index'))
            ->assertOk()
            ->assertSee('<h1 class="gateway-topbar-title">Dealer Development</h1>', false)
            ->assertDontSee('aria-label="Breadcrumb"', false)
            ->assertDontSee('Monitor existing dealer development records, track section progress, and initiate new dealership entries.')
            ->assertSee('Create New Dealer')
            ->assertSee(route('dnd.dealer-development.create'))
            ->assertSee('data-row-href="'.route('dnd.dealer-development.create').'"', false)
            ->assertSee('Filters')
            ->assertSee('Search Dealers')
            ->assertSee('All companies')
            ->assertSee('All stages')
            ->assertSee('All statuses')
            ->assertSee('Dealer Development Entries')
            ->assertSee('DD-2026-006')
            ->assertSee('Gateway MG Otis Manila')
            ->assertSee('Gateway Nissan Mandaue Flagship');
    }

    public function test_dealer_development_main_page_filters_by_search_company_stage_and_status(): void
    {
        $dnd = User::factory()->dnd()->create();

        $this->actingAs($dnd)
            ->get(route('dnd.dealer-development.index', [
                'search' => 'mandaue',
                'status' => 'completed',
            ]))
            ->assertOk()
            ->assertSee('Gateway Nissan Mandaue Flagship')
            ->assertDontSee('Gateway MG Otis Manila')
            ->assertSee('Showing 1 of 6 entries')
            ->assertSee('mandaue')
            ->assertSee('Completed');

        $this->actingAs($dnd)
            ->get(route('dnd.dealer-development.index', [
                'company' => 'Gateway North Luzon Automotive Corp.',
                'stage' => 'documents',
            ]))
            ->assertOk()
            ->assertSee('Gateway Geely San Fernando')
            ->assertDontSee('Gateway BYD Bajada Davao');

        $this->actingAs($dnd)
            ->get(route('dnd.dealer-development.index', [
                'search' => 'non-existent-dealer-xyz',
            ]))
            ->assertOk()
            ->assertSee('No dealer development records match your current filters.')
            ->assertSee('Reset Filters');
    }

    public function test_saved_session_entry_appears_in_dealer_development_table(): void
    {
        $dnd = User::factory()->dnd()->create();
        $company = $this->createCompany('Gateway North Luzon Automotive Corp.');

        $saved = $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.store'), [
                'submit_action' => 'continue',
                'section' => 'dealer-information',
                'company_id' => (string) $company->id,
                'company_name' => $company->legal_name,
                'dealer_name' => 'Gateway Kia Clark Pampanga',
                'proposed_location' => 'Clark Freeport Zone, Pampanga',
                'facility_classification' => '3S (Sales, Service, Spare Parts)',
                'facility_type' => 'Main Dealership',
                'remarks' => 'Strategic North Luzon hub.',
            ])
            ->assertOk();

        $this->actingAs($dnd)
            ->get(route('dnd.dealer-development.index'))
            ->assertOk()
            ->assertSee('Gateway Kia Clark Pampanga')
            ->assertSee('Gateway North Luzon Automotive Corp.')
            ->assertDontSee('Clark Freeport Zone, Pampanga')
            ->assertSee($saved->json('edit_url'));
    }

    public function test_multipart_file_upload_persists_to_storage_and_downloads_on_edit(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $company = $this->createCompany('Gateway Storage Corp.');

        $payload = json_encode([
            'submit_action' => 'continue',
            'section' => 'documents',
            'company_id' => (string) $company->id,
            'company_name' => $company->legal_name,
            'dealer_name' => 'Gateway Clark Showroom',
            'proposed_location' => 'Clark, Pampanga',
            'facility_classification' => '3S (Sales, Service, Spare Parts)',
            'facility_type' => 'Main Dealership',
            'documents' => [
                'business_plan' => [
                    'status' => 'approved',
                    'final_plan_file' => 'business_plan.pdf',
                ],
                'notice_of_award' => [
                    'status' => 'received',
                    'award_file' => 'notice_of_award.pdf',
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $response = $this->actingAs($dnd)
            ->post(route('dnd.dealer-development.store'), [
                'payload' => $payload,
                'files' => [
                    'bp_final_file_input' => UploadedFile::fake()->create('business_plan.pdf', 120, 'application/pdf'),
                    'noa_award_file_input' => UploadedFile::fake()->create('notice_of_award.pdf', 90, 'application/pdf'),
                ],
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $downloadUrl = $response->json('files.noa_award_file_input.url');
        $this->assertNotEmpty($downloadUrl);

        $this->actingAs($dnd)
            ->get($downloadUrl)
            ->assertOk();
    }
}
