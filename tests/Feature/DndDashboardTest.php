<?php

namespace Tests\Feature;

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

    public function test_sample_cards_match_their_queues_and_recent_activity_is_sorted(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        $response = $this->get(route('dashboard'))->assertOk()
            ->assertSeeInOrder(['Dealer Development', 'Lacking Documents', 'Expiring Documents', 'Expired Documents', 'Recent Activity'])
            ->assertSeeInOrder(['scope="col">Activity', 'scope="col">Type', 'Activity Progress'], false)
            ->assertDontSee('scope="col">Validity', false)
            ->assertSee('Not Started')->assertSee('North Luzon')
            ->assertSee('Signed renewal agreement')->assertSee('View All Activity');
        $workflow = $response->viewData('workflow');
        $this->assertSame(['applications' => 6, 'pending' => 5, 'completed' => 1, 'renewals' => 3,
            'expiring' => 1, 'expired' => 1, 'business' => 9, 'lease' => 7, 'project' => 6, 'missing' => 13, 'all' => 9], $workflow['counts']);
        $this->assertSame('Lease Contract', $workflow['rows']->first()['subject']);
        $this->assertEquals($workflow['rows']->pluck('updated')->all(), $workflow['rows']->sortByDesc('updated')->pluck('updated')->values()->all());

        $this->get(route('dashboard', ['search' => 'Lease Contract', 'region' => 'North Luzon', 'activity' => 'renewals']))
            ->assertOk()->assertViewHas('workflow', fn ($data) => $data['rows']->pluck('dealer')->all() === ['Gateway Geely San Fernando']);

        foreach (['pending' => 5, 'completed' => 1, 'expired' => 1, 'expiring' => 1, 'renewals' => 3, 'applications' => 6] as $key => $expected) {
            $data = $this->get(route('dashboard', ['activity' => $key]))->assertOk()->viewData('workflow');
            $this->assertCount($expected, $data['rows']);
            $this->assertTrue($data['rows']->every(fn ($row) => in_array($key, $row['tags'], true)));
        }
        $this->get(route('dashboard', ['activity' => 'business']))->assertOk()->assertSee('Tax declaration')->assertDontSee('Site plan');
        $this->get(route('dashboard', ['activity' => ['unexpected']]))->assertOk()->assertViewHas('workflow', fn ($data) => $data['filter'] === 'all');
    }

    public function test_saved_draft_keeps_independent_sections_and_uses_the_current_lease_term(): void
    {
        $draft = [
            'dealer_name' => 'Session Dealer', 'saved_at_iso' => '2026-11-28T09:30:00+08:00',
            'status' => 'in_progress', 'completed_sections' => ['dealer-information', 'lease-details'],
            'lease' => ['end_date' => '2026-11-28', 'lease_contract_file' => 'lease.pdf'],
            'project_plan' => ['disciplines' => ['mechanical' => ['status' => 'not_applicable']]],
        ];
        $this->actingAs(User::factory()->dnd()->create())->withSession(['dnd_dealer_development_draft' => $draft]);
        $data = $this->get(route('dashboard'))->assertOk()->viewData('workflow');
        $this->assertSame(7, $data['counts']['applications']);
        $this->assertSame(2, $data['counts']['expiring']);
        $this->assertSame(1, $data['counts']['expired']);
        $application = $data['rows']->firstWhere('dealer', 'Session Dealer');
        $this->assertSame('Completed', $application['progress']['Lease Details']);
        $this->assertSame('In Progress', $application['progress']['Documents']);
        $this->assertSame('Pending', $application['progress']['Project Plan & Billing']);

        $renewals = $this->get(route('dashboard', ['activity' => 'renewals']))->assertOk()->viewData('workflow')['rows'];
        $lease = $renewals->firstWhere('dealer', 'Session Dealer');
        $this->assertSame('Expiring', $lease['validity']['status']);
        $this->assertFalse($lease['prerequisites']['Signed renewal agreement']);

        CarbonImmutable::setTestNow('2026-11-29 00:00:00 Asia/Manila');
        $this->get(route('dashboard', ['activity' => 'expired']))->assertOk()->assertSee('Session Dealer');
        $this->get(route('admin.dashboard'))->assertForbidden();
    }
}
