<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;

final class TableSort
{
    public static function resolve(Request $request, array $columns, string $defaultColumn = '', string $defaultDirection = 'asc'): array
    {
        $column = $request->query('sort_by');
        $column = is_string($column) && in_array($column, $columns, true) ? $column : $defaultColumn;
        $direction = $request->query('sort');
        $direction = in_array($direction, ['asc', 'desc'], true) ? $direction : $defaultDirection;

        return ['column' => $column, 'direction' => $direction];
    }

    public static function apply(Collection $rows, array $sort, array $extractors, callable $tieBreaker): Collection
    {
        if (! isset($extractors[$sort['column']])) {
            return $rows;
        }

        $value = $extractors[$sort['column']];
        $direction = $sort['direction'] === 'desc' ? -1 : 1;
        return $rows->sort(function ($left, $right) use ($value, $direction, $tieBreaker): int {
            $a = $value($left);
            $b = $value($right);
            if ($a === null || $a === '') return ($b === null || $b === '') ? strnatcasecmp((string) $tieBreaker($left), (string) $tieBreaker($right)) : 1;
            if ($b === null || $b === '') return -1;
            $comparison = is_numeric($a) && is_numeric($b) ? $a <=> $b : strnatcasecmp((string) $a, (string) $b);
            return $comparison !== 0 ? $direction * $comparison : strnatcasecmp((string) $tieBreaker($left), (string) $tieBreaker($right));
        });
    }

    public static function query(array $sort): array
    {
        return $sort['column'] === '' ? [] : ['sort_by' => $sort['column'], 'sort' => $sort['direction']];
    }
}
