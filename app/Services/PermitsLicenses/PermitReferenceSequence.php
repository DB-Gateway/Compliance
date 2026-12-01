<?php

namespace App\Services\PermitsLicenses;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class PermitReferenceSequence
{
    public static function reserve(string $prefix, int $width, Builder $records, string $column): string
    {
        return DB::transaction(function () use ($prefix, $width, $records, $column): string {
            $sequence = DB::table('permit_reference_sequences')->where('prefix', $prefix);
            // A conflicting upsert takes the same write lock as the first insert.
            $sequence->upsert(['prefix' => $prefix, 'last_number' => 0], ['prefix'], ['prefix']);
            $lastReserved = (int) $sequence->lockForUpdate()->value('last_number');

            // Include existing and imported records, even past their minimum display width.
            $existing = $records->where($column, 'like', $prefix.'%')
                ->selectRaw("MAX(CAST(SUBSTR({$column}, ?) AS SIGNED)) AS highest", [strlen($prefix) + 1])
                ->first();
            $next = max($lastReserved, (int) $existing->highest) + 1;
            $sequence->update(['last_number' => $next]);

            return $prefix.str_pad((string) $next, $width, '0', STR_PAD_LEFT);
        });
    }
}
