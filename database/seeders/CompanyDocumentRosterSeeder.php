<?php

namespace Database\Seeders;

use App\Models\Company;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CompanyDocumentRosterSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            foreach ([
                'GMCI' => 'Gateway Motors (Cebu) Inc.',
                'MGGMC' => 'MG Gateway Mantrade Corp.',
                'MGGSC' => 'MG Gateway South Corp.',
                'GFMC' => 'Gateway Fairview Motors Corp.',
                'AUTOWELT' => 'Autowelt Inc.',
            ] as $code => $name) {
                $legacyName = $code === 'GFMC' ? 'Gatewayfairview Motors Corp. Mantrade Corp.' : null;
                $company = Company::where('document_acronym', $code)->first()
                    ?? Company::whereIn('legal_name', array_filter([$name, $legacyName]))->first()
                    ?? new Company(['legal_name' => $name, 'legal_address' => '', 'is_active' => true]);

                if ($legacyName !== null && $company->legal_name === $legacyName) {
                    $company->legal_name = $name;
                }
                $company->document_acronym = $code;
                if ($company->isDirty()) {
                    $company->save();
                }
            }
        });
    }
}
