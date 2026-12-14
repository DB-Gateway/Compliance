<?php

namespace Tests\Feature\PermitsLicenses;

use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CorporateDocumentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_permits_team_can_register_company_and_version_vat_sec_gis_documents(): void
    {
        Storage::fake('local');
        $permitsUser = User::factory()->permitsLicenses()->create();

        $this->actingAs($permitsUser)
            ->post(route('permits-licenses.corporate-documents.companies.store'), [
                'legal_name' => 'Gateway Motors Philippines Inc.',
                'legal_address' => '1188 EDSA Balintawak, Quezon City 1106',
                'tin' => '008-451-220-00000',
            ])
            ->assertRedirect(route('permits-licenses.corporate-documents.index'));

        $company = Company::where('legal_name', 'Gateway Motors Philippines Inc.')->firstOrFail();

        // Upload v1 GIS
        $this->actingAs($permitsUser)
            ->post(route('permits-licenses.corporate-documents.store'), [
                'company_id' => $company->id,
                'document_type' => CorporateDocument::TYPE_GIS,
                'document_label' => '2025 General Information Sheet',
                'document_number' => 'GIS-2025-001',
                'filing_date' => '2025-05-15',
                'document_file' => UploadedFile::fake()->create('gis_2025.pdf', 120, 'application/pdf'),
            ])
            ->assertRedirect(route('permits-licenses.corporate-documents.index'));

        $v1 = CorporateDocument::where('company_id', $company->id)
            ->where('document_type', CorporateDocument::TYPE_GIS)
            ->firstOrFail();
        $this->assertSame(1, $v1->version_number);
        $this->assertTrue($v1->is_current);
        $this->assertStringStartsWith('compliance-evidence/corporate-documents/', $v1->file_path);
        Storage::disk('local')->assertExists($v1->file_path);

        // Upload v2 GIS -> supersedes v1 while retaining v1 file
        $this->actingAs($permitsUser)
            ->post(route('permits-licenses.corporate-documents.store'), [
                'company_id' => $company->id,
                'document_type' => CorporateDocument::TYPE_GIS,
                'document_label' => '2026 General Information Sheet',
                'document_number' => 'GIS-2026-001',
                'filing_date' => '2026-05-20',
                'document_file' => UploadedFile::fake()->create('gis_2026.pdf', 140, 'application/pdf'),
            ])
            ->assertRedirect(route('permits-licenses.corporate-documents.index'));

        $v2 = CorporateDocument::where('company_id', $company->id)
            ->where('version_number', 2)
            ->firstOrFail();

        $this->assertFalse($v1->fresh()->is_current);
        $this->assertSame($v2->id, $v1->fresh()->superseded_by_id);
        $this->assertTrue($v2->is_current);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'corporate_document_uploaded',
            'module' => 'Permits & Licenses',
            'subject_id' => $v2->id,
        ]);

        // DND can download both v1 and v2 corporate docs, but cannot upload
        $dnd = User::factory()->dnd()->create();

        $folders = $this->actingAs($dnd)->get(route('permits-licenses.company-documents.index'))
            ->assertOk()->assertSee('View document history')->viewData('folders');
        $folder = collect($folders)->sole();
        $this->assertSame([$v2->downloadName()], array_column($folder['files'], 'file_name'));
        $this->get(route('dnd.dealer-development.create'))->assertOk()->assertViewHas('companyDocumentsByCompany', []);
        $dealerFiles = $this->getJson(route('dnd.dealer-development.companies.documents', $company))->assertOk()->json('documents');
        $this->assertSame([(string) $v2->id], array_column($dealerFiles, 'id'));
        $this->assertSame($folder['files'][0]['download_url'], $dealerFiles[0]['download_url']);
        $this->get($folder['details_url'])->assertOk()
            ->assertSee($v1->document_label)->assertSee($v2->document_label)
            ->assertSee('printUploadedFile()')->assertDontSee('Upload document');
        $this->get($folder['files'][0]['preview_url'])->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->post(route('permits-licenses.company-documents.store', $company), [])->assertForbidden();

        $this->actingAs($dnd)
            ->get(route('corporate-documents.download', $v1))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($dnd)
            ->get(route('corporate-documents.download', $v2))
            ->assertOk();

        $this->actingAs($dnd)
            ->post(route('permits-licenses.corporate-documents.store'), [])
            ->assertForbidden();
    }
}
