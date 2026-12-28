<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\LtoAccreditation;
use App\Models\LtoPreset;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SalesSupportLtoPresetsTest extends TestCase
{
    use RefreshDatabase;

    public function test_documents_directory_root_shows_lto_presets_section_and_default_seeded_presets(): void
    {
        $this->withoutVite();
        Storage::fake('local');

        $sales = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $admin = User::factory()->admin()->create();

        // Root renders LTO Presets section with both default folders even with 0 dealerships
        $this->actingAs($sales)->get(route('sales-support.documents.index'))->assertOk()
            ->assertSee('LTO Presets')
            ->assertSeeInOrder(['Authorized Representatives', '1 preset', 'Corporate Secretaries', '1 preset'], false);

        // Authorized Representatives folder shows Corazon G. Ortega with aligned directory labels + upload timestamp
        $repUrl = route('sales-support.documents.presets.index', LtoPreset::SLUG_AUTHORIZED_REPRESENTATIVES);
        $this->actingAs($sales)->get($repUrl)->assertOk()
            ->assertSee('Authorized Representatives')
            ->assertSee('New Preset')
            ->assertDontSee('popovertarget="directory-create-menu"', false)
            ->assertSee('Corazon G. Ortega')
            ->assertSee('VP Sales Support')
            ->assertSee('2280 Chino Roces Avenue Extension Magallanes Makati City')
            ->assertSee('Authorized ID')
            ->assertSee('Corazon_Ortega_Gateway_ID.pdf')
            ->assertSee('Uploaded ');

        // Corporate Secretaries folder shows Cesario B. Bruan Jr. with aligned directory labels + upload timestamp
        $secUrl = route('sales-support.documents.presets.index', LtoPreset::SLUG_CORPORATE_SECRETARIES);
        $this->actingAs($sales)->get($secUrl)->assertOk()
            ->assertSee('Corporate Secretaries')
            ->assertSee('New Preset')
            ->assertSee('Cesario B. Bruan Jr.')
            ->assertSee('Corporate Secretary ID')
            ->assertSee('Cesario_Bruan_Gateway_ID.pdf')
            ->assertSee('Uploaded ');

        // Both default PDFs stream cleanly for sales_support and system_admin
        $corazon = LtoPreset::forCategory(LtoPreset::CATEGORY_AUTHORIZED_REPRESENTATIVE)->firstOrFail();
        $cesario = LtoPreset::forCategory(LtoPreset::CATEGORY_CORPORATE_SECRETARY)->firstOrFail();

        $corazonFile = route('sales-support.documents.presets.file', [$corazon, 'id', $corazon->id_documents[0]['id']]);
        $cesarioFile = route('sales-support.documents.presets.file', [$cesario, 'id', $cesario->id_documents[0]['id']]);

        $this->actingAs($sales)->get($corazonFile.'?preview=1')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($admin)->get($corazonFile.'?download=1')->assertOk()
            ->assertDownload('Corazon_Ortega_Gateway_ID.pdf');
        $this->actingAs($sales)->get($cesarioFile.'?download=1')->assertOk()
            ->assertDownload('Cesario_Bruan_Gateway_ID.pdf');
    }

    public function test_sales_support_can_create_edit_and_delete_authorized_representative_preset_with_multiple_ids_and_syncs_lto_forms(): void
    {
        $this->withoutVite();
        Storage::fake('local');

        $sales = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $storeUrl = route('sales-support.documents.presets.store', LtoPreset::SLUG_AUTHORIZED_REPRESENTATIVES);

        // Validation: missing required fields & IDs
        $this->actingAs($sales)->post($storeUrl, [])
            ->assertSessionHasErrors(['name', 'designation', 'residential_address', 'id_documents']);

        // Create with 2 IDs (1 PDF + 1 JPG image)
        $this->actingAs($sales)->post($storeUrl, [
            'name' => 'Carlos M. Ramirez',
            'designation' => 'Operations Director',
            'residential_address' => 'Suite 1204, Makati Corporate Center, Ayala Ave, Makati City',
            'id_documents' => [
                UploadedFile::fake()->create('carlos-gov-id.pdf', 12, 'application/pdf'),
                UploadedFile::fake()->image('carlos-company-id.jpg', 300, 200),
            ],
        ])->assertSessionHasNoErrors()->assertRedirect(route('sales-support.documents.presets.index', LtoPreset::SLUG_AUTHORIZED_REPRESENTATIVES));

        $preset = LtoPreset::where('name', 'Carlos M. Ramirez')->firstOrFail();
        $this->assertCount(2, $preset->id_documents);
        $this->assertDatabaseHas('audit_logs', [
            'module' => AuditLog::MODULE_SALES_SUPPORT,
            'action' => 'lto_preset_created',
        ]);

        // Index renders both PDF icon and image thumbnail
        $this->actingAs($sales)->get(route('sales-support.documents.presets.index', LtoPreset::SLUG_AUTHORIZED_REPRESENTATIVES))
            ->assertOk()
            ->assertSee('Carlos M. Ramirez')
            ->assertSee('carlos-gov-id.pdf')
            ->assertSee('carlos-company-id.jpg')
            ->assertSee('<img src="'.route('sales-support.documents.presets.file', [$preset, 'id', $preset->id_documents[1]['id'], 'preview' => 1]).'"', false);

        // Syncs into LTO Application & LTO Renewal views
        $company = Company::create(['legal_name' => 'Gateway Preset Sync Corp.', 'legal_address' => 'Makati']);
        $site = $company->sites()->create([
            'reference_code' => Site::nextReferenceCode(),
            'operating_name' => 'Gateway Makati',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'status' => 'active',
        ]);
        $bpPath = "dnd-sites/{$site->id}/bp.pdf";
        $noaPath = "dnd-sites/{$site->id}/noa.pdf";
        Storage::disk('local')->put($bpPath, '%PDF-1.4 bp');
        Storage::disk('local')->put($noaPath, '%PDF-1.4 noa');
        $bpFile = $site->files()->create(['context' => 'bp_file', 'original_file_name' => 'bp.pdf', 'file_path' => $bpPath]);
        $noaFile = $site->files()->create(['context' => 'noa_award_file_input', 'original_file_name' => 'noa.pdf', 'file_path' => $noaPath]);
        $dealer = DealerApplication::create([
            'reference_code' => $site->reference_code,
            'site_id' => $site->id,
            'bp_status' => 'approved',
            'bp_file_id' => $bpFile->id,
            'noa_status' => 'signed_and_notarized',
            'noa_file_id' => $noaFile->id,
        ]);
        $accreditation = LtoAccreditation::create([
            'site_id' => $site->id,
            'accreditation_number' => 'LTO-SYNC-01',
            'expires_on' => '2026-12-31',
        ]);

        $this->actingAs($sales)->get(route('sales-support.applications.create', ['dealer' => $dealer->reference_code]))
            ->assertOk()
            ->assertSee('Carlos M. Ramirez');
        $this->actingAs($sales)->get(route('sales-support.renewals.show', $accreditation))
            ->assertOk()
            ->assertSee('Carlos M. Ramirez');

        // Edit: cannot remove all IDs without adding a replacement
        $updateUrl = route('sales-support.documents.presets.update', [LtoPreset::SLUG_AUTHORIZED_REPRESENTATIVES, $preset]);
        $this->actingAs($sales)->patch($updateUrl, [
            'name' => 'Carlos M. Ramirez',
            'designation' => 'VP Operations',
            'residential_address' => 'Suite 1204, Makati Corporate Center',
            'remove_id_document_ids' => array_column($preset->id_documents, 'id'),
        ])->assertSessionHasErrors('id_documents');

        // Edit: remove first ID and append a new PNG ID
        $removedPath = $preset->id_documents[0]['path'];
        $keptId = $preset->id_documents[1]['id'];
        $this->actingAs($sales)->patch($updateUrl, [
            'name' => 'Carlos M. Ramirez',
            'designation' => 'VP Operations',
            'residential_address' => 'Suite 1204, Makati Corporate Center',
            'remove_id_document_ids' => [$preset->id_documents[0]['id']],
            'id_documents' => [
                UploadedFile::fake()->image('carlos-passport.png', 200, 200),
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $preset->refresh();
        $this->assertSame('VP Operations', $preset->designation);
        $this->assertCount(2, $preset->id_documents);
        $this->assertSame($keptId, $preset->id_documents[0]['id']);
        $this->assertSame('carlos-passport.png', $preset->id_documents[1]['name']);
        Storage::disk('local')->assertMissing($removedPath);

        // Delete preset cleans up uploaded files
        $pathsToDelete = $preset->storedPaths();
        $this->actingAs($sales)->delete(route('sales-support.documents.presets.destroy', [LtoPreset::SLUG_AUTHORIZED_REPRESENTATIVES, $preset]), [
            'confirm' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseMissing('lto_presets', ['id' => $preset->id]);
        foreach ($pathsToDelete as $path) {
            Storage::disk('local')->assertMissing($path);
        }
    }

    public function test_corporate_secretary_preset_supports_certificate_and_multiple_ids_and_enforces_access_control(): void
    {
        $this->withoutVite();
        Storage::fake('local');

        $sales = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $storeUrl = route('sales-support.documents.presets.store', LtoPreset::SLUG_CORPORATE_SECRETARIES);

        $this->actingAs($sales)->post($storeUrl, [
            'name' => 'Mariel R. Bautista',
            'designation' => 'Corporate Secretary',
            'secretary_certificate' => UploadedFile::fake()->create('sec-cert-mariel.pdf', 15, 'application/pdf'),
            'id_documents' => [
                UploadedFile::fake()->image('mariel-id-front.jpg', 320, 200),
                UploadedFile::fake()->create('mariel-id-back.pdf', 10, 'application/pdf'),
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $preset = LtoPreset::where('name', 'Mariel R. Bautista')->firstOrFail();
        $this->assertNotNull($preset->secretary_certificate);
        $this->assertCount(2, $preset->id_documents);

        // Certificate and IDs stream properly
        $certUrl = route('sales-support.documents.presets.file', [$preset, 'certificate', $preset->secretary_certificate['id'], 'download' => 1]);
        $this->actingAs($sales)->get($certUrl)->assertOk()->assertDownload('sec-cert-mariel.pdf');

        // Cross-category update returns 404
        $this->actingAs($sales)->patch(
            route('sales-support.documents.presets.update', [LtoPreset::SLUG_AUTHORIZED_REPRESENTATIVES, $preset]),
            ['name' => 'Wrong Category', 'designation' => 'X', 'residential_address' => 'Y'],
        )->assertNotFound();

        // Unauthorized roles get 403
        foreach ([
            User::factory()->dnd()->create(),
            User::factory()->permitsLicenses()->create(),
            User::factory()->bir()->create(),
            User::factory()->inventory()->create(),
        ] as $denied) {
            $this->actingAs($denied)
                ->get(route('sales-support.documents.presets.index', LtoPreset::SLUG_CORPORATE_SECRETARIES))
                ->assertForbidden();
            $this->actingAs($denied)->get($certUrl)->assertForbidden();
        }

        // Disabled feature flag returns 404
        config(['compliance.features.sales_support' => false]);
        $this->actingAs($sales)
            ->get(route('sales-support.documents.presets.index', LtoPreset::SLUG_CORPORATE_SECRETARIES))
            ->assertNotFound();
    }

    public function test_applying_presets_auto_populates_lto_application_and_renewal_fields_securely(): void
    {
        $this->withoutVite();
        Storage::fake('local');

        $sales = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $company = Company::create(['legal_name' => 'Gateway Auto Apply Corp.', 'legal_address' => 'Cebu']);
        $site = $company->sites()->create([
            'reference_code' => Site::nextReferenceCode(),
            'operating_name' => 'Gateway Cebu Auto',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'status' => 'active',
        ]);
        $bpPath = "dnd-sites/{$site->id}/bp.pdf";
        $noaPath = "dnd-sites/{$site->id}/noa.pdf";
        Storage::disk('local')->put($bpPath, '%PDF-1.4 bp');
        Storage::disk('local')->put($noaPath, '%PDF-1.4 noa');
        $bpFile = $site->files()->create(['context' => 'bp_file', 'original_file_name' => 'bp.pdf', 'file_path' => $bpPath]);
        $noaFile = $site->files()->create(['context' => 'noa_award_file_input', 'original_file_name' => 'noa.pdf', 'file_path' => $noaPath]);
        $dealer = DealerApplication::create([
            'reference_code' => $site->reference_code,
            'site_id' => $site->id,
            'bp_status' => 'approved',
            'bp_file_id' => $bpFile->id,
            'noa_status' => 'signed_and_notarized',
            'noa_file_id' => $noaFile->id,
        ]);
        $accreditation = LtoAccreditation::create([
            'site_id' => $site->id,
            'accreditation_number' => 'LTO-AUTO-01',
            'expires_on' => '2026-12-31',
        ]);

        // Create a multi-ID Corporate Secretary preset with BOTH Secretary's Certificate and 2 IDs
        $this->actingAs($sales)->post(route('sales-support.documents.presets.store', LtoPreset::SLUG_CORPORATE_SECRETARIES), [
            'name' => 'Elena S. De Guzman',
            'designation' => 'Corporate Secretary',
            'secretary_certificate' => UploadedFile::fake()->create('elena-sec-cert.pdf', 12, 'application/pdf'),
            'id_documents' => [
                UploadedFile::fake()->create('elena-id-1.pdf', 10, 'application/pdf'),
                UploadedFile::fake()->image('elena-id-2.jpg', 200, 200),
            ],
        ])->assertSessionHasNoErrors();

        $corazon = LtoPreset::forCategory(LtoPreset::CATEGORY_AUTHORIZED_REPRESENTATIVE)->firstOrFail();
        $cesario = LtoPreset::where('name', 'Cesario B. Bruan Jr.')->firstOrFail();
        $elena = LtoPreset::where('name', 'Elena S. De Guzman')->firstOrFail();

        // LTO Application & Renewal pages expose Secretary Preset Picker dialog
        $this->actingAs($sales)->get(route('sales-support.applications.create', ['dealer' => $dealer->reference_code]))
            ->assertOk()
            ->assertSee('ltoSecretaryPresetPickerDialog')
            ->assertSee('Elena S. De Guzman')
            ->assertSee('Cesario B. Bruan Jr.');
        $this->actingAs($sales)->get(route('sales-support.renewals.show', $accreditation))
            ->assertOk()
            ->assertSee('ltoSecretaryPresetPickerDialog')
            ->assertSee('Elena S. De Guzman');

        // 1. Apply Corazon preset to New LTO Application -> authorized_signatory_ids
        $appSave = fn (string $item) => route('sales-support.applications.save', ['item' => $item, 'dealer' => $dealer->reference_code]);
        $repResp = $this->actingAs($sales)->postJson($appSave('authorized_signatory_ids'), [
            'version' => 0,
            'preset_id' => $corazon->id,
        ])->assertOk()
            ->assertJsonPath('version', 1)
            ->assertJsonPath('files.0.name', 'Corazon_Ortega_Gateway_ID.pdf');
        $this->actingAs($sales)->get($repResp->json('files.0.url'))->assertOk()->assertDownload('Corazon_Ortega_Gateway_ID.pdf');

        // 2. Apply Elena Corporate Secretary preset -> BOTH secretary_certificate AND 2 corporate_secretary_ids
        $this->actingAs($sales)->postJson($appSave('secretary_certificate'), [
            'version' => 0,
            'preset_id' => $elena->id,
        ])->assertOk()
            ->assertJsonPath('files.0.name', 'elena-sec-cert.pdf');

        $this->actingAs($sales)->postJson($appSave('corporate_secretary_ids'), [
            'version' => 0,
            'preset_id' => $elena->id,
        ])->assertOk()
            ->assertJsonCount(2, 'files')
            ->assertJsonPath('files.0.name', 'elena-id-1.pdf')
            ->assertJsonPath('files.1.name', 'elena-id-2.jpg');

        // Subset preset_file_ids lets user remove one staged ID before clicking Save & Upload
        $this->actingAs($sales)->postJson($appSave('corporate_secretary_ids'), [
            'version' => 1,
            'preset_id' => $elena->id,
            'preset_file_ids' => [$elena->id_documents[1]['id']],
        ])->assertOk()
            ->assertJsonCount(1, 'files')
            ->assertJsonPath('files.0.name', 'elena-id-2.jpg');

        // 3. Apply presets on LTO Renewal -> authorized_signatory_ids, secretary_certificate, corporate_secretary_ids
        $renSave = fn (string $item) => route('sales-support.renewals.save', [$accreditation, $item, 'cycle' => 1]);
        $this->actingAs($sales)->postJson($renSave('authorized_signatory_ids'), [
            'version' => 0,
            'preset_id' => $corazon->id,
        ])->assertOk()->assertJsonPath('files.0.name', 'Corazon_Ortega_Gateway_ID.pdf');

        $this->actingAs($sales)->postJson($renSave('secretary_certificate'), [
            'version' => 0,
            'preset_id' => $elena->id,
        ])->assertOk()->assertJsonPath('files.0.name', 'elena-sec-cert.pdf');

        $this->actingAs($sales)->postJson($renSave('corporate_secretary_ids'), [
            'version' => 0,
            'preset_id' => $elena->id,
        ])->assertOk()->assertJsonCount(2, 'files');

        // 4. Security / abuse cases:
        // Cross-category preset rejected (Corporate Secretary preset on authorized_signatory_ids)
        $this->actingAs($sales)->postJson($appSave('authorized_signatory_ids'), [
            'version' => 1,
            'preset_id' => $elena->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('preset_id');

        // Cross-category preset rejected (Authorized Representative preset on secretary_certificate)
        $this->actingAs($sales)->postJson($appSave('secretary_certificate'), [
            'version' => 1,
            'preset_id' => $corazon->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('preset_id');

        // Preset without secretary_certificate rejected on secretary_certificate, allowed on corporate_secretary_ids
        $this->actingAs($sales)->postJson($appSave('secretary_certificate'), [
            'version' => 1,
            'preset_id' => $cesario->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('preset_id');

        // Preset prohibited on non-preset items (invoice)
        $this->actingAs($sales)->postJson($appSave('invoice'), [
            'version' => 0,
            'preset_id' => $corazon->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('preset_id');

        // Deleting Elena's preset preserves the copied files on the LTO application
        $this->actingAs($sales)->delete(route('sales-support.documents.presets.destroy', [LtoPreset::SLUG_CORPORATE_SECRETARIES, $elena]), [
            'confirm' => '1',
        ])->assertRedirect();
        $this->actingAs($sales)->get(route('sales-support.applications.file', [
            'secretary_certificate', 0, 'version' => 1, 'dealer' => $dealer->reference_code,
        ]))->assertOk()->assertDownload('elena-sec-cert.pdf');
    }

    public function test_preset_file_streaming_enforces_sandbox_csp_path_confinement_and_protects_default_fixtures(): void
    {
        $this->withoutVite();
        Storage::fake('local');

        $sales = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $corazon = LtoPreset::forCategory(LtoPreset::CATEGORY_AUTHORIZED_REPRESENTATIVE)->firstOrFail();
        $corazon->ensureFixturesOnDisk();

        // Inline preview includes CSP sandbox and nosniff
        $previewUrl = route('sales-support.documents.presets.file', [$corazon, 'id', $corazon->id_documents[0]['id'], 'preview' => 1]);
        $this->actingAs($sales)->get($previewUrl)
            ->assertOk()
            ->assertHeader('Content-Security-Policy', 'sandbox')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Type', 'application/pdf');

        // Tampered out-of-root path returns 404
        Storage::disk('local')->put('dnd-sites/private.pdf', "%PDF-1.4\n%%EOF");
        $tampered = LtoPreset::create([
            'category' => LtoPreset::CATEGORY_AUTHORIZED_REPRESENTATIVE,
            'name' => 'Tampered Preset',
            'designation' => 'Manager',
            'residential_address' => 'Manila',
            'id_documents' => [[
                'id' => 'escaped-id',
                'path' => 'dnd-sites/private.pdf',
                'name' => 'private.pdf',
                'mime' => 'application/pdf',
            ]],
        ]);
        $this->actingAs($sales)
            ->get(route('sales-support.documents.presets.file', [$tampered, 'id', 'escaped-id', 'preview' => 1]))
            ->assertNotFound();

        // Non-PDF/image content returns 415 on inline preview
        Storage::disk('local')->put('sales-support/lto-presets/authorized-representatives/bad.html', '<html><script>alert(1)</script></html>');
        $htmlPreset = LtoPreset::create([
            'category' => LtoPreset::CATEGORY_AUTHORIZED_REPRESENTATIVE,
            'name' => 'HTML Preset',
            'designation' => 'Manager',
            'residential_address' => 'Manila',
            'id_documents' => [[
                'id' => 'html-id',
                'path' => 'sales-support/lto-presets/authorized-representatives/bad.html',
                'name' => 'bad.html',
                'mime' => 'application/pdf',
            ]],
        ]);
        $this->actingAs($sales)
            ->get(route('sales-support.documents.presets.file', [$htmlPreset, 'id', 'html-id', 'preview' => 1]))
            ->assertStatus(415);

        // Deleting a default preset does not delete the protected default fixture PDF on disk
        $defaultPath = $corazon->id_documents[0]['path'];
        Storage::disk('local')->assertExists($defaultPath);
        $this->actingAs($sales)->delete(
            route('sales-support.documents.presets.destroy', [LtoPreset::SLUG_AUTHORIZED_REPRESENTATIVES, $corazon]),
            ['confirm' => '1'],
        )->assertRedirect();
        Storage::disk('local')->assertExists($defaultPath);
    }

    public function test_edit_validation_failure_reopens_preset_modal_in_edit_mode(): void
    {
        $this->withoutVite();
        Storage::fake('local');

        $sales = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $corazon = LtoPreset::forCategory(LtoPreset::CATEGORY_AUTHORIZED_REPRESENTATIVE)->firstOrFail();
        $indexUrl = route('sales-support.documents.presets.index', LtoPreset::SLUG_AUTHORIZED_REPRESENTATIVES);
        $updateUrl = route('sales-support.documents.presets.update', [LtoPreset::SLUG_AUTHORIZED_REPRESENTATIVES, $corazon]);

        $response = $this->actingAs($sales)->followingRedirects()->from($indexUrl)->patch($updateUrl, [
            '_preset_modal' => '1',
            '_preset_mode' => 'edit',
            '_preset_id' => (string) $corazon->id,
            'name' => 'Corazon G. Ortega',
            'designation' => 'VP Sales Support',
            'residential_address' => 'Makati',
            'remove_id_document_ids' => [$corazon->id_documents[0]['id']],
        ]);

        $response->assertOk()
            ->assertSee('\u0022mode\u0022:\u0022edit\u0022', false)
            ->assertSee('\u0022id\u0022:'.$corazon->id, false);
    }

    public function test_authorized_representative_presets_support_json_crud_including_editing_default_preset(): void
    {
        $this->withoutVite();
        Storage::fake('local');

        $sales = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $defaultPreset = LtoPreset::forCategory(LtoPreset::CATEGORY_AUTHORIZED_REPRESENTATIVE)->firstOrFail();

        // Create via JSON with ID document
        $created = $this->actingAs($sales)->postJson(
            route('sales-support.documents.presets.store', LtoPreset::SLUG_AUTHORIZED_REPRESENTATIVES),
            [
                'name' => 'Marco D. Reyes',
                'designation' => 'Regional Manager',
                'residential_address' => '45 Ayala Avenue, Makati City',
                'id_documents' => [
                    UploadedFile::fake()->create('marco-id.pdf', 12, 'application/pdf'),
                ],
            ],
        )->assertCreated()
            ->assertJsonPath('is_directory', true)
            ->assertJsonPath('representative', 'Marco D. Reyes')
            ->assertJsonCount(1, 'id_documents');

        $presetId = $created->json('preset_id');

        // Edit default preset directly via JSON
        $this->actingAs($sales)->patchJson(
            route('sales-support.documents.presets.update', [LtoPreset::SLUG_AUTHORIZED_REPRESENTATIVES, $defaultPreset]),
            [
                'name' => 'Corazon G. Ortega',
                'designation' => 'SVP Sales Support',
                'residential_address' => '2280 Chino Roces Ave, Makati City',
            ],
        )->assertOk()
            ->assertJsonPath('designation', 'SVP Sales Support')
            ->assertJsonPath('is_default', true);

        // Delete created preset via JSON
        $this->actingAs($sales)->deleteJson(
            route('sales-support.documents.presets.destroy', [LtoPreset::SLUG_AUTHORIZED_REPRESENTATIVES, $presetId]),
            ['confirm' => '1'],
        )->assertOk()->assertJsonPath('deleted', $presetId);

        $this->assertDatabaseMissing('lto_presets', ['id' => $presetId]);
    }
}
