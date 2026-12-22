<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\LtoAccreditation;
use App\Models\LtoDraftItem;
use App\Models\LtoInventoryTask;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SiteLease;
use App\Models\User;
use App\Notifications\DndSupportingDocumentNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkspacePerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_support_browsing_batches_dealer_evidence_and_leases(): void
    {
        $this->withoutVite();
        Storage::fake('local')->put('test/award.pdf', 'Synthetic evidence');
        $sales = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $this->actingAs($sales);
        $company = Company::create(['legal_name' => 'Performance Motors', 'legal_address' => 'Manila']);
        foreach (range(1, 12) as $index) {
            $site = $this->site($company, $index);
            SiteLease::create(['site_id' => $site->id, 'site_address' => 'Performance Site '.$index]);
            $file = SiteFile::create(['site_id' => $site->id, 'context' => 'noa_award_file_input',
                'original_file_name' => 'award.pdf', 'file_path' => 'test/award.pdf']);
            DealerApplication::create(['site_id' => $site->id, 'reference_code' => $site->reference_code,
                'bp_status' => 'approved', 'bp_file_id' => $file->id, 'noa_status' => 'signed_and_notarized', 'noa_file_id' => $file->id]);
            LtoDraftItem::create(['user_id' => $sales->id, 'reference' => $site->reference_code, 'item_key' => 'confirmation',
                'fields' => [], 'files' => [], 'version' => 1]);
        }

        DB::enableQueryLog();
        try {
            $this->get(route('sales-support.applications.index'))->assertOk()
                ->assertViewHas('pagination', fn ($page) => $page->total() === 12);
            $queries = array_column(DB::getQueryLog(), 'query');
            $individualLookups = array_filter($queries, fn (string $query) => preg_match('/from ["\x60](dealer_applications|site_files|site_leases)["\x60].+limit 1/i', $query));
            $this->assertSame([], array_values($individualLookups));
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_inventory_queue_checks_files_and_avoids_duplicate_current_cycles(): void
    {
        $this->withoutVite();
        Storage::fake('local')->put('test/signed.pdf', 'Synthetic evidence');
        $this->actingAs(User::factory()->inventory()->create());
        $company = Company::create(['legal_name' => 'Performance Motors', 'legal_address' => 'Manila']);
        $record = LtoAccreditation::create([
            'site_id' => $this->site($company, 1)->id,
            'expires_on' => today('Asia/Manila')->addDays(5),
            'completed_renewal_cycle' => 1,
        ]);
        LtoInventoryTask::create([
            'lto_accreditation_id' => $record->id, 'renewal_cycle' => 1, 'version' => 1, 'units' => [],
        ]);
        $current = LtoInventoryTask::create([
            'lto_accreditation_id' => $record->id, 'renewal_cycle' => 2, 'version' => 1,
            'completed_at' => now(), 'signed_path' => 'test/missing.pdf', 'units' => [['make' => 'Audit']],
        ]);

        $queue = fn (array $filters = []) => $this->get(route('inventory.tasks.index', $filters))->assertOk()->viewData('rows');
        $rows = $queue();
        $this->assertSame([2, 1], $rows->getCollection()->pluck('cycle')->all());
        $this->assertSame(1, $rows->first()['unit_count']);
        $this->assertSame([2], $queue(['status' => 'pending'])->getCollection()->pluck('cycle')->all());
        $this->assertSame([1], $queue(['status' => 'completed'])->getCollection()->pluck('cycle')->all());
        $current->update(['signed_path' => 'test/signed.pdf']);
        $this->assertSame([2, 1], $queue(['status' => 'completed'])->getCollection()->pluck('cycle')->all());
    }

    public function test_directory_poll_omits_an_unchanged_read_list_and_returns_new_versions(): void
    {
        $user = User::factory()->dnd()->create();
        $this->actingAs($user);
        $notification = $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => DndSupportingDocumentNotification::class,
            'data' => ['dealer_name' => 'Performance Dealer', 'document_ids' => [3]],
        ]);

        $poll = fn (array $query = []) => $this->getJson(route('notifications.count', ['dnd_record' => 'files'] + $query))->assertOk();
        $first = $poll()->assertJsonPath('dnd_reads.0.ids', [3]);
        $version = ['dnd_read_version' => $first->json('dnd_read_version')];
        $poll($version)->assertJsonPath('dnd_reads', null)->assertJsonPath('unread', 1);

        $notification->update(['data' => ['dealer_name' => 'Performance Dealer', 'document_ids' => [4]]]);
        $poll($version)->assertJsonPath('dnd_reads.0.ids', [4]);
        $notification->markAsRead();
        $poll($version)->assertJsonPath('dnd_reads', []);
    }

    private function site(Company $company, int $index): Site
    {
        return Site::create([
            'company_id' => $company->id,
            'reference_code' => 'PERF-'.$index,
            'operating_name' => 'Performance Dealer '.$index,
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
        ]);
    }
}
