<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            DB::table('sites')->where('reference_code', 'like', 'SITE-%')->chunkById(250, function ($sites) {
                foreach ($sites as $site) {
                    if (! preg_match('/^SITE-(\d{4}-\d+)$/D', $site->reference_code, $matches)) {
                        continue;
                    }

                    $reference = 'DEALER-'.$matches[1];
                    $dealer = DB::table('dealer_applications')->where('site_id', $site->id);
                    $previous = $dealer->value('reference_code');
                    if ($previous !== null) {
                        DB::table('lto_draft_items')->where('reference', $previous)->update(['reference' => $reference]);
                        $dealer->update(['reference_code' => $reference]);
                    }
                    DB::table('lto_draft_items')->where('reference', 'RENEWAL:'.$site->reference_code)
                        ->update(['reference' => 'RENEWAL:'.$reference]);
                    DB::table('sites')->where('id', $site->id)->update(['reference_code' => $reference]);
                }
            });

            // Reservations can exceed the highest remaining record after deletions.
            foreach (DB::table('permit_reference_sequences')->get() as $sequence) {
                if (! preg_match('/^(?:SITE|DD)-(\d{4})-$/D', $sequence->prefix, $matches)) {
                    continue;
                }
                $prefix = 'DEALER-'.$matches[1].'-';
                $last = DB::table('permit_reference_sequences')->where('prefix', $prefix)->value('last_number');
                DB::table('permit_reference_sequences')->updateOrInsert(
                    ['prefix' => $prefix], ['last_number' => max((int) $last, (int) $sequence->last_number)]
                );
                DB::table('permit_reference_sequences')->where('prefix', $sequence->prefix)->delete();
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('The original independent dealer numbers cannot be inferred from the shared references.');
    }
};
