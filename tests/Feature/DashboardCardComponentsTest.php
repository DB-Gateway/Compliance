<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class DashboardCardComponentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_cards_grid_and_metric_card_render_expected_markup(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-ui.dashboard-cards :columns="4" aria-label="Compliance summary">
                <x-ui.dashboard-card
                    title="All Active Items"
                    href="http://example.test/dashboard?status=pending"
                    :value="4"
                    icon="inbox"
                    tone="all"
                    :active="true"
                />
                <x-ui.dashboard-card
                    title="Static Metric"
                    :value="9"
                    hint="Read-only count"
                    icon="nonexistent-icon"
                    tone="completed"
                    heading-tag="h3"
                />
                <x-ui.dashboard-card-stack>
                    <x-ui.dashboard-card title="Total Audits" :value="2" icon="copy" tone="request" :small="true" />
                    <x-ui.dashboard-card title="Total Findings" :value="3" icon="copy" tone="concern" :small="true" />
                </x-ui.dashboard-card-stack>
            </x-ui.dashboard-cards>
        BLADE);

        $this->assertStringContainsString('<section class="branch-summary branch-summary-cols-4" aria-label="Compliance summary">', $html);
        $this->assertStringContainsString('branch-card branch-card-all is-active', $html);
        $this->assertStringContainsString('class="branch-card-link" href="http://example.test/dashboard?status=pending" aria-label="All Active Items" aria-current="page"', $html);
        $this->assertStringContainsString('<strong class="branch-total">4</strong>', $html);
        $this->assertStringContainsString('branch-card branch-card-completed branch-card-static', $html);
        $this->assertStringContainsString('<h3>Static Metric</h3>', $html);
        $this->assertStringContainsString('<p class="branch-card-hint">Read-only count</p>', $html);
        $this->assertStringContainsString('<div class="branch-summary-stack">', $html);
        $this->assertStringContainsString('branch-card branch-card-request branch-card-small branch-card-static', $html);
        $this->assertStringContainsString('branch-card branch-card-concern branch-card-small branch-card-static', $html);
        $this->assertStringNotContainsString('branch-substats', $html);
    }

    public function test_dashboard_card_defaults_to_pending_and_completed_substats(): void
    {
        $defaultHtml = Blade::render('<x-ui.dashboard-card title="Branch Audits" icon="clipboard-list" tone="request" />');

        $this->assertStringContainsString('class="branch-substats"', $defaultHtml);
        $this->assertStringContainsString('branch-substat state-pending', $defaultHtml);
        $this->assertStringContainsString('>Pending</span><strong>0</strong>', $defaultHtml);
        $this->assertStringContainsString('branch-substat state-completed', $defaultHtml);
        $this->assertStringContainsString('>Completed</span><strong>0</strong>', $defaultHtml);

        $populatedHtml = Blade::render(<<<'BLADE'
            <x-ui.dashboard-card
                title="Branch Audits"
                href="http://example.test/dashboard?type=audit"
                icon="clipboard-list"
                tone="request"
                :pending="[
                    'count' => 3,
                    'href' => 'http://example.test/dashboard?type=audit&status=pending',
                    'menu_label' => 'Filter Pending by stage',
                    'children' => [
                        ['label' => 'Area Manager', 'count' => 2, 'href' => 'http://example.test/dashboard?type=audit&stage=area_manager'],
                        ['label' => 'Compliance Officer', 'count' => 1, 'href' => 'http://example.test/dashboard?type=audit&stage=compliance_officer', 'active' => true],
                    ],
                ]"
                :completed="[
                    'count' => 5,
                    'href' => 'http://example.test/dashboard?type=audit&status=completed',
                ]"
            />
        BLADE);

        $this->assertStringContainsString('has-substat-menu', $populatedHtml);
        $this->assertStringContainsString('branch-substat-wrap', $populatedHtml);
        $this->assertStringContainsString('role="menu" aria-label="Filter Pending by stage"', $populatedHtml);
        $this->assertStringContainsString('Area Manager', $populatedHtml);
        $this->assertStringContainsString('branch-substat-option is-active', $populatedHtml);
        $this->assertStringContainsString('>Pending</span><strong>3</strong>', $populatedHtml);
        $this->assertStringContainsString('>Completed</span><strong>5</strong>', $populatedHtml);

        $optOutHtml = Blade::render('<x-ui.dashboard-card title="Notice" hint="No counters" :substats="[]" />');
        $this->assertStringNotContainsString('branch-substats', $optOutHtml);
        $this->assertStringContainsString('No counters', $optOutHtml);
    }

    public function test_dashboard_card_supports_custom_substats(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-ui.dashboard-card
                title="Findings"
                icon="message-square"
                tone="concern"
                :substats="[
                    ['state' => 'under_review', 'label' => 'Under Review', 'count' => 1],
                    ['state' => 'in_progress', 'label' => 'In Progress', 'count' => 3],
                    ['state' => 'resolved', 'label' => 'Resolved', 'count' => 2],
                    ['state' => 'closed', 'label' => 'Closed', 'count' => 4],
                ]"
            />
        BLADE);

        $this->assertStringContainsString('state-under_review', $html);
        $this->assertStringContainsString('state-in_progress', $html);
        $this->assertStringContainsString('state-resolved', $html);
        $this->assertStringContainsString('state-closed', $html);
        $this->assertStringNotContainsString('state-pending', $html);
    }

    public function test_filter_cards_supports_default_substats_dropdown_menus_stacks_and_toggle_reset(): void
    {
        $cards = [
            [
                'title' => 'All Active',
                'value' => 4,
                'icon' => 'inbox',
                'tone' => 'all',
                'filter' => ['status' => 'pending'],
            ],
            [
                'title' => 'Branch Audits',
                'icon' => 'clipboard-list',
                'tone' => 'request',
                'filter' => ['type' => 'audit'],
                'pending' => [
                    'count' => 2,
                    'children' => [
                        ['label' => 'Area Manager', 'count' => 1, 'filter' => ['type' => 'audit', 'stage' => 'area_manager']],
                        ['label' => 'Compliance Officer', 'count' => 1, 'filter' => ['type' => 'audit', 'stage' => 'compliance_officer']],
                    ],
                ],
                'completed' => 6,
            ],
            [
                'stack' => [
                    ['title' => 'Total Audits', 'value' => 8, 'icon' => 'copy', 'tone' => 'request', 'filter' => ['type' => 'audit']],
                    ['title' => 'Total Findings', 'value' => 3, 'icon' => 'copy', 'tone' => 'concern', 'filter' => ['type' => 'finding']],
                ],
            ],
        ];

        $html = Blade::render(
            '<x-ui.filter-cards :cards="$cards" route="dashboard" :active-filters="$activeFilters" :preserve="$preserve" aria-label="Compliance filters" />',
            [
                'cards' => $cards,
                'activeFilters' => ['type' => 'audit', 'stage' => 'area_manager'],
                'preserve' => ['month' => '2026-11'],
            ]
        );

        $this->assertStringContainsString('branch-summary branch-summary-cols-3 without-concerns', $html);
        $this->assertStringContainsString('branch-substat state-pending is-active', $html);
        $this->assertStringContainsString('branch-substat-option is-active', $html);
        $this->assertStringContainsString(e(route('dashboard', ['month' => '2026-11'])), $html);
        $this->assertStringContainsString(e(route('dashboard', ['month' => '2026-11', 'status' => 'completed', 'type' => 'audit'])), $html);
        $this->assertStringContainsString('<div class="branch-summary-stack">', $html);
        $this->assertStringContainsString('branch-card branch-card-request branch-card-small', $html);
        $this->assertStringContainsString('branch-card branch-card-concern branch-card-small', $html);
    }

    public function test_dashboard_summary_card_preserves_list_filters_and_resolves_default_substats(): void
    {
        Route::middleware('web')->get('/_test/summary-card', function () {
            return Blade::render(<<<'BLADE'
                <x-ui.dashboard-summary-card
                    title="Branch Audits"
                    :href="route('dashboard', ['type' => 'audit'])"
                    route="dashboard"
                    icon="clipboard-list"
                    tone="request"
                    :pending="2"
                    :completed="5"
                />
            BLADE);
        });

        $response = $this->get('/_test/summary-card?type=audit&status=pending&month=2026-11&area_id=2');

        $response->assertOk()
            ->assertSee('branch-substat state-pending is-active', false)
            ->assertSee('aria-current="page"', false)
            ->assertSee(e(route('dashboard', ['month' => '2026-11', 'area_id' => 2])), false)
            ->assertSee(e(route('dashboard', ['type' => 'audit', 'status' => 'completed', 'month' => '2026-11', 'area_id' => 2])), false);
    }

    public function test_dashboard_card_supports_reactive_alpine_text_bindings(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-ui.dashboard-cards :columns="4" aria-label="Reactive license summary">
                <x-ui.dashboard-card
                    title="Dealership Compliance"
                    href="http://example.test/dealers"
                    icon="building-2"
                    tone="request"
                    :pending="['label' => 'With Pending', 'count' => 0, 'x_text' => 'summary.dealersPending', 'href' => 'http://example.test/dealers?queue=pending']"
                    :completed="['label' => 'Up to Date', 'count' => 0, 'x_text' => 'summary.dealersReady', 'href' => 'http://example.test/dealers']"
                />
                <x-ui.dashboard-card
                    title="Pending Requirements"
                    href="http://example.test/dealers?queue=pending"
                    value="0"
                    value-x-text="summary.pendingReqs"
                    icon="clipboard-list"
                    tone="progress"
                />
            </x-ui.dashboard-cards>
        BLADE);

        $this->assertStringContainsString('<strong class="branch-total" x-text="summary.pendingReqs">0</strong>', $html);
        $this->assertStringContainsString('>With Pending</span><strong x-text="summary.dealersPending">0</strong>', $html);
        $this->assertStringContainsString('>Up to Date</span><strong x-text="summary.dealersReady">0</strong>', $html);
    }
}
