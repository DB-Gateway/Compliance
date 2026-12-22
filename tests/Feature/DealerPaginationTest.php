<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\LtoAccreditation;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DealerPaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_bir_and_inventory_keep_search_when_paging_through_dealers(): void
    {
        $company = Company::create(['legal_name' => 'Pagination Motors', 'legal_address' => 'Manila']);
        foreach (range(1, 11) as $index) {
            $site = Site::create([
                'company_id' => $company->id,
                'reference_code' => "SITE-2026-{$index}",
                'operating_name' => "Paged Dealer {$index}",
                'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            ]);
            DealerApplication::create(['site_id' => $site->id, 'reference_code' => "DD-2026-{$index}"]);
            LtoAccreditation::create(['site_id' => $site->id, 'expires_on' => today('Asia/Manila')->addDays(5)]);
        }

        foreach ([
            [User::factory()->bir()->create(), 'bir.supporting-documents.index', 'entries'],
            [User::factory()->inventory()->create(), 'inventory.tasks.index', 'rows'],
        ] as [$user, $route, $key]) {
            $first = $this->actingAs($user)->get(route($route, ['search' => 'Paged']))->assertOk();
            $page = $first->viewData($key);
            $this->assertCount(10, $page);
            $this->assertStringContainsString('search=Paged', $page->nextPageUrl());
            $first->assertSee($page->nextPageUrl());
            $this->assertCount(1, $this->get($page->nextPageUrl())->assertOk()->viewData($key));
        }
    }
}
