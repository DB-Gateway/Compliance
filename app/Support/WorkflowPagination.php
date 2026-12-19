<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

final class WorkflowPagination
{
    public const ROWS_PER_PAGE = 25;

    /** @param array<string, string> $filters */
    public static function fromRows(Request $request, Collection $rows, array $filters, int $perPage = self::ROWS_PER_PAGE): LengthAwarePaginator
    {
        $total = $rows->count();
        $page = min(LengthAwarePaginator::resolveCurrentPage(), max(1, (int) ceil($total / $perPage)));

        return (new LengthAwarePaginator($rows->forPage($page, $perPage)->values(), $total, $perPage, $page, [
            'path' => $request->url(),
        ]))->appends(array_filter($filters, fn (string $value) => $value !== ''));
    }
}
