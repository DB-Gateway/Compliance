<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\SiteLease;
use App\Models\User;
use App\Services\Dnd\LeaseDirectory;
use App\Support\DndDashboard;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DndDashboardRedesignTest extends TestCase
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

    public function test_summary_cards_show_stacked_active_and_closed_dealers_instead_of_lease_directory(): void
    {
        config(['compliance.features.dealer_operational_status' => true]);
        $user = User::factory()->dnd()->create();
        $company = Company::create(['legal_name' => 'Gateway Motors', 'legal_address' => 'Manila']);

        $this->makeDealer($company, 'Active North 1', 'North Luzon', Site::DEALER_STATUS_ACTIVE);
        $this->makeDealer($company, 'Active North 2', 'North Luzon', Site::DEALER_STATUS_ACTIVE);
        $this->makeDealer($company, 'Closed North 1', 'North Luzon', Site::DEALER_STATUS_CLOSED);
        $this->makeDealer($company, 'Active Visayas', 'Visayas', Site::DEALER_STATUS_ACTIVE);

        $response = $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $xpath = $this->xpath($response->getContent());

        $summary = $xpath->query('//section[contains(@class, "branch-summary")]')->item(0);
        $this->assertNotNull($summary);
        $this->assertSame(0, $xpath->query('.//h2[normalize-space(.)="Lease Directory"]', $summary)->length);

        $this->assertSame(
            ['Dealer Development', 'Submit Documents', 'Receive Documents', 'Active Dealers', 'Closed Dealers'],
            array_map(fn ($node) => trim($node->textContent), iterator_to_array($xpath->query('.//h2', $summary))),
        );

        $stack = $xpath->query('.//div[contains(@class, "branch-summary-stack")]', $summary)->item(0);
        $this->assertNotNull($stack);

        $activeCard = $xpath->query('.//article[.//h2[normalize-space(.)="Active Dealers"]]', $stack)->item(0);
        $closedCard = $xpath->query('.//article[.//h2[normalize-space(.)="Closed Dealers"]]', $stack)->item(0);
        $this->assertNotNull($activeCard);
        $this->assertNotNull($closedCard);
        $this->assertStringContainsString('branch-card-neutral', $closedCard->getAttribute('class'));
        $this->assertStringNotContainsString('branch-card-closed', $closedCard->getAttribute('class'));
        $this->assertSame(0, $xpath->query('//form[@aria-label="Activity filters"]')->length);
        $this->assertSame('3', trim($xpath->query('.//strong[contains(@class, "branch-total")]', $activeCard)->item(0)->textContent));
        $this->assertSame('1', trim($xpath->query('.//strong[contains(@class, "branch-total")]', $closedCard)->item(0)->textContent));
        $this->assertSame(
            route('dnd.dealer-development.index', ['dealer_status' => 'active']),
            $xpath->query('./a[@class="branch-card-link"]', $activeCard)->item(0)?->getAttribute('href'),
        );
        $this->assertSame(
            route('dnd.dealer-development.index', ['dealer_status' => 'closed']),
            $xpath->query('./a[@class="branch-card-link"]', $closedCard)->item(0)?->getAttribute('href'),
        );

        // Respect dashboard region filter on stacked totals too.
        $filtered = $this->actingAs($user)->get(route('dashboard', ['region' => 'North Luzon']))->assertOk();
        $filteredXpath = $this->xpath($filtered->getContent());
        $this->assertSame('2', trim($filteredXpath->query('//article[.//h2[normalize-space(.)="Active Dealers"]]//strong[contains(@class, "branch-total")]')->item(0)->textContent));
        $this->assertSame('1', trim($filteredXpath->query('//article[.//h2[normalize-space(.)="Closed Dealers"]]//strong[contains(@class, "branch-total")]')->item(0)->textContent));
        $this->assertSame(
            route('dnd.dealer-development.index', ['dealer_status' => 'active', 'region' => 'North Luzon']),
            $filteredXpath->query('//article[.//h2[normalize-space(.)="Active Dealers"]]/a[@class="branch-card-link"]')->item(0)?->getAttribute('href'),
        );
    }

    public function test_active_and_closed_dealer_card_links_omit_status_filter_when_feature_flag_is_disabled(): void
    {
        config(['compliance.features.dealer_operational_status' => false]);
        $user = User::factory()->dnd()->create();
        $company = Company::create(['legal_name' => 'Gateway Motors', 'legal_address' => 'Manila']);
        $this->makeDealer($company, 'Active One', 'North Luzon', Site::DEALER_STATUS_ACTIVE);

        $response = $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $xpath = $this->xpath($response->getContent());

        $this->assertSame(
            route('dnd.dealer-development.index'),
            $xpath->query('//article[.//h2[normalize-space(.)="Active Dealers"]]/a[@class="branch-card-link"]')->item(0)?->getAttribute('href'),
        );
        $this->assertSame(
            route('dnd.dealer-development.index'),
            $xpath->query('//article[.//h2[normalize-space(.)="Closed Dealers"]]/a[@class="branch-card-link"]')->item(0)?->getAttribute('href'),
        );
    }

    public function test_leases_card_renders_beside_recent_activity_with_buckets_shared_counts_and_all_terms(): void
    {
        $user = User::factory()->dnd()->create();
        $company = Company::create(['legal_name' => 'Gateway Motors', 'legal_address' => 'Manila']);

        // Shared lease ending in 2 months (3 dealers, counted once!)
        $sharedMain = $this->makeDealer($company, 'Fairview Dealer 1', 'NCR District 2', lease: [
            'site_address' => 'Fairview Commercial Hub',
            'facility_hub' => 'Fairview Hub',
            'start_date' => '2025-11-28',
            'end_date' => '2027-01-28',
            'monthly_rent' => 420000,
            'renewal_intent' => null,
        ]);
        $sharedLease = $sharedMain->site->lease;
        $sharedLease->priorTerms()->create([
            'terms' => [
                'start_date' => '2024-11-28',
                'end_date' => '2025-11-28',
                'monthly_rent' => 300000,
                'annual_escalation' => 0,
                'escalation_start_date' => null,
                'pretermination_date' => null,
            ],
        ]);
        $second = $this->makeDealer($company, 'Fairview Dealer 2', 'NCR District 2', lease: null);
        $second->site->update(['current_lease_id' => $sharedLease->id, 'facility_hub' => 'Fairview Hub']);
        $third = $this->makeDealer($company, 'Fairview Dealer 3', 'NCR District 2', lease: null);
        $third->site->update(['current_lease_id' => $sharedLease->id, 'facility_hub' => 'Fairview Hub']);

        // Lease ending in 5 months (renewing)
        $this->makeDealer($company, 'Cebu North Dealer', 'Visayas', lease: [
            'start_date' => '2025-11-28',
            'end_date' => '2027-04-28',
            'monthly_rent' => 310000,
            'renewal_intent' => 'renew',
        ]);

        // Lease ending in 10 months (ending)
        $this->makeDealer($company, 'Davao South Dealer', 'South Mindanao', lease: [
            'start_date' => '2025-11-28',
            'end_date' => '2027-09-28',
            'monthly_rent' => 200000,
            'renewal_intent' => 'end',
        ]);

        // Expired lease
        $this->makeDealer($company, 'Iloilo Expired Dealer', 'Visayas', lease: [
            'start_date' => '2025-01-01',
            'end_date' => '2026-10-28',
            'monthly_rent' => 188000,
            'renewal_intent' => null,
        ]);

        // Missing dates lease
        $this->makeDealer($company, 'Undated Dealer', 'North Luzon', lease: [
            'start_date' => null,
            'end_date' => '2028-01-01',
            'monthly_rent' => 100000,
        ]);

        // Closed dealer lease must NOT be included (matches Lease Directory scope).
        $this->makeDealer($company, 'Closed Lease Dealer', 'Visayas', Site::DEALER_STATUS_CLOSED, lease: [
            'start_date' => '2025-01-01',
            'end_date' => '2027-01-15',
            'monthly_rent' => 999000,
        ]);

        $response = $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $response->assertDontSee('shared leases counted once')
            ->assertDontSee('Total cumulative lease rent to date');

        $this->assertEquals(
            app(LeaseDirectory::class)->statusCounts(),
            $response->viewData('workflow')['leaseCounts'],
        );

        $xpath = $this->xpath($response->getContent());
        $layout = $xpath->query('//*[contains(@class, "dnd-dashboard-main")]')->item(0);
        $this->assertNotNull($layout);
        $this->assertSame(1, $xpath->query('.//*[@id="recent-activity"]', $layout)->length);
        $card = $xpath->query('.//aside[contains(@class, "dnd-leases-card")]', $layout)->item(0);
        $this->assertNotNull($card);

        $summary = $response->viewData('workflow')['leaseSummary'];
        $this->assertSame(5, $summary['count']);
        $this->assertSame(1, $summary['missing_dates']);
        $this->assertSame(5, $summary['buckets']['all']);
        $this->assertSame(1, $summary['buckets']['active']);
        $this->assertSame(1, $summary['buckets']['3m']);
        $this->assertSame(2, $summary['buckets']['6m']);
        $this->assertSame(3, $summary['buckets']['12m']);
        $this->assertSame(1, $summary['buckets']['expired']);
        $this->assertGreaterThan($summary['current_cumulative'], $summary['all_terms_cumulative']);
        $this->assertEqualsWithDelta(930000.0, $summary['monthly_active'], 0.01);

        // Default descending order by lease end date (furthest first, undated last).
        $this->assertSame('Davao South Dealer', $summary['rows'][0]['title']);
        $this->assertSame('Undated Dealer', $summary['rows'][count($summary['rows']) - 1]['title']);

        $cardText = preg_replace('/\s+/', ' ', trim($card->textContent));
        $this->assertStringNotContainsString('5 leases', $cardText);
        $this->assertStringNotContainsString('missing dates', $cardText);
        $this->assertStringNotContainsString('Ending soon', $cardText);
        $this->assertStringContainsString('Current monthly lease', $cardText);
        $this->assertStringContainsString('Cumulative Lease', $cardText);
        $this->assertStringContainsString('₱930K', $cardText);
        $this->assertStringNotContainsString('Lease overview', $cardText);
        $this->assertStringContainsString('Active', $cardText);
        $this->assertStringContainsString('Expiring', $cardText);
        $this->assertStringContainsString('Expired', $cardText);
        $this->assertStringContainsString('Fairview Hub', $cardText);
        $this->assertStringContainsString('Needs decision', $cardText);
        $this->assertStringContainsString('3 dealers', $cardText);
        $this->assertStringContainsString('Renewing', $cardText);
        $this->assertStringContainsString('Missing dates', $cardText);
        $this->assertStringNotContainsString('1 dealer', $cardText);
        $this->assertStringNotContainsString('Closed Lease Dealer', $cardText);
        $this->assertSame(0, $xpath->query('.//select[@id="dnd-lease-window-filter"]', $card)->length);
        $substatLabels = array_map(
            fn ($node) => trim($node->textContent),
            iterator_to_array($xpath->query('.//div[contains(@class, "dnd-leases-filters")]//button[contains(@class, "dnd-leases-substat")]/span', $card)),
        );
        $this->assertSame(['Active', 'Expiring', 'Expired'], $substatLabels);
        $expiringOptions = array_map(
            fn ($node) => preg_replace('/\s+/', ' ', trim($node->textContent)),
            iterator_to_array($xpath->query('.//div[contains(@class, "dnd-leases-expiring-menu")]/button', $card)),
        );
        $this->assertSame(['≤ 3 months 1', '≤ 6 months 2', '≤ 12 months 3'], $expiringOptions);
        $this->assertSame(1, $xpath->query('.//button[contains(@class, "dnd-leases-sort-btn")]', $card)->length);
        $this->assertSame(
            route('dnd.dealer-development.leases.show', $sharedLease),
            $xpath->query('.//a[contains(@href, "/leases/'.$sharedLease->id.'")]', $card)->item(0)?->getAttribute('href'),
        );
        $this->assertSame(
            route('dnd.dealer-development.leases.index'),
            $xpath->query('.//a[contains(., "Open Lease Directory")]', $card)->item(0)?->getAttribute('href'),
        );

        // Recent Activity replaces Activity Progress with Status badges.
        $headers = array_map(
            fn ($node) => trim($node->textContent),
            iterator_to_array($xpath->query('//*[@id="recent-activity"]//thead/tr/th')),
        );
        $this->assertSame(['Activity', 'Type', 'Last Updated', 'Status'], $headers);
        $this->assertSame(0, $xpath->query('//*[@id="recent-activity"]//*[contains(@class, "branch-progress-step")]')->length);
        $dealerRowStatus = trim($xpath->query('//*[@id="recent-activity"]//tbody/tr[td[@data-label="Type" and normalize-space(.)="Dealer Development"]][1]/td[@data-label="Status"]//span[contains(@class, "ui-badge")]')->item(0)?->textContent ?? '');
        $this->assertContains($dealerRowStatus, ['Pending', 'Completed']);
        $leaseRowStatuses = array_map(
            fn ($node) => trim($node->textContent),
            iterator_to_array($xpath->query('//*[@id="recent-activity"]//tbody/tr[td[@data-label="Type" and normalize-space(.)="Lease"]]/td[@data-label="Status"]//span[contains(@class, "ui-badge")]')),
        );
        $this->assertContains('Expiring', $leaseRowStatuses);
        $this->assertContains('Expired', $leaseRowStatuses);
    }

    public function test_recent_activity_status_shows_completed_for_completed_dealer_application(): void
    {
        $user = User::factory()->dnd()->create();
        $company = Company::create(['legal_name' => 'Done Motors', 'legal_address' => 'Manila']);
        $dealer = $this->makeDealer($company, 'Completed Dealer', 'North Luzon', lease: [
            'start_date' => '2025-11-28',
            'end_date' => '2028-11-28',
            'monthly_rent' => 100000,
        ]);
        $dealer->update(['status' => 'completed']);

        $response = $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $xpath = $this->xpath($response->getContent());
        $badge = $xpath->query('//*[@id="recent-activity"]//tbody/tr[1]/td[@data-label="Status"]//span[contains(@class, "ui-badge")]')->item(0);
        $this->assertNotNull($badge);
        $this->assertSame('Completed', trim($badge->textContent));
    }

    public function test_leases_card_paginates_by_five_without_scroll_and_handles_empty_portfolio(): void
    {
        $user = User::factory()->dnd()->create();

        $empty = $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $emptyXpath = $this->xpath($empty->getContent());
        $emptyCard = $emptyXpath->query('//aside[contains(@class, "dnd-leases-card")]')->item(0);
        $this->assertNotNull($emptyCard);
        $emptyText = preg_replace('/\s+/', ' ', trim($emptyCard->textContent));
        $this->assertStringContainsString('Current monthly lease', $emptyText);
        $this->assertStringContainsString('Cumulative Lease', $emptyText);
        $this->assertStringContainsString('₱0', $emptyText);
        $this->assertStringContainsString('No leases recorded yet.', $emptyText);

        $company = Company::create(['legal_name' => 'Page Motors', 'legal_address' => 'Manila']);
        foreach (range(1, 7) as $number) {
            $this->makeDealer($company, "Paged Dealer {$number}", 'North Luzon', lease: [
                'start_date' => '2025-11-28',
                'end_date' => '2028-11-28',
                'monthly_rent' => 100000 * $number,
            ]);
        }

        $paged = $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $xpath = $this->xpath($paged->getContent());
        $card = $xpath->query('//aside[contains(@class, "dnd-leases-card")]')->item(0);
        $this->assertSame(7, $xpath->query('.//ul[contains(@class, "dnd-leases-list")]/li', $card)->length);
        $this->assertSame(2, $xpath->query('.//ul[contains(@class, "dnd-leases-list")]/li[@x-cloak]', $card)->length);
        $this->assertSame(1, $xpath->query('.//*[contains(@class, "dnd-leases-pagination")]', $card)->length);
        $this->assertSame('Paged Dealer 7', $paged->viewData('workflow')['leaseSummary']['rows'][0]['title']);
        $this->assertSame(7, $paged->viewData('workflow')['leaseSummary']['buckets']['active']);
    }

    public function test_leases_card_queries_do_not_grow_per_lease(): void
    {
        $user = User::factory()->dnd()->create();
        $this->actingAs($user);
        $company = Company::create(['legal_name' => 'Scale Motors', 'legal_address' => 'Manila']);
        $this->makeDealer($company, 'Scale 1', 'North Luzon', lease: [
            'start_date' => '2025-11-28',
            'end_date' => '2027-02-28',
            'monthly_rent' => 150000,
        ]);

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

        foreach (range(2, 11) as $index) {
            $this->makeDealer($company, "Scale {$index}", 'North Luzon', lease: [
                'start_date' => '2025-11-28',
                'end_date' => '2027-02-28',
                'monthly_rent' => 150000,
            ]);
        }

        $queries = 0;
        $counting = true;
        $this->get(route('dashboard'))->assertOk();
        $counting = false;

        $this->assertLessThanOrEqual($baseline + 2, $queries);
    }

    public function test_bir_dashboard_keeps_existing_cards_without_leases_or_dealer_status_cards(): void
    {
        $bir = User::factory()->bir()->create();

        $this->actingAs($bir)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('BIR Compliance Dashboard')
            ->assertDontSee('Active Dealers')
            ->assertDontSee('Closed Dealers')
            ->assertDontSee('Open Lease Directory')
            ->assertDontSee('dnd-leases-card');
    }

    public function test_receive_documents_completed_counts_one_per_dealer_without_splitting(): void
    {
        $allPassed = [
            'company_documents' => [
                'vat_2303' => ['passes_gate' => true],
                'sec_registration' => ['passes_gate' => true],
                'gis' => ['passes_gate' => true],
                'financial_statement' => ['passes_gate' => true],
            ],
            'business_permit_documents' => [],
        ];
        $partialPassed = [
            'company_documents' => [
                'vat_2303' => ['passes_gate' => true],
                'sec_registration' => ['passes_gate' => true],
                'gis' => ['passes_gate' => true],
                'financial_statement' => ['passes_gate' => false],
            ],
            'business_permit_documents' => [],
        ];

        $this->assertTrue(DndDashboard::requestCompleted($allPassed, 'sent'));
        $this->assertSame(1, DndDashboard::completedSentRequestCount($allPassed));

        $this->assertFalse(DndDashboard::requestCompleted($partialPassed, 'sent'));
        $this->assertSame(0, DndDashboard::completedSentRequestCount($partialPassed));
    }

    private function makeDealer(
        Company $company,
        string $name,
        string $region,
        string $dealerStatus = Site::DEALER_STATUS_ACTIVE,
        ?array $lease = [],
    ): DealerApplication {
        $site = Site::create([
            'company_id' => $company->id,
            'reference_code' => 'SITE-'.strtoupper(uniqid()),
            'operating_name' => $name,
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'property_tenure' => Site::TENURE_LEASED,
            'facility_hub' => $lease['facility_hub'] ?? 'Standalone',
            'region' => $region,
        ]);
        $site->forceFill(['dealer_operational_status' => $dealerStatus])->save();

        $application = DealerApplication::create([
            'site_id' => $site->id,
            'reference_code' => 'DD-'.strtoupper(uniqid()),
        ]);

        if ($lease !== null) {
            SiteLease::create([
                'site_id' => $site->id,
                'site_address' => $lease['site_address'] ?? "{$name} Site",
                'region' => $region,
                'start_date' => array_key_exists('start_date', $lease) ? $lease['start_date'] : '2025-11-28',
                'end_date' => array_key_exists('end_date', $lease) ? $lease['end_date'] : '2027-11-28',
                'monthly_rent' => array_key_exists('monthly_rent', $lease) ? $lease['monthly_rent'] : 100000,
                'renewal_intent' => $lease['renewal_intent'] ?? null,
            ]);
        }

        return $application->refresh();
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($document);
    }
}
