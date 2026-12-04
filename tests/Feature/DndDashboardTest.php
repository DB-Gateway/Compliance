<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DndDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-11-28 10:00:00 Asia/Manila');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_documents_cards_have_role_specific_substats_without_a_total(): void
    {
        foreach ([
            [User::factory()->dnd()->create(), 'Documents Needed', ['Financial Statement', 'VAT', 'SEC Registration', 'GIS']],
            [User::factory()->bir()->create(), 'Lacking Documents', ['For Business Permit', 'Lease Details', 'Project Plan']],
        ] as [$user, $title, $labels]) {
            $response = $this->actingAs($user)->get(route('dashboard', ['activity' => 'missing']))->assertOk();
            $document = new \DOMDocument;
            $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            $card = $xpath->query('//article[a[@aria-label="'.$title.'" and @aria-current="page"]]')->item(0);

            $this->assertNotNull($card);
            $this->assertSame(0, $xpath->query('.//strong[@class="branch-total"]', $card)->length);
            $this->assertSame($labels, array_map(
                fn ($node) => trim($node->textContent),
                iterator_to_array($xpath->query('.//a[contains(@class, "branch-substat")]/span', $card)),
            ));
        }
    }

    public function test_activity_uses_only_persisted_applications_and_their_lease_terms(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        $this->get(route('dashboard'))->assertOk()
            ->assertViewHas('workflow', fn ($data) => $data['counts']['all'] === 0);
        $company = Company::create(['legal_name' => 'Shared Company', 'legal_address' => 'Manila']);
        $saved = $this->postJson(route('dnd.dealer-development.store'), [
            'company_id' => (string) $company->id, 'company_name' => $company->legal_name,
            'dealer_name' => 'Saved Dealer', 'section' => 'lease-details', 'submit_action' => 'draft',
            'lease' => ['end_date' => '2026-11-28', 'region' => 'North Luzon'],
        ])->assertOk();
        $response = $this->get(route('dashboard'))->assertOk();
        $document = new \DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//td[@data-label="Type" and normalize-space(.)="Dealer Development"]')->length);
        $this->assertSame(0, $xpath->query('//*[@id="recent-activity"]//tbody/tr[.//a[@class="ui-table-ref"] and not(@data-row-href = .//a[@class="ui-table-ref"]/@href)]')->length);
        $dealerCard = $xpath->query('//article[a[@aria-label="Dealer Development"]]')->item(0);
        $this->assertNotNull($dealerCard);
        $this->assertSame(0, $xpath->query('.//strong[@class="branch-total"]', $dealerCard)->length);
        $this->assertSame(3, $xpath->query('.//a[contains(@class, "branch-substat")]/strong', $dealerCard)->length);
        $data = $response->viewData('workflow');
        $this->assertSame(1, $data['counts']['applications']);
        $this->assertSame(1, $data['counts']['expiring']);
        $this->assertGreaterThan(0, $data['counts']['missing']);
        $application = $data['rows']->firstWhere('type', 'Dealer Application');
        $this->assertSame($saved->json('edit_url'), $application['url']);
        $this->assertSame('Shared Company', $application['subject']);
        $this->assertSame('North Luzon', $application['region']);
    }

    public function test_saved_draft_keeps_independent_sections_and_uses_the_current_lease_term(): void
    {
        $draft = [
            'dealer_name' => 'Session Dealer', 'saved_at_iso' => '2026-11-28T09:30:00+08:00',
            'status' => 'incomplete', 'completed_sections' => ['dealer-information', 'lease-details'],
            'lease' => ['end_date' => '2026-11-28', 'lease_contract_file' => 'lease.pdf'],
            'project_plan' => ['building_permit_number' => 'BP-123', 'disciplines' => ['mechanical' => ['status' => 'not_applicable']]],
        ];
        $this->actingAs(User::factory()->dnd()->create())->withSession(['dnd_dealer_development_draft' => $draft]);
        $data = $this->get(route('dashboard'))->assertOk()->viewData('workflow');
        $this->assertSame(1, $data['counts']['applications']);
        $this->assertSame(1, $data['counts']['expiring']);
        $this->assertSame(0, $data['counts']['expired']);
        $application = $data['rows']->firstWhere('dealer', 'Session Dealer');
        $this->assertSame('Pending', $application['progress']['Lease Details']);
        $this->assertSame('Not Started', $application['progress']['Documents']);
        $this->assertSame('Pending', $application['progress']['Project Plan & Billing']);

        $renewals = $this->get(route('dashboard', ['activity' => 'renewals']))->assertOk()->viewData('workflow')['rows'];
        $lease = $renewals->firstWhere('dealer', 'Session Dealer');
        $this->assertSame('Expiring', $lease['validity']['status']);
        $this->assertFalse($lease['prerequisites']['Signed renewal agreement']);

        CarbonImmutable::setTestNow('2026-11-29 00:00:00 Asia/Manila');
        $this->get(route('dashboard', ['activity' => 'expired']))->assertOk()->assertSee('Session Dealer');
        $this->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_needs_attention_uses_lease_end_and_latest_unfinished_project_target(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        $company = Company::create(['legal_name' => 'Shared Company', 'legal_address' => 'Manila']);
        $due = $this->saveDealer($company, 'Due Dealer', 'North Luzon');
        $due->site->lease->update(['end_date' => '2026-12-15', 'renewal_intent' => 'renew']);
        $due->site->projectPlan()->updateOrCreate([], [
            'target_completion_date' => '2027-03-01',
            'revised_target_date' => '2026-11-27',
            'target_revision_reason' => 'Updated contractor schedule.',
        ]);
        $resolved = $this->saveDealer($company, 'Resolved Dealer', 'North Luzon');
        $resolved->site->lease->update(['end_date' => '2026-11-27', 'renewal_intent' => 'end']);
        $resolved->site->projectPlan()->updateOrCreate([], ['target_completion_date' => '2026-11-27', 'actual_end_date' => '2026-11-28']);
        $later = $this->saveDealer($company, 'Later Dealer', 'Visayas');
        $later->site->lease->update(['end_date' => '2027-11-29']);
        $later->site->projectPlan()->updateOrCreate([], ['target_completion_date' => '2027-02-10']);
        $upcoming = $this->saveDealer($company, 'Upcoming Dealer', 'Visayas');
        $upcoming->site->projectPlan()->updateOrCreate([], ['target_completion_date' => '2027-01-28']);

        $this->get(route('dashboard', ['activity' => 'attention']))->assertOk()
            ->assertSeeInOrder(['All Activity', 'Dealer Development', 'Needs Attention', 'Lease End Date', 'Project End Date', 'Documents Needed'])
            ->assertDontSee('Expiring Documents')->assertDontSee('Expired Documents')
            ->assertDontSee('Resolved Dealer')->assertDontSee('Later Dealer')
            ->assertSee('Nov 27, 2026')->assertSee('Overdue')->assertSee('Dec 15, 2026')->assertSee('Jan 28, 2027')
            ->assertViewHas('workflow', fn (array $data) => $data['counts']['lease_end'] === 1
                && $data['counts']['project_end'] === 2 && $data['rows']->count() === 3);

        $this->get(route('dashboard', ['activity' => 'project_end']))->assertOk()
            ->assertSee(route('dnd.dealer-development.edit', [$due, 'section' => 'project-plan-billing']).'#section-project-plan-billing', false)
            ->assertViewHas('workflow', fn (array $data) => $data['rows']->count() === 2);
        $this->get(route('dashboard', ['activity' => 'lease_end']))->assertOk()
            ->assertSee(route('dnd.dealer-development.edit', [$due, 'section' => 'lease-details']).'#lease-renewal-decision', false)
            ->assertViewHas('workflow', fn (array $data) => $data['rows']->count() === 1);
    }

    public function test_documents_needed_counts_dealerships_awaiting_dispatch_and_filters_by_file(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $company = Company::create(['legal_name' => 'Shared Company', 'legal_address' => 'Manila']);
        $north = $this->saveDealer($company, 'North Dealer', 'North Luzon');
        $this->saveDealer($company, 'Visayas Dealer', 'Visayas');
        $this->saveDealer($company, 'Sent Dealer', 'North Luzon')->update(['other_docs_dispatched' => 'yes']);

        $company->corporateDocuments()->create([
            'document_type' => CorporateDocument::TYPE_VAT_2303, 'file_path' => 'vat.pdf',
            'document_label' => 'VAT Registration', 'original_file_name' => 'vat.pdf',
            'file_sha256' => hash('sha256', 'Filed VAT document'), 'is_current' => true,
        ]);
        Storage::disk('local')->put('vat.pdf', 'Filed VAT document');
        $this->get(route('dashboard', ['activity' => 'missing']))->assertOk()
            ->assertSee('Financial Statement · BIR')->assertSee('SEC Registration · Permits &amp; Licenses', false)
            ->assertDontSee('Sent Dealer')
            ->assertViewHas('workflow', fn (array $data) => $data['counts']['financial_statement'] === 2
                && $data['counts']['vat_2303'] === 0 && $data['counts']['sec_registration'] === 2 && $data['counts']['gis'] === 2);

        $filters = ['activity' => 'financial_statement', 'region' => 'North Luzon', 'search' => 'North'];
        $this->get(route('dashboard', $filters))->assertOk()
            ->assertSee('North Dealer')->assertDontSee('Visayas Dealer')->assertDontSee('SEC Registration · Permits &amp; Licenses', false)
            ->assertSee(e(route('dnd.dealer-development.edit', [$north, 'section' => 'documents']).'#part-d-other-documents'), false)
            ->assertSee(e(route('dashboard', ['activity' => 'gis', 'search' => 'North', 'region' => 'North Luzon']).'#recent-activity'), false)
            ->assertViewHas('workflow', fn (array $data) => $data['counts']['financial_statement'] === 1 && $data['rows']->count() === 1);

        Storage::disk('local')->delete('vat.pdf');
        $this->get(route('dashboard', ['activity' => 'vat_2303']))->assertOk()
            ->assertViewHas('workflow', fn (array $data) => $data['counts']['vat_2303'] === 2 && $data['rows']->count() === 2);
    }

    private function saveDealer(Company $company, string $name, string $region): DealerApplication
    {
        $saved = $this->postJson(route('dnd.dealer-development.store'), [
            'company_id' => (string) $company->id, 'company_name' => $company->legal_name,
            'dealer_name' => $name, 'section' => 'lease-details',
            'submit_action' => 'draft', 'lease' => ['region' => $region],
        ])->assertOk();

        return DealerApplication::findOrFail($saved->json('dealer_application_id'));
    }
}
