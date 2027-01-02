<?php

namespace Tests\Feature;

use App\Models\ArchivedDocument;
use App\Models\AuditLog;
use App\Models\BusinessPermitApplication;
use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\DocumentStorageItem;
use App\Models\LtoAccreditation;
use App\Models\LtoDraftItem;
use App\Models\LtoInventoryTask;
use App\Models\Site;
use App\Models\User;
use App\Services\DatabaseResetService;
use App\Services\PermitsLicenses\CompanyDocumentDirectory as PermitsCompanyDocumentDirectory;
use App\Services\SalesSupport\SalesSupportDocumentDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SalesSupportDocumentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_documents_directory_requires_sales_support_or_admin_role_feature_and_active_account(): void
    {
        $this->withoutVite();
        $company = Company::create(['legal_name' => 'Gateway Test Company', 'legal_address' => 'Manila']);
        $directory = route('sales-support.documents.index');
        $companyFolder = route('sales-support.documents.index', [$company]);
        $role = ['system_role' => User::ROLE_SALES_SUPPORT];

        $this->get($directory)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->inactive()->create($role))->get($directory)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->mustChangePassword()->create($role))->get($directory)->assertRedirect(route('password.change.show'));

        foreach ([
            User::factory()->dnd()->create(),
            User::factory()->permitsLicenses()->create(),
            User::factory()->bir()->create(),
            User::factory()->inventory()->create(),
        ] as $denied) {
            $this->actingAs($denied)->get($directory)->assertForbidden();
            $this->actingAs($denied)->get($companyFolder)->assertForbidden();
        }

        $salesSupport = User::factory()->create($role);
        $this->actingAs($salesSupport)->get(route('dashboard'))->assertOk()
            ->assertSee($directory)
            ->assertSee('Documents Directory');
        $this->actingAs($salesSupport)->get($directory)->assertOk()->assertSee('Documents Directory');
        $this->actingAs($salesSupport)->get($companyFolder)->assertOk();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get($directory)->assertOk()
            ->assertSeeInOrder(['Documents Directory', 'Sales Support'], false);

        config(['compliance.features.sales_support' => false]);
        $this->actingAs($salesSupport)->get($directory)->assertNotFound();
        $this->actingAs($admin)->get($directory)->assertNotFound();
    }

    public function test_visible_dealerships_sync_with_lto_application_and_renewal_and_expose_department_wide_files(): void
    {
        $this->withoutVite();
        Storage::fake('local');

        $company = Company::create(['legal_name' => 'Gateway Motors Corp.', 'legal_address' => 'Cebu City']);
        $salesA = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $salesB = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $admin = User::factory()->admin()->create();

        // 1. Pre-NOA DND dealer -> must NOT appear
        $preNoaSite = $this->site($company, 'Pre NOA Dealer', Site::ORIGIN_DND_PROPOSAL);
        DealerApplication::create([
            'site_id' => $preNoaSite->id,
            'reference_code' => $preNoaSite->reference_code,
            'noa_status' => 'pending',
        ]);

        // 2. Eligible post-NOA + approved BP DND dealer -> MUST appear
        $eligibleSite = $this->site($company, 'Eligible LTO Dealer', Site::ORIGIN_DND_PROPOSAL);
        $eligibleDealer = $this->makeEligibleDealer($eligibleSite);

        // 3. Standalone existing operating site with prior accreditation -> MUST appear
        $standaloneSite = $this->site($company, 'Existing Operating Dealer', Site::ORIGIN_EXISTING_OPERATING);
        LtoAccreditation::create([
            'site_id' => $standaloneSite->id,
            'accreditation_number' => 'LTO-PRE-001',
            'expires_on' => '2026-12-31',
        ]);

        // 4. Legacy standalone draft (no Site record) -> must NOT appear in directory
        $this->draftFile($salesA, LtoDraftItem::REFERENCE, 'invoice', 'legacy-standalone.pdf');

        // User A uploads files for Eligible Dealer; User B & Admin must see them department-wide
        $certDraft = $this->draftFile(
            $salesA,
            $eligibleDealer->reference_code,
            LtoDraftItem::ACCREDITATION_KEY,
            'new-lto-cert.pdf',
            ['accreditation-number' => 'LTO-2026-100', 'validity-date' => '2026-12-31'],
            '2026-03-10T10:00:00+08:00',
        );
        $invoiceDraft = $this->draftFile(
            $salesA,
            $eligibleDealer->reference_code,
            'invoice',
            'blank-invoice.pdf',
            [],
            '2026-03-08T10:00:00+08:00',
        );
        $photoDraft = $this->draftFile(
            $salesA,
            $eligibleDealer->reference_code,
            'showroom',
            'showroom-angle-1.jpg',
            [],
            '2026-03-09T10:00:00+08:00',
            mimeContent: "\xFF\xD8\xFF\xE0JPEG",
        );

        // Root lists Eligible Dealer and Existing Operating Dealer, hides Pre NOA Dealer
        $this->actingAs($salesB)->get(route('sales-support.documents.index'))->assertOk()
            ->assertSee('Eligible LTO Dealer')
            ->assertSee('Existing Operating Dealer')
            ->assertDontSee('Pre NOA Dealer')
            ->assertDontSee('legacy-standalone.pdf');

        // Pre-NOA dealer URL returns 404
        $this->actingAs($salesB)->get(route('sales-support.documents.index', [$company, $preNoaSite]))->assertNotFound();

        // Pre-existing operating dealer shows Renewed LTO Accreditation
        $this->actingAs($salesB)->get(route('sales-support.documents.index', [$company, $standaloneSite, '2026']))->assertOk()
            ->assertSee('Renewed LTO Accreditation')
            ->assertSee('Documents &amp; IDs', false);

        // Department-wide streaming works for another Sales Support user AND System Admin
        $draftUrl = route('sales-support.documents.files.draft', [$eligibleSite, $certDraft, 0]);
        $this->actingAs($salesB)->get($draftUrl)->assertOk()->assertDownload('new-lto-cert.pdf');
        $this->actingAs($admin)->get($draftUrl.'?preview=1')->assertOk()
            ->assertHeader('Content-Security-Policy', 'sandbox');

        // Photos are separated into permanent Photos folder, NOT inside 2026 year folder
        $this->actingAs($salesB)->get(route('sales-support.documents.index', [$company, $eligibleSite]))->assertOk()
            ->assertSee('2026')
            ->assertSee('Current')
            ->assertDontSee('ui-badge-resolved', false)
            ->assertSee('Photos')
            ->assertSee('1 photo');

        $this->actingAs($salesB)->get(route('sales-support.documents.index', [$company, $eligibleSite, '2026']))->assertOk()
            ->assertSee('New LTO Accreditation')
            ->assertSee('Documents &amp; IDs', false)
            ->assertSee('new-lto-cert.pdf')
            ->assertSee('blank-invoice.pdf')
            ->assertDontSee('showroom-angle-1.jpg');

        $this->actingAs($salesB)->get(route('sales-support.documents.index', [$company, $eligibleSite, 'photos']))->assertOk()
            ->assertSee('Photos')
            ->assertSee('showroom-angle-1.jpg')
            ->assertDontSee('new-lto-cert.pdf');

        $photoUrl = route('sales-support.documents.files.draft', [$eligibleSite, $photoDraft, 0]);
        $this->actingAs($salesB)->get($photoUrl)->assertOk()->assertDownload('showroom-angle-1.jpg');
    }

    public function test_renewal_lifecycle_pending_to_active_and_archives_new_application_year_as_readonly(): void
    {
        $this->withoutVite();
        Storage::fake('local');

        $company = Company::create(['legal_name' => 'Gateway Mobility Inc.', 'legal_address' => 'Makati']);
        $user = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $site = $this->site($company, 'Gateway Cebu North', Site::ORIGIN_DND_PROPOSAL);
        $dealer = $this->makeEligibleDealer($site);

        // 2026 New Application completed
        $newAppCert = $this->draftFile(
            $user,
            $dealer->reference_code,
            LtoDraftItem::ACCREDITATION_KEY,
            'app-cert-2026.pdf',
            ['accreditation-number' => 'LTO-2026-009', 'validity-date' => '2026-12-31'],
            '2026-02-15T09:00:00+08:00',
        );
        $newAppSec = $this->draftFile(
            $user,
            $dealer->reference_code,
            'secretary_certificate',
            'sec-cert-2026.pdf',
            [],
            '2026-02-10T09:00:00+08:00',
        );
        $photoDraft = $this->draftFile(
            $user,
            $dealer->reference_code,
            'facade',
            'facade-2026.jpg',
            [],
            '2026-02-10T09:00:00+08:00',
            mimeContent: "\xFF\xD8\xFF\xE0JPEG",
        );
        $this->businessPermit($site, 2026, 'ctc-2026.pdf', 'receipt-2026.pdf');

        $accreditation = LtoAccreditation::create([
            'site_id' => $site->id,
            'accreditation_number' => 'LTO-2026-009',
            'expires_on' => '2026-12-31',
            'completed_renewal_cycle' => 0,
        ]);

        // Stage 1: Start Renewal for 2027 (Pending — certificate not yet saved)
        $renewalRef = LtoDraftItem::renewalReference($site->reference_code);
        $this->draftFile(
            $user,
            $renewalRef,
            'renewal-signed-form',
            'signed-renewal-2027.pdf',
            [],
            '2026-11-20T10:00:00+08:00',
            cycle: 1,
        );
        $inventoryPath = "compliance-evidence/lto-inventory/{$accreditation->id}/cycle-1.pdf";
        Storage::disk('local')->put($inventoryPath, '%PDF-1.4 unsold units');
        $inventoryTask = LtoInventoryTask::create([
            'lto_accreditation_id' => $accreditation->id,
            'renewal_cycle' => 1,
            'requested_by' => $user->id,
            'requested_at' => now(),
            'completed_at' => now(),
            'signed_path' => $inventoryPath,
            'signed_name' => 'unsold-units-2027.pdf',
            'version' => 1,
        ]);

        // Dealer page shows 2027 as Pending and 2026 STILL Current, plus permanent Photos
        $this->actingAs($user)->get(route('sales-support.documents.index', [$company, $site]))->assertOk()
            ->assertSeeInOrder(['2027', 'Pending', '2026', 'Current', 'Photos'], false);

        // Inside 2027 (Pending): Renewed LTO Accreditation + Documents & IDs (renewal form + unsold units)
        $this->actingAs($user)->get(route('sales-support.documents.index', [$company, $site, '2027']))->assertOk()
            ->assertSee('Renewed LTO Accreditation')
            ->assertSee('Pending')
            ->assertSee('signed-renewal-2027.pdf')
            ->assertSee('unsold-units-2027.pdf')
            ->assertDontSee('sec-cert-2026.pdf');

        // Inventory PDF streams cleanly via directory endpoint
        $this->actingAs($user)->get(route('sales-support.documents.files.inventory', [$site, $inventoryTask]))
            ->assertOk()
            ->assertDownload('unsold-units-2027.pdf');

        // Stage 2: Complete Renewal for 2027 (save renewed cert + snapshot + completed_renewal_cycle = 1)
        $snapCtc = 'compliance-evidence/lto-renewals/snap-ctc-2027.pdf';
        $snapReceipt = 'compliance-evidence/lto-renewals/snap-receipt-2027.pdf';
        Storage::disk('local')->put($snapCtc, '%PDF-1.4 snap ctc');
        Storage::disk('local')->put($snapReceipt, '%PDF-1.4 snap receipt');

        $renewedCert = $this->draftFile(
            $user,
            $renewalRef,
            LtoDraftItem::ACCREDITATION_KEY,
            'renewed-cert-2027.pdf',
            [
                'accreditation-number' => 'LTO-2026-009',
                'prior-expiry-date' => '2026-12-31',
                'validity-date' => '2027-12-31',
            ],
            '2026-12-01T10:00:00+08:00',
            cycle: 1,
            permitEvidence: [
                'ctc' => ['path' => $snapCtc, 'name' => 'bp-ctc-2027.pdf'],
                'receipt' => ['path' => $snapReceipt, 'name' => 'bp-receipt-2027.pdf'],
            ],
        );
        $accreditation->update(['expires_on' => '2027-12-31', 'completed_renewal_cycle' => 1]);

        // Dealer page now shows 2027 as Current and 2026 as Archived
        $this->actingAs($user)->get(route('sales-support.documents.index', [$company, $site]))->assertOk()
            ->assertSeeInOrder(['2027', 'Current', '2026', 'Archived', 'Photos'], false);

        // Inside 2027 (Current): shows renewed cert + snapshotted business permit + renewal docs
        $this->actingAs($user)->get(route('sales-support.documents.index', [$company, $site, '2027']))->assertOk()
            ->assertSee('Renewed LTO Accreditation')
            ->assertSee('Current')
            ->assertSee('renewed-cert-2027.pdf')
            ->assertSee('bp-ctc-2027.pdf')
            ->assertSee('bp-receipt-2027.pdf')
            ->assertSee('unsold-units-2027.pdf');

        // Snapshot permit file streams cleanly
        $this->actingAs($user)->get(route('sales-support.documents.files.permit-snapshot', [$site, $renewedCert, 'ctc']))
            ->assertOk()
            ->assertDownload('bp-ctc-2027.pdf');

        // Inside 2026 (Archived): all original files preserved untouched, read-only (no Create button)
        $this->actingAs($user)->get(route('sales-support.documents.index', [$company, $site, '2026']))->assertOk()
            ->assertSee('New LTO Accreditation')
            ->assertSee('Archived')
            ->assertSee('app-cert-2026.pdf')
            ->assertSee('sec-cert-2026.pdf')
            ->assertSee('ctc-2026.pdf')
            ->assertSee('receipt-2026.pdf')
            ->assertDontSee('popovertarget="directory-create-menu"', false);

        // Attempting to replace or delete an archived 2026 workflow file is rejected
        $secRevision = hash('sha256', $newAppSec->files[0]['path']);
        $this->actingAs($user)->patch(route('sales-support.documents.evidence.replace', [$site, $newAppSec, 0]), [
            'confirm' => '1',
            'revision' => $secRevision,
            'attachment' => UploadedFile::fake()->create('hacked.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('confirm');

        $this->actingAs($user)->delete(route('sales-support.documents.evidence.destroy', [$site, $newAppSec, 0]), [
            'confirm' => '1',
            'revision' => $secRevision,
        ])->assertSessionHasErrors('confirm');

        // Attempting to create custom storage inside archived 2026 year is forbidden
        $this->actingAs($user)->post(route('sales-support.documents.storage.store', [$company, $site]), [
            'kind' => 'folder',
            'title' => 'Blocked Folder',
            'year' => '2026',
        ])->assertForbidden();

        // Meanwhile, permanent Photos folder remains active and editable after renewal!
        $photoRevision = hash('sha256', $photoDraft->files[0]['path']);
        $this->actingAs($user)->patch(route('sales-support.documents.evidence.replace', [$site, $photoDraft, 0]), [
            'confirm' => '1',
            'revision' => $photoRevision,
            'attachment' => UploadedFile::fake()->image('facade-updated.jpg'),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('facade-updated.jpg', $photoDraft->fresh()->files[0]['name']);

        // Original 2026 cert & sec cert still intact on disk and DB
        $this->assertSame('app-cert-2026.pdf', $newAppCert->fresh()->files[0]['name']);
        $this->assertSame('sec-cert-2026.pdf', $newAppSec->fresh()->files[0]['name']);

        // Closed dealer locks even the Active year and Photos folder as read-only
        $site->forceFill(['dealer_operational_status' => Site::DEALER_STATUS_CLOSED])->save();
        $this->actingAs($user)->get(route('sales-support.documents.index', [$company, $site, '2027']))->assertOk()
            ->assertDontSee('popovertarget="directory-create-menu"', false);
        $this->actingAs($user)->get(route('sales-support.documents.index', [$company, $site, 'photos']))->assertOk()
            ->assertDontSee('popovertarget="directory-create-menu"', false);
        $this->actingAs($user)->patch(route('sales-support.documents.evidence.replace', [$site, $photoDraft, 0]), [
            'confirm' => '1',
            'revision' => hash('sha256', $photoDraft->fresh()->files[0]['path']),
            'attachment' => UploadedFile::fake()->image('blocked-closed.jpg'),
        ])->assertForbidden();
    }

    public function test_root_grouping_and_search_work_across_company_region_status_hub_and_class(): void
    {
        $this->withoutVite();
        Storage::fake('local');

        $company = Company::create(['legal_name' => 'Gateway Grouping Corp.', 'legal_address' => 'Cebu']);
        $user = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $site = $company->sites()->create([
            'reference_code' => Site::nextReferenceCode(),
            'operating_name' => 'Gateway Visayas Hub',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'status' => 'active',
            'region' => 'Visayas',
            'facility_hub' => 'Cebu Hub',
            'facility_classification' => Site::CLASSIFICATIONS['3S'],
        ]);
        LtoAccreditation::create([
            'site_id' => $site->id,
            'accreditation_number' => 'LTO-GRP-001',
            'expires_on' => '2026-12-31',
        ]);

        foreach (['company', 'region', 'status', 'hub', 'class'] as $group) {
            $this->actingAs($user)
                ->get(route('sales-support.documents.index', ['group' => $group]))
                ->assertOk()
                ->assertSee('Documents Directory');
        }

        $this->actingAs($user)
            ->get(route('sales-support.documents.index', ['group' => 'region', 'folder' => 'Visayas']))
            ->assertOk()
            ->assertSee('Gateway Visayas Hub');

        $this->actingAs($user)
            ->get(route('sales-support.documents.index', ['search' => 'Visayas']))
            ->assertOk()
            ->assertSee('Gateway Visayas Hub');
    }

    public function test_sales_support_custom_storage_evidence_mutations_past_archive_and_reset_isolation(): void
    {
        $this->withoutVite();
        Storage::fake('local');

        $company = Company::create(['legal_name' => 'Gateway Storage Corp.', 'legal_address' => 'Cebu']);
        $user = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $admin = User::factory()->admin()->create();
        $site = $this->site($company, 'Gateway South', Site::ORIGIN_DND_PROPOSAL);
        $dealer = $this->makeEligibleDealer($site);

        $invoiceDraft = $this->draftFile($user, $dealer->reference_code, 'invoice', 'invoice-v1.pdf', [], '2026-04-01T10:00:00+08:00');
        $certDraft = $this->draftFile(
            $user,
            $dealer->reference_code,
            LtoDraftItem::ACCREDITATION_KEY,
            'cert-v1.pdf',
            ['accreditation-number' => 'LTO-2026-888', 'validity-date' => '2026-12-31'],
            '2026-04-02T10:00:00+08:00',
        );
        LtoAccreditation::create(['site_id' => $site->id, 'accreditation_number' => 'LTO-2026-888', 'expires_on' => '2026-12-31']);

        // 1. Custom storage isolated from DND and Permits
        $dndStoragePath = 'dnd-storage/keep-dnd.pdf';
        $permitsStoragePath = 'permits-storage/keep-permits.pdf';
        Storage::disk('local')->put($dndStoragePath, 'dnd');
        Storage::disk('local')->put($permitsStoragePath, 'permits');
        $dndItem = DocumentStorageItem::create([
            'department' => DocumentStorageItem::DEPARTMENT_DND,
            'scope' => 'company:'.$company->id,
            'parent_id' => 0,
            'kind' => 'upload',
            'title' => 'DND File',
            'name_key' => 'dnd file',
            'path' => $dndStoragePath,
            'filename' => 'keep-dnd.pdf',
            'mime' => 'application/pdf',
            'created_by' => $admin->id,
        ]);
        $permitsItem = DocumentStorageItem::create([
            'department' => DocumentStorageItem::DEPARTMENT_PERMITS,
            'scope' => 'site:'.$site->id,
            'parent_id' => 0,
            'kind' => 'upload',
            'title' => 'Permits File',
            'name_key' => 'permits file',
            'path' => $permitsStoragePath,
            'filename' => 'keep-permits.pdf',
            'mime' => 'application/pdf',
            'created_by' => $admin->id,
        ]);

        // Create Sales Support folder + upload inside 2026 year
        $this->actingAs($user)->post(route('sales-support.documents.storage.store', [$company, $site]), [
            'kind' => 'folder',
            'title' => 'Extra LTO Notes',
            'year' => '2026',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $folder = DocumentStorageItem::forDepartment(DocumentStorageItem::DEPARTMENT_SALES_SUPPORT)
            ->where('kind', 'folder')->firstOrFail();

        $this->actingAs($user)->post(route('sales-support.documents.storage.store', [$company, $site]), [
            'kind' => 'upload',
            'year' => '2026',
            'storage' => $folder->id,
            'attachment' => UploadedFile::fake()->create('extra-memo.pdf', 8, 'application/pdf'),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $upload = DocumentStorageItem::forDepartment(DocumentStorageItem::DEPARTMENT_SALES_SUPPORT)
            ->where('kind', 'upload')->firstOrFail();
        $this->assertSame('sales-support-storage', dirname((string) $upload->path));

        // Nonempty folder delete is rejected
        $this->actingAs($user)->delete(route('sales-support.documents.storage.destroy', $folder), [
            'confirm' => '1',
        ])->assertSessionHasErrors('folder');

        // Rename & download storage file
        $this->actingAs($user)->patch(route('sales-support.documents.storage.rename', $upload), [
            'title' => 'Renamed Memo',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Renamed Memo', $upload->fresh()->title);
        $this->actingAs($user)->get(route('sales-support.documents.storage.file', $upload))->assertOk();

        // Sales Support directory does NOT show DND or Permits storage items
        $this->actingAs($user)->get(route('sales-support.documents.index', [$company, $site]))->assertOk()
            ->assertDontSee('Permits File');

        // 2. Active workflow evidence Replace & Delete guards
        // Cannot delete active accreditation certificate (must replace)
        $certRev = hash('sha256', $certDraft->files[0]['path']);
        $this->actingAs($user)->delete(route('sales-support.documents.evidence.destroy', [$site, $certDraft, 0]), [
            'confirm' => '1',
            'revision' => $certRev,
        ])->assertSessionHasErrors('confirm');

        // Replacing active accreditation certificate works and records document_history
        $this->actingAs($user)->patch(route('sales-support.documents.evidence.replace', [$site, $certDraft, 0]), [
            'confirm' => '1',
            'revision' => $certRev,
            'attachment' => UploadedFile::fake()->create('cert-v2.pdf', 10, 'application/pdf'),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('cert-v2.pdf', $certDraft->fresh()->files[0]['name']);
        $this->assertSame('cert-v1.pdf', $certDraft->fresh()->document_history[0]['name']);

        // Stale revision on invoice replace is rejected
        $this->actingAs($user)->patch(route('sales-support.documents.evidence.replace', [$site, $invoiceDraft, 0]), [
            'confirm' => '1',
            'revision' => str_repeat('a', 64),
            'attachment' => UploadedFile::fake()->create('invoice-v2.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('revision');

        // Valid delete on invoice works
        $invRev = hash('sha256', $invoiceDraft->files[0]['path']);
        $this->actingAs($user)->delete(route('sales-support.documents.evidence.destroy', [$site, $invoiceDraft, 0]), [
            'confirm' => '1',
            'revision' => $invRev,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([], $invoiceDraft->fresh()->files);

        // 3. Archive past document for 2024
        $this->actingAs($user)->post(route('sales-support.documents.archives.store', $site), [
            'document_type' => LtoDraftItem::ACCREDITATION_KEY,
            'document_year' => 2024,
            'validity_date' => '2024-12-31',
            'reference_number' => 'LTO-2024-OLD',
            'attachment' => UploadedFile::fake()->create('lto-2024.pdf', 10, 'application/pdf'),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $archive = ArchivedDocument::forDepartment(DocumentStorageItem::DEPARTMENT_SALES_SUPPORT)->firstOrFail();
        $this->actingAs($user)->get(route('sales-support.documents.index', [$company, $site, '2024']))->assertOk()
            ->assertSee('lto-2024.pdf')
            ->assertSee('Archived');
        $this->actingAs($user)->get(route('sales-support.documents.archives.file', [$archive, 'download' => 1]))
            ->assertOk()
            ->assertDownload('lto-2024.pdf');

        // 4. Admin Reset Data -> LTO (Sales Support) cleans up Sales Support storage & archives, preserves DND & Permits
        $salesStoragePath = $upload->path;
        $salesArchivePath = $archive->file_path;
        $result = app(DatabaseResetService::class)->reset($admin, ['lto'], '127.0.0.1', 'PHPUnit');
        $this->assertTrue($result['applied']);

        $this->assertDatabaseMissing('dnd_storage_items', ['id' => $upload->id]);
        $this->assertDatabaseMissing('dnd_storage_items', ['id' => $folder->id]);
        $this->assertDatabaseMissing('archived_documents', ['id' => $archive->id]);
        $this->assertDatabaseHas('dnd_storage_items', ['id' => $dndItem->id]);
        $this->assertDatabaseHas('dnd_storage_items', ['id' => $permitsItem->id]);
        Storage::disk('local')->assertMissing($salesStoragePath);
        Storage::disk('local')->assertMissing($salesArchivePath);
        Storage::disk('local')->assertExists($dndStoragePath);
        Storage::disk('local')->assertExists($permitsStoragePath);
        $this->assertDatabaseHas('audit_logs', ['module' => AuditLog::MODULE_SALES_SUPPORT, 'action' => 'sales_support_storage_created']);
    }

    public function test_security_hardening_enforces_sandbox_csp_path_confinement_mime_allowlist_and_sample_exclusion(): void
    {
        $this->withoutVite();
        Storage::fake('local');

        $company = Company::create(['legal_name' => 'Gateway Security Corp.', 'legal_address' => 'Manila']);
        $user = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);

        $site = $this->site($company, 'Gateway Secure Dealer', Site::ORIGIN_DND_PROPOSAL);
        $dealer = $this->makeEligibleDealer($site);
        $accreditation = LtoAccreditation::create([
            'site_id' => $site->id,
            'accreditation_number' => 'LTO-SEC-001',
            'expires_on' => '2026-12-31',
        ]);

        // Invisible pre-NOA site
        $hiddenSite = $this->site($company, 'Hidden Pre-NOA Dealer', Site::ORIGIN_DND_PROPOSAL);
        DealerApplication::create([
            'site_id' => $hiddenSite->id,
            'reference_code' => $hiddenSite->reference_code,
            'noa_status' => 'pending',
        ]);

        // 1. Draft preview enforces CSP sandbox, rejects HTML inline with 415, and blocks out-of-root paths with 404
        $htmlDraft = $this->draftFile(
            $user,
            $dealer->reference_code,
            'invoice',
            'malicious.html',
            [],
            '2026-04-01T10:00:00+08:00',
            mimeContent: '<html><script>alert(1)</script></html>',
        );
        $this->actingAs($user)
            ->get(route('sales-support.documents.files.draft', [$site, $htmlDraft, 0, 'preview' => 1]))
            ->assertStatus(415);

        Storage::disk('local')->put('dnd-sites/secret.pdf', '%PDF-1.4 secret');
        $escapedDraft = LtoDraftItem::create([
            'user_id' => $user->id,
            'reference' => $dealer->reference_code,
            'renewal_cycle' => 1,
            'item_key' => 'inspection_certificate',
            'version' => 1,
            'fields' => [],
            'files' => [['name' => 'secret.pdf', 'path' => 'dnd-sites/secret.pdf']],
        ]);
        $this->actingAs($user)
            ->get(route('sales-support.documents.files.draft', [$site, $escapedDraft, 0]))
            ->assertNotFound();

        // 2. Non-editable draft item_key is rejected by DocumentEvidenceController
        $invalidKeyDraft = $this->draftFile($user, $dealer->reference_code, 'arbitrary_unknown_key', 'unknown.pdf');
        $this->actingAs($user)->delete(route('sales-support.documents.evidence.destroy', [$site, $invalidKeyDraft, 0]), [
            'confirm' => '1',
            'revision' => hash('sha256', $invalidKeyDraft->files[0]['path']),
        ])->assertNotFound();

        // 3. Storage file streaming blocks invisible site scope, enforces sandbox CSP, rejects HTML inline, and blocks out-of-root path
        Storage::disk('local')->put('sales-support-storage/hidden.pdf', "%PDF-1.4\n%%EOF");
        $hiddenStorage = DocumentStorageItem::create([
            'department' => DocumentStorageItem::DEPARTMENT_SALES_SUPPORT,
            'scope' => 'site:'.$hiddenSite->id,
            'parent_id' => 0,
            'kind' => 'upload',
            'title' => 'Hidden Site Upload',
            'name_key' => 'hidden site upload',
            'path' => 'sales-support-storage/hidden.pdf',
            'filename' => 'hidden.pdf',
            'mime' => 'application/pdf',
            'created_by' => $user->id,
        ]);
        $this->actingAs($user)->get(route('sales-support.documents.storage.file', $hiddenStorage))->assertNotFound();

        Storage::disk('local')->put('sales-support-storage/valid.pdf', "%PDF-1.4\n%%EOF");
        $validStorage = DocumentStorageItem::create([
            'department' => DocumentStorageItem::DEPARTMENT_SALES_SUPPORT,
            'scope' => 'site:'.$site->id,
            'parent_id' => 0,
            'kind' => 'upload',
            'title' => 'Valid Upload',
            'name_key' => 'valid upload',
            'path' => 'sales-support-storage/valid.pdf',
            'filename' => 'valid.pdf',
            'mime' => 'application/pdf',
            'created_by' => $user->id,
        ]);
        $this->actingAs($user)->get(route('sales-support.documents.storage.file', $validStorage))
            ->assertOk()
            ->assertHeader('Content-Security-Policy', 'sandbox')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // Storage replace rejects disallowed extension
        $this->actingAs($user)->patch(route('sales-support.documents.storage.replace', $validStorage), [
            'confirm' => '1',
            'revision' => hash('sha256', $validStorage->path),
            'attachment' => UploadedFile::fake()->create('payload.html', 4, 'text/html'),
        ])->assertSessionHasErrors('attachment');

        // 4. Inventory inline preview enforces CSP sandbox
        $inventoryPath = "compliance-evidence/lto-inventory/{$accreditation->id}/signed.pdf";
        Storage::disk('local')->put($inventoryPath, "%PDF-1.4\n%%EOF");
        $inventoryTask = LtoInventoryTask::create([
            'lto_accreditation_id' => $accreditation->id,
            'renewal_cycle' => 1,
            'requested_by' => $user->id,
            'requested_at' => now(),
            'completed_at' => now(),
            'signed_path' => $inventoryPath,
            'signed_name' => 'signed.pdf',
            'version' => 1,
        ]);
        $this->actingAs($user)->get(route('sales-support.documents.files.inventory', [$site, $inventoryTask, 'preview' => 1]))
            ->assertOk()
            ->assertHeader('Content-Security-Policy', 'sandbox')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // 5. Business permit sample placeholder is blocked on permitFile endpoint
        $samplePermit = $this->businessPermit($site, 2026, 'sample-ctc.pdf', 'sample-receipt.pdf');
        $samplePermit->forceFill([
            'permit_file_sha256' => PermitsCompanyDocumentDirectory::RENEWAL_SAMPLE_SHA256,
        ])->save();
        $this->actingAs($user)->get(route('sales-support.documents.files.permit', [$site, 'ctc', 'permit' => $samplePermit->id]))
            ->assertNotFound();

        // 6. Malformed validity date in draft does not crash the dealership folder view
        $this->draftFile(
            $user,
            $dealer->reference_code,
            LtoDraftItem::ACCREDITATION_KEY,
            'cert-bad-date.pdf',
            ['validity-date' => 'not-a-real-date'],
            '2026-04-01T10:00:00+08:00',
        );
        $this->actingAs($user)->get(route('sales-support.documents.index', [$company, $site]))->assertOk();
    }

    public function test_year_spans_uses_bulk_queries_without_n_plus_one(): void
    {
        Storage::fake('local');
        $company = Company::create(['legal_name' => 'Gateway Perf Corp.', 'legal_address' => 'Cebu']);
        $sites = collect();

        for ($i = 1; $i <= 8; $i++) {
            $site = $this->site($company, "Perf Dealer {$i}", Site::ORIGIN_EXISTING_OPERATING);
            LtoAccreditation::create([
                'site_id' => $site->id,
                'accreditation_number' => "LTO-PERF-{$i}",
                'expires_on' => '2026-12-31',
            ]);
            $sites->push($site);
        }

        $directory = app(SalesSupportDocumentDirectory::class);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $spans = $directory->yearSpans($sites);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(8, $spans);
        $this->assertSame('2026', $spans[$sites->first()->id]);
        $this->assertLessThanOrEqual(6, count($queries), 'Expected bulk queries for yearSpans rather than N+1 per site.');
    }

    private function site(Company $company, string $name, string $originType): Site
    {
        return $company->sites()->create([
            'reference_code' => Site::nextReferenceCode(),
            'operating_name' => $name,
            'origin_type' => $originType,
            'status' => 'active',
        ]);
    }

    private function makeEligibleDealer(Site $site): DealerApplication
    {
        $bpPath = "dnd-sites/{$site->id}/bp.pdf";
        $noaPath = "dnd-sites/{$site->id}/noa.pdf";
        Storage::disk('local')->put($bpPath, '%PDF-1.4 bp');
        Storage::disk('local')->put($noaPath, '%PDF-1.4 noa');

        $bpFile = $site->files()->create([
            'context' => 'bp_file',
            'original_file_name' => 'bp.pdf',
            'file_path' => $bpPath,
            'mime_type' => 'application/pdf',
        ]);
        $noaFile = $site->files()->create([
            'context' => 'noa_award_file_input',
            'original_file_name' => 'noa.pdf',
            'file_path' => $noaPath,
            'mime_type' => 'application/pdf',
        ]);

        return DealerApplication::create([
            'reference_code' => $site->reference_code,
            'site_id' => $site->id,
            'bp_status' => 'approved',
            'bp_file_id' => $bpFile->id,
            'noa_status' => 'signed_and_notarized',
            'noa_file_id' => $noaFile->id,
        ]);
    }

    private function draftFile(
        User $owner,
        string $reference,
        string $item,
        string $name,
        array $fields = [],
        ?string $uploadedAt = null,
        int $cycle = 1,
        ?array $permitEvidence = null,
        string $mimeContent = "%PDF-1.4\nLTO fixture\n%%EOF",
    ): LtoDraftItem {
        $path = "sales-support/lto/{$owner->id}/{$name}";
        Storage::disk('local')->put($path, $mimeContent);

        return LtoDraftItem::create([
            'user_id' => $owner->id,
            'reference' => $reference,
            'renewal_cycle' => $cycle,
            'item_key' => $item,
            'version' => 2,
            'fields' => $fields,
            'files' => [[
                'name' => $name,
                'path' => $path,
                'uploaded_at' => $uploadedAt ?? now()->toIso8601String(),
            ]],
            'permit_evidence' => $permitEvidence,
        ]);
    }

    public function test_presets_page_renders_remove_document_confirmation_modal(): void
    {
        $user = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);

        $this->actingAs($user)
            ->get(route('sales-support.documents.presets.index', 'corporate-secretaries'))
            ->assertOk()
            ->assertSee('id="lto-preset-remove-doc-modal"', false)
            ->assertSee('id="gw-feedback"', false);
    }

    public function test_multiple_showroom_photos_are_numbered_in_documents_directory(): void
    {
        $this->withoutVite();
        Storage::fake('local');

        $company = Company::create(['legal_name' => 'Numbered Photos Corp.', 'legal_address' => 'Manila']);
        $user = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $site = $this->site($company, 'Gateway Photos Hub', Site::ORIGIN_DND_PROPOSAL);
        $dealer = $this->makeEligibleDealer($site);

        Storage::disk('local')->put('sales-support/lto/'.$user->id.'/showroom-1.jpg', 'img1');
        Storage::disk('local')->put('sales-support/lto/'.$user->id.'/showroom-2.jpg', 'img2');
        LtoDraftItem::create([
            'user_id' => $user->id,
            'reference' => $dealer->reference_code,
            'item_key' => 'showroom',
            'version' => 1,
            'fields' => [],
            'files' => [
                ['name' => 'angle-1.jpg', 'path' => 'sales-support/lto/'.$user->id.'/showroom-1.jpg', 'uploaded_at' => now()->toIso8601String()],
                ['name' => 'angle-2.jpg', 'path' => 'sales-support/lto/'.$user->id.'/showroom-2.jpg', 'uploaded_at' => now()->toIso8601String()],
            ],
        ]);

        $this->actingAs($user)
            ->get(route('sales-support.documents.index', [$company, $site, 'photos']))
            ->assertOk()
            ->assertSee('Showroom with display units 1')
            ->assertSee('Showroom with display units 2');
    }

    private function businessPermit(Site $site, int $year, string $ctcName, string $receiptName): BusinessPermitApplication
    {
        $ctcPath = "compliance-evidence/business-permits/{$site->id}/{$ctcName}";
        $receiptPath = "compliance-evidence/business-permits/{$site->id}/{$receiptName}";
        Storage::disk('local')->put($ctcPath, '%PDF-1.4 ctc');
        Storage::disk('local')->put($receiptPath, '%PDF-1.4 receipt');

        return $site->businessPermitApplications()->create([
            'application_reference' => "BP-{$year}-{$site->id}",
            'permit_year' => $year,
            'application_type' => BusinessPermitApplication::TYPE_NEW,
            'status' => BusinessPermitApplication::STATUS_ISSUED,
            'confirmed_expiry_date' => "{$year}-12-31",
            'ctc_status' => BusinessPermitApplication::CTC_OBTAINED,
            'ctc_file_path' => $ctcPath,
            'ctc_original_file_name' => $ctcName,
            'receipt_number' => "OR-{$year}-{$site->id}",
            'receipt_file_path' => $receiptPath,
            'receipt_original_file_name' => $receiptName,
        ]);
    }
}
