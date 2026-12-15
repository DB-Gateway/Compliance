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
                'GMCI' => ['Gateway Motors (Cebu) Inc.', 'North Reclamation Area, Subangdaku, Mandaue City, Cebu'],
                'MGGMC' => ['MG Gateway Mantrade Corp.', '1250 Chino Roces Avenue, Makati City, Metro Manila'],
                'MGGSC' => ['MG Gateway South Corp.', '120 National Highway, Alabang, Muntinlupa City, Metro Manila'],
                'GFMC' => ['Gateway Fairview Motors Corp.', 'Neopolitan Business Center Blk 4 Lot 4, Regalado Avenue, Lagro, Novaliches, Quezon City'],
                'AUTOWELT' => ['Autowelt Inc.', '88 A.S. Fortuna Street, Banilad, Mandaue City, Cebu'],
            ] as $code => [$name, $sampleAddress]) {
                $legacyName = $code === 'GFMC' ? 'Gatewayfairview Motors Corp. Mantrade Corp.' : null;
                $company = Company::where('document_acronym', $code)->first()
                    ?? Company::whereIn('legal_name', array_filter([$name, $legacyName]))->first()
                    ?? new Company(['legal_name' => $name, 'legal_address' => '', 'is_active' => true]);

                if ($legacyName !== null && $company->legal_name === $legacyName) {
                    $company->legal_name = $name;
                }
                $company->document_acronym = $code;
                if (blank($company->legal_address) || $company->legal_address === 'Address not provided') {
                    $company->legal_address = $sampleAddress;
                }
                if ($company->isDirty()) {
                    $company->save();
                }
            }
        });
    }
}
