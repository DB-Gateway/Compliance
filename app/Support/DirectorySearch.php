<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Str;

final class DirectorySearch
{
    /** @param list<string> $expressions Trusted SQL expressions for the fields displayed together. */
    public static function contains(Builder $query, array $expressions, string $search): void
    {
        $fields = array_map(fn (string $expression) => "COALESCE({$expression}, '')", $expressions);
        $text = $query->getConnection()->getDriverName() === 'sqlite'
            ? implode(" || ' ' || ", $fields)
            : 'CONCAT_WS(\' \', '.implode(', ', $fields).')';

        $query->whereRaw("INSTR(LOWER({$text}), ?) > 0", [Str::lower($search)]);
    }
}
