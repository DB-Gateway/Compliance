<?php

namespace Tests\Feature\PermitsLicenses;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\DndStorageItem;
use App\Models\DocumentStorageItem;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentsDirectoryStorageTest extends TestCase
{
    use RefreshDatabase;

    public function test_permits_storage_crud_at_dealer_year_and_company_levels_with_audit_and_revision_checks(): void
    {
        $this->withoutVite();
        $disk = Storage::fake('local');
        $permitsUser = User::factory()->permitsLicenses()->create();
        $company = Company::create(['legal_name' => 'Storage Motors', 'legal_address' => 'Manila']);
        $site = Site::create([
            'company_id' => $company->id,
            'reference_code' => 'SITE-STG-001',
            'operating_name' => 'Storage Dealer',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'status' => 'active',
        ]);
        $year = $site->created_at->timezone('Asia/Manila')->format('Y');
        $yearUrl = route('permits-licenses.documents.index', [$company, $site, $year]);
        $storeUrl = route('permits-licenses.documents.storage.store', [$company, $site]);

        $this->actingAs($permitsUser);

        // Invalid year rejected
        $this->post($storeUrl, ['year' => '1900', 'kind' => 'folder', 'title' => 'Invalid'])
            ->assertNotFound();

        // Create folder in year
        $this->post($storeUrl, ['year' => $year, 'kind' => 'folder', 'title' => 'LGU Notes'])
            ->assertRedirect($yearUrl);

        $folder = DocumentStorageItem::forDepartment(DocumentStorageItem::DEPARTMENT_PERMITS)->sole();
        $this->assertSame(DocumentStorageItem::siteLocation($site, $year), $folder->scope);

        // Upload file inside nested folder
        $nestedUrl = $yearUrl.'?storage='.$folder->id;
        $this->post($storeUrl, [
            'year' => $year,
            'storage' => $folder->id,
            'kind' => 'upload',
            'attachment' => UploadedFile::fake()->create('memo.pdf', 5, 'application/pdf'),
        ])->assertRedirect($nestedUrl);

        $file = DocumentStorageItem::forDepartment(DocumentStorageItem::DEPARTMENT_PERMITS)
            ->where('kind', 'upload')
            ->sole();
        $this->assertStringStartsWith('permits-storage/', $file->path);
        $disk->assertExists($file->path);

        // Preview and download work with Cache-Control: private, no-store
        $this->get(route('permits-licenses.documents.storage.file', $file))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('permits-licenses.documents.storage.file', [$file, 'download' => 1]))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=memo.pdf');

        // Rename preserves original filename
        $this->patch(route('permits-licenses.documents.storage.rename', $file), ['title' => 'Final Memo'])
            ->assertRedirect();
        $file->refresh();
        $this->assertSame('Final Memo', $file->title);
        $this->assertSame('memo.pdf', $file->filename);

        // Duplicate sibling name rejected
        $this->post($storeUrl, [
            'year' => $year,
            'storage' => $folder->id,
            'kind' => 'folder',
            'title' => 'final memo',
        ])->assertSessionHasErrors('title');

        // Replace with stale revision rejected; valid revision succeeds and deletes old file
        $oldPath = $file->path;
        $this->patch(route('permits-licenses.documents.storage.replace', $file), [
            'confirm' => 1,
            'revision' => str_repeat('0', 64),
            'attachment' => UploadedFile::fake()->create('v2.pdf', 5, 'application/pdf'),
        ])->assertSessionHasErrors('attachment');
        $disk->assertExists($oldPath);

        $this->patch(route('permits-licenses.documents.storage.replace', $file), [
            'confirm' => 1,
            'revision' => hash('sha256', $oldPath),
            'attachment' => UploadedFile::fake()->create('v2.pdf', 5, 'application/pdf'),
        ])->assertRedirect();
        $disk->assertMissing($oldPath);
        $file->refresh();
        $this->assertSame('v2.pdf', $file->filename);
        $disk->assertExists($file->path);

        // Cannot delete nonempty folder
        $this->delete(route('permits-licenses.documents.storage.destroy', $folder), ['confirm' => 1])
            ->assertSessionHasErrors('folder');

        // Delete file then empty folder
        $newPath = $file->path;
        $this->delete(route('permits-licenses.documents.storage.destroy', $file), [
            'confirm' => 1,
            'revision' => hash('sha256', $newPath),
        ])->assertRedirect();
        $disk->assertMissing($newPath);

        $this->delete(route('permits-licenses.documents.storage.destroy', $folder), ['confirm' => 1])
            ->assertRedirect();
        $this->assertSame(0, DocumentStorageItem::forDepartment(DocumentStorageItem::DEPARTMENT_PERMITS)->count());

        // Audit logs recorded under Permits & Licenses module
        $actions = AuditLog::where('module', AuditLog::MODULE_PERMITS_LICENSES)->pluck('action')->all();
        $this->assertContains('permits_storage_created', $actions);
        $this->assertContains('permits_storage_renamed', $actions);
        $this->assertContains('permits_storage_replaced', $actions);
        $this->assertContains('permits_storage_deleted', $actions);
    }

    public function test_department_isolation_between_dnd_and_permits_storage(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $permitsUser = User::factory()->permitsLicenses()->create();
        $dndUser = User::factory()->dnd()->create();
        $company = Company::create(['legal_name' => 'Shared Co', 'legal_address' => 'Manila']);
        $site = Site::create([
            'company_id' => $company->id,
            'reference_code' => 'SITE-ISO-001',
            'operating_name' => 'Iso Dealer',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'status' => 'active',
        ]);

        // DND creates a folder in company scope
        $this->actingAs($dndUser)->post(route('dnd.storage.store', $company), [
            'kind' => 'folder',
            'title' => 'DND Secret Folder',
        ])->assertRedirect();
        $dndItem = DndStorageItem::sole();

        // Permits creates a folder with the SAME name in the same company scope
        $this->actingAs($permitsUser)->post(route('permits-licenses.documents.storage.store', $company), [
            'kind' => 'folder',
            'title' => 'DND Secret Folder',
        ])->assertRedirect();
        $permitsItem = DocumentStorageItem::forDepartment(DocumentStorageItem::DEPARTMENT_PERMITS)->sole();

        // Permits cannot see or mutate DND's item
        $this->actingAs($permitsUser)
            ->patch(route('permits-licenses.documents.storage.rename', $dndItem->id), ['title' => 'Hijacked'])
            ->assertNotFound();
        $this->delete(route('permits-licenses.documents.storage.destroy', $dndItem->id), ['confirm' => 1])
            ->assertNotFound();
        $this->get(route('permits-licenses.documents.storage.file', $dndItem->id))
            ->assertNotFound();

        // DND cannot see or mutate Permits' item
        $this->actingAs($dndUser)
            ->patch(route('dnd.storage.rename', $permitsItem->id), ['title' => 'Hijacked'])
            ->assertNotFound();
        $this->delete(route('dnd.storage.destroy', $permitsItem->id), ['confirm' => 1])
            ->assertNotFound();

        // Unauthorized roles get 403 on Permits storage
        $this->actingAs($dndUser)
            ->post(route('permits-licenses.documents.storage.store', $company), ['kind' => 'folder', 'title' => 'No'])
            ->assertForbidden();
        $this->actingAs(User::factory()->bir()->create())
            ->post(route('permits-licenses.documents.storage.store', $company), ['kind' => 'folder', 'title' => 'No'])
            ->assertForbidden();
    }

    public function test_closed_dealer_displays_storage_read_only_and_blocks_mutations(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $permitsUser = User::factory()->permitsLicenses()->create();
        $company = Company::create(['legal_name' => 'Closed Co', 'legal_address' => 'Manila']);
        $site = Site::create([
            'company_id' => $company->id,
            'reference_code' => 'SITE-CLS-001',
            'operating_name' => 'Closed Dealer',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
        ]);

        $this->actingAs($permitsUser)->post(route('permits-licenses.documents.storage.store', [$company, $site]), [
            'kind' => 'folder',
            'title' => 'Existing Folder',
        ])->assertRedirect();
        $folder = DocumentStorageItem::forDepartment(DocumentStorageItem::DEPARTMENT_PERMITS)->sole();

        $site->forceFill(['dealer_operational_status' => Site::DEALER_STATUS_CLOSED])->save();

        // Read-only view shows existing folder but hides create menu
        $this->get(route('permits-licenses.documents.index', [$company, $site]))
            ->assertOk()
            ->assertSee('Existing Folder')
            ->assertDontSee('id="directory-create-menu"', false);

        // Mutations return 403
        $this->post(route('permits-licenses.documents.storage.store', [$company, $site]), [
            'kind' => 'folder',
            'title' => 'Blocked',
        ])->assertForbidden();
        $this->patch(route('permits-licenses.documents.storage.rename', $folder->id), ['title' => 'Blocked'])
            ->assertForbidden();
        $this->delete(route('permits-licenses.documents.storage.destroy', $folder->id), ['confirm' => 1])
            ->assertForbidden();
    }
}
