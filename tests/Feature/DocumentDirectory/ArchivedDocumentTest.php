<?php

namespace Tests\Feature\DocumentDirectory;

use App\Models\ArchivedDocument;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\DocumentStorageItem;
use App\Models\Site;
use App\Models\SitePermit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchivedDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_permits_past_year_archive_creates_year_folder_syncs_document_history_and_overwrites_same_year_type(): void
    {
        $this->withoutVite();
        $disk = Storage::fake('local');
        $permitsUser = User::factory()->permitsLicenses()->create();
        $company = Company::create(['legal_name' => 'Archive Motors', 'legal_address' => 'Manila']);
        $site = Site::create([
            'company_id' => $company->id,
            'reference_code' => 'SITE-ARC-001',
            'operating_name' => 'Archive Dealer',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'status' => 'active',
        ]);

        $tz = config('compliance.sla.timezone', 'Asia/Manila');
        $currentYear = now($tz)->year;
        $pastYear = $currentYear - 2;
        $storeUrl = route('permits-licenses.documents.archives.store', $site);

        $this->actingAs($permitsUser);

        // Fresh directory page without a year still wires Alpine selectedYear + validityDate
        $directoryResponse = $this->get(route('permits-licenses.documents.index', [$company, $site]))
            ->assertOk();
        $directoryDom = new \DOMDocument;
        @$directoryDom->loadHTML($directoryResponse->getContent());
        $directoryXpath = new \DOMXPath($directoryDom);
        $this->assertSame(1.0, $directoryXpath->evaluate('count(//select[@id="archive-document-year" and @x-model="selectedYear"])'));
        $this->assertSame(1.0, $directoryXpath->evaluate('count(//input[@id="archive-validity-date" and @required and @x-model="validityDate" and @value=""])'));

        // Current & future years are rejected and render an error toast on the Directory page
        $this->from(route('permits-licenses.documents.index', [$company, $site]))
            ->post($storeUrl, [
                'document_type' => SitePermit::TYPE_BFP_FSIC,
                'document_year' => $currentYear,
                'attachment' => UploadedFile::fake()->create('fsic-current.pdf', 10, 'application/pdf'),
            ])->assertSessionHasErrors('document_year');

        $this->get(route('permits-licenses.documents.index', [$company, $site]))
            ->assertOk()
            ->assertSee("Past-year archive only accepts years before {$currentYear}.");

        $this->post($storeUrl, [
            'document_type' => SitePermit::TYPE_BFP_FSIC,
            'document_year' => $currentYear + 1,
            'attachment' => UploadedFile::fake()->create('fsic-future.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('document_year');

        // Years before 2004, missing validity_date, and missing reference_number are rejected
        $this->post($storeUrl, [
            'document_type' => SitePermit::TYPE_BFP_FSIC,
            'document_year' => 2003,
            'attachment' => UploadedFile::fake()->create('fsic-2003.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors(['document_year', 'validity_date', 'reference_number']);

        $this->assertDatabaseCount('archived_documents', 0);

        // Archive a past-year BFP FSIC from the Permits page and confirm the success toast renders
        $this->from(route('permits-licenses.sites.show', [$site, 'tab' => 'permits']))
            ->post($storeUrl, [
                'document_type' => SitePermit::TYPE_BFP_FSIC,
                'document_year' => $pastYear,
                'attachment' => UploadedFile::fake()->create('fsic-2024.pdf', 10, 'application/pdf'),
                'validity_date' => "{$pastYear}-12-31",
                'reference_number' => 'FSIC-OLD-01',
            ])->assertRedirect(route('permits-licenses.sites.show', [$site, 'tab' => 'permits']))
            ->assertSessionHas('directory_status', 'Past-year document archived.');

        $permitsPage = $this->get(route('permits-licenses.sites.show', [$site, 'tab' => 'permits']))
            ->assertOk()
            ->assertSee('Past-year document archived.')
            ->assertSee('fsic-2024.pdf')
            ->assertSee('Archived '.$pastYear)
            ->assertSee('FSIC-OLD-01')
            ->assertSee('+ Add past record');
        $permitsHtml = $permitsPage->getContent();
        $this->assertStringNotContainsString('Previous uploads for Site BIR Registration (OCN &amp; TIN)', $permitsHtml);

        $archive = ArchivedDocument::forDepartment(DocumentStorageItem::DEPARTMENT_PERMITS)->sole();
        $firstPath = $archive->file_path;
        $disk->assertExists($firstPath);
        $this->assertSame($pastYear, $archive->document_year);
        $this->assertSame('other_permits', $archive->section_key);
        $this->assertSame('FSIC-OLD-01', $archive->reference_number);
        $this->assertDatabaseCount('site_permits', 0);
        $this->assertDatabaseCount('business_permit_applications', 0);
        $this->assertDatabaseCount('corporate_documents', 0);
        $this->assertTrue(AuditLog::where('action', 'archived_document_created')->where('module', AuditLog::MODULE_PERMITS_LICENSES)->exists());

        // Year-filtered directory page defaults #archive-validity-date to Dec 31 of that year
        $yearDirectoryResponse = $this->get(route('permits-licenses.documents.index', [$company, $site, $pastYear]))
            ->assertOk();
        $yearDirectoryDom = new \DOMDocument;
        @$yearDirectoryDom->loadHTML($yearDirectoryResponse->getContent());
        $yearDirectoryXpath = new \DOMXPath($yearDirectoryDom);
        $this->assertSame(1.0, $yearDirectoryXpath->evaluate('count(//input[@id="archive-validity-date" and @required and @x-model="validityDate" and @value="'.$pastYear.'-12-31"])'));

        // Past Year folder is auto-created and renders Archived badge in Permits Directory
        $this->get(route('permits-licenses.documents.index', [$company, $site]))
            ->assertOk()
            ->assertSee((string) $pastYear);

        $directoryYearPage = $this->get(route('permits-licenses.documents.index', [$company, $site, $pastYear]))
            ->assertOk()
            ->assertSee('BFP Certificate')
            ->assertSee('Archived')
            ->assertSee('Archive past document')
            ->assertSeeInOrder([
                'id="archive-document-year"',
                '<option value="'.($currentYear - 1).'"',
                '<option value="2004"',
                'Validity Date',
                'Permit/Document Number',
                'Archive File',
            ], false);
        $this->assertStringNotContainsString('<option value="'.$currentYear.'"', $directoryYearPage->getContent());

        // Overwrite same (department, site_id, document_year, document_type)
        $this->post($storeUrl, [
            'document_type' => SitePermit::TYPE_BFP_FSIC,
            'document_year' => $pastYear,
            'attachment' => UploadedFile::fake()->create('fsic-2024-v2.pdf', 12, 'application/pdf'),
            'validity_date' => "{$pastYear}-11-30",
            'reference_number' => 'FSIC-OLD-02',
        ])->assertRedirect();

        $this->assertDatabaseCount('archived_documents', 1);
        $archive->refresh();
        $this->assertSame('fsic-2024-v2.pdf', $archive->original_file_name);
        $this->assertSame('FSIC-OLD-02', $archive->reference_number);
        $disk->assertMissing($firstPath);
        $disk->assertExists($archive->file_path);
        $this->assertTrue(AuditLog::where('action', 'archived_document_overwritten')->where('module', AuditLog::MODULE_PERMITS_LICENSES)->exists());

        // Stream inline & download
        $this->get(route('permits-licenses.documents.archives.file', $archive))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('permits-licenses.documents.archives.file', [$archive, 'download' => 1]))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=fsic-2024-v2.pdf');

        // Replace with stale revision rejected; valid revision succeeds
        $secondPath = $archive->file_path;
        $this->patch(route('permits-licenses.documents.archives.replace', $archive), [
            'confirm' => '1',
            'revision' => str_repeat('b', 64),
            'attachment' => UploadedFile::fake()->create('fsic-2024-v3.pdf', 14, 'application/pdf'),
        ])->assertSessionHasErrors('revision');
        $disk->assertExists($secondPath);

        $this->patch(route('permits-licenses.documents.archives.replace', $archive), [
            'confirm' => '1',
            'revision' => hash('sha256', $secondPath),
            'attachment' => UploadedFile::fake()->create('fsic-2024-v3.pdf', 14, 'application/pdf'),
        ])->assertRedirect();

        $archive->refresh();
        $this->assertSame('fsic-2024-v3.pdf', $archive->original_file_name);
        $disk->assertMissing($secondPath);
        $disk->assertExists($archive->file_path);

        // Delete removes record and file
        $thirdPath = $archive->file_path;
        $this->delete(route('permits-licenses.documents.archives.destroy', $archive), [
            'confirm' => '1',
            'revision' => hash('sha256', $thirdPath),
        ])->assertRedirect();

        $this->assertDatabaseMissing('archived_documents', ['id' => $archive->id]);
        $disk->assertMissing($thirdPath);
    }

    public function test_closed_dealer_blocks_archive_mutations_and_departments_are_isolated(): void
    {
        $this->withoutVite();
        $disk = Storage::fake('local');
        $permitsUser = User::factory()->permitsLicenses()->create();
        $dndUser = User::factory()->dnd()->create();
        $company = Company::create(['legal_name' => 'Isolation Corp', 'legal_address' => 'Manila']);
        $site = Site::create([
            'company_id' => $company->id,
            'reference_code' => 'SITE-ISO-001',
            'operating_name' => 'Isolation Dealer',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'status' => 'active',
        ]);
        $dealerApp = DealerApplication::create([
            'site_id' => $site->id,
            'reference_code' => 'DA-ISO-001',
            'status' => 'in_progress',
            'created_by' => $dndUser->id,
        ]);

        $pastYear = now(config('compliance.sla.timezone', 'Asia/Manila'))->year - 1;

        // DND archives a past-year lease contract
        $this->actingAs($dndUser)
            ->post(route('dnd.documents.archives.store', $site), [
                'document_type' => SitePermit::TYPE_LEASE_CONTRACT,
                'document_year' => $pastYear,
                'attachment' => UploadedFile::fake()->create('lease-2025.pdf', 10, 'application/pdf'),
                'validity_date' => "{$pastYear}-12-31",
                'reference_number' => 'LEASE-2025-01',
            ])->assertRedirect();

        $dndArchive = ArchivedDocument::forDepartment(DocumentStorageItem::DEPARTMENT_DND)->sole();
        $disk->assertExists($dndArchive->file_path);

        // Visible in DND Documents Directory
        $this->actingAs($dndUser)
            ->get(route('dnd.documents.index', [$company, $dealerApp, $pastYear]))
            ->assertOk()
            ->assertSee('Lease Contract')
            ->assertSee('Archived');

        // Permits user cannot access DND archive or see DND archive in Permits Directory
        $this->actingAs($permitsUser)
            ->get(route('dnd.documents.archives.file', $dndArchive))
            ->assertForbidden();
        $this->actingAs($permitsUser)
            ->get(route('permits-licenses.documents.archives.file', $dndArchive))
            ->assertNotFound();

        // Closed dealer blocks archive mutations
        $site->forceFill(['dealer_operational_status' => Site::DEALER_STATUS_CLOSED])->save();

        $this->actingAs($dndUser)
            ->post(route('dnd.documents.archives.store', $site), [
                'document_type' => SitePermit::TYPE_RPT_DOCUMENT,
                'document_year' => $pastYear,
                'attachment' => UploadedFile::fake()->create('rpt-2025.pdf', 10, 'application/pdf'),
            ])->assertForbidden();

        $this->actingAs($dndUser)
            ->delete(route('dnd.documents.archives.destroy', $dndArchive), [
                'confirm' => '1',
                'revision' => $dndArchive->revision(),
            ])->assertForbidden();

        $this->actingAs($permitsUser)
            ->post(route('permits-licenses.documents.archives.store', $site), [
                'document_type' => SitePermit::TYPE_BFP_FSIC,
                'document_year' => $pastYear,
                'attachment' => UploadedFile::fake()->create('bfp-2025.pdf', 10, 'application/pdf'),
            ])->assertForbidden();
    }
}
