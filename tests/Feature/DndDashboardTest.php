<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
            [User::factory()->dnd()->create(), 'Document request', ['Dealer development(Outgoing)', 'Business Permit(Incoming)']],
            [User::factory()->bir()->create(), 'Lacking Documents', ['For Business Permit', 'Lease Details', 'Project Plan']],
        ] as [$user, $title, $labels]) {
            $response = $this->actingAs($user)->get(route('dashboard', ['activity' => 'missing']))->assertOk();
            $document = new \DOMDocument;
            $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            $card = $xpath->query('//article[a[@aria-label="'.$title.'"]]')->item(0);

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
        $this->assertSame(['Pending', 'Completed'], array_map(
            fn ($node) => trim($node->textContent),
            iterator_to_array($xpath->query('.//a[contains(@class, "branch-substat")]/span', $dealerCard)),
        ));
        $this->assertSame(1, $xpath->query('.//a[contains(@class, "branch-substat") and contains(@class, "state-pending")]', $dealerCard)->length);
        $data = $response->viewData('workflow');
        $this->assertSame(1, $data['counts']['applications']);
        $this->assertSame(1, $data['counts']['expiring']);
        $this->assertSame(0, $data['counts']['waiting_for_dealer_development']);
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
            ->assertSeeInOrder(['All Activity', 'Dealer Development', 'Needs Attention', 'Lease End Date', 'Project End Date', 'Document request'])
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
        $visayas = $this->saveDealer($company, 'Visayas Dealer', 'Visayas');
        $sent = $this->saveDealer($company, 'Sent Dealer', 'North Luzon');
        foreach ([$north, $visayas, $sent] as $entry) {
            $this->post(route('dnd.dealer-development.update', $entry), [
                'payload' => json_encode([
                    'submit_action' => 'progress',
                    'section' => 'documents',
                    'documents' => ['business_plan' => ['status' => 'approved']],
                ], JSON_THROW_ON_ERROR),
                'files' => ['bp_final_file_input' => UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\nPlan\n%%EOF")],
            ], ['Accept' => 'application/json'])->assertOk();
        }
        $sent->update(['other_docs_dispatched' => 'yes']);

        $company->corporateDocuments()->create([
            'document_type' => CorporateDocument::TYPE_VAT_2303, 'file_path' => 'vat.pdf',
            'document_label' => 'VAT Registration', 'original_file_name' => 'vat.pdf',
            'file_sha256' => hash('sha256', 'Filed VAT document'), 'is_current' => true,
        ]);
        Storage::disk('local')->put('vat.pdf', 'Filed VAT document');
        $this->get(route('dashboard', ['activity' => 'waiting_for_dealer_development']))->assertOk()
            ->assertSee('Financial Statement · BIR')->assertSee('SEC Registration · Permits &amp; Licenses', false)
            ->assertDontSee('Sent Dealer')
            ->assertViewHas('workflow', fn (array $data) => $data['counts']['waiting_for_dealer_development'] === 2
                && $data['rows']->count() === 2 && $data['counts']['financial_statement'] === 2
                && $data['counts']['vat_2303'] === 0 && $data['counts']['sec_registration'] === 2 && $data['counts']['gis'] === 2);

        $this->get(route('dashboard', ['activity' => 'missing']))->assertOk()
            ->assertViewHas('workflow', fn (array $data) => $data['counts']['missing'] === 3 && $data['rows']->count() === 3);

        $directory = route('dnd.dealer-development.index', ['document_request' => 'outgoing', 'search' => 'North Dealer']);
        $this->get($directory)->assertOk()
            ->assertSeeInOrder(['data-label="Document request"', 'Dealer development(Outgoing)', '3 files', 'Business Permit(Incoming)', '5 files'], false)
            ->assertSee(route('dnd.dealer-development.edit', [$north, 'section' => 'corporate-documents']).'#section-corporate-documents', false)
            ->assertDontSee('data-label="Completion"', false);

        $filters = ['activity' => 'financial_statement', 'region' => 'North Luzon', 'search' => 'North'];
        $dashboard = $this->get(route('dashboard', $filters))->assertOk()
            ->assertSee('North Dealer')->assertDontSee('Visayas Dealer')->assertDontSee('SEC Registration · Permits &amp; Licenses', false)
            ->assertSee(e(route('dnd.dealer-development.edit', [$north, 'section' => 'documents']).'#part-d-other-documents'), false)
            ->assertViewHas('workflow', fn (array $data) => $data['counts']['financial_statement'] === 1 && $data['rows']->count() === 1);
        foreach (['all', 'outgoing', 'incoming'] as $type) {
            $target = route('dnd.dealer-development.index', ['document_request' => $type, 'search' => 'North', 'region' => 'North Luzon']);
            $dashboard->assertSee(e($target), false);
            $this->get($target)->assertOk()
                ->assertViewHas('filters', fn (array $filters) => $filters['document_request'] === $type)
                ->assertViewHas('entries', fn ($entries) => $entries->pluck('dealer_name')->all() === ['North Dealer']);
        }

        $this->get(route('dnd.dealer-development.index', ['document_request' => 'outgoing', 'region' => 'North Luzon']))->assertOk()
            ->assertViewHas('entries', fn ($entries) => $entries->pluck('dealer_name')->all() === ['North Dealer']);
        $this->get(route('dnd.dealer-development.index', ['document_request' => 'incoming', 'region' => 'North Luzon']))->assertOk()
            ->assertViewHas('entries', fn ($entries) => $entries->pluck('dealer_name')->sort()->values()->all() === ['North Dealer', 'Sent Dealer']);

        Storage::disk('local')->delete('vat.pdf');
        $this->get(route('dashboard', ['activity' => 'vat_2303']))->assertOk()
            ->assertViewHas('workflow', fn (array $data) => $data['counts']['vat_2303'] === 2 && $data['rows']->count() === 2);
        $this->get($directory)->assertOk()
            ->assertSeeInOrder(['Dealer development(Outgoing)', '4 files', 'Business Permit(Incoming)', '5 files']);
    }

    public function test_business_permit_substat_lists_missing_dnd_uploads_for_saved_dealers(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create())
            ->withSession(['dnd_dealer_development_draft' => ['dealer_name' => 'Unsaved Dealer']]);
        $company = Company::create(['legal_name' => 'Shared Company', 'legal_address' => 'Manila']);
        $north = $this->saveDealer($company, 'North Dealer', 'North Luzon');
        $this->saveDealer($company, 'Visayas Dealer', 'Visayas');

        $this->post(route('dnd.dealer-development.update', $north), [
            'payload' => json_encode(['submit_action' => 'progress', 'section' => 'lease-details'], JSON_THROW_ON_ERROR),
            'files' => ['lease_contract_file_input' => UploadedFile::fake()->createWithContent('lease.pdf', "%PDF-1.4\nLease\n%%EOF")],
        ], ['Accept' => 'application/json'])->assertOk();

        $response = $this->get(route('dashboard', ['activity' => 'business', 'region' => 'North Luzon']))->assertOk()
            ->assertSee('Tax Declaration')->assertSee('Occupancy Permit')
            ->assertDontSee('Lease Contract')->assertDontSee('Visayas Dealer')->assertDontSee('Unsaved Dealer')
            ->assertSee(route('dnd.dealer-development.edit', [$north, 'section' => 'lease-details']).'#section-lease-details', false)
            ->assertSee(route('dnd.dealer-development.edit', [$north, 'section' => 'project-plan-billing']).'#section-project-plan-billing', false);
        $workflow = $response->viewData('workflow');
        $this->assertSame(1, $workflow['counts']['business']);
        $this->assertSame(1, $workflow['rows']->count());

        $directory = $this->get(route('dnd.dealer-development.index', ['search' => 'North Dealer']))->assertOk()
            ->assertSeeInOrder(['Dealer development(Outgoing)', '0 files', 'Business Permit(Incoming)', '4 files'])
            ->assertDontSee(route('dnd.dealer-development.edit', [$north, 'section' => 'lease-details']).'#section-lease-details', false);
        $document = new \DOMDocument;
        $document->loadHTML($directory->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $cell = $xpath->query('//td[@data-label="Document request"]')->item(0);
        $outgoing = $xpath->query('.//a', $cell)->item(0);
        $this->assertStringContainsString('Dealer development(Outgoing)', $outgoing->textContent);
        $this->assertStringContainsString('0 files', $outgoing->textContent);
        $outgoingPopover = $xpath->query('.//*[@id="'.$outgoing->getAttribute('data-request-preview-target').'" and @popover="auto"]', $cell)->item(0);
        $this->assertNotNull($outgoingPopover);
        $trigger = $xpath->query('.//button[@popovertarget]', $cell)->item(0);
        $this->assertStringContainsString('Business Permit(Incoming)', $trigger->textContent);
        $this->assertStringContainsString('4 files', $trigger->textContent);
        $popover = $xpath->query('.//*[@id="'.$trigger->getAttribute('popovertarget').'" and @popover="auto"]', $cell)->item(0);
        $this->assertSame(5, $xpath->query('.//li/a[svg]', $popover)->length);
        $this->assertSame(1, $xpath->query('.//li/a[contains(@href, "document=lease_contract") and contains(., "Lease Contract") and contains(., "Complete")]', $popover)->length);
        $this->assertSame(1, $xpath->query('.//li/a[contains(@href, "document=occupancy_permit") and contains(., "Occupancy Permit") and contains(., "Pending")]', $popover)->length);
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
