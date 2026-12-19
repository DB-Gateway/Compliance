<?php

namespace Tests\Feature;

use App\Support\WorkflowPagination;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Tests\TestCase;

class DashboardPaginationTest extends TestCase
{
    public function test_dashboard_pagination_keeps_filters_and_limits_each_page_to_five_rows(): void
    {
        Paginator::currentPageResolver(fn () => 2);
        try {
            $page = WorkflowPagination::fromRows(Request::create('/dashboard', 'GET'), collect(range(1, 12)), ['activity' => 'permits'], 5);

            $this->assertSame([6, 7, 8, 9, 10], $page->items());
            $this->assertSame(12, $page->total());
            $this->assertSame(3, $page->lastPage());
            $this->assertStringContainsString('activity=permits', $page->url(3));
        } finally {
            Paginator::currentPageResolver(fn () => 1);
        }
    }
}
