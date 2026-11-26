<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $primaryBranchArea = DB::table('branches')
            ->select('branches.area_id')
            ->whereColumn('branches.id', 'users.branch_id');

        DB::table('users')
            ->where('system_role', 'dnd')
            ->whereExists($primaryBranchArea)
            ->where(function ($query) use ($primaryBranchArea) {
                $query->whereNull('users.area_id')
                    ->orWhere('users.area_id', '!=', $primaryBranchArea);
            })
            ->update(['area_id' => $primaryBranchArea]);
    }

    public function down(): void
    {
        // The corrected area records remain valid after rollback.
    }
};
