<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ListFilters
{
    public static function from(Request $request): array
    {
        $month = $request->query('month');
        $month = is_string($month) && preg_match('/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/D', $month) ? $month : null;

        return array_filter([
            'month' => $month,
            'area_id' => $request->integer('area_id') ?: null,
            'branch_id' => $request->integer('branch_id') ?: null,
            'brand_id' => $request->integer('brand_id') ?: null,
        ]);
    }

    public static function applyMonth(Builder|QueryBuilder $query, ?string $month, ?string $column = null): void
    {
        if ($month !== null) {
            $start = Carbon::createFromFormat('!Y-m', $month, self::timezone());
            $column ??= $query instanceof Builder ? $query->getModel()->qualifyColumn('created_at') : 'created_at';
            $query->where($column, '>=', $start->copy()->utc())
                ->where($column, '<', $start->copy()->addMonth()->utc());
        }
    }

    public static function timezone(): string
    {
        return (string) config('compliance.sla.timezone', 'Asia/Manila');
    }
}
