<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\SiteLease;
use App\Models\User;
use App\Services\Dnd\LeaseDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ConfirmsDealerAward;
use Tests\TestCase;

class DndDashboardTest extends TestCase
{
    use ConfirmsDealerAward;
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

    public function test_dnd_request_cards_have_substats_without_a_total(): void
    {
        foreach ([
            [User::factory()->dnd()->create(), 'Submit Documents', ['Pending', 'Completed']],
            [User::factory()->dnd()->create(), 'Receive Documents', ['Pending', 'Completed']],
        ] as [$user, $title, $labels]) {
            $response = $this->actingAs($user)->get(route('dashboard', ['activity' => 'missing']))->assertOk();
            $document = new \DOMDocument;
            $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            $card = $xpath->query('//article[.//h2[normalize-space(.)="'.$title.'"]]')->item(0);

            $this->assertNotNull($card);
            $this->assertSame(0, $xpath->query('.//strong[@class="branch-total"]', $card)->length);
            $this->assertSame($labels, array_map(
                fn ($node) => trim($node->textContent),
                iterator_to_array($xpath->query('.//a[contains(@class, "branch-substat")]/span', $card)),
            ));
        }
    }

    public function test_dashboard_evidence_queries_do_not_grow_per_dealer(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        $company = Company::create(['legal_name' => 'Query Test Company', 'legal_address' => 'Manila']);
        $this->saveDealer($company, 'Query Dealer 1', 'North Luzon');

        $counting = false;
        $queries = 0;
        DB::listen(function () use (&$counting, &$queries): void {
            if ($counting) {
                $queries++;
            }
        });
        $counting = true;
        $this->get(route('dashboard'))->assertOk();
        $counting = false;
        $baseline = $queries;

        foreach (range(2, 12) as $number) {
            $this->saveDealer($company, "Query Dealer {$number}", 'North Luzon');
        }
        $queries = 0;
        $counting = true;
        $this->get(route('dashboard'))->assertOk()
            ->assertViewHas('workflow', fn (array $workflow) => $workflow['counts']['applications'] === 12);
        $counting = false;

        $this->assertLessThanOrEqual($baseline + 4, $queries);
    }

    public function test_dashboard_lease_counts_match_directory_statuses(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        $company = Company::create(['legal_name' => 'Lease Count Company', 'legal_address' => 'Manila']);
        $dates = [
            ['2025-01-01', '2026-11-27'],
            ['2026-12-01', '2028-01-01'],
            ['2026-12-01', '2027-01-01'],
            ['2025-01-01', '2027-05-28'],
            ['2025-01-01', '2027-05-29'],
            [null, '2028-01-01'],
        ];
        $sharedLeaseId = null;
        foreach ($dates as $index => [$start, $end]) {
            $dealer = $this->saveDealer($company, 'Lease Count '.($index + 1), 'North Luzon');
            $dealer->site->lease->update(['start_date' => $start, 'end_date' => $end]);
            $sharedLeaseId ??= $dealer->site->lease->id;
        }
        $sharedDealer = $this->saveDealer($company, 'Lease Count Shared', 'North Luzon');
        $sharedDealer->site->update(['current_lease_id' => $sharedLeaseId]);
        SiteLease::create(['start_date' => '2025-01-01', 'end_date' => '2026-01-01']);

        $directory = app(LeaseDirectory::class);
        $expected = $directory->rows()->countBy('status')->all();
        $this->assertEquals(['Expired' => 1, 'Expiring' => 1, 'Active' => 3, 'Not available' => 1], $expected);
        $this->assertEquals($expected, $directory->statusCounts());
        $this->assertEquals($expected, $this->get(route('dashboard'))->assertOk()->assertDontSee('Upcoming')->viewData('workflow')['leaseCounts']);
        $this->get(route('dnd.dealer-development.leases.index', ['status' => 'Active']))
            ->assertOk()->assertDontSee('Upcoming')->assertSee('Lease Count 2')->assertSee('Lease Count 3')
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 3);
    }

    public function test_activity_uses_only_persisted_applications_and_their_lease_terms(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $this->get(route('dashboard'))->assertOk()
            ->assertViewHas('workflow', fn ($data) => $data['counts']['all'] === 0);
        $company = Company::create(['legal_name' => 'Shared Company', 'legal_address' => 'Manila']);
        $saved = $this->postJson(route('dnd.dealer-development.store'), $this->confirmedAward() + [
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
        $this->assertSame(1, $data['counts']['waiting_for_dealer_development']);
        $application = $data['rows']->firstWhere('type', 'Dealer Application');
        $this->assertSame($saved->json('edit_url'), $application['url']);
        $this->assertSame('Shared Company', $application['subject']);
        $this->assertSame('North Luzon', $application['region']);
    }

    public function test_recent_activity_opens_the_linked_lease_in_the_lease_directory(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        $company = Company::create(['legal_name' => 'Shared Company', 'legal_address' => 'Manila']);
        $owner = $this->saveDealer($company, 'Lease Owner', 'North Luzon');
        $dealer = $this->saveDealer($company, 'Linked Dealer', 'North Luzon');
        $lease = $owner->site->lease;
        $lease->update(['end_date' => '2026-12-15']);
        $dealer->site->update(['current_lease_id' => $lease->id]);

        $url = route('dnd.dealer-development.leases.show', $lease);
        $response = $this->get(route('dashboard', ['search' => 'Linked Dealer']))->assertOk();
        $document = new \DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $row = $xpath->query('//*[@id="recent-activity"]//tr[td[@data-label="Type" and normalize-space(.)="Lease"]]')->item(0);

        $this->assertNotNull($row);
        $this->assertSame($url, $row->getAttribute('data-row-href'));
        $this->assertSame($url, $xpath->query('.//a[@class="ui-table-ref"]', $row)->item(0)?->getAttribute('href'));
        $this->get($url)->assertOk()->assertViewHas('leaseDirectoryRow', fn (array $row) => $row['id'] === $lease->id);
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
            'Lease Documents' => 'Pending',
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
                ],
            ], JSON_THROW_ON_ERROR),
            'files' => [
                'bp_final_file_input' => $pdf('plan.pdf'),
                'noa_award_file_input' => $pdf('award.pdf'),
                'sc_notarized_file_input' => $pdf('certificate.pdf'),
            ],
        ], ['Accept' => 'application/json'])->assertOk();
        $this->postJson(route('dnd.dealer-development.update', $dealer), [
            'submit_action' => 'progress', 'section' => 'documents',
            'documents' => ['other_documents' => ['dispatched' => 'yes']],
        ])->assertUnprocessable()->assertJsonValidationErrors('documents.other_documents.dispatched');

        $response = $this->get(route('dashboard', ['activity' => 'applications']))->assertOk();
        $response->assertSeeInOrder(['Activity Progress', 'Dealer Information', 'Dealer Documents', 'Lease Documents', 'Project Plan']);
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
            ->assertSeeInOrder(['Dealer Development', 'Submit Documents', 'Receive Documents'])
            ->assertDontSee('Expiring Documents')->assertDontSee('Expired Documents')
            ->assertDontSee('Resolved Dealer')->assertDontSee('Later Dealer')
            ->assertSee('Nov 27, 2026')->assertSee('Overdue')->assertDontSee('Dec 15, 2026')->assertSee('Jan 28, 2027')
            ->assertViewHas('workflow', fn (array $data) => $data['counts']['lease_end'] === 1
                && $data['counts']['project_end'] === 2 && $data['rows']->count() === 3);

        $attentionDom = new \DOMDocument;
        $attentionDom->loadHTML($attentionResponse->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $attentionXpath = new \DOMXPath($attentionDom);
        $this->assertSame(0, $attentionXpath->query('//article[a[@aria-label="All Activity"]]')->length);
        $this->assertSame(0, $attentionXpath->query('//article[a[@aria-label="Deadline Tracker"]]')->length);

        $this->get(route('dashboard', ['activity' => 'project_end']))->assertOk()
            ->assertSee(route('dnd.dealer-development.edit', [$due, 'section' => 'project-plan-billing']).'#section-project-plan-billing', false)
            ->assertViewHas('workflow', fn (array $data) => $data['rows']->count() === 2);
        $this->get(route('dashboard', ['activity' => 'lease_end']))->assertOk()
            ->assertSee(route('dnd.dealer-development.leases.show', $due->site->lease).'#lease-renewal-decision', false)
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
        foreach (['waiting_for_dealer_development' => 3, 'outgoing_permits' => 3, 'outgoing_bir' => 3, 'financial_statement' => 3, 'vat_2303' => 1, 'sec_registration' => 3, 'gis' => 3] as $key => $count) {
            $this->assertSame($count, $workflow['counts'][$key], $key);
        }

        $this->get(route('dashboard', ['activity' => 'missing']))->assertOk()
            ->assertViewHas('workflow', fn (array $data) => $data['counts']['missing'] === 3 && $data['rows']->count() === 3);

        foreach (['outgoing_permits', 'outgoing_bir'] as $recipient) {
            $this->get(route('dnd.dealer-development.index', ['document_request' => $recipient, 'search' => 'North Dealer']))
                ->assertOk()->assertViewHas('entries', fn ($entries) => $entries->pluck('dealer_name')->all() === ['North Dealer']);
        }

        $directory = route('dnd.dealer-development.index', ['document_request' => 'outgoing', 'search' => 'North Dealer']);
        foreach (['pending' => 1, 'completed' => 0] as $receive => $count) {
            $this->get(route('dnd.dealer-development.index', [
                'search' => 'North Dealer', 'submit_documents' => 'pending', 'receive_documents' => $receive,
            ]))->assertOk()
                ->assertSeeInOrder(['name="submit_documents"', 'name="receive_documents"', 'name="status"'], false)
                ->assertDontSee('dd-filter-stage')
                ->assertViewHas('entries', fn ($entries) => $entries->total() === $count);
        }
        $this->get($directory)->assertOk()
            ->assertSeeInOrder(['data-label="Submit Documents"', '<span>5 Pending</span>', 'To Permits &amp; Licenses',
                'data-label="Receive Documents"', '<span>3 Pending</span>', 'From Permits &amp; Licenses', 'From BIR'], false)
            ->assertSee(route('dnd.dealer-development.edit', [$north, 'section' => 'corporate-documents']).'#section-corporate-documents', false)
            ->assertDontSee('data-label="Completion"', false);

        $filters = ['activity' => 'financial_statement', 'region' => 'North Luzon', 'search' => 'North'];
        $dashboard = $this->get(route('dashboard', $filters))->assertOk()
            ->assertSee('North Dealer')->assertDontSee('Visayas Dealer')->assertDontSee('SEC Registration · Permits &amp; Licenses', false)
            ->assertSee(e(route('dnd.dealer-development.edit', [$north, 'section' => 'corporate-documents']).'#section-corporate-documents'), false)
            ->assertViewHas('workflow', fn (array $data) => $data['counts']['financial_statement'] === 1 && $data['rows']->count() === 1);
        foreach (['all', 'outgoing', 'incoming'] as $type) {
            $target = route('dnd.dealer-development.index', ['document_request' => $type, 'search' => 'North', 'region' => 'North Luzon']);
            if ($type !== 'all') {
                $dashboard->assertSee(e($target), false);
            }
            $this->get($target)->assertOk()
                ->assertViewHas('filters', fn (array $filters) => $filters['document_request'] === $type)
                ->assertViewHas('entries', fn ($entries) => $entries->pluck('dealer_name')->all() === ['North Dealer']);
        }

        $this->get(route('dnd.dealer-development.index', ['document_request' => 'outgoing', 'region' => 'North Luzon']))->assertOk()
            ->assertViewHas('entries', fn ($entries) => $entries->pluck('dealer_name')->sort()->values()->all() === ['North Dealer', 'Sent Dealer']);
        $this->get(route('dnd.dealer-development.index', ['document_request' => 'incoming', 'region' => 'North Luzon']))->assertOk()
            ->assertViewHas('entries', fn ($entries) => $entries->pluck('dealer_name')->sort()->values()->all() === ['North Dealer', 'Sent Dealer']);

        $sentDirectory = $this->get(route('dnd.dealer-development.index', ['search' => 'Sent Dealer']))->assertOk()
            ->assertSeeInOrder(['From Permits & Licenses', 'From BIR'])->assertDontSee('0 files');
        $markup = new \DOMDocument;
        $markup->loadHTML($sentDirectory->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $progress = new \DOMXPath($markup);
        $this->assertSame('Pending', trim($progress->evaluate('string(//span[normalize-space(.)="Dealer Documents"]/following-sibling::span)')));

        Storage::disk('local')->delete('vat.pdf');
        $this->get(route('dashboard', ['activity' => 'vat_2303']))->assertOk()
            ->assertViewHas('workflow', fn (array $data) => $data['counts']['vat_2303'] === 3 && $data['rows']->count() === 3);
        $this->get($directory)->assertOk()
            ->assertSeeInOrder(['To Permits & Licenses', 'From Permits & Licenses', 'From BIR'])->assertDontSee('0 files');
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
            ->assertSeeInOrder(['From Permits & Licenses', 'From BIR'])->assertDontSee('0 files');

        foreach (CorporateDocument::BIR_TYPES + CorporateDocument::SHARED_TYPES as $type => $label) {
            $path = "$type.pdf";
            Storage::disk('local')->put($path, "%PDF-1.4\n$label\n%%EOF");
            $company->corporateDocuments()->create([
                'site_id' => $dealer->site_id, 'document_type' => $type, 'document_label' => $label,
                'file_path' => $path, 'original_file_name' => $path, 'is_current' => true,
                'file_sha256' => hash('sha256', Storage::disk('local')->get($path)),
            ]);
        }
        $complete = $this->get($directory)->assertOk()->assertSee($trigger, false)
            ->assertSeeInOrder(['<span>Completed</span>', 'From Permits &amp; Licenses', 'From BIR'], false)
            ->assertDontSee('0 files');
        $document = new \DOMDocument;
        $document->loadHTML($complete->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $permitsPreview = $xpath->query('//*[@id="outgoing-request-dd-app-'.$dealer->id.'"]')->item(0);
        $this->assertStringContainsString('ui-badge-resolved', $xpath->query('//*[@id="outgoing-request-dd-app-'.$dealer->id.'-trigger"]')->item(0)->getAttribute('class'));
        $this->assertSame(4.0, $xpath->evaluate('count(.//li[svg and contains(., "Complete")])', $permitsPreview));
        $this->assertSame(3.0, $xpath->evaluate('count(.//p[normalize-space(.)="From Permits & Licenses"]/following-sibling::ul[1]/li)', $permitsPreview));
        $this->assertSame(1.0, $xpath->evaluate('count(.//p[normalize-space(.)="From BIR"]/following-sibling::ul[1]/li[contains(., "Financial Statement")])', $permitsPreview));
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
            'payload' => json_encode(['submit_action' => 'progress', 'section' => 'documents', 'documents' => [
                'business_plan' => ['status' => 'approved'],
                'notice_of_award' => ['status' => 'signed_and_notarized'],
            ]], JSON_THROW_ON_ERROR),
            'files' => [
                'bp_final_file_input' => UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\nPlan\n%%EOF"),
                'noa_award_file_input' => UploadedFile::fake()->createWithContent('award.pdf', "%PDF-1.4\nAward\n%%EOF"),
            ],
        ], ['Accept' => 'application/json'])->assertOk();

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

        $loadedApplicants = [];
        Event::listen('eloquent.retrieved: '.DealerApplication::class, function (DealerApplication $application) use (&$loadedApplicants): void {
            $loadedApplicants[] = $application->id;
        });
        $this->get(route('dnd.dealer-development.index', ['document_request' => 'incoming']))->assertOk()
            ->assertViewHas('entries', fn ($entries) => $entries->pluck('dealer_name')->all() === ['North Dealer']);
        $this->assertSame([$north->id], array_values(array_unique($loadedApplicants)));

        $directory = $this->get(route('dnd.dealer-development.index', ['search' => 'North Dealer']))->assertOk()
            ->assertSee('To Permits & Licenses')
            ->assertDontSee(route('dnd.dealer-development.edit', [$north, 'section' => 'lease-details']).'#section-lease-details', false);
        $document = new \DOMDocument;
        $document->loadHTML($directory->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $cell = $xpath->query('//td[@data-label="Submit Documents"]')->item(0);
        $this->assertNotNull($cell);
        $this->assertStringNotContainsString('From BIR', $cell->textContent);
        $trigger = $xpath->query('.//button[@popovertarget]', $cell)->item(0);
        $this->assertSame('4 Pending', trim($trigger->textContent));
        $popover = $xpath->query('.//*[@id="'.$trigger->getAttribute('popovertarget').'" and @popover="auto"]', $cell)->item(0);
        $this->assertSame(5, $xpath->query('.//li/a[svg]', $popover)->length);
        $this->assertSame(1, $xpath->query('.//li/a[contains(@href, "document=lease_contract") and contains(., "Lease Contract") and contains(., "Complete")]', $popover)->length);
        $this->assertSame(1, $xpath->query('.//li/a[contains(@href, "document=occupancy_permit") and contains(., "Occupancy Permit") and contains(., "Pending")]', $popover)->length);

        $path = "dnd-sites/{$north->site_id}/document.pdf";
        Storage::disk('local')->put($path, 'Document');
        $file = $north->site->files()->create(['context' => 'test', 'original_file_name' => 'document.pdf', 'file_path' => $path]);
        $north->site->lease->update(['lease_contract_file_id' => $file->id, 'tax_declaration_file_id' => $file->id, 'rpt_file_id' => $file->id, 'end_date' => '2030-12-31']);
        $north->site->projectPlan()->updateOrCreate([], ['building_permit_file_id' => $file->id, 'occupancy_permit_file_id' => $file->id]);
        $completed = $this->get(route('dnd.dealer-development.index', ['search' => 'North Dealer']))->assertOk();
        $this->assertSame([], $completed->viewData('entries')->first()['business_permit_document_needs']);
        $document->loadHTML($completed->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $trigger = $xpath->query('//td[@data-label="Submit Documents"]//button[@popovertarget]')->item(0);
        $this->assertNotNull($trigger);
        $this->assertStringContainsString('ui-badge-resolved', $trigger->getAttribute('class'));
        $this->assertSame('Completed', trim($trigger->textContent));
    }

    public function test_directory_last_updated_uses_manila_calendar_days(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        $company = Company::create(['legal_name' => 'Date Group', 'legal_address' => 'Manila']);
        foreach (['2026-11-27 16:00:00', '2026-11-27 15:59:59', '2026-11-21 16:00:00', '2026-10-31 15:59:59'] as $i => $stamp) {
            $dealer = $this->saveDealer($company, "Date Dealer $i", 'North Luzon');
            DealerApplication::whereKey($dealer)->update(['updated_at' => $stamp]);
        }
        foreach (['today' => 1, 'yesterday' => 1, '7d' => 3, '30d' => 4, 'month' => 3, 'last_month' => 1, 'invalid' => 4] as $range => $count) {
            $this->get(route('dnd.dealer-development.index', ['updated' => $range]))->assertOk()
                ->assertSee('dd-filter-updated')->assertDontSee('dd-filter-region')
                ->assertViewHas('entries', fn ($entries) => $entries->total() === $count);
        }
        foreach ([['2026-11-27', '2026-11-27', 1], ['2026-11-22', '2026-11-28', 3],
            ['2026-11-28', '2026-11-22', 4], ['2026-02-30', '', 4]] as [$from, $to, $count]) {
            $this->get(route('dnd.dealer-development.index', [
                'updated' => 'custom', 'updated_from' => $from, 'updated_to' => $to,
            ]))->assertOk()->assertViewHas('entries', fn ($entries) => $entries->total() === $count);
        }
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
        $this->assertCount(10, $first);
        $this->assertSame(26, $first->total());
        $second = $this->get($directory.'?search=QA&page=2')->assertOk()->viewData('entries');
        $this->assertCount(10, $second);
        $third = $this->get($directory.'?search=QA&page=3')->assertOk()->viewData('entries');
        $this->assertCount(6, $third);
        $this->assertStringContainsString('search=QA', $second->previousPageUrl());
        $this->assertNotContains($second->first()['reference'], $first->pluck('reference')->all());

        foreach (['reference', 'dealer', 'received', 'sent', 'updated', 'progress'] as $column) {
            $this->get(route('dnd.dealer-development.index', ['search' => 'QA', 'sort_by' => $column, 'sort' => 'asc']))
                ->assertOk()->assertSee('aria-sort="ascending"', false)
                ->assertViewHas('entries', fn ($rows) => $rows->count() === 10 && str_contains($rows->nextPageUrl(), 'sort_by='.$column));
        }
        foreach (['reference', 'dealer', 'updated'] as $column) {
            foreach (['asc', 'desc'] as $direction) {
                $parameters = ['sort_by' => $column, 'sort' => $direction];
                foreach ([1, 2] as $page) {
                    $fast = $this->get(route('dnd.dealer-development.index', $parameters + ['page' => $page]))
                        ->assertOk()->viewData('entries');
                    $filtered = $this->get(route('dnd.dealer-development.index', $parameters + ['page' => $page, 'search' => 'QA']))
                        ->assertOk()->viewData('entries');
                    $this->assertSame($filtered->pluck('reference')->all(), $fast->pluck('reference')->all());
                    $this->assertSame($filtered->total(), $fast->total());
                }
            }
        }
        $this->get(route('dnd.dealer-development.index', ['search' => 'QA', 'sort_by' => 'dealer', 'sort' => 'desc']))
            ->assertOk()->assertViewHas('entries', fn ($rows) => $rows->first()['dealer_name'] === 'QA Dealer 26');

        $workflow = $this->get(route('dashboard', ['activity' => 'applications', 'page' => 2]))
            ->assertOk()->viewData('workflow');
        $this->assertSame(26, $workflow['counts']['applications']);
        $this->assertCount(5, $workflow['rows']);
        $this->assertStringContainsString('activity=applications', $workflow['rows']->previousPageUrl());
    }

    private function saveDealer(Company $company, string $name, string $region): DealerApplication
    {
        $saved = $this->postJson(route('dnd.dealer-development.store'), [
            'company_id' => (string) $company->id, 'company_name' => $company->legal_name,
            'dealer_name' => $name, 'section' => 'dealer-information', 'submit_action' => 'draft',
        ])->assertOk();
        // Existing dealers can have lease terms predating the document prerequisites.
        $dealer = DealerApplication::findOrFail($saved->json('dealer_application_id'));
        $dealer->site->update(['region' => $region]);
        SiteLease::updateOrCreate(['site_id' => $dealer->site_id], ['region' => $region]);

        return $dealer->refresh();
    }
}
