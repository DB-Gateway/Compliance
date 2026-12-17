<?php

namespace Tests\Unit;

use App\Support\TableSort;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

class TableSortTest extends TestCase
{
    public function test_sort_is_natural_stable_and_keeps_missing_values_last(): void
    {
        $rows = collect([
            ['id' => 'z', 'value' => null], ['id' => 'b', 'value' => 'Dealer 10'],
            ['id' => 'a', 'value' => 'dealer 2'], ['id' => 'c', 'value' => 'Dealer 2'],
        ]);
        $extract = ['dealer' => fn ($row) => $row['value']];
        $key = fn ($row) => $row['id'];
        $this->assertSame(['a', 'c', 'b', 'z'], TableSort::apply($rows, ['column' => 'dealer', 'direction' => 'asc'], $extract, $key)->pluck('id')->values()->all());
        $this->assertSame(['b', 'a', 'c', 'z'], TableSort::apply($rows, ['column' => 'dealer', 'direction' => 'desc'], $extract, $key)->pluck('id')->values()->all());
    }

    public function test_unknown_columns_and_directions_use_safe_defaults(): void
    {
        $request = Request::create('/?sort_by=unknown&sort=malformed');
        $this->assertSame(['column' => '', 'direction' => 'asc'], TableSort::resolve($request, ['dealer']));
        $this->assertSame([], TableSort::query(TableSort::resolve($request, ['dealer'])));
    }
}
