<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DealerDevelopmentCreateTest extends TestCase
{
    use RefreshDatabase;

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

        // Sticky horizontal stepper with 3 available sections and 2 upcoming
        $response
            ->assertSeeInOrder([
                'Dealer Information',
                'Documents',
                'Lease Details',
                'Project Plan &amp; Billing',
                'Review',
            ], false)
            ->assertSee('of 3 available sections completed')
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

        // Documents section (Parts A–D)
        $response
            ->assertSee('id="section-documents"', false)
            ->assertSeeInOrder([
                'Part A. Business Plan',
                'Business Plan status',
                'Submitted',
                'Revise',
                'Approved',
                'Upload Final Business Plan',
                'Part B. Secretary Certificate',
                'Download Word Template',
                'Authorized Signatory Name',
                'Applying Company',
                'Notarization Status',
                'Upload Notarized Document',
                'Part C. Other Documents',
                'Have all corporate documents been dispatched to the Distributor?',
                'Part D. Dealer Agreement',
                'Upload Executed Dealer Agreement',
            ], false)
            ->assertDontSee('Business Plan Copy Sent')
            ->assertDontSee('Receiving Distributor');

        $this->assertSame(3, substr_count($response->getContent(), 'class="dd-dropzone-input"'));
        $response->assertDontSee('class="dd-inline-upload"', false);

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
                'Save Lease Details',
            ], false)
            ->assertSee('South Luzon')
            ->assertSee('NCR District 1');

        // Upcoming sections are informational only.
        $response
            ->assertDontSee('id="section-project-plan-billing"', false)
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

        $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.store'), [
                'submit_action' => 'draft',
                'section' => 'dealer-information',
                'dealer_name' => 'Gateway Partial Dealer',
                'company_name' => '',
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

        $this->actingAs($dnd)
            ->get(route('dnd.dealer-development.create'))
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
        $route = route('dnd.dealer-development.store');
        $this->postJson($route, ['section' => 'documents', 'submit_action' => 'draft'])
            ->assertOk();
        $this->postJson($route, ['section' => 'documents', 'submit_action' => 'continue'])
            ->assertJsonValidationErrors('documents.business_plan.status');
        $this->postJson($route, [
            'section' => 'documents',
            'submit_action' => 'continue',
            'documents' => ['business_plan' => ['status' => 'approved']],
        ])->assertOk()->assertJsonPath('documents_completed', false)->assertJsonPath('next_section', 'lease-details');
    }

    public function test_lease_details_validates_on_save_and_allows_incomplete_draft(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        $route = route('dnd.dealer-development.store');

        // Partial draft is allowed without blocking on required lease fields
        $this->postJson($route, [
            'section' => 'lease-details',
            'submit_action' => 'draft',
            'lease' => [
                'site_address' => 'Km. 72 Pres. Jose P. Laurel Hwy, Brgy. Marawoy',
                'city' => 'Lipa City',
            ],
        ])->assertOk()
            ->assertJsonPath('status', 'draft')
            ->assertJsonPath('lease_details_completed', false);

        // Save Lease Details requires site identity, area, region, dates and rent
        $this->postJson($route, [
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
        $this->postJson($route, [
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
            ->assertJsonPath('next_section', null);
    }

    public function test_save_and_continue_succeeds_for_dealer_info_documents_and_lease_details_and_updates_completion(): void
    {
        $dnd = User::factory()->dnd()->create();

        // Step 1: Dealer Information completed (1 of 3 = 33%)
        $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.store'), [
                'submit_action' => 'continue',
                'section' => 'dealer-information',
                'company_id' => 'cmp-gateway-south-luzon',
                'company_name' => 'Gateway South Mobility Holdings Inc.',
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
                'completed_count' => 1,
                'completion_percent' => 33,
                'next_section' => 'documents',
            ]);

        // Step 2: Documents milestones completed (2 of 3 = 67%)
        $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.store'), [
                'submit_action' => 'continue',
                'section' => 'documents',
                'documents' => [
                    'business_plan' => [
                        'status' => 'approved',
                        'date' => '2026-11-27',
                        'final_plan_file' => 'Gateway_Motors_Lipa_Final_BP.pdf',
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
                'completed_count' => 2,
                'completion_percent' => 67,
                'next_section' => 'lease-details',
            ]);

        // Step 3: Lease Details completed (3 of 3 = 100%)
        $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.store'), [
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
                'completed_count' => 3,
                'completion_percent' => 100,
                'next_section' => null,
            ]);

        $this->actingAs($dnd)
            ->get(route('dnd.dealer-development.create'))
            ->assertOk()
            ->assertSee('100%')
            ->assertSee('Gateway Motors Lipa')
            ->assertSee('Km. 72 Pres. Jose P. Laurel Hwy, Brgy. Marawoy')
            ->assertSee('Site_Plan_Lipa_Rev3.pdf');
    }

    public function test_document_dates_follow_status_transitions_in_manila(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        $this->travelTo(Carbon::parse('2026-11-28 01:00:00', 'Asia/Manila'));
        $url = route('dnd.dealer-development.store');
        $base = ['submit_action' => 'draft', 'section' => 'documents'];
        $key = 'dnd_dealer_development_draft.documents.';
        $this->postJson($url, $base + [
            'documents' => [
                'business_plan' => ['status' => 'approved'],
                'other_documents' => ['dispatched' => 'yes'],
                'dealer_agreement' => ['status' => 'executed'],
            ],
            'status_changed_at' => ['business_plan' => '2026-11-27T15:59:59.000Z'],
        ])->assertOk()->assertSessionHas($key.'business_plan.date', '2026-11-27')
            ->assertSessionHas($key.'other_documents.dispatched_date', '2026-11-28')
            ->assertSessionHas($key.'dealer_agreement.date', '2026-11-28');

        $this->postJson($url, $base + ['documents' => [
            'business_plan' => ['status' => 'approved', 'date' => '2000-01-01'],
            'other_documents' => ['dispatched' => 'not_yet'],
            'dealer_agreement' => ['status' => 'pending'],
        ]])->assertOk()->assertSessionHas($key.'business_plan.date', '2026-11-27')
            ->assertSessionHas($key.'other_documents.dispatched_date', '')
            ->assertSessionHas($key.'dealer_agreement.date', '');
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

        $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.store'), [
                'submit_action' => 'continue',
                'section' => 'dealer-information',
                'company_id' => 'cmp-gateway-north-luzon',
                'company_name' => 'Gateway North Luzon Automotive Corp.',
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
            ->assertSee('Clark Freeport Zone, Pampanga')
            ->assertSee('Current Draft')
            ->assertSee('Resume Draft');
    }
}
