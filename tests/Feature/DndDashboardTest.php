<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_dnd_and_bir_lacking_documents_cards_show_only_category_counts(): void
    {
        foreach ([User::factory()->dnd()->create(), User::factory()->bir()->create()] as $user) {
            $response = $this->actingAs($user)->get(route('dashboard', ['activity' => 'missing']))->assertOk();
            $document = new \DOMDocument;
            $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            $card = $xpath->query('//article[a[@aria-label="Lacking Documents" and @aria-current="page"]]')->item(0);

            $this->assertNotNull($card);
            $this->assertSame(0, $xpath->query('.//strong[@class="branch-total"]', $card)->length);
            $this->assertSame(3, $xpath->query('.//a[contains(@class, "branch-substat")]/strong', $card)->length);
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
        $data = $this->get(route('dashboard'))->assertOk()->viewData('workflow');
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
        $this->assertSame('In Progress', $application['progress']['Lease Details']);
        $this->assertSame('Pending', $application['progress']['Documents']);
        $this->assertSame('In Progress', $application['progress']['Project Plan & Billing']);

        $renewals = $this->get(route('dashboard', ['activity' => 'renewals']))->assertOk()->viewData('workflow')['rows'];
        $lease = $renewals->firstWhere('dealer', 'Session Dealer');
        $this->assertSame('Expiring', $lease['validity']['status']);
        $this->assertFalse($lease['prerequisites']['Signed renewal agreement']);

        CarbonImmutable::setTestNow('2026-11-29 00:00:00 Asia/Manila');
        $this->get(route('dashboard', ['activity' => 'expired']))->assertOk()->assertSee('Session Dealer');
        $this->get(route('admin.dashboard'))->assertForbidden();
    }
}
