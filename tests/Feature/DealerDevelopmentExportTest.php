<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class DealerDevelopmentExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_dialog_downloads_only_checked_dealers_as_an_excel_workbook(): void
    {
        config(['compliance.features.dealer_operational_status' => true]);
        $company = Company::create(['legal_name' => 'Gateway Group', 'legal_address' => 'Manila']);
        $dealers = collect(['Active', 'Closed'])->mapWithKeys(function (string $status) use ($company): array {
            $site = Site::create([
                'reference_code' => 'SITE-'.$status,
                'operating_name' => $status.' Dealership',
                'origin_type' => Site::ORIGIN_DND_PROPOSAL,
                'company_id' => $company->id,
            ]);
            $site->dealer_operational_status = strtolower($status);
            $site->save();
            $dealer = DealerApplication::create([
                'reference_code' => 'DEALER-'.$status, 'site_id' => $site->id, 'status' => 'incomplete',
            ]);

            return [$status => $dealer->id];
        });

        $index = route('dnd.dealer-development.index');
        $export = route('dnd.dealer-development.export');
        $this->actingAs(User::factory()->permitsLicenses()->create())
            ->post($export, ['dealer_ids' => [$dealers['Closed']]])->assertForbidden();

        $this->actingAs(User::factory()->dnd()->create())->get($index)
            ->assertOk()->assertSee('Export Report')->assertSee('Export Dealer Development Report');
        $this->from($index)->post($export)->assertRedirect($index)->assertSessionHasErrorsIn('dealerExport', 'dealer_ids');

        $response = $this->post($export, ['dealer_ids' => [$dealers['Closed']]])
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('Content-Disposition', 'attachment; filename="dealer-development-report.xlsx"');

        $path = tempnam(sys_get_temp_dir(), 'dealer-report-test-');
        try {
            file_put_contents($path, $response->getContent());
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path, ZipArchive::RDONLY));
            $sheet = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
            $zip->close();

            $this->assertCount(2, $sheet->sheetData->row);
            $values = array_map('strval', $sheet->sheetData->row[1]->xpath('//*[local-name()="row"][2]/*[local-name()="c"]/*[local-name()="is"]/*[local-name()="t"]') ?: []);
            $this->assertSame(['DEALER-Closed', 'Closed Dealership', 'Gateway Group', 'Closed'], array_slice($values, 0, 4));
        } finally {
            unlink($path);
        }

        $owned = DealerApplication::findOrFail($dealers['Active']);
        $owned->site->update(['property_tenure' => Site::TENURE_OWNED]);
        $response = $this->post($export, ['dealer_ids' => [$dealers['Active'], $dealers['Closed']]])->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'dealer-report-test-');
        try {
            file_put_contents($path, $response->getContent());
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path, ZipArchive::RDONLY));
            $sheet = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
            $zip->close();
            $headers = array_map('strval', $sheet->sheetData->row[0]->xpath('./*[local-name()="c"]/*[local-name()="is"]/*[local-name()="t"]') ?: []);
            $this->assertContains('Site Details / Lease Documents', $headers);
            $this->assertCount(3, $sheet->sheetData->row);
        } finally {
            unlink($path);
        }
    }
}
