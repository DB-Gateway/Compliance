<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ConfirmsDealerAward;
use Tests\TestCase;

class LeaseEscalationForecastTest extends TestCase
{
    use ConfirmsDealerAward;
    use RefreshDatabase;

    private function createCompany(string $name = 'Gateway Escalation Holdings Corp.'): Company
    {
        return Company::create([
            'legal_name' => $name,
            'legal_address' => 'Km. 72 Pres. Jose P. Laurel Hwy, Lipa City, Batangas',
            'is_active' => true,
        ]);
    }

    public function test_create_dealer_lease_term_renders_escalation_start_date_forecast_and_reminder(): void
    {
        $dnd = User::factory()->dnd()->create();

        $this->actingAs($dnd)
            ->get(route('dnd.dealer-development.create'))
            ->assertOk()
            ->assertSeeInOrder([
                'id="lease-renewal-decision"',
                'Lease Term</h3>',
                'Lease decision needed',
                'Review decision',
                'Lease Start Date',
                'Lease End Date',
                'Starting Monthly Rent (PHP)',
                'Annual Escalation (%)',
                'Escalation Start Date',
                'Lease Period – Original',
                'Total Lease Term',
                'Remaining Lease Period',
                'Lease Period – Pre-termination',
                'Total Lease Pre-Termination',
                'Remaining Lease Pre-termination Period',
                'Rent Escalation Forecast',
                'Hide Table',
                '>Year</th>',
                '>Months</th>',
                '>Lease per month</th>',
                '>Escalation rate</th>',
                '>Total Lease</th>',
                'id="leaseDecisionDialog"',
                'Extension duration (months)',
                'New lease end date',
                'Save decision',
            ], false)
            ->assertSee('id="lease_escalation_start_date"', false)
            ->assertSee('name="lease[escalation_start_date]"', false)
            ->assertDontSee('View Terms')
            ->assertSee('id="leaseTermsSummaryDialog"', false);
    }

    public function test_lease_escalation_start_date_validates_bounds_and_persists_on_save_and_edit(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $company = $this->createCompany();
        $identity = $this->confirmedAward() + [
            'company_id' => (string) $company->id,
            'company_name' => $company->legal_name,
            'dealer_name' => 'Gateway Lipa Escalation Showroom',
        ];

        $baseLease = [
            'site_address' => 'Km. 72 Pres. Jose P. Laurel Hwy, Brgy. Marawoy',
            'lot_area' => '4500',
            'city' => 'Lipa City',
            'region' => 'South Luzon',
            'start_date' => '2025-03-01',
            'end_date' => '2035-02-28',
            'monthly_rent' => '450000.00',
            'annual_escalation' => '5.0',
        ];

        $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.store'), $identity + [
                'section' => 'lease-details',
                'submit_action' => 'continue',
                'lease' => $baseLease + ['escalation_start_date' => '2024-03-01'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lease.escalation_start_date']);

        $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.store'), $identity + [
                'section' => 'lease-details',
                'submit_action' => 'continue',
                'lease' => $baseLease + ['escalation_start_date' => '2036-03-01'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lease.escalation_start_date']);

        $this->postJson(route('dnd.dealer-development.store'), $identity + [
            'section' => 'lease-details',
            'submit_action' => 'draft',
            'lease' => array_replace($baseLease, ['end_date' => '', 'escalation_start_date' => '2026-03-15']),
        ])->assertJsonValidationErrors('lease.escalation_start_date');

        foreach (['2025-03-01', '2035-03-01'] as $invalid) {
            $this->actingAs($dnd)->postJson(route('dnd.dealer-development.store'), $identity + [
                'section' => 'lease-details', 'submit_action' => 'continue',
                'lease' => $baseLease + ['pretermination_date' => $invalid],
            ])->assertJsonValidationErrors('lease.pretermination_date');
        }

        $saved = $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.store'), $identity + [
                'section' => 'lease-details',
                'submit_action' => 'continue',
                'lease' => $baseLease + ['escalation_start_date' => '2026-03-15', 'pretermination_date' => '2028-07-15'],
            ])
            ->assertOk()
            ->assertJsonPath('lease_overview.range', 'Mar 1, 2025 – Jul 15, 2028')
            ->assertJsonPath('lease_overview.term_type', 'Pre-termination');

        $this->assertDatabaseHas('site_leases', [
            'escalation_start_date' => '2026-03-15 00:00:00',
        ]);

        $this->actingAs($dnd)
            ->get($saved->json('edit_url'))
            ->assertOk()
            ->assertSee('value="2026-03-15"', false)
            ->assertSee('Pre-termination Document (optional)')
            ->assertViewHas('formState', fn ($state) => $state['lease']['applicable_end_date'] === '2028-07-15'
                && $state['lease']['end_date'] === '2035-02-28')
            ->assertViewHas('formState', fn ($state) => ($state['lease']['escalation_start_date'] ?? null) === '2026-03-15');

        $this->postJson($saved->json('update_url'), [
            'section' => 'lease-details',
            'submit_action' => 'continue',
            'lease' => ['start_date' => '2025-04-01', 'pretermination_date' => '2029-07-15'],
        ])->assertOk()
            ->assertJsonPath('lease_overview.range', 'Apr 1, 2025 – Jul 15, 2029')
            ->assertJsonPath('lease_overview.term_type', 'Pre-termination');
    }
}
