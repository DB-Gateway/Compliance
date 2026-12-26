<?php

namespace Tests\Feature\DocumentDirectory;

use App\Models\ArchivedDocument;
use App\Models\Company;
use App\Models\DndStorageItem;
use App\Models\DocumentStorageItem;
use App\Models\Site;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StorageAndArchiveSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_dnd_storage_items_defaults_department_to_dnd_and_enforces_department_scoped_uniqueness(): void
    {
        $user = User::factory()->dnd()->create();

        $dndItem = DndStorageItem::create([
            'scope' => 'company:1',
            'parent_id' => 0,
            'kind' => 'folder',
            'title' => 'Notes',
            'name_key' => 'notes',
            'created_by' => $user->id,
        ]);

        $this->assertSame('dnd', $dndItem->fresh()->department);

        $permitsItem = DocumentStorageItem::create([
            'department' => DocumentStorageItem::DEPARTMENT_PERMITS,
            'scope' => 'company:1',
            'parent_id' => 0,
            'kind' => 'folder',
            'title' => 'Notes',
            'name_key' => 'notes',
            'created_by' => $user->id,
        ]);

        $this->assertSame(DocumentStorageItem::DEPARTMENT_PERMITS, $permitsItem->department);

        $this->expectException(QueryException::class);

        DocumentStorageItem::create([
            'department' => DocumentStorageItem::DEPARTMENT_PERMITS,
            'scope' => 'company:1',
            'parent_id' => 0,
            'kind' => 'folder',
            'title' => 'Notes',
            'name_key' => 'notes',
            'created_by' => $user->id,
        ]);
    }

    public function test_dnd_storage_item_global_scope_isolates_dnd_rows_and_document_storage_helpers_work(): void
    {
        $user = User::factory()->dnd()->create();
        $company = Company::create(['legal_name' => 'Alpha Corp', 'legal_address' => 'Manila']);
        $site = Site::create([
            'company_id' => $company->id,
            'reference_code' => 'SITE-2026-001',
            'operating_name' => 'Alpha Site',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
        ]);

        $dndFolder = DndStorageItem::create([
            'scope' => DocumentStorageItem::siteLocation($site, '2025'),
            'parent_id' => 0,
            'kind' => 'folder',
            'title' => 'DND Folder',
            'name_key' => 'dnd folder',
            'created_by' => $user->id,
        ]);

        $permitsFolder = DocumentStorageItem::create([
            'department' => DocumentStorageItem::DEPARTMENT_PERMITS,
            'scope' => DocumentStorageItem::siteLocation($site, '2025'),
            'parent_id' => 0,
            'kind' => 'folder',
            'title' => 'Permits Folder',
            'name_key' => 'permits folder',
            'created_by' => $user->id,
        ]);

        $this->assertSame('site:'.$site->id, DocumentStorageItem::siteLocation($site));
        $this->assertSame('site:'.$site->id.':year:2025', DocumentStorageItem::siteLocation($site, '2025'));

        $this->assertSame([$dndFolder->id], DndStorageItem::pluck('id')->all());
        $this->assertNull(DndStorageItem::find($permitsFolder->id));

        $this->assertSame(
            [$permitsFolder->id],
            DocumentStorageItem::forDepartment(DocumentStorageItem::DEPARTMENT_PERMITS)->pluck('id')->all()
        );

        $found = DocumentStorageItem::folder(
            DocumentStorageItem::DEPARTMENT_PERMITS,
            DocumentStorageItem::siteLocation($site, '2025'),
            $permitsFolder->id
        );
        $this->assertSame($permitsFolder->id, $found->id);
    }

    public function test_archived_document_uniqueness_and_helpers(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $company = Company::create(['legal_name' => 'Beta Corp', 'legal_address' => 'Pasig']);
        $site = Site::create([
            'company_id' => $company->id,
            'reference_code' => 'SITE-2026-002',
            'operating_name' => 'Beta Site',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
        ]);

        $doc = ArchivedDocument::create([
            'department' => DocumentStorageItem::DEPARTMENT_PERMITS,
            'company_id' => $company->id,
            'site_id' => $site->id,
            'document_year' => 2024,
            'section_key' => 'business_permit',
            'document_type' => 'mayors_permit',
            'title' => "Mayor's Permit",
            'reference_number' => 'MP-2024-001',
            'validity_date' => '2024-12-31',
            'file_path' => 'permits-archives/site-1/2024/mayors_permit.pdf',
            'original_file_name' => 'mayors-permit-2024.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 2048,
            'file_sha256' => hash('sha256', 'sample'),
            'uploaded_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $differentYear = ArchivedDocument::create([
            'department' => DocumentStorageItem::DEPARTMENT_PERMITS,
            'company_id' => $company->id,
            'site_id' => $site->id,
            'document_year' => 2023,
            'section_key' => 'business_permit',
            'document_type' => 'mayors_permit',
            'title' => "Mayor's Permit",
            'file_path' => 'permits-archives/site-1/2023/mayors_permit.pdf',
            'original_file_name' => 'mayors-permit-2023.pdf',
            'uploaded_by' => $user->id,
        ]);

        $differentDept = ArchivedDocument::create([
            'department' => DocumentStorageItem::DEPARTMENT_DND,
            'company_id' => $company->id,
            'site_id' => $site->id,
            'document_year' => 2024,
            'section_key' => 'business_permit',
            'document_type' => 'mayors_permit',
            'title' => "Mayor's Permit",
            'file_path' => 'dnd-archives/site-1/2024/mayors_permit.pdf',
            'original_file_name' => 'mayors-permit-2024.pdf',
            'uploaded_by' => $user->id,
        ]);

        $this->assertNotNull($differentYear->id);
        $this->assertNotNull($differentDept->id);
        $this->assertSame(
            [$doc->id, $differentYear->id],
            ArchivedDocument::forDepartment(DocumentStorageItem::DEPARTMENT_PERMITS)->forSite($site->id)->orderBy('id')->pluck('id')->all()
        );

        $this->assertSame(hash('sha256', $doc->file_path), $doc->revision());
        $this->assertFalse($doc->isExpired(CarbonImmutable::parse('2024-12-31', 'Asia/Manila')));
        $this->assertTrue($doc->isExpired(CarbonImmutable::parse('2025-01-01', 'Asia/Manila')));
        $this->assertFalse($differentYear->isExpired(CarbonImmutable::parse('2025-01-01', 'Asia/Manila')));

        $properties = $doc->properties('/replace/1');
        $this->assertSame('2,048 bytes', $properties['size']);
        $this->assertSame('/replace/1', $properties['replaceUrl']);
        $this->assertSame($doc->revision(), $properties['revision']);

        $file = $doc->directoryFile('/preview/1', '/download/1', '/replace/1', '/delete/1');
        $this->assertTrue($file['archived']);
        $this->assertSame('archive-'.$doc->id, $file['id']);
        $this->assertSame(2024, $file['document_year']);
        $this->assertSame('MP-2024-001', $file['reference_number']);
        $this->assertSame('2024-12-31', $file['expiry_date']);
        $this->assertSame('/preview/1', $file['preview_url']);
        $this->assertSame('/download/1', $file['download_url']);
        $this->assertSame('/replace/1', $file['replace_url']);
        $this->assertSame('/delete/1', $file['delete_url']);
        $this->assertTrue($file['available']);

        $this->expectException(QueryException::class);

        ArchivedDocument::create([
            'department' => DocumentStorageItem::DEPARTMENT_PERMITS,
            'company_id' => $company->id,
            'site_id' => $site->id,
            'document_year' => 2024,
            'section_key' => 'business_permit',
            'document_type' => 'mayors_permit',
            'title' => "Mayor's Permit Duplicate",
            'file_path' => 'permits-archives/site-1/2024/mayors_permit_dup.pdf',
            'original_file_name' => 'mayors-permit-dup.pdf',
            'uploaded_by' => $user->id,
        ]);
    }

    public function test_migration_down_and_up_round_trip_cleanly(): void
    {
        $migration = require database_path('migrations/2026_12_26_000001_add_department_to_storage_and_create_archived_documents_table.php');

        $this->assertTrue(Schema::hasTable('archived_documents'));
        $this->assertTrue(Schema::hasColumn('dnd_storage_items', 'department'));

        $migration->down();

        $this->assertFalse(Schema::hasTable('archived_documents'));
        $this->assertFalse(Schema::hasColumn('dnd_storage_items', 'department'));

        $migration->up();

        $this->assertTrue(Schema::hasTable('archived_documents'));
        $this->assertTrue(Schema::hasColumn('dnd_storage_items', 'department'));
    }
}
