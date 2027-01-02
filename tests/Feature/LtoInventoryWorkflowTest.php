<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\LtoAccreditation;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class LtoInventoryWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_inventory_merges_excel_and_manual_rows_and_only_the_signed_upload_completes_the_renewal_item(): void
    {
        Storage::fake('local');
        $sales = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $inventory = User::factory()->inventory()->create();
        $teammate = User::factory()->inventory()->create();
        $company = Company::create(['legal_name' => 'Test Motors Corporation', 'legal_address' => 'Cebu']);
        $site = Site::create([
            'company_id' => $company->id,
            'reference_code' => Site::nextReferenceCode(),
            'operating_name' => 'Test Dealership',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
        ]);
        $accreditation = LtoAccreditation::create(['site_id' => $site->id, 'expires_on' => today('Asia/Manila')->addDays(5)]);
        $salesPage = route('sales-support.renewals.show', $accreditation);
        $salesFile = route('sales-support.renewals.inventory-file', $accreditation);
        $taskPage = route('inventory.tasks.show', $accreditation);
        $notify = route('sales-support.renewals.notify-inventory', $accreditation);
        $save = route('inventory.tasks.save', $accreditation);
        $export = route('inventory.tasks.export', $accreditation);
        $upload = route('inventory.tasks.upload', $accreditation);
        $inventoryFile = route('inventory.tasks.file', $accreditation);
        $inventoryPreview = route('inventory.tasks.file', ['accreditation' => $accreditation, 'preview' => 1]);

        $this->actingAs($sales)->get($salesPage)->assertOk()->assertSee('Waiting for document')
            ->assertSeeInOrder(['data-lifecycle-step="unsold-units"', 'pl-lifecycle-node is-not-started', 'Not Started', 'data-inventory-document', 'dd-repo-check is-pending', 'Signed Unsold-Unit Document', 'Pending'], false);
        $this->get($taskPage)->assertForbidden();
        $this->post($notify)->assertRedirect();
        $this->post($notify)->assertRedirect();
        $this->get(route('dashboard'))->assertViewHas('sentRequestCounts', ['permits' => 0, 'inventory' => 1, 'completed' => 0]);
        $this->get(route('dashboard', ['activity' => 'request_inventory']))->assertSee('Test Dealership');
        $this->get(route('dashboard', ['activity' => 'request_pending']))->assertSee('Test Dealership');
        $this->assertSame(1, $inventory->notifications()->count());
        $this->assertSame(1, $teammate->notifications()->count());
        $this->actingAs($inventory)->getJson(route('notifications.count'))
            ->assertJsonPath('notifications.0.category', 'Received Requests')
            ->assertJsonPath('notifications.0.title', 'Unsold-unit document requested by Sales Support');
        $this->actingAs($sales);
        $this->get($salesFile)->assertNotFound();

        $this->actingAs($inventory)->get(route('inventory.tasks.index'))
            ->assertSeeInOrder(['1 Pending', 'To Sales Support', 'Signed Unsold-Unit List'])
            ->assertOk()->assertSee('data-row-href="'.$taskPage.'"', false);
        $this->get($inventoryPreview)->assertNotFound();
        $this->get(route('dashboard'))->assertOk()->assertSee('Test Dealership')
            ->assertSee('data-row-href="'.$taskPage.'"', false);
        $this->get($taskPage)->assertOk()
            ->assertSee('data-document-read="'.route('notifications.item-read', $inventory->unreadNotifications()->sole()->id).'"', false)
            ->assertSee('<h1 class="gateway-topbar-title">Unsold Units</h1>', false)
            ->assertSee('inventory-worksheet-panel', false)
            ->assertSee('ui-sticky-section-actions', false)
            ->assertSee('id="viewCurrentFileDialog"', false)
            ->assertSee('x-bind:placeholder="index === placeholderRow', false)
            ->assertDontSee(' placeholder="Chassis number"', false)
            ->assertSee('placeholder="Enter full name"', false)
            ->assertSee('placeholder="Enter designation"', false)
            ->assertSeeInOrder([
                'Import Data',
                'Export PDF',
                'Upload Signed Form',
                'AS OF DECEMBER 31 OF THE IMMEDIATELY PRECEEDING YEAR',
                'ESTIMATED ANNUAL PRODUCTION',
                'ESTIMATED IMPORTATION',
                'INVENTORY OF UNSOLD MOTOR VEHICLES (FOR DEALERS)',
                'Name and Signature',
                'Designation',
                'Save Changes',
            ]);

        $this->postJson($export, ['version' => 0])->assertUnprocessable()
            ->assertJsonValidationErrors(['submitter_name', 'designation']);

        $this->post($save, [
            'version' => 0,
            'submitter_name' => 'Inventory Tester',
            'designation' => 'Inventory Officer',
            'units' => [['make' => 'HONDA', 'chassis_number' => 'TESTVIN1']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->from($taskPage)->post($save, [
            'version' => 1,
            'submitter_name' => '',
            'designation' => '',
            'units' => [['make' => 'EDITED MAKE', 'chassis_number' => ['invalid']]],
        ])->assertRedirect($taskPage)->assertSessionHasErrors('units.0.chassis_number');
        $this->get($taskPage)->assertOk()->assertSee('EDITED MAKE')->assertSee('data-toast-variant="error"', false)
            ->assertDontSee('Inventory Tester')->assertDontSee('Inventory Officer');

        $this->post(route('inventory.tasks.import', $accreditation), [
            'version' => 1,
            'workbook' => $this->workbook(),
        ])->assertRedirect()->assertSessionHas('skippedRows', [3 => 'Chassis number already listed.', 4 => 'Chassis number is required.']);
        $this->get($taskPage)->assertOk()->assertSee('Inventory Tester')->assertSee('Inventory Officer')
            ->assertSee('data-toast-variant="success"', false)->assertSee('data-toast-variant="warning"', false);
        $this->assertSame(['TESTVIN1', 'TESTVIN2'], array_column($accreditation->inventoryTask()->sole()->units, 'chassis_number'));
        $this->assertSame('000027', $accreditation->inventoryTask()->sole()->units[1]['engine_number']);
        $this->post($save, ['version' => 1])->assertConflict();
        $this->post($upload, [
            'version' => 2, 'signed_confirmation' => '1',
            'signed_pdf' => UploadedFile::fake()->create('signed.pdf', 8, 'application/pdf'),
        ])->assertSessionHasErrors('signed_pdf');

        $pdf = $this->actingAs($teammate)->post($export, ['version' => 2])
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->actingAs($sales)->get($salesPage)->assertOk()->assertSee('Waiting for document');
        $this->get($salesFile)->assertNotFound();
        $this->post($upload, ['version' => 2])->assertForbidden();

        $this->actingAs($inventory)->post($upload, [
            'version' => 2, 'signed_confirmation' => '1',
            'signed_pdf' => UploadedFile::fake()->createWithContent('signed.pdf', $pdf),
        ])->assertRedirect($taskPage)->assertSessionHasNoErrors();
        $this->get($taskPage)->assertOk()
            ->assertSeeInOrder(['Document Summary', 'Total Unsold Units', '<dd>2</dd>', 'Submitter', 'Inventory Tester', 'Designation', 'Inventory Officer'], false)
            ->assertSee('signed.pdf')
            ->assertSee('View signed PDF')->assertSee('Download signed PDF')
            ->assertSee('id="viewCurrentFileDialog"', false)
            ->assertSee('href="'.$inventoryFile.'"', false)
            ->assertDontSee('id="inventory-worksheet"', false)
            ->assertDontSee('Save Changes')->assertDontSee('Import Data')->assertDontSee('Export PDF')->assertDontSee('Upload Signed Form');
        $this->get($inventoryPreview)->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename=signed.pdf')
            ->assertHeader('Content-Type', 'application/pdf');
        $this->get($inventoryFile)->assertOk()->assertDownload('signed.pdf');
        $this->post($save, ['version' => 2])->assertConflict();
        $this->assertSame($inventory->id, $accreditation->inventoryTask()->sole()->completed_by);
        $this->assertSame(1, $sales->notifications()->count());
        $this->actingAs($sales)->getJson(route('notifications.count'))
            ->assertJsonPath('notifications.0.category', 'Receive Documents')
            ->assertJsonPath('notifications.0.title', 'Signed unsold-unit document received');
        $this->get(route('dashboard'))->assertViewHas('sentRequestCounts', ['permits' => 0, 'inventory' => 0, 'completed' => 1]);
        $this->get(route('dashboard', ['activity' => 'request_completed']))->assertSee('Test Dealership');
        $this->get(route('dashboard', ['activity' => 'request_pending']))->assertDontSee('Test Dealership');
        $this->actingAs($sales)->get($salesPage)->assertOk()->assertDontSee('Waiting for document')->assertSee($salesFile)
            ->assertSee('data-document-read="'.route('notifications.item-read', $sales->unreadNotifications()->sole()->id).'"', false)
            ->assertSeeInOrder(['data-lifecycle-step="unsold-units"', 'pl-lifecycle-node is-completed', 'Completed', 'data-inventory-document', 'dd-repo-check', 'Signed Unsold-Unit Document', 'Completed'], false);
        $this->get($salesFile)->assertOk()->assertDownload('signed.pdf');
        $this->assertSame(0, $sales->unreadNotifications()->count());
        $this->assertSame(1, $teammate->unreadNotifications()->count());
        $this->get($inventoryPreview)->assertForbidden();

        Storage::disk('local')->delete($accreditation->inventoryTask()->sole()->signed_path);
        $this->actingAs($inventory)->get($taskPage)->assertOk()
            ->assertSee('Signed PDF unavailable')->assertSee('Upload Signed Form')
            ->assertDontSee('View signed PDF')->assertDontSee('Download signed PDF');
        $this->get($inventoryFile)->assertNotFound();
        $this->actingAs($sales)->get($salesPage)->assertOk()->assertSee('Waiting for document')
            ->assertSee('data-lto-accreditation-locked="true"', false);
        $this->actingAs($inventory)->post($upload, [
            'version' => 2, 'signed_confirmation' => '1',
            'signed_pdf' => UploadedFile::fake()->createWithContent('restored.pdf', $pdf),
        ])->assertRedirect($taskPage)->assertSessionHasNoErrors();
        $this->get($inventoryFile)->assertDownload('restored.pdf');
    }

    private function workbook(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'inventory-test-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', '<workbook xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Inventory" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $xml = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        $rows = [
            ['Make', 'Engine Number', 'Chassis Number', 'Conduction Sticker / CSR Number'],
            ['HONDA', '000027', 'TESTVIN2', 'TEST2'],
            ['HONDA', '000028', 'testvin1', 'TEST3'],
            ['HONDA', '000029', '', 'TEST4'],
        ];
        foreach ($rows as $index => $row) {
            $number = $index + 1;
            $xml .= '<row r="'.$number.'">';
            foreach ($row as $column => $value) {
                $xml .= '<c r="'.chr(65 + $column).$number.'" t="inlineStr"><is><t>'.$value.'</t></is></c>';
            }
            $xml .= '</row>';
        }
        $zip->addFromString('xl/worksheets/sheet1.xml', $xml.'</sheetData></worksheet>');
        $zip->close();

        $file = UploadedFile::fake()->createWithContent('inventory.xlsx', file_get_contents($path));
        unlink($path);

        return $file;
    }
}
