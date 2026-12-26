<?php

namespace Tests\Feature\PermitsLicenses;

use App\Models\AuditLog;
use App\Models\BusinessPermitApplication;
use App\Models\BusinessPermitSubmission;
use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SiteLease;
use App\Models\SitePermit;
use App\Models\User;
use App\Notifications\SalesSupportBusinessPermitNotification;
use App\Services\PermitsLicenses\PermitComplianceStorage;
use App\Services\PermitsLicenses\PermitsDocumentDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentsDirectoryEvidenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_editable_site_permit_can_be_replaced_and_deleted_with_revision_and_audit(): void
    {
        $this->withoutVite();
        $disk = Storage::fake('local');
        $permitsUser = User::factory()->permitsLicenses()->create();
        $company = Company::create(['legal_name' => 'Evidence Motors', 'legal_address' => 'Manila']);
        $site = Site::create([
            'company_id' => $company->id,
            'reference_code' => 'SITE-EVD-001',
            'operating_name' => 'Evidence Dealer',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'status' => 'active',
        ]);

        $storage = app(PermitComplianceStorage::class);
        $stored = $storage->store(UploadedFile::fake()->create('bfp-old.pdf', 10, 'application/pdf'), "sites/{$site->id}/permits");
        $permit = SitePermit::create([
            'site_id' => $site->id,
            'permit_type' => SitePermit::TYPE_BFP_FSIC,
            'version_number' => 1,
            'is_current' => true,
            'permit_number' => 'FSIC-100',
            'expiry_date' => now()->addMonths(6)->toDateString(),
            ...$stored,
            'uploaded_by' => $permitsUser->id,
        ]);

        $oldPath = $permit->file_path;
        $replaceUrl = route('permits-licenses.documents.evidence.replace', [$site, 'site-permit', $permit->id]);
        $deleteUrl = route('permits-licenses.documents.evidence.destroy', [$site, 'site-permit', $permit->id]);

        $directoryFiles = app(PermitsDocumentDirectory::class)->files($site);
        $entry = $directoryFiles->firstWhere('id', 'permit-'.$permit->id);
        $this->assertNotNull($entry);
        $this->assertSame('Permits & Licenses', $entry['properties']['workflowLabel'] ?? null);
        $this->assertSame(route('permits-licenses.documents.evidence.replace', [$site, 'site-permit', $permit->id], false), $entry['properties']['evidenceUrl'] ?? null);

        $this->actingAs($permitsUser);

        // Stale revision rejected
        $this->patch($replaceUrl, [
            'confirm' => '1',
            'revision' => str_repeat('a', 64),
            'attachment' => UploadedFile::fake()->create('bfp-new.pdf', 12, 'application/pdf'),
        ])->assertSessionHasErrors('revision');
        $disk->assertExists($oldPath);

        // Valid replace succeeds and retires old unreferenced file
        $this->patch($replaceUrl, [
            'confirm' => '1',
            'revision' => hash('sha256', $oldPath),
            'attachment' => UploadedFile::fake()->create('bfp-new.pdf', 12, 'application/pdf'),
        ])->assertRedirect();

        $permit->refresh();
        $this->assertNotSame($oldPath, $permit->file_path);
        $this->assertSame('bfp-new.pdf', $permit->original_file_name);
        $disk->assertMissing($oldPath);
        $disk->assertExists($permit->file_path);
        $this->assertTrue(AuditLog::where('action', 'permits_directory_evidence_replaced')->where('module', AuditLog::MODULE_PERMITS_LICENSES)->exists());

        // Delete succeeds and removes record + file
        $newPath = $permit->file_path;
        $this->delete($deleteUrl, [
            'confirm' => '1',
            'revision' => hash('sha256', $newPath),
        ])->assertRedirect();

        $this->assertDatabaseMissing('site_permits', ['id' => $permit->id]);
        $disk->assertMissing($newPath);
        $this->assertTrue(AuditLog::where('action', 'permits_directory_evidence_deleted')->where('module', AuditLog::MODULE_PERMITS_LICENSES)->exists());
    }

    public function test_unpinned_business_permit_files_can_be_replaced_and_deleted(): void
    {
        Notification::fake();
        $disk = Storage::fake('local');
        $permitsUser = User::factory()->permitsLicenses()->create();
        $salesUser = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $company = Company::create(['legal_name' => 'BP Motors', 'legal_address' => 'Manila']);
        $site = Site::create([
            'company_id' => $company->id,
            'reference_code' => 'SITE-BP-001',
            'operating_name' => 'BP Dealer',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'status' => 'active',
        ]);

        $storage = app(PermitComplianceStorage::class);
        $permitStored = $storage->store(UploadedFile::fake()->create('bp.pdf', 10, 'application/pdf'), "business-permits/site-{$site->id}");
        $receiptStored = $storage->store(UploadedFile::fake()->create('or.pdf', 8, 'application/pdf'), "business-permits/site-{$site->id}/receipt");
        $ctcStored = $storage->store(UploadedFile::fake()->create('ctc.pdf', 8, 'application/pdf'), "business-permits/site-{$site->id}/ctc");

        $app = BusinessPermitApplication::create([
            'site_id' => $site->id,
            'application_reference' => 'BP-2026-0001',
            'application_type' => BusinessPermitApplication::TYPE_NEW,
            'permit_year' => 2026,
            'status' => BusinessPermitApplication::STATUS_ISSUED,
            'started_by' => $permitsUser->id,
            'started_at' => now(),
            'issued_permit_number' => 'BP-100',
            'confirmed_expiry_date' => now()->addMonths(6)->toDateString(),
            'address_check_status' => SitePermit::ADDRESS_MATCHED,
            'permit_file_path' => $permitStored['file_path'],
            'permit_original_file_name' => $permitStored['original_file_name'],
            'permit_file_sha256' => $permitStored['file_sha256'],
            'receipt_number' => 'OR-100',
            'receipt_file_path' => $receiptStored['file_path'],
            'receipt_original_file_name' => $receiptStored['original_file_name'],
            'ctc_status' => BusinessPermitApplication::CTC_OBTAINED,
            'ctc_file_path' => $ctcStored['file_path'],
            'ctc_original_file_name' => $ctcStored['original_file_name'],
        ]);

        $this->actingAs($permitsUser);

        // Replace receipt triggers Sales Support notification
        $oldReceiptPath = $app->receipt_file_path;
        $this->patch(
            route('permits-licenses.documents.evidence.replace', [$site, 'business-permit-file', $app->id]).'?fileType=receipt',
            [
                'confirm' => '1',
                'revision' => hash('sha256', $oldReceiptPath),
                'attachment' => UploadedFile::fake()->create('or-new.pdf', 9, 'application/pdf'),
            ]
        )->assertRedirect();

        $app->refresh();
        $this->assertSame('or-new.pdf', $app->receipt_original_file_name);
        $disk->assertMissing($oldReceiptPath);
        Notification::assertSentTo($salesUser, SalesSupportBusinessPermitNotification::class);

        // Delete CTC resets ctc_status to pending
        $oldCtcPath = $app->ctc_file_path;
        $this->delete(
            route('permits-licenses.documents.evidence.destroy', [$site, 'business-permit-file', $app->id]).'?fileType=ctc',
            [
                'confirm' => '1',
                'revision' => hash('sha256', $oldCtcPath),
            ]
        )->assertRedirect();

        $app->refresh();
        $this->assertNull($app->ctc_file_path);
        $this->assertSame(BusinessPermitApplication::CTC_PENDING, $app->ctc_status);
        $disk->assertMissing($oldCtcPath);
    }

    public function test_shared_corporate_document_requires_shared_confirmation_for_replace_and_blocks_delete(): void
    {
        $disk = Storage::fake('local');
        $permitsUser = User::factory()->permitsLicenses()->create();
        $company = Company::create(['legal_name' => 'Shared Corp', 'legal_address' => 'Manila', 'is_active' => true]);
        $site = Site::create([
            'company_id' => $company->id,
            'reference_code' => 'SITE-CORP-001',
            'operating_name' => 'Corp Dealer',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'status' => 'active',
        ]);

        $storage = app(PermitComplianceStorage::class);
        $stored = $storage->store(UploadedFile::fake()->create('vat-v1.pdf', 10, 'application/pdf'), "corporate-documents/company-{$company->id}/vat_2303");
        $doc = CorporateDocument::create([
            'company_id' => $company->id,
            'document_type' => CorporateDocument::TYPE_VAT_2303,
            'version_number' => 1,
            'document_label' => 'VAT Registration (Form 2303)',
            'file_path' => $stored['file_path'],
            'original_file_name' => 'vat-v1.pdf',
            'stored_file_name' => 'vat-v1.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 1024,
            'file_sha256' => $stored['file_sha256'],
            'is_current' => true,
            'current_key' => $company->id.':'.CorporateDocument::TYPE_VAT_2303,
            'uploaded_by' => $permitsUser->id,
        ]);

        $entry = app(PermitsDocumentDirectory::class)->files($site)->firstWhere('id', 'corporate-'.$doc->id);
        $this->assertTrue($entry['properties']['sharedCompany'] ?? false);
        $this->assertArrayNotHasKey('evidenceUrl', $entry['properties']);
        $this->assertArrayNotHasKey('deleteUrl', $entry['properties']);

        $this->actingAs($permitsUser);

        // Delete is rejected
        $this->delete(route('permits-licenses.documents.evidence.destroy', [$site, 'corporate-document', $doc->id]), [
            'confirm' => '1',
            'revision' => hash('sha256', $doc->file_path),
        ])->assertSessionHasErrors('confirm');
        $this->assertTrue($doc->fresh()->is_current);

        // Replace without confirm_shared is rejected
        $this->patch(route('permits-licenses.documents.evidence.replace', [$site, 'corporate-document', $doc->id]), [
            'confirm' => '1',
            'revision' => hash('sha256', $doc->file_path),
            'attachment' => UploadedFile::fake()->create('vat-v2.pdf', 11, 'application/pdf'),
        ])->assertSessionHasErrors('confirm_shared');

        // Replace with confirm_shared creates v2 and supersedes v1
        $this->patch(route('permits-licenses.documents.evidence.replace', [$site, 'corporate-document', $doc->id]), [
            'confirm' => '1',
            'confirm_shared' => '1',
            'revision' => hash('sha256', $doc->file_path),
            'attachment' => UploadedFile::fake()->create('vat-v2.pdf', 11, 'application/pdf'),
        ])->assertRedirect();

        $doc->refresh();
        $this->assertFalse($doc->is_current);
        $this->assertNotNull($doc->superseded_by_id);
        $v2 = CorporateDocument::findOrFail($doc->superseded_by_id);
        $this->assertTrue($v2->is_current);
        $this->assertSame(2, $v2->version_number);
        $disk->assertExists($v2->file_path);
    }

    public function test_guards_block_closed_dealers_historical_versions_snapshot_pinned_files_and_dnd_origin_files(): void
    {
        $disk = Storage::fake('local');
        $permitsUser = User::factory()->permitsLicenses()->create();
        $dndUser = User::factory()->dnd()->create();
        $company = Company::create(['legal_name' => 'Guard Motors', 'legal_address' => 'Manila']);
        $site = Site::create([
            'company_id' => $company->id,
            'reference_code' => 'SITE-GRD-001',
            'operating_name' => 'Guard Dealer',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'status' => 'active',
        ]);

        // DND-origin SiteFile (no replace/delete URLs)
        $noaPath = "dnd-sites/{$site->id}/noa.pdf";
        $disk->put($noaPath, 'noa');
        $noaFile = SiteFile::create([
            'site_id' => $site->id,
            'context' => 'noa_award_file_input',
            'original_file_name' => 'noa.pdf',
            'file_path' => $noaPath,
            'mime_type' => 'application/pdf',
            'file_size' => 10,
            'uploaded_by' => $dndUser->id,
        ]);
        $taxPath = "dnd-sites/{$site->id}/tax.pdf";
        $disk->put($taxPath, 'tax');
        $taxFile = SiteFile::create([
            'site_id' => $site->id,
            'context' => 'tax_declaration_file_input',
            'original_file_name' => 'tax.pdf',
            'file_path' => $taxPath,
            'mime_type' => 'application/pdf',
            'file_size' => 10,
            'uploaded_by' => $dndUser->id,
        ]);
        $lease = SiteLease::create([
            'site_id' => $site->id,
            'site_address' => 'Manila',
            'tax_declaration_file_id' => $taxFile->id,
        ]);
        $site->update(['current_lease_id' => $lease->id]);
        $taxFile->update(['site_lease_id' => $lease->id]);
        DealerApplication::create([
            'site_id' => $site->id,
            'reference_code' => 'DA-2026-001',
            'status' => 'in_progress',
            'noa_file_id' => $noaFile->id,
            'noa_status' => 'signed_and_notarized',
            'created_by' => $dndUser->id,
        ]);

        $storage = app(PermitComplianceStorage::class);
        $histStored = $storage->store(UploadedFile::fake()->create('bfp-v1.pdf', 10, 'application/pdf'), "sites/{$site->id}/permits");
        $historicalPermit = SitePermit::create([
            'site_id' => $site->id,
            'permit_type' => SitePermit::TYPE_BFP_FSIC,
            'version_number' => 1,
            'is_current' => false,
            'permit_number' => 'FSIC-OLD',
            ...$histStored,
            'uploaded_by' => $permitsUser->id,
        ]);

        $pinnedStored = $storage->store(UploadedFile::fake()->create('sanitary.pdf', 10, 'application/pdf'), "sites/{$site->id}/permits");
        $pinnedPermit = SitePermit::create([
            'site_id' => $site->id,
            'permit_type' => SitePermit::TYPE_SANITARY_PERMIT,
            'version_number' => 1,
            'is_current' => true,
            'permit_number' => 'SAN-PINNED',
            ...$pinnedStored,
            'uploaded_by' => $permitsUser->id,
        ]);

        $bpApp = BusinessPermitApplication::create([
            'site_id' => $site->id,
            'application_reference' => 'BP-2026-0099',
            'application_type' => BusinessPermitApplication::TYPE_NEW,
            'permit_year' => 2026,
            'status' => BusinessPermitApplication::STATUS_SUBMITTED,
            'started_by' => $permitsUser->id,
            'started_at' => now(),
        ]);

        BusinessPermitSubmission::create([
            'business_permit_application_id' => $bpApp->id,
            'submission_number' => 1,
            'submitted_at' => now(),
            'submitted_by' => $permitsUser->id,
            'checklist_snapshot' => [
                'items' => [
                    'sanitary_permit' => [
                        'permit' => [
                            'id' => $pinnedPermit->id,
                            'file_path' => $pinnedPermit->file_path,
                        ],
                    ],
                ],
            ],
        ]);

        $files = app(PermitsDocumentDirectory::class)->files($site);
        $dndEntry = $files->firstWhere('id', 'dnd-site-file-'.$taxFile->id);
        $this->assertNotNull($dndEntry);
        $this->assertArrayNotHasKey('properties', $dndEntry);

        $pinnedEntry = $files->firstWhere('id', 'permit-'.$pinnedPermit->id);
        $this->assertNotNull($pinnedEntry);
        $this->assertArrayNotHasKey('properties', $pinnedEntry);

        // Role check: DND user cannot mutate Permits evidence
        $this->actingAs($dndUser)
            ->delete(route('permits-licenses.documents.evidence.destroy', [$site, 'site-permit', $pinnedPermit->id]), [
                'confirm' => '1',
                'revision' => hash('sha256', $pinnedPermit->file_path),
            ])->assertForbidden();

        $this->actingAs($permitsUser);

        // Historical version rejected
        $this->delete(route('permits-licenses.documents.evidence.destroy', [$site, 'site-permit', $historicalPermit->id]), [
            'confirm' => '1',
            'revision' => hash('sha256', $historicalPermit->file_path),
        ])->assertSessionHasErrors('confirm');
        $disk->assertExists($historicalPermit->file_path);

        // Snapshot-pinned permit rejected
        $this->delete(route('permits-licenses.documents.evidence.destroy', [$site, 'site-permit', $pinnedPermit->id]), [
            'confirm' => '1',
            'revision' => hash('sha256', $pinnedPermit->file_path),
        ])->assertSessionHasErrors('confirm');
        $disk->assertExists($pinnedPermit->file_path);

        // Closed dealer blocks mutations
        $site->forceFill(['dealer_operational_status' => Site::DEALER_STATUS_CLOSED])->save();
        $this->delete(route('permits-licenses.documents.evidence.destroy', [$site, 'site-permit', $pinnedPermit->id]), [
            'confirm' => '1',
            'revision' => hash('sha256', $pinnedPermit->file_path),
        ])->assertForbidden();
    }
}
