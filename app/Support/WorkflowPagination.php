<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

final class WorkflowPagination
{
    public const ROWS_PER_PAGE = 10;

    public const FILES_PER_PAGE = 25;

    /** @param array<string, string> $filters */
    public static function fromQuery(Builder|EloquentBuilder $query, array $filters, int $perPage = self::ROWS_PER_PAGE): LengthAwarePaginator
    {
        $total = ($query instanceof EloquentBuilder ? $query->toBase() : $query)->getCountForPagination();
        $page = min(LengthAwarePaginator::resolveCurrentPage(), max(1, (int) ceil($total / $perPage)));

        return $query->paginate($perPage, ['*'], 'page', $page, $total)
            ->appends(array_filter($filters, fn (string $value) => $value !== ''));
    }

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
