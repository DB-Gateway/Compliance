<?php

namespace Tests\Feature;

use App\Events\DealerDevelopmentDeleting;
use App\Models\ArchivedDocument;
use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\DocumentStorageItem;
use App\Models\LtoAccreditation;
use App\Models\LtoDraftItem;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SiteLease;
use App\Models\SitePermit;
use App\Models\User;
use App\Notifications\DndSupportingDocumentNotification;
use App\Notifications\LtoInventoryNotification;
use App\Notifications\SalesSupportBusinessPermitNotification;
use App\Services\Dnd\DealerDevelopmentDeletion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class DealerDevelopmentDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_dealer_removes_archived_documents_and_files_across_all_departments(): void
    {
        $disk = Storage::fake('local');
        $admin = User::factory()->admin()->create();
        $company = $this->createCompany();
        [$target, $targetSite] = $this->createDealer($company, 'Target Dealer', 'DEL-ARCH-1');
        [$other, $otherSite] = $this->createDealer($company, 'Other Dealer', 'DEL-ARCH-2');

        $deletedPaths = [];
        $deletedIds = [];
        foreach (['dnd', 'permits_licenses', 'sales_support', 'future_account'] as $department) {
            $path = "document-archives/{$department}/site-{$targetSite->id}/2025/archive.pdf";
            $disk->put($path, 'archive evidence');
            $doc = ArchivedDocument::create([
                'department' => $department,
                'company_id' => $company->id,
                'site_id' => $targetSite->id,
                'dealer_application_id' => $target->id,
                'document_year' => 2025,
                'section_key' => 'general',
                'document_type' => 'archived_type',
                'title' => 'Archived File',
                'file_path' => $path,
                'original_file_name' => 'archive.pdf',
            ]);
            $deletedIds[] = $doc->id;
            $deletedPaths[] = $path;
        }

        // Edge case: archive linked by dealer_application_id on another row (or shared path guard)
        $keptPath = "document-archives/permits_licenses/site-{$otherSite->id}/2025/kept.pdf";
        $disk->put($keptPath, 'other archive');
        $keptArchive = ArchivedDocument::create([
            'department' => 'permits_licenses',
            'company_id' => $company->id,
            'site_id' => $otherSite->id,
            'dealer_application_id' => $other->id,
            'document_year' => 2025,
            'section_key' => 'general',
            'document_type' => 'archived_type',
            'title' => 'Kept Archive',
            'file_path' => $keptPath,
            'original_file_name' => 'kept.pdf',
        ]);

        // Shared file referenced by surviving archive must stay on disk.
        $sharedArchivePath = "document-archives/dnd/site-{$targetSite->id}/2024/shared.pdf";
        $disk->put($sharedArchivePath, 'shared archive');
        ArchivedDocument::create([
            'department' => 'dnd',
            'company_id' => $company->id,
            'site_id' => $targetSite->id,
            'dealer_application_id' => $target->id,
            'document_year' => 2024,
            'section_key' => 'general',
            'document_type' => 'shared_type',
            'title' => 'Target Shared Archive',
            'file_path' => $sharedArchivePath,
            'original_file_name' => 'shared.pdf',
        ]);
        $survivingSharedRef = ArchivedDocument::create([
            'department' => 'dnd',
            'company_id' => $company->id,
            'site_id' => $otherSite->id,
            'dealer_application_id' => $other->id,
            'document_year' => 2024,
            'section_key' => 'general',
            'document_type' => 'shared_type',
            'title' => 'Other Shared Archive',
            'file_path' => $sharedArchivePath,
            'original_file_name' => 'shared.pdf',
        ]);

        $this->actingAs($admin)
            ->delete(route('dnd.dealer-development.destroy'), ['selection' => json_encode([$target->id])])
            ->assertRedirect();

        foreach ($deletedIds as $id) {
            $this->assertDatabaseMissing('archived_documents', ['id' => $id]);
        }
        $disk->assertMissing($deletedPaths);
        $this->assertModelExists($keptArchive);
        $this->assertModelExists($survivingSharedRef);
        $disk->assertExists($keptPath);
        $disk->assertExists($sharedArchivePath);
    }

    public function test_deleting_dealer_removes_directory_storage_items_and_files_without_prefix_collisions(): void
    {
        $disk = Storage::fake('local');
        $admin = User::factory()->admin()->create();
        $company = $this->createCompany();

        // Force small IDs and create a 10x sibling to catch LIKE prefix collisions (e.g., 1 vs 10).
        [$target, $targetSite] = $this->createDealer($company, 'Target Dealer', 'DEL-STR-1');
        $collisionDealers = [];
        for ($i = 0; $i < 10; $i++) {
            $collisionDealers[] = $this->createDealer($company, "Sibling {$i}", "DEL-STR-S{$i}");
        }
        $collidingApp = collect($collisionDealers)->first(fn ($pair) => str_starts_with((string) $pair[0]->id, (string) $target->id) && $pair[0]->id !== $target->id)[0]
            ?? $collisionDealers[0][0];
        $collidingSite = collect($collisionDealers)->first(fn ($pair) => str_starts_with((string) $pair[1]->id, (string) $targetSite->id) && $pair[1]->id !== $targetSite->id)[1]
            ?? $collisionDealers[0][1];

        $toDelete = [
            ['dnd', "dealer:{$target->id}", 'dnd-storage/target-root.pdf'],
            ['dnd', "dealer:{$target->id}:year:2025", 'dnd-storage/target-2025.pdf'],
            ['permits_licenses', "site:{$targetSite->id}", 'permits-storage/target-root.pdf'],
            ['permits_licenses', "site:{$targetSite->id}:year:2025", 'permits-storage/target-2025.pdf'],
            ['sales_support', "site:{$targetSite->id}", 'sales-support-storage/target-root.pdf'],
            ['sales_support', "site:{$targetSite->id}:year:2025", 'sales-support-storage/target-2025.pdf'],
            ['sales_support', "site:{$targetSite->id}:photos", 'sales-support-storage/target-photo.jpg'],
            ['future_account', "site:{$targetSite->id}:custom", 'future-storage/target-custom.pdf'],
            ['future_account', "dealer:{$target->id}:custom", 'future-storage/target-dealer.pdf'],
        ];

        $deletedItemIds = [];
        $deletedPaths = [];
        foreach ($toDelete as [$dept, $scope, $path]) {
            $disk->put($path, 'storage file');
            $item = DocumentStorageItem::create([
                'department' => $dept,
                'scope' => $scope,
                'parent_id' => 0,
                'kind' => 'upload',
                'title' => basename($path),
                'name_key' => Str::lower(basename($path)),
                'path' => $path,
                'filename' => basename($path),
                'mime' => 'application/pdf',
            ]);
            $deletedItemIds[] = $item->id;
            $deletedPaths[] = $path;
        }

        $folder = DocumentStorageItem::create([
            'department' => 'dnd',
            'scope' => "dealer:{$target->id}:year:2025",
            'parent_id' => 0,
            'kind' => 'folder',
            'title' => 'Subfolder',
            'name_key' => 'subfolder',
        ]);
        $nestedPath = 'dnd-storage/nested.pdf';
        $disk->put($nestedPath, 'nested');
        $nested = DocumentStorageItem::create([
            'department' => 'dnd',
            'scope' => "dealer:{$target->id}:year:2025",
            'parent_id' => $folder->id,
            'kind' => 'upload',
            'title' => 'nested.pdf',
            'name_key' => 'nested.pdf',
            'path' => $nestedPath,
            'filename' => 'nested.pdf',
        ]);
        $deletedItemIds[] = $folder->id;
        $deletedItemIds[] = $nested->id;
        $deletedPaths[] = $nestedPath;

        $toKeep = [
            ['dnd', "company:{$company->id}", 'dnd-storage/company-shared.pdf'],
            ['permits_licenses', "company:{$company->id}", 'permits-storage/company-shared.pdf'],
            ['sales_support', 'root', 'sales-support-storage/root-shared.pdf'],
            ['dnd', "dealer:{$collidingApp->id}", 'dnd-storage/collision-dealer.pdf'],
            ['dnd', "dealer:{$collidingApp->id}:year:2025", 'dnd-storage/collision-dealer-year.pdf'],
            ['permits_licenses', "site:{$collidingSite->id}", 'permits-storage/collision-site.pdf'],
            ['sales_support', "site:{$collidingSite->id}:photos", 'sales-support-storage/collision-site-photos.jpg'],
        ];

        $keptItemIds = [];
        $keptPaths = [];
        foreach ($toKeep as [$dept, $scope, $path]) {
            $disk->put($path, 'kept file');
            $item = DocumentStorageItem::create([
                'department' => $dept,
                'scope' => $scope,
                'parent_id' => 0,
                'kind' => 'upload',
                'title' => basename($path),
                'name_key' => Str::lower(basename($path)),
                'path' => $path,
                'filename' => basename($path),
                'mime' => 'application/pdf',
            ]);
            $keptItemIds[] = $item->id;
            $keptPaths[] = $path;
        }

        // A file shared between target storage and kept company storage must remain on disk.
        $sharedStoragePath = 'dnd-storage/shared-across-scopes.pdf';
        $disk->put($sharedStoragePath, 'shared');
        $targetShared = DocumentStorageItem::create([
            'department' => 'dnd',
            'scope' => "dealer:{$target->id}",
            'parent_id' => 0,
            'kind' => 'upload',
            'title' => 'shared-target.pdf',
            'name_key' => 'shared-target.pdf',
            'path' => $sharedStoragePath,
            'filename' => 'shared.pdf',
        ]);
        $keptShared = DocumentStorageItem::create([
            'department' => 'dnd',
            'scope' => "company:{$company->id}",
            'parent_id' => 0,
            'kind' => 'upload',
            'title' => 'shared-company.pdf',
            'name_key' => 'shared-company.pdf',
            'path' => $sharedStoragePath,
            'filename' => 'shared.pdf',
        ]);

        $this->actingAs($admin)
            ->delete(route('dnd.dealer-development.destroy'), ['selection' => json_encode([$target->id])])
            ->assertRedirect();

        foreach ([...$deletedItemIds, $targetShared->id] as $id) {
            $this->assertDatabaseMissing('dnd_storage_items', ['id' => $id]);
        }
        $disk->assertMissing($deletedPaths);

        foreach ([...$keptItemIds, $keptShared->id] as $id) {
            $this->assertDatabaseHas('dnd_storage_items', ['id' => $id]);
        }
        $disk->assertExists([...$keptPaths, $sharedStoragePath]);
    }

    public function test_deleting_dealer_removes_replaced_site_permits_and_exclusive_lease_evidence(): void
    {
        $disk = Storage::fake('local');
        $admin = User::factory()->admin()->create();
        $company = $this->createCompany();
        [$target, $targetSite] = $this->createDealer($company, 'Exclusive Lease Dealer', 'DEL-EXCL-1');

        // PermitsLicenses\DocumentEvidenceController stores replaced permits under compliance-evidence/sites/{id}/permits/
        $replacedPermitPath = "compliance-evidence/sites/{$targetSite->id}/permits/replaced.pdf";
        $disk->put($replacedPermitPath, 'replaced permit');
        $targetSite->permits()->create([
            'permit_type' => SitePermit::TYPE_BFP_FSIC,
            'file_path' => $replacedPermitPath,
            'original_file_name' => 'replaced.pdf',
            'file_sha256' => hash('sha256', 'replaced permit'),
        ]);

        // Unreferenced orphan left behind in site directory
        $orphanSiteFile = "dnd-sites/{$targetSite->id}/orphaned-upload.pdf";
        $disk->put($orphanSiteFile, 'orphan');

        // Exclusive (unshared) lease with history and pre-termination file
        $lease = SiteLease::create(['site_id' => $targetSite->id, 'site_address' => 'Exclusive Street']);
        $targetSite->update(['current_lease_id' => $lease->id]);
        $leaseFilePath = "dnd-sites/{$targetSite->id}/exclusive-lease.pdf";
        $disk->put($leaseFilePath, 'exclusive lease');
        $leaseFile = SiteFile::create([
            'site_id' => null,
            'site_lease_id' => $lease->id,
            'context' => 'lease_contract_file_input',
            'original_file_name' => 'exclusive-lease.pdf',
            'file_path' => $leaseFilePath,
        ]);
        $termFilePath = "dnd-sites/{$targetSite->id}/prior-lease.pdf";
        $disk->put($termFilePath, 'prior lease');
        $termFile = SiteFile::create([
            'site_id' => null,
            'site_lease_id' => $lease->id,
            'context' => 'lease_contract_file_input',
            'original_file_name' => 'prior-lease.pdf',
            'file_path' => $termFilePath,
        ]);
        $lease->update(['lease_contract_file_id' => $leaseFile->id]);
        $term = $lease->priorTerms()->create(['terms' => ['lease_contract_file_id' => $termFile->id]]);

        $this->actingAs($admin)
            ->delete(route('dnd.dealer-development.destroy'), ['selection' => json_encode([$target->id])])
            ->assertRedirect();

        $this->assertModelMissing($target);
        $this->assertModelMissing($targetSite);
        $this->assertModelMissing($lease);
        $this->assertModelMissing($term);
        $this->assertModelMissing($leaseFile);
        $this->assertModelMissing($termFile);
        $disk->assertMissing([$replacedPermitPath, $orphanSiteFile, $leaseFilePath, $termFilePath]);
    }

    public function test_shared_lease_survives_first_dealer_deletion_then_cleans_up_when_last_dealer_is_deleted(): void
    {
        $disk = Storage::fake('local');
        $admin = User::factory()->admin()->create();
        $company = $this->createCompany();
        [$source, $sourceSite] = $this->createDealer($company, 'Source Dealer', 'DEL-SH-1');
        [$partner, $partnerSite] = $this->createDealer($company, 'Partner Dealer', 'DEL-SH-2');

        $lease = SiteLease::create(['site_id' => $sourceSite->id, 'site_address' => 'Shared Hub Address']);
        $sourceSite->update(['current_lease_id' => $lease->id]);
        $partnerSite->update(['current_lease_id' => $lease->id]);

        $sharedContractPath = "dnd-sites/{$sourceSite->id}/shared-contract.pdf";
        $disk->put($sharedContractPath, 'shared contract');
        $sharedContract = SiteFile::create([
            'site_id' => null,
            'site_lease_id' => $lease->id,
            'context' => 'lease_contract_file_input',
            'original_file_name' => 'shared-contract.pdf',
            'file_path' => $sharedContractPath,
        ]);
        $lease->update(['lease_contract_file_id' => $sharedContract->id]);
        $term = $lease->priorTerms()->create(['terms' => ['lease_contract_file_id' => $sharedContract->id]]);

        // Partner also has an abandoned unshared prior lease record of its own,
        // and source has a legacy lease-owned file with both site_id and site_lease_id set.
        $abandonedLease = SiteLease::create(['site_id' => $partnerSite->id, 'site_address' => 'Old Draft Lease']);
        $abandonedPath = "dnd-sites/{$partnerSite->id}/abandoned.pdf";
        $disk->put($abandonedPath, 'abandoned');
        $abandonedFile = SiteFile::create([
            'site_id' => null,
            'site_lease_id' => $abandonedLease->id,
            'context' => 'lease_contract_file_input',
            'original_file_name' => 'abandoned.pdf',
            'file_path' => $abandonedPath,
        ]);
        $abandonedLease->update(['lease_contract_file_id' => $abandonedFile->id]);

        $legacyLeasePath = "dnd-sites/{$sourceSite->id}/legacy-shared-rpt.pdf";
        $disk->put($legacyLeasePath, 'legacy shared rpt');
        $legacyLeaseFile = SiteFile::create([
            'site_id' => $sourceSite->id,
            'site_lease_id' => $lease->id,
            'context' => 'rpt_file_input',
            'original_file_name' => 'legacy-shared-rpt.pdf',
            'file_path' => $legacyLeasePath,
        ]);
        $lease->update(['rpt_file_id' => $legacyLeaseFile->id]);

        $sourcePrivatePath = "dnd-sites/{$sourceSite->id}/source-noa.pdf";
        $disk->put($sourcePrivatePath, 'source noa');
        $sourcePrivate = SiteFile::create([
            'site_id' => $sourceSite->id,
            'site_lease_id' => null,
            'context' => 'noa_award_file_input',
            'original_file_name' => 'source-noa.pdf',
            'file_path' => $sourcePrivatePath,
        ]);

        // Also attach a company-wide doc (must survive) and a source-specific doc (must delete).
        $companyDocPath = "compliance-evidence/corporate-documents/company-{$company->id}/vat_2303/shared.pdf";
        $disk->put($companyDocPath, 'shared vat');
        $companyDoc = CorporateDocument::create([
            'company_id' => $company->id,
            'site_id' => null,
            'document_type' => CorporateDocument::TYPE_VAT_2303,
            'version_number' => 1,
            'document_label' => 'VAT 2303',
            'file_path' => $companyDocPath,
            'original_file_name' => 'vat.pdf',
            'file_sha256' => hash('sha256', 'shared vat'),
        ]);
        $sourceFsPath = "compliance-evidence/corporate-documents/company-{$company->id}/financial_statement/source-fs.pdf";
        $disk->put($sourceFsPath, 'source fs');
        $sourceFs = CorporateDocument::create([
            'company_id' => $company->id,
            'site_id' => $sourceSite->id,
            'document_type' => CorporateDocument::TYPE_FINANCIAL_STATEMENT,
            'version_number' => 1,
            'document_label' => 'Financial Statement',
            'file_path' => $sourceFsPath,
            'original_file_name' => 'source-fs.pdf',
            'file_sha256' => hash('sha256', 'source fs'),
        ]);

        // Step 1: Delete source dealer — shared lease and partner stay intact; source data and abandoned lease are gone.
        $this->actingAs($admin)
            ->delete(route('dnd.dealer-development.destroy'), ['selection' => json_encode([$source->id])])
            ->assertRedirect();

        $this->assertModelMissing($source);
        $this->assertModelMissing($sourceSite);
        $this->assertModelMissing($sourcePrivate);
        $this->assertModelMissing($sourceFs);
        $disk->assertMissing([$sourcePrivatePath, $sourceFsPath]);

        $this->assertModelExists($partner);
        $this->assertModelExists($partnerSite);
        $this->assertSame($lease->id, $partnerSite->fresh()->current_lease_id);
        $this->assertDatabaseHas('site_leases', ['id' => $lease->id, 'site_id' => null]);
        $this->assertModelExists($term);
        $this->assertModelExists($sharedContract);
        $this->assertDatabaseHas('site_files', ['id' => $legacyLeaseFile->id, 'site_id' => null, 'site_lease_id' => $lease->id]);
        $this->assertModelExists($abandonedLease);
        $this->assertModelExists($abandonedFile);
        $this->assertModelExists($companyDoc);
        $disk->assertExists([$sharedContractPath, $legacyLeasePath, $abandonedPath, $companyDocPath]);

        // Step 2: Delete partner (last remaining dealer) — lease, terms, abandoned lease, and files originally under dnd-sites/{sourceId}/ are removed.
        $this->actingAs($admin)
            ->delete(route('dnd.dealer-development.destroy'), ['selection' => json_encode([$partner->id])])
            ->assertRedirect();

        $this->assertModelMissing($partner);
        $this->assertModelMissing($partnerSite);
        $this->assertModelMissing($lease);
        $this->assertModelMissing($term);
        $this->assertModelMissing($sharedContract);
        $this->assertModelMissing($legacyLeaseFile);
        $this->assertModelMissing($abandonedLease);
        $this->assertModelMissing($abandonedFile);
        $disk->assertMissing([$sharedContractPath, $legacyLeasePath, $abandonedPath]);
        $this->assertModelExists($companyDoc);
        $disk->assertExists($companyDocPath);
    }

    public function test_deleting_dealer_cleans_sales_support_inventory_and_mismatched_reference_drafts_and_files(): void
    {
        $disk = Storage::fake('local');
        $admin = User::factory()->admin()->create();
        $salesUser = User::factory()->state(['system_role' => User::ROLE_SALES_SUPPORT, 'department' => User::defaultDepartmentForRole(User::ROLE_SALES_SUPPORT)])->create();
        $otherSalesUser = User::factory()->state(['system_role' => User::ROLE_SALES_SUPPORT, 'department' => User::defaultDepartmentForRole(User::ROLE_SALES_SUPPORT)])->create();
        $company = $this->createCompany();

        $site = Site::create([
            'company_id' => $company->id,
            'operating_name' => 'LTO Dealer',
            'reference_code' => 'SITE-LTO-1',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'created_by' => $admin->id,
        ]);
        $app = DealerApplication::create([
            'site_id' => $site->id,
            'reference_code' => 'DD-LTO-1',
            'status' => 'incomplete',
            'created_by' => $admin->id,
        ]);

        // Draft under lowercase site reference with file owned by another user directory
        $draftPath = "sales-support/lto/{$otherSalesUser->id}/copied-form.pdf";
        $disk->put($draftPath, 'draft');
        $draft = LtoDraftItem::create([
            'user_id' => $salesUser->id,
            'reference' => 'site-lto-1',
            'item_key' => 'signed-form',
            'fields' => [],
            'files' => [['path' => $draftPath, 'name' => 'copied-form.pdf']],
            'version' => 1,
        ]);

        // Shared LTO preset file must NEVER be deleted
        $presetPath = 'sales-support/lto-presets/secretary_certificate/shared-preset.pdf';
        $disk->put($presetPath, 'preset');
        $presetRefDraft = LtoDraftItem::create([
            'user_id' => $salesUser->id,
            'reference' => 'DD-LTO-1',
            'item_key' => 'secretary_certificate',
            'fields' => [],
            'files' => [['path' => $presetPath, 'name' => 'shared-preset.pdf']],
            'version' => 1,
        ]);

        // Accreditation + renewal snapshot + inventory worksheet PDF
        $accreditation = LtoAccreditation::create([
            'site_id' => $site->id,
            'accreditation_number' => 'LTO-ACC-1',
            'expires_on' => now()->addYear()->toDateString(),
            'completed_renewal_cycle' => 1,
        ]);
        $snapshotPath = "compliance-evidence/lto-renewals/site-{$site->id}/{$accreditation->id}/1/ctc-uuid.pdf";
        $disk->put($snapshotPath, 'snapshot');
        $renewalDraft = LtoDraftItem::create([
            'user_id' => $salesUser->id,
            'reference' => LtoDraftItem::renewalReference($site->reference_code),
            'item_key' => LtoDraftItem::ACCREDITATION_KEY,
            'renewal_cycle' => 1,
            'fields' => [],
            'files' => [],
            'permit_evidence' => ['ctc' => ['name' => 'ctc.pdf', 'path' => $snapshotPath]],
            'version' => 1,
        ]);
        $signedPdfPath = "compliance-evidence/lto-inventory/{$accreditation->id}/signed.pdf";
        $disk->put($signedPdfPath, 'signed unsold');
        $inventoryTask = $accreditation->inventoryTasks()->create([
            'renewal_cycle' => 1,
            'version' => 1,
            'signed_path' => $signedPdfPath,
            'signed_name' => 'signed.pdf',
            'completed_at' => now(),
        ]);

        // Surviving unrelated accreditation whose inventory file shares a path must protect the file.
        [$keptApp, $keptSite] = $this->createDealer($company, 'Kept LTO Dealer', 'DEL-LTO-KEEP');
        $keptAcc = LtoAccreditation::create([
            'site_id' => $keptSite->id,
            'accreditation_number' => 'LTO-ACC-KEEP',
            'expires_on' => now()->addYear()->toDateString(),
        ]);
        $sharedInvPath = "compliance-evidence/lto-inventory/{$accreditation->id}/shared-inv.pdf";
        $disk->put($sharedInvPath, 'shared inv');
        $accreditation->inventoryTasks()->create([
            'renewal_cycle' => 2,
            'version' => 1,
            'signed_path' => $sharedInvPath,
            'signed_name' => 'shared-inv.pdf',
            'completed_at' => now(),
        ]);
        $keptAcc->inventoryTasks()->create([
            'renewal_cycle' => 1,
            'version' => 1,
            'signed_path' => $sharedInvPath,
            'signed_name' => 'shared-inv.pdf',
            'completed_at' => now(),
        ]);

        $this->actingAs($admin)
            ->delete(route('dnd.dealer-development.destroy'), ['selection' => json_encode([$app->id])])
            ->assertRedirect();

        $this->assertModelMissing($draft);
        $this->assertModelMissing($presetRefDraft);
        $this->assertModelMissing($renewalDraft);
        $this->assertModelMissing($accreditation);
        $this->assertModelMissing($inventoryTask);
        $disk->assertMissing([$draftPath, $snapshotPath, $signedPdfPath]);
        $disk->assertExists([$presetPath, $sharedInvPath]);
        $this->assertModelExists($keptApp);
        $this->assertModelExists($keptAcc);
    }

    public function test_deleting_dealer_removes_string_id_and_legacy_notifications_across_modules(): void
    {
        $admin = User::factory()->admin()->create();
        $bir = User::factory()->bir()->create();
        $sales = User::factory()->state(['system_role' => User::ROLE_SALES_SUPPORT, 'department' => User::defaultDepartmentForRole(User::ROLE_SALES_SUPPORT)])->create();
        $company = $this->createCompany();
        [$target, $targetSite] = $this->createDealer($company, 'Notify Target', 'DEL-NOTIF-1');
        $collidingDealers = [];
        for ($i = 0; $i < 10; $i++) {
            $collidingDealers[] = $this->createDealer($company, "Other {$i}", "DEL-NOTIF-S{$i}");
        }
        [$other, $otherSite] = $collidingDealers[count($collidingDealers) - 1];

        $accreditation = LtoAccreditation::create([
            'site_id' => $targetSite->id,
            'accreditation_number' => 'LTO-NOTIF-1',
            'expires_on' => now()->addDays(15)->toDateString(),
        ]);

        $removedNotifications = [
            $admin->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => DndSupportingDocumentNotification::class,
                'data' => ['dealer_application_id' => (string) $target->id],
            ]),
            $bir->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => 'dnd_company_files_needed',
                'data' => ['site_id' => (string) $targetSite->id],
            ]),
            $admin->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => DndSupportingDocumentNotification::class,
                'data' => [
                    'action_url' => route('dnd.dealer-development.edit', [
                        'dealerApplication' => $target,
                        'section' => 'corporate-documents',
                        'highlight' => CorporateDocument::TYPE_VAT_2303,
                    ]).'#part-d-other-documents',
                ],
            ]),
            $sales->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => 'lto_expiry',
                'data' => ['action_url' => route('sales-support.renewals.show', $accreditation)],
            ]),
            $sales->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => LtoInventoryNotification::class,
                'data' => ['action_url' => route('inventory.tasks.show', ['accreditation' => $accreditation, 'cycle' => 1])],
            ]),
            $sales->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => SalesSupportBusinessPermitNotification::class,
                'data' => ['action_url' => route('sales-support.applications.create', ['dealer' => $target->reference_code]).'#section-business-permit'],
            ]),
        ];

        $keptNotifications = [
            $bir->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => 'dnd_company_files_needed',
                'data' => ['dealer_application_id' => (string) $other->id, 'site_id' => (string) $otherSite->id],
            ]),
            $sales->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => SalesSupportBusinessPermitNotification::class,
                'data' => ['action_url' => route('sales-support.applications.create', ['dealer' => $target->reference_code.'0']).'#section-business-permit'],
            ]),
        ];

        $this->actingAs($admin)
            ->delete(route('dnd.dealer-development.destroy'), ['selection' => json_encode([$target->id])])
            ->assertRedirect();

        foreach ($removedNotifications as $notification) {
            $this->assertDatabaseMissing('notifications', ['id' => $notification->id]);
        }
        foreach ($keptNotifications as $notification) {
            $this->assertDatabaseHas('notifications', ['id' => $notification->id]);
        }
    }

    public function test_future_module_listener_can_clean_records_and_files_atomically_and_rollback_on_failure(): void
    {
        $disk = Storage::fake('local');
        $company = $this->createCompany();
        [$target, $targetSite] = $this->createDealer($company, 'Future Hook Dealer', 'DEL-HOOK-1');
        $futurePath = "future-module/site-{$targetSite->id}/doc.pdf";
        $disk->put($futurePath, 'future evidence');

        $seen = [];
        Event::listen(DealerDevelopmentDeleting::class, function (DealerDevelopmentDeleting $event) use (&$seen, $futurePath): void {
            $seen = $event->siteIds;
            $event->addFilePaths([$futurePath]);
        });

        app(DealerDevelopmentDeletion::class)->delete([$target->id]);
        $this->assertSame([$targetSite->id], $seen);
        $disk->assertMissing($futurePath);

        // Failure inside a listener rolls back dealer deletion cleanly.
        Event::forget(DealerDevelopmentDeleting::class);
        [$rollbackApp, $rollbackSite] = $this->createDealer($company, 'Rollback Dealer', 'DEL-HOOK-2');
        Event::listen(DealerDevelopmentDeleting::class, function (): void {
            throw new RuntimeException('Future module cleanup failed.');
        });

        $this->expectException(RuntimeException::class);
        try {
            app(DealerDevelopmentDeletion::class)->delete([$rollbackApp->id]);
        } finally {
            $this->assertModelExists($rollbackApp);
            $this->assertModelExists($rollbackSite);
        }
    }

    public function test_destroy_preserves_dealer_status_filter_on_redirect(): void
    {
        $admin = User::factory()->admin()->create();
        $company = $this->createCompany();
        [$target] = $this->createDealer($company, 'Closed Dealer', 'DEL-FLT-1');

        $this->actingAs($admin)
            ->delete(route('dnd.dealer-development.destroy', ['dealer_status' => 'closed']), [
                'selection' => json_encode([$target->id]),
            ])
            ->assertRedirect(route('dnd.dealer-development.index', ['dealer_status' => 'closed']));
    }

    private function createCompany(): Company
    {
        return Company::create([
            'legal_name' => 'Deletion Audit Motors Corp.',
            'legal_address' => 'Manila',
            'is_active' => true,
        ]);
    }

    /** @return array{DealerApplication, Site} */
    private function createDealer(Company $company, string $name, string $reference): array
    {
        $site = Site::create([
            'company_id' => $company->id,
            'operating_name' => $name,
            'reference_code' => $reference,
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'created_by' => User::query()->value('id'),
        ]);
        $app = DealerApplication::create([
            'site_id' => $site->id,
            'reference_code' => $reference,
            'status' => 'incomplete',
            'created_by' => User::query()->value('id'),
        ]);

        return [$app, $site];
    }
}
