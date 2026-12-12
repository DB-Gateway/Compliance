<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\Site;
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
            [User::factory()->dnd()->create(), 'Document request', ['Dealer development (Sent)', 'Business Permit (Received)']],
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
        $this->assertSame(
            route('dnd.dealer-development.index'),
            $xpath->query('./a[@class="branch-card-link"]', $dealerCard)->item(0)?->getAttribute('href'),
        );
        $this->assertSame(['Pending', 'Completed'], array_map(
            fn ($node) => trim($node->textContent),
            iterator_to_array($xpath->query('.//a[contains(@class, "branch-substat")]/span', $dealerCard)),
        ));
        $this->assertSame([
            route('dnd.dealer-development.index', ['status' => 'incomplete']),
            route('dnd.dealer-development.index', ['status' => 'completed']),
        ], array_map(
            fn ($node) => $node->getAttribute('href'),
            iterator_to_array($xpath->query('.//a[contains(@class, "branch-substat")]', $dealerCard)),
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
        $this->assertSame([
            'Dealer Information' => 'Pending',
            'Dealer Documents' => 'Not Started',
            'Lease Details' => 'Pending',
            'Project Plan' => 'Pending',
        ], $application['progress']);

        $renewals = $this->get(route('dashboard', ['activity' => 'renewals']))
            ->assertOk()
            ->assertSee('Session Dealer')
            ->assertDontSee('Renewal details')
            ->assertDontSee('Signed renewal agreement')
            ->viewData('workflow')['rows'];
        $lease = $renewals->firstWhere('dealer', 'Session Dealer');
        $this->assertSame('Expiring', $lease['validity']['status']);
        $this->assertFalse($lease['prerequisites']['Signed renewal agreement']);

        CarbonImmutable::setTestNow('2026-11-29 00:00:00 Asia/Manila');
        $this->get(route('dashboard', ['activity' => 'expired']))->assertOk()->assertSee('Session Dealer');
        $this->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_recent_activity_keeps_dealer_documents_pending_while_company_files_are_missing(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $company = Company::create(['legal_name' => 'Gateway Motors', 'legal_address' => 'Manila']);
        $dealer = $this->saveDealer($company, 'Gateway Manila', 'NCR District 1');
        $pdf = static fn (string $name) => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n{$name}\n%%EOF");

        $this->post(route('dnd.dealer-development.update', $dealer), [
            'payload' => json_encode([
                'submit_action' => 'progress',
                'section' => 'documents',
                'documents' => [
                    'business_plan' => ['status' => 'approved'],
                    'notice_of_award' => ['status' => 'signed_and_notarized'],
                    'other_documents' => ['dispatched' => 'yes'],
                    'dealer_agreement' => ['status' => 'executed'],
                ],
            ], JSON_THROW_ON_ERROR),
            'files' => [
                'bp_final_file_input' => $pdf('plan.pdf'),
                'noa_award_file_input' => $pdf('award.pdf'),
                'sc_notarized_file_input' => $pdf('certificate.pdf'),
                'da_executed_file_input' => $pdf('agreement.pdf'),
            ],
        ], ['Accept' => 'application/json'])->assertOk();

        $response = $this->get(route('dashboard', ['activity' => 'applications']))->assertOk();
        $response->assertSeeInOrder(['Activity Progress', 'Dealer Information', 'Dealer Documents', 'Lease Details', 'Project Plan']);
        $progress = $response->viewData('workflow')['rows']->sole()['progress'];
        $this->assertSame('Pending', $progress['Dealer Documents']);
        $this->assertArrayNotHasKey('Documents from Other Dept.', $progress);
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

        $attentionResponse = $this->get(route('dashboard', ['activity' => 'attention']))->assertOk()
            ->assertSeeInOrder(['All Activity', 'Dealer Development', 'Deadline Tracker', 'Lease End Date', 'Project End Date', 'Document request'])
            ->assertDontSee('Expiring Documents')->assertDontSee('Expired Documents')
            ->assertDontSee('Resolved Dealer')->assertDontSee('Later Dealer')
            ->assertSee('Nov 27, 2026')->assertSee('Overdue')->assertDontSee('Dec 15, 2026')->assertSee('Jan 28, 2027')
            ->assertViewHas('workflow', fn (array $data) => $data['counts']['lease_end'] === 1
                && $data['counts']['project_end'] === 2 && $data['rows']->count() === 3);

        $attentionDom = new \DOMDocument;
        $attentionDom->loadHTML($attentionResponse->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $attentionXpath = new \DOMXPath($attentionDom);
        $leaseEndSubstat = $attentionXpath->query('//article[a[@aria-label="Deadline Tracker"]]//a[contains(@class, "branch-substat") and contains(., "Lease End Date")]')->item(0);
        $this->assertSame(
            route('dnd.dealer-development.edit', [$due, 'section' => 'lease-details']).'#lease-renewal-decision',
            $leaseEndSubstat?->getAttribute('href'),
        );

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
                    'documents' => [
                        'business_plan' => ['status' => 'approved'],
                        'notice_of_award' => ['status' => 'signed_and_notarized'],
                    ],
                ], JSON_THROW_ON_ERROR),
                'files' => [
                    'bp_final_file_input' => UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\nPlan\n%%EOF"),
                    'noa_award_file_input' => UploadedFile::fake()->createWithContent('award.pdf', "%PDF-1.4\nAward\n%%EOF"),
                ],
            ], ['Accept' => 'application/json'])->assertOk();
        }
        $sent->update(['other_docs_dispatched' => 'yes']);

        foreach ([$north, $visayas] as $entry) {
            $company->corporateDocuments()->create([
                'site_id' => $entry->site_id, 'document_type' => CorporateDocument::TYPE_VAT_2303, 'file_path' => 'vat.pdf',
                'document_label' => 'VAT Registration', 'original_file_name' => 'vat.pdf',
                'file_sha256' => hash('sha256', 'Filed VAT document'), 'is_current' => true,
            ]);
        }
        Storage::disk('local')->put('vat.pdf', 'Filed VAT document');
        $workflow = $this->get(route('dashboard', ['activity' => 'waiting_for_dealer_development']))->assertOk()
            ->assertSee('Financial Statement · BIR')->assertSee('SEC Registration · Permits &amp; Licenses', false)
            ->assertSee('Sent Dealer')
            ->viewData('workflow');
        $this->assertSame(['North Dealer', 'Sent Dealer', 'Visayas Dealer'], $workflow['rows']->pluck('dealer')->sort()->values()->all());
        foreach (['waiting_for_dealer_development' => 3, 'financial_statement' => 3, 'vat_2303' => 1, 'sec_registration' => 3, 'gis' => 3] as $key => $count) {
            $this->assertSame($count, $workflow['counts'][$key], $key);
        }

        $this->get(route('dashboard', ['activity' => 'missing']))->assertOk()
            ->assertViewHas('workflow', fn (array $data) => $data['counts']['missing'] === 3 && $data['rows']->count() === 3);

        $directory = route('dnd.dealer-development.index', ['document_request' => 'outgoing', 'search' => 'North Dealer']);
        $this->get($directory)->assertOk()
            ->assertSeeInOrder(['data-label="Document request"', 'Dealer development (Sent)', '3 files', 'Business Permit (Received)', '5 files'], false)
            ->assertSee(route('dnd.dealer-development.edit', [$north, 'section' => 'corporate-documents']).'#section-corporate-documents', false)
            ->assertDontSee('data-label="Completion"', false);

        $filters = ['activity' => 'financial_statement', 'region' => 'North Luzon', 'search' => 'North'];
        $dashboard = $this->get(route('dashboard', $filters))->assertOk()
            ->assertSee('North Dealer')->assertDontSee('Visayas Dealer')->assertDontSee('SEC Registration · Permits &amp; Licenses', false)
            ->assertSee(e(route('dnd.dealer-development.edit', [$north, 'section' => 'corporate-documents']).'#section-corporate-documents'), false)
            ->assertViewHas('workflow', fn (array $data) => $data['counts']['financial_statement'] === 1 && $data['rows']->count() === 1);
        foreach (['all', 'outgoing', 'incoming'] as $type) {
            $target = route('dnd.dealer-development.index', ['document_request' => $type, 'search' => 'North', 'region' => 'North Luzon']);
            $dashboard->assertSee(e($target), false);
            $this->get($target)->assertOk()
                ->assertViewHas('filters', fn (array $filters) => $filters['document_request'] === $type)
                ->assertViewHas('entries', fn ($entries) => $entries->pluck('dealer_name')->all() === ['North Dealer']);
        }

        $this->get(route('dnd.dealer-development.index', ['document_request' => 'outgoing', 'region' => 'North Luzon']))->assertOk()
            ->assertViewHas('entries', fn ($entries) => $entries->pluck('dealer_name')->sort()->values()->all() === ['North Dealer', 'Sent Dealer']);
        $this->get(route('dnd.dealer-development.index', ['document_request' => 'incoming', 'region' => 'North Luzon']))->assertOk()
            ->assertViewHas('entries', fn ($entries) => $entries->pluck('dealer_name')->sort()->values()->all() === ['North Dealer', 'Sent Dealer']);

        $sentDirectory = $this->get(route('dnd.dealer-development.index', ['search' => 'Sent Dealer']))->assertOk()
            ->assertSeeInOrder(['Dealer development (Sent) -', '4 files']);
        $markup = new \DOMDocument;
        $markup->loadHTML($sentDirectory->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $progress = new \DOMXPath($markup);
        $this->assertSame('Pending', trim($progress->evaluate('string(//span[normalize-space(.)="Dealer Documents"]/following-sibling::span)')));

        Storage::disk('local')->delete('vat.pdf');
        $this->get(route('dashboard', ['activity' => 'vat_2303']))->assertOk()
            ->assertViewHas('workflow', fn (array $data) => $data['counts']['vat_2303'] === 3 && $data['rows']->count() === 3);
        $this->get($directory)->assertOk()
            ->assertSeeInOrder(['Dealer development (Sent)', '4 files', 'Business Permit (Received)', '5 files']);
    }

    public function test_directory_makes_the_sent_request_available_after_both_confirmed_uploads(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $company = Company::create(['legal_name' => 'Gateway Motors', 'legal_address' => 'Manila']);
        $dealer = $this->saveDealer($company, 'Gateway Manila', 'NCR District 1');
        $directory = route('dnd.dealer-development.index');
        $trigger = 'id="outgoing-request-dd-app-'.$dealer->id.'-trigger"';
        $this->get($directory)->assertOk()->assertDontSee($trigger, false);

        $this->post(route('dnd.dealer-development.update', $dealer), [
            'payload' => json_encode(['submit_action' => 'progress', 'section' => 'documents',
                'documents' => ['business_plan' => ['status' => 'approved']],
            ], JSON_THROW_ON_ERROR),
            'files' => ['bp_final_file_input' => UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\nPlan\n%%EOF")],
        ], ['Accept' => 'application/json'])->assertOk();
        $this->get($directory)->assertOk()->assertDontSee($trigger, false);
        $this->post(route('dnd.dealer-development.update', $dealer), [
            'payload' => json_encode(['submit_action' => 'progress', 'section' => 'documents',
                'documents' => ['notice_of_award' => ['status' => 'signed_and_notarized']],
            ], JSON_THROW_ON_ERROR),
            'files' => ['noa_award_file_input' => UploadedFile::fake()->createWithContent('award.pdf', "%PDF-1.4\nAward\n%%EOF")],
        ], ['Accept' => 'application/json'])->assertOk();
        $this->get($directory)->assertOk()->assertSee($trigger, false)
            ->assertSeeInOrder(['Dealer development (Sent) -', '4 files']);

        foreach (CorporateDocument::BIR_TYPES + CorporateDocument::SHARED_TYPES as $type => $label) {
            $path = "$type.pdf";
            Storage::disk('local')->put($path, "%PDF-1.4\n$label\n%%EOF");
            $company->corporateDocuments()->create([
                'site_id' => $dealer->site_id, 'document_type' => $type, 'document_label' => $label,
                'file_path' => $path, 'original_file_name' => $path, 'is_current' => true,
                'file_sha256' => hash('sha256', Storage::disk('local')->get($path)),
            ]);
        }
        $this->get($directory)->assertOk()->assertSee($trigger, false)
            ->assertSeeInOrder(['Dealer development (Sent) -', '0 files']);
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
            ->assertSee(e(route('dnd.dealer-development.edit', [$north, 'section' => 'lease-details', 'document' => 'tax_declaration']).'#section-lease-details'), false)
            ->assertSee(e(route('dnd.dealer-development.edit', [$north, 'section' => 'project-plan-billing', 'document' => 'occupancy_permit']).'#section-project-plan-billing'), false);
        $workflow = $response->viewData('workflow');
        $this->assertSame(1, $workflow['counts']['business']);
        $this->assertSame(1, $workflow['rows']->count());

        $directory = $this->get(route('dnd.dealer-development.index', ['search' => 'North Dealer']))->assertOk()
            ->assertSeeInOrder(['Business Permit (Received)', '4 files'])
            ->assertDontSee(route('dnd.dealer-development.edit', [$north, 'section' => 'lease-details']).'#section-lease-details', false);
        $document = new \DOMDocument;
        $document->loadHTML($directory->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $cell = $xpath->query('//td[@data-label="Document request"]')->item(0);
        $this->assertNotNull($cell);
        $this->assertStringNotContainsString('Dealer development (Sent)', $cell->textContent);
        $trigger = $xpath->query('.//button[@popovertarget]', $cell)->item(0);
        $this->assertStringContainsString('Business Permit (Received)', $trigger->textContent);
        $this->assertStringContainsString('4 files', $trigger->textContent);
        $popover = $xpath->query('.//*[@id="'.$trigger->getAttribute('popovertarget').'" and @popover="auto"]', $cell)->item(0);
        $this->assertSame(5, $xpath->query('.//li/a[svg]', $popover)->length);
        $this->assertSame(1, $xpath->query('.//li/a[contains(@href, "document=lease_contract") and contains(., "Lease Contract") and contains(., "Complete")]', $popover)->length);
        $this->assertSame(1, $xpath->query('.//li/a[contains(@href, "document=occupancy_permit") and contains(., "Occupancy Permit") and contains(., "Pending")]', $popover)->length);
    }

    public function test_dnd_lists_paginate_and_ignore_array_filters(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        $company = Company::create(['legal_name' => 'Audit Group', 'legal_address' => 'Manila']);
        foreach (range(1, 26) as $index) {
            $site = Site::create([
                'company_id' => $company->id, 'reference_code' => "SITE-2026-{$index}",
                'operating_name' => "QA Dealer {$index}", 'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            ]);
            DealerApplication::create(['site_id' => $site->id, 'reference_code' => "DD-2026-{$index}"]);
        }

        $directory = route('dnd.dealer-development.index');
        $first = $this->get($directory.'?search[]=QA&company[]=QA&stage[]=QA&status[]=QA')->assertOk()->viewData('entries');
        $this->assertCount(25, $first);
        $this->assertSame(26, $first->total());
        $second = $this->get($directory.'?search=QA&page=2')->assertOk()->viewData('entries');
        $this->assertCount(1, $second);
        $this->assertStringContainsString('search=QA', $second->previousPageUrl());
        $this->assertNotContains($second->first()['reference'], $first->pluck('reference')->all());

        $workflow = $this->get(route('dashboard', ['activity' => 'applications', 'page' => 2]))
            ->assertOk()->viewData('workflow');
        $this->assertSame(26, $workflow['counts']['applications']);
        $this->assertCount(1, $workflow['rows']);
        $this->assertStringContainsString('activity=applications', $workflow['rows']->previousPageUrl());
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
