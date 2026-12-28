<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\LtoDraftItem;
use App\Models\Site;
use App\Models\SitePermit;
use App\Models\User;
use App\Services\Dnd\CompletedDealerDossier;
use App\Services\Dnd\DndFileRequestInbox;
use App\Services\Dnd\DocumentDirectory;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use Database\Seeders\CompanyDocumentRosterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ConfirmsDealerAward;
use Tests\TestCase;

class DealerDevelopmentCreateTest extends TestCase
{
    use ConfirmsDealerAward;
    use RefreshDatabase;

    public function test_dealer_reference_is_shared_and_legacy_drafts_follow_the_site_number(): void
    {
        $user = User::factory()->dnd()->create();
        $this->actingAs($user)->postJson(route('dnd.dealer-development.store'),
            $this->identityPayload($this->createCompany(), 'North') + ['submit_action' => 'progress'])->assertOk();
        $dealer = DealerApplication::sole();
        $site = $dealer->site;
        $year = now('Asia/Manila')->year;
        $this->assertSame("DEALER-{$year}-001", $site->reference_code);
        $this->assertSame($site->reference_code, $dealer->reference_code);

        $site->update(['reference_code' => "SITE-{$year}-048"]);
        $dealer->update(['reference_code' => "DD-{$year}-046"]);
        foreach ([$dealer->reference_code, LtoDraftItem::renewalReference($site->reference_code)] as $reference) {
            LtoDraftItem::create([
                'user_id' => $user->id, 'reference' => $reference, 'item_key' => 'confirmation',
                'fields' => [], 'files' => [], 'version' => 1,
            ]);
        }
        DB::table('permit_reference_sequences')->insert([
            'prefix' => "SITE-{$year}-", 'last_number' => 50,
        ]);
        (require database_path('migrations/2026_12_16_000001_unify_dealer_references.php'))->up();

        $expected = "DEALER-{$year}-048";
        $this->assertSame($expected, $site->refresh()->reference_code);
        $this->assertSame($expected, $dealer->refresh()->reference_code);
        $this->assertEqualsCanonicalizing([$expected, "RENEWAL:{$expected}"], LtoDraftItem::pluck('reference')->all());
        $this->assertSame("DEALER-{$year}-051", Site::nextReferenceCode());
    }

    public function test_only_system_admin_can_delete_selected_development_records(): void
    {
        $disk = Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $admin = User::factory()->admin()->create();
        $company = $this->createCompany();
        $this->actingAs($dnd);
        foreach (['North', 'East', 'West'] as $name) {
            $this->postJson(route('dnd.dealer-development.store'), $this->identityPayload($company, $name)
                + ['submit_action' => 'progress'])->assertOk();
        }
        [$north, $east, $west] = DealerApplication::orderBy('id')->get()->all();
        $eastSite = $east->site;
        $westSite = $west->site;
        $east->update(['status' => 'completed']);
        $corporateFolder = "compliance-evidence/corporate-documents/company-{$company->id}/gis";
        $siteDocumentPath = $corporateFolder.'/site/document.pdf';
        $sharedDocumentPath = $corporateFolder.'/shared/document.pdf';
        foreach ([[$eastSite->id, $siteDocumentPath, 1], [$eastSite->id, $sharedDocumentPath, 2], [null, $sharedDocumentPath, 1]] as [$siteId, $path, $version]) {
            $disk->put($path, 'corporate evidence');
            $company->corporateDocuments()->create([
                'site_id' => $siteId, 'version_number' => $version, 'document_type' => 'gis', 'document_label' => 'GIS',
                'file_path' => $path, 'original_file_name' => 'document.pdf', 'file_sha256' => hash('sha256', 'corporate evidence'),
            ]);
        }
        $sharedPath = "compliance-evidence/site-permits/site-{$eastSite->id}/shared.pdf";
        $permitPath = "compliance-evidence/site-permits/site-{$eastSite->id}/permit.pdf";
        $sitePath = "dnd-sites/{$eastSite->id}/business-plan.pdf";
        foreach ([$sharedPath, $permitPath, $sitePath] as $path) {
            $disk->put($path, 'dealer document');
        }
        $permitData = ['permit_type' => SitePermit::TYPE_SANITARY_PERMIT, 'original_file_name' => 'permit.pdf', 'file_sha256' => hash('sha256', 'dealer document')];
        $permit = $eastSite->permits()->create($permitData + ['file_path' => $permitPath]);
        $sharedPermit = $eastSite->permits()->create(array_replace($permitData, ['version_number' => 2, 'file_path' => $sharedPath]));
        $package = $eastSite->businessPermitApplications()->create([
            'application_reference' => 'BP-2026-TEST', 'permit_year' => 2026,
        ]);
        $submission = $package->submissions()->create([
            'submission_number' => 1, 'submitted_at' => now(), 'checklist_snapshot' => ['items' => []],
        ]);
        $retainedPackage = $westSite->businessPermitApplications()->create([
            'application_reference' => 'BP-2026-WEST', 'permit_year' => 2026,
        ]);
        $retainedSubmission = $retainedPackage->submissions()->create([
            'submission_number' => 1, 'submitted_at' => now(),
            'checklist_snapshot' => ['items' => [['permit' => ['file_path' => $sharedPath]]]],
        ]);
        $file = $eastSite->files()->create([
            'context' => 'business_plan', 'original_file_name' => 'business-plan.pdf', 'file_path' => $sitePath,
        ]);
        $eastAlert = $dnd->notifications()->create([
            'id' => (string) Str::uuid(), 'type' => 'dnd_lease_expiry',
            'data' => ['action_url' => route('dnd.dealer-development.edit', [
                'dealerApplication' => $east, 'section' => 'lease-details',
            ]).'#lease-renewal-decision'],
        ]);
        $westAlert = $dnd->notifications()->create([
            'id' => (string) Str::uuid(), 'type' => 'permit_expiry',
            'data' => ['site_id' => $westSite->id],
        ]);
        $lto = [];
        $eastRenewal = LtoDraftItem::renewalReference($eastSite->reference_code);
        $westRenewal = LtoDraftItem::renewalReference($westSite->reference_code);
        foreach ([$east->reference_code, $west->reference_code, $eastRenewal, $westRenewal, LtoDraftItem::REFERENCE] as $reference) {
            $path = "sales-support/lto/{$dnd->id}/".Str::slug($reference).'.pdf';
            $disk->put($path, 'LTO document');
            $lto[$reference] = LtoDraftItem::create([
                'user_id' => $dnd->id, 'reference' => $reference, 'item_key' => 'confirmation',
                'fields' => [], 'files' => [['path' => $path, 'name' => 'document.pdf']], 'version' => 1,
            ]);
        }
        $url = route('dnd.dealer-development.index');
        $selection = ['selection' => json_encode([(string) $north->id, (string) $east->id])];
        $this->get($url)->assertDontSee('Delete selected');
        $this->delete($url, $selection)->assertForbidden();
        $this->actingAs($admin)->get($url)->assertOk()->assertSee('Select all visible dealers')->assertSee('Delete selected');
        $this->delete($url, ['selection' => json_encode([$east->id, 999999])])->assertSessionHasErrors('ids');
        $this->assertModelExists($east);
        $disk->assertExists($permitPath);
        $this->delete($url, $selection)->assertRedirect();
        $this->assertModelMissing($east);
        $this->assertModelMissing($north);
        $disk->assertMissing($siteDocumentPath);
        $disk->assertExists($sharedDocumentPath);
        foreach ([$eastSite, $permit, $sharedPermit, $package, $submission, $file, $eastAlert, $lto[$east->reference_code], $lto[$eastRenewal]] as $deleted) {
            $this->assertModelMissing($deleted);
        }
        $disk->assertMissing([$permitPath, $sitePath, $lto[$east->reference_code]->files[0]['path'], $lto[$eastRenewal]->files[0]['path']]);
        foreach ([$west, $westSite, $retainedSubmission, $company, $westAlert, $lto[$west->reference_code], $lto[$westRenewal], $lto[LtoDraftItem::REFERENCE]] as $retained) {
            $this->assertModelExists($retained);
        }
        $disk->assertExists([$sharedPath, $lto[$west->reference_code]->files[0]['path'], $lto[$westRenewal]->files[0]['path'], $lto[LtoDraftItem::REFERENCE]->files[0]['path']]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'dealer_development.deleted', 'subject_id' => $east->id, 'user_id' => $admin->id]);
        $this->delete($url, ['selection' => json_encode([$west->id])])->assertRedirect();
        $this->assertModelMissing($west);
    }

    public function test_folder_and_dealer_picker_follow_the_same_renamed_company(): void
    {
        $company = $this->createCompany();
        $company->update(['document_acronym' => 'GFMC', 'legal_name' => 'Updated Legal Company']);
        $this->actingAs(User::factory()->dnd()->create());
        $folder = collect($this->get(route('permits-licenses.company-documents.index'))
            ->assertOk()->viewData('folders'))->firstWhere('key', (string) $company->id);
        $this->assertSame('Updated Legal Company (GFMC)', $folder['name']);
        $page = $this->get(route('dnd.dealer-development.create'))->assertOk();
        $this->assertSame('Updated Legal Company', collect($page->viewData('companies'))->first()['name']);
        $page->assertDontSee('AFS_2025_v1.0_BIR_Stamped.pdf');
    }

    public function test_company_dropdown_displays_company_names_without_addresses(): void
    {
        Company::create([
            'legal_name' => 'Gateway Fairview Motors Corp.',
            'legal_address' => 'Neopolitan Business Center Blk 4 Lot 4, Regalado Avenue, Lagro, Novaliches, Quezon City',
            'is_active' => true,
        ]);

        $this->actingAs(User::factory()->dnd()->create())
            ->get(route('dnd.dealer-development.create'))
            ->assertOk()
            ->assertSee('x-text="company.name"', false)
            ->assertDontSee('x-text="company.address"', false)
            ->assertDontSee('ui-combobox-option-sub', false);
    }

    private function createCompany(string $name = 'Gateway North Luzon Automotive Corp.'): Company
    {
        return Company::create([
            'legal_name' => $name,
            'legal_address' => 'McArthur Highway, San Fernando, Pampanga',
            'is_active' => true,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function identityPayload(Company $company, string $dealerName = 'Gateway Lipa Outlet'): array
    {
        return [
            'company_id' => (string) $company->id,
            'company_name' => $company->legal_name,
            'dealer_name' => $dealerName,
        ];
    }

    public function test_other_sections_require_a_dealer_name_and_selected_company(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $this->get(route('dnd.dealer-development.create'))->assertOk()->assertSee('dealer-identity-alert');

        $upload = fn () => $this->post(route('dnd.dealer-development.store'), [
            'payload' => json_encode(['submit_action' => 'progress', 'section' => 'project-plan-billing',
                'project_plan' => ['building_permit_file' => 'permit.pdf']]),
            'files' => ['pp_building_permit_file_input' => UploadedFile::fake()->createWithContent('permit.pdf', "%PDF-1.4\npermit\n%%EOF")],
        ], ['Accept' => 'application/json']);
        $upload()->assertUnprocessable()->assertJsonValidationErrors(['company_name', 'dealer_name']);
        $this->assertSame(0, DealerApplication::count());

        $saved = $this->postJson(route('dnd.dealer-development.store'), $this->identityPayload($this->createCompany()) + [
            'submit_action' => 'progress',
            'section' => 'dealer-information',
        ])->assertOk()->assertJsonPath('dealer_information_completed', false);

        $this->postJson($saved->json('update_url'), ['submit_action' => 'progress', 'section' => 'documents',
            'company_id' => 'invalid', 'company_name' => 'Unselected company'])
            ->assertUnprocessable()->assertJsonValidationErrors('company_name');
        $this->get($saved->json('edit_url'))->assertOk()->assertDontSee('id="proposed_location"', false);
        $this->postJson($saved->json('update_url'), ['submit_action' => 'progress', 'section' => 'lease-details',
            'lease' => ['city' => 'Lipa']])->assertJsonValidationErrors('documents.notice_of_award.award_file');
        $state = $this->get($saved->json('edit_url'))->assertOk()->viewData('formState');
        $this->assertSame('', $state['lease']['city']);
    }

    public function test_new_dealer_progress_requires_both_a_dealer_name_and_selected_company(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        $company = $this->createCompany();
        $store = route('dnd.dealer-development.store');
        $progress = ['submit_action' => 'progress', 'section' => 'dealer-information', 'remarks' => 'Early notes'];

        $this->postJson($store, $progress)->assertUnprocessable()->assertJsonValidationErrors(['company_name', 'dealer_name']);
        $this->postJson($store, $progress + ['company_id' => (string) $company->id, 'dealer_name' => '   '])
            ->assertUnprocessable()->assertJsonValidationErrors('dealer_name')->assertJsonMissingValidationErrors('company_name');
        $this->postJson($store, $progress + ['dealer_name' => 'Gateway Lipa Outlet', 'company_name' => $company->legal_name])
            ->assertUnprocessable()->assertJsonValidationErrors('company_name')->assertJsonMissingValidationErrors('dealer_name');
        $this->assertSame(0, DealerApplication::count());
        $this->assertSame(0, Site::count());

        $this->postJson($store, $progress + ['company_id' => (string) $company->id, 'dealer_name' => 'Gateway Lipa Outlet'])
            ->assertOk()->assertJsonPath('dealer_information_completed', false);
        $this->assertSame(1, DealerApplication::count());
    }

    public function test_progress_billing_saves_vouchers_and_statements_independently(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $rows = [
            ['date' => '2026-01-01', 'amount' => '500000.00', 'paid' => '500000.00'],
            ['date' => '2026-03-01', 'amount' => '600000.00', 'paid' => '0.00'],
        ];
        $identity = $this->identityPayload($this->createCompany());
        $this->postJson(route('dnd.dealer-development.store'), $identity + $this->confirmedAward() + [
            'submit_action' => 'progress', 'section' => 'project-plan-billing',
            'project_plan' => ['soas' => [$rows[0] + ['voucher' => 'filename-only.pdf', 'statement' => 'filename-only.pdf']]],
        ])->assertJsonValidationErrors(['project_plan.soas.0.voucher', 'project_plan.soas.0.statement']);

        $this->post(route('dnd.dealer-development.store'), [
            'payload' => json_encode($identity + $this->awardDocuments() + ['submit_action' => 'draft', 'project_plan' => ['soas' => [$rows[0]]]]),
            'files' => $this->awardUploads() + [
                'pp_soa_statement_0' => UploadedFile::fake()->createWithContent('statement.pdf', "%PDF-1.4\nStatement\n%%EOF"),
                'pp_soa_statement_1' => UploadedFile::fake()->createWithContent('unlinked.pdf', "%PDF-1.4\nStatement\n%%EOF"),
            ],
        ], ['Accept' => 'application/json'])->assertJsonValidationErrors(['project_plan.soas.0.voucher', 'files.pp_soa_statement_1']);

        $response = $this->post(route('dnd.dealer-development.store'), [
            'payload' => json_encode($identity + $this->awardDocuments() + [
                'submit_action' => 'draft', 'project_plan' => [
                    'soas' => $rows,
                    'contractors' => [['name' => 'Awarded builder', 'awarded' => 'yes', 'total_contract_cost' => '1100000.00']],
                ],
            ]),
            'files' => $this->awardUploads() + $this->bidderUploads(1) + [
                'pp_soa_statement_0' => UploadedFile::fake()->createWithContent('statement.pdf', "%PDF-1.4\nStatement\n%%EOF"),
                'pp_soa_statement_1' => UploadedFile::fake()->createWithContent('march-statement.pdf', "%PDF-1.4\nStatement\n%%EOF"),
                'pp_soa_voucher_1' => UploadedFile::fake()->createWithContent('march.pdf', "%PDF-1.4\nPayment\n%%EOF"),
                'pp_soa_voucher_0' => UploadedFile::fake()->createWithContent('january.pdf', "%PDF-1.4\nPayment\n%%EOF"),
            ],
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('files.pp_soa_statement_0.name', 'statement.pdf');
        $this->get($response->json('files.pp_soa_statement_0.url'))->assertOk();
        $this->get($response->json('files.pp_soa_statement_0.url').'?download=1')->assertDownload('statement.pdf');
        $plan = DealerApplication::findOrFail($response->json('dealer_application_id'))->site->projectPlan;
        $storedRows = $plan->soas;
        $legacyStatement = $plan->site->files()->create([
            'context' => 'pp_soa_statement_1', 'original_file_name' => 'legacy-statement.pdf',
            'file_path' => 'legacy-statement.pdf',
        ]);
        Storage::disk('local')->put($legacyStatement->file_path, '%PDF-1.4');
        $storedRows[1]['statement_id'] = $legacyStatement->id;
        $plan->update(['soas' => $storedRows]);
        $this->post($response->json('update_url'), [
            'payload' => json_encode(['submit_action' => 'draft']),
            'files' => ['pp_soa_statement_0' => UploadedFile::fake()->createWithContent('statement.txt', 'Statement')],
        ], ['Accept' => 'application/json'])->assertJsonValidationErrors('files.pp_soa_statement_0');
        $this->postJson($response->json('update_url'), ['submit_action' => 'draft'])->assertOk()
            ->assertJsonPath('files.pp_soa_statement_1.name', 'legacy-statement.pdf');
        $edit = $this->get($response->json('edit_url'))->assertOk()
            ->assertSee('data-label="SOA File"', false)
            ->assertSee('pp_soa_statement_', false);
        $state = $edit->viewData('formState')['project_plan']['soas'];
        $this->assertSame('500000.00', $state[0]['paid']);
        $this->assertSame('january.pdf', $state[0]['voucher']);
        $this->assertSame('march.pdf', $state[1]['voucher']);
        $this->postJson($response->json('update_url'), [
            'submit_action' => 'progress', 'section' => 'project-plan-billing',
            'project_plan' => ['soas' => $state],
        ])->assertOk();
        $this->postJson($response->json('update_url'), [
            'submit_action' => 'progress', 'section' => 'project-plan-billing',
            'project_plan' => ['soas' => [array_replace($state[0], ['voucher' => '']), $state[1]]],
        ])->assertJsonValidationErrors('project_plan.soas.0.voucher');
        $this->assertSame('statement.pdf', $state[0]['statement']);
        $this->assertSame('legacy-statement.pdf', $state[1]['statement']);
        $rows[0]['paid'] = '500000.01';
        $this->postJson($response->json('update_url'), ['submit_action' => 'draft', 'project_plan' => ['soas' => $rows]])
            ->assertJsonValidationErrors('project_plan.soas.0.paid');
        $this->postJson($response->json('update_url'), ['submit_action' => 'progress', 'project_plan' => [
            'soas' => [$state[1] + ['source_index' => 1]],
        ]])->assertOk();
        $remaining = $this->get($response->json('edit_url'))->assertOk()->viewData('formState')['project_plan']['soas'];
        $this->assertSame([$state[1]], $remaining);
        $this->assertSame($legacyStatement->id, $plan->refresh()->soas[0]['statement_id']);
        Storage::disk('local')->assertExists($legacyStatement->file_path);
        $dossier = app(CompletedDealerDossier::class)->build(
            DealerApplication::findOrFail($response->json('dealer_application_id')),
        );
        $projectFiles = collect($dossier['project']['files'])->pluck('files')->flatten(1)->pluck('name');
        $this->assertContains('march.pdf', $projectFiles);
        $this->assertContains('legacy-statement.pdf', $projectFiles);

        $replaced = $this->post($response->json('update_url'), [
            'payload' => json_encode(['submit_action' => 'draft']),
            'files' => ['pp_soa_statement_0' => UploadedFile::fake()->createWithContent('replacement.pdf', "%PDF-1.4\nReplacement\n%%EOF")],
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('files.pp_soa_statement_0.name', 'replacement.pdf')
            ->assertJsonPath('files.pp_soa_voucher_0.name', 'march.pdf');
        $this->get($replaced->json('files.pp_soa_statement_0.url'))->assertOk();
        $this->postJson($response->json('update_url'), ['submit_action' => 'draft', 'project_plan' => [
            'soas' => [array_replace($remaining[0], ['statement' => ''])],
        ]])->assertJsonValidationErrors('project_plan.soas.0.statement');
        $this->assertNotNull($plan->refresh()->soas[0]['statement_id']);
        $this->get($replaced->json('files.pp_soa_statement_0.url'))->assertOk();
        $this->actingAs(User::factory()->bir()->create())->get($replaced->json('files.pp_soa_statement_0.url'))->assertForbidden();
    }

    public function test_soas_require_complete_rows_and_a_total_within_project_cost(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $store = route('dnd.dealer-development.store');
        $identity = $this->identityPayload($this->createCompany()) + ['submit_action' => 'draft'];
        $award = ['name' => 'Awarded bidder', 'awarded' => 'yes', 'total_contract_cost' => '100.00'];
        $rows = [
            ['date' => '2026-12-10', 'amount' => '50.01', 'paid' => '0.00'],
            ['date' => '2026-12-11', 'amount' => '49.99', 'paid' => '0.00'],
        ];
        $this->postJson($store, $identity + $this->confirmedAward() + ['project_plan' => ['soas' => $rows]])
            ->assertJsonValidationErrors('project_plan.soas');

        $saved = $this->post($store, [
            'payload' => json_encode($identity + $this->awardDocuments() + ['project_plan' => ['contractors' => [$award], 'soas' => [[]]]]),
            'files' => $this->awardUploads() + $this->bidderUploads(1),
        ], ['Accept' => 'application/json'])->assertOk();
        $url = $saved->json('update_url');
        $plan = DealerApplication::findOrFail($saved->json('dealer_application_id'))->site->projectPlan;
        $this->assertSame([], $plan->soas);

        foreach (['2026-12-09', '2026-12-10'] as $invalidDate) {
            $this->postJson($url, ['submit_action' => 'draft', 'project_plan' => [
                'soas' => [$rows[0], array_replace($rows[1], ['date' => $invalidDate])],
            ]])->assertJsonValidationErrors('project_plan.soas.1.date');
        }

        $this->postJson($url, ['submit_action' => 'progress', 'project_plan' => [
            'soas' => [['amount' => '25.00'], ['date' => '2026-12-11']],
        ]])->assertJsonValidationErrors([
            'project_plan.soas.0.date', 'project_plan.soas.0.paid', 'project_plan.soas.0.statement', 'project_plan.soas.0.voucher',
            'project_plan.soas.1.amount', 'project_plan.soas.1.paid', 'project_plan.soas.1.statement', 'project_plan.soas.1.voucher',
        ]);
        $this->postJson($url, ['submit_action' => 'draft', 'project_plan' => [
            'soas' => [$rows[0], array_replace($rows[1], ['amount' => '50.00'])],
        ]])->assertJsonValidationErrors('project_plan.soas');
        $this->assertSame([], $plan->refresh()->soas);

        $files = [];
        foreach ($rows as $index => $row) {
            foreach (['statement', 'voucher'] as $field) {
                $files["pp_soa_{$field}_{$index}"] = UploadedFile::fake()->createWithContent("{$field}-{$index}.pdf", "%PDF-1.4\n%%EOF");
            }
        }
        $this->post($url, [
            'payload' => json_encode(['submit_action' => 'draft', 'project_plan' => ['soas' => $rows]]),
            'files' => $files,
        ], ['Accept' => 'application/json'])->assertOk();
        $this->assertCount(2, $plan->refresh()->soas);
        $this->assertSame('0.00', $plan->soas[0]['paid']);

        $winner = $plan->contractors()->sole();
        $this->postJson($url, ['submit_action' => 'progress', 'project_plan' => [
            'contractors' => [array_replace($award, ['id' => $winner->id, 'total_contract_cost' => '99.99'])],
        ]])->assertJsonValidationErrors('project_plan.soas');
        $this->assertSame('100.00', $winner->refresh()->total_contract_cost);
    }

    public function test_project_retention_percentage_is_validated_and_reloads_on_edit(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $payload = $this->identityPayload($this->createCompany()) + $this->confirmedAward() + ['submit_action' => 'draft'];
        $url = route('dnd.dealer-development.store');
        foreach (['0', '-1', '100.01', '1.001', 'abc'] as $invalid) {
            $this->postJson($url, $payload + ['project_plan' => ['retention_percentage' => $invalid]])
                ->assertJsonValidationErrors('project_plan.retention_percentage');
        }
        $response = $this->postJson($url, $payload + ['project_plan' => ['retention_percentage' => '12.50']])->assertOk();
        $this->get($response->json('edit_url'))->assertOk()
            ->assertViewHas('formState', fn ($state) => $state['project_plan']['retention_percentage'] === '12.50');
        foreach (['100.00', '0.01', ''] as $value) {
            $this->postJson($response->json('update_url'), [
                'submit_action' => 'draft', 'project_plan' => ['retention_percentage' => $value],
            ])->assertOk();
            $this->assertEquals($value === '' ? null : $value, DealerApplication::sole()->site->projectPlan->retention_percentage);
        }
    }

    public function test_removing_a_bidder_keeps_the_other_bidders_own_evidence(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $bidders = [['name' => 'First bidder'], ['name' => 'Second bidder', 'awarded' => 'yes']];
        $uploads = [];
        foreach ($bidders as $index => &$bidder) {
            foreach (['proposal' => 'proposal_file', 'inspection' => 'inspection_report_file', 'comparison' => 'bid_comparison_file'] as $slot => $field) {
                $bidder[$field] = "$slot.pdf";
                $uploads["pp_contractor_{$slot}_{$index}"] = UploadedFile::fake()->createWithContent("$slot.pdf", "%PDF-1.4\n$index $slot\n%%EOF");
            }
        }
        $uploads['pp_bid_comparison_input'] = UploadedFile::fake()->createWithContent('comparison.pdf', "%PDF-1.4\ncomparison\n%%EOF");
        unset($bidder);
        $payload = $this->identityPayload($this->createCompany()) + [
            'submit_action' => 'draft', 'project_plan' => ['contractors' => $bidders],
        ];
        $response = $this->post(route('dnd.dealer-development.store'), [
            'payload' => json_encode($payload + $this->awardDocuments()), 'files' => $this->awardUploads() + $uploads,
        ], ['Accept' => 'application/json'])->assertOk();
        $plan = DealerApplication::firstOrFail()->site->projectPlan;
        $second = $plan->contractors->last();
        $this->assertSame($second->id, $response->json('contractor_ids.1'));
        $response->assertJsonPath('files.pp_contractor_comparison_1.name', 'comparison.pdf');
        foreach ($response->json('contractor_ids') as $index => $id) {
            $bidders[$index]['id'] = $id;
        }
        $second->update(['award_reason' => 'Meets the project specifications.']);
        $this->get($response->json('edit_url'))->assertOk()
            ->assertViewHas('formState', fn ($state) => $state['project_plan']['contractors'][1]['total_contract_cost'] === '');
        $this->postJson($response->json('update_url'), ['submit_action' => 'draft', 'project_plan' => ['contractors' => $bidders]])->assertOk();
        $award = ['submit_action' => 'continue', 'section' => 'project-plan-billing',
            'project_plan' => ['project_type' => 'ground_up', 'contractors' => $bidders]];
        $this->postJson($response->json('update_url'), $award)
            ->assertJsonValidationErrors('project_plan.contractors.1.total_contract_cost');
        foreach (['-1', '1.001', '1000000000000', 'text'] as $invalidCost) {
            $award['project_plan']['contractors'][1]['total_contract_cost'] = $invalidCost;
            $this->postJson($response->json('update_url'), $award)->assertJsonValidationErrors('project_plan.contractors.1.total_contract_cost');
        }
        $bidders[1]['total_contract_cost'] = '1000.25';
        $award['project_plan']['contractors'] = $bidders;
        $award['project_plan']['bid_comparison_file'] = '';
        $this->postJson($response->json('update_url'), $award)->assertJsonValidationErrors('project_plan.bid_comparison_file');
        unset($award['project_plan']['bid_comparison_file']);
        $this->postJson($response->json('update_url'), $award)->assertOk();
        $this->postJson($response->json('update_url'), [
            'submit_action' => 'draft',
            'project_plan' => ['contractors' => [['id' => $second->id, ...$bidders[1], 'name' => 'Renamed bidder']]],
        ])->assertOk();
        $remaining = $plan->contractors()->sole();
        $this->assertNotNull($second->bid_comparison_file_id);
        $this->assertSame($second->bid_comparison_file_id, $remaining->bid_comparison_file_id);
        $this->get($response->json('edit_url'))->assertOk()
            ->assertViewHas('formState', fn ($state) => $state['project_plan']['contractors'][0]['bid_comparison_file'] === 'comparison.pdf');
        $this->assertSame($second->id, $remaining->id);
        $this->assertSame('Meets the project specifications.', $remaining->award_reason);
        $this->assertSame('1000.25', $remaining->total_contract_cost);
        $this->assertSame($second->proposal_file_id, $remaining->proposal_file_id);
        $this->assertSame($second->inspection_report_file_id, $remaining->inspection_report_file_id);
        $this->assertSame(0, $remaining->sort_order);
    }

    public function test_started_bidding_requires_each_contractor_and_one_award(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $draft = $this->postJson(route('dnd.dealer-development.store'), $this->identityPayload($this->createCompany()) + $this->confirmedAward() + [
            'submit_action' => 'draft',
        ])->assertOk();
        $url = $draft->json('update_url');
        $this->post($url, [
            'payload' => json_encode(['submit_action' => 'progress', 'project_plan' => ['contractors' => []]]),
            'files' => ['pp_contractor_inspection_0' => $this->bidderUploads(1)['pp_contractor_inspection_0']],
        ], ['Accept' => 'application/json'])->assertJsonValidationErrors([
            'project_plan.contractors.0.name', 'project_plan.contractors.0.proposal_file', 'project_plan.contractors',
        ]);
        $payload = ['submit_action' => 'progress', 'section' => 'project-plan-billing', 'project_plan' => [
            'contractors' => [
                ['name' => 'First contractor', 'inspection_report_file' => 'filename-only.pdf', 'awarded' => 'no'],
                ['awarded' => 'no'],
            ],
        ]];
        $this->postJson($url, $payload)->assertJsonValidationErrors([
            'project_plan.contractors.0.inspection_report_file', 'project_plan.contractors.0.proposal_file',
            'project_plan.contractors.1.name', 'project_plan.contractors.1.inspection_report_file',
            'project_plan.contractors.1.proposal_file', 'project_plan.contractors',
        ]);

        $payload['project_plan']['contractors'][1]['name'] = 'Second contractor';
        $payload['project_plan']['contractors'][0]['awarded'] = 'yes';
        $payload['project_plan']['contractors'][1]['awarded'] = 'yes';
        $this->postJson($url, $payload)->assertJsonValidationErrors('project_plan.contractors');

        $payload['project_plan']['contractors'][0]['awarded'] = 'no';
        $this->post($url, [
            'payload' => json_encode($payload), 'files' => $this->bidderUploads(2),
        ], ['Accept' => 'application/json'])->assertJsonValidationErrors('project_plan.bid_comparison_file');
        $response = $this->post($url, [
            'payload' => json_encode($payload), 'files' => $this->bidderUploads(2) + [
                'pp_bid_comparison_input' => UploadedFile::fake()->createWithContent('report.pdf', "%PDF-1.4\ncomparison\n%%EOF"),
            ],
        ], ['Accept' => 'application/json'])->assertOk();
        $this->get($response->json('files.pp_contractor_inspection_0.url'))->assertOk();
        $this->get($response->json('files.pp_contractor_proposal_1.url'))->assertOk();
        foreach ($response->json('contractor_ids') as $index => $id) {
            $payload['project_plan']['contractors'][$index]['id'] = $id;
        }
        $this->postJson($url, $payload)->assertOk();
        $payload['project_plan']['contractors'][1]['proposal_file'] = '';
        $this->postJson($url, $payload)->assertJsonValidationErrors([
            'project_plan.contractors.1.proposal_file',
            'project_plan.contractors' => 'Complete the contractor’s required fields before awarding the project.',
        ]);
    }

    private function bidderUploads(int $count): array
    {
        $uploads = [];
        for ($index = 0; $index < $count; $index++) {
            foreach (['inspection', 'proposal'] as $slot) {
                $uploads["pp_contractor_{$slot}_{$index}"] = UploadedFile::fake()
                    ->createWithContent("{$slot}-{$index}.pdf", "%PDF-1.4\n{$slot} {$index}\n%%EOF");
            }
        }

        return $uploads;
    }

    public function test_one_project_bid_comparison_report_satisfies_multiple_bidders(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $saved = $this->postJson(route('dnd.dealer-development.store'), $this->identityPayload($this->createCompany()) + $this->confirmedAward() + [
            'submit_action' => 'draft',
        ])->assertOk();

        $url = $saved->json('update_url');
        $payload = [
            'submit_action' => 'continue',
            'section' => 'project-plan-billing',
            'project_plan' => [
                'project_type' => 'ground_up',
                'contractors' => [
                    ['name' => 'First bidder', 'awarded' => 'yes', 'total_contract_cost' => '1000'],
                    ['name' => 'Second bidder'],
                ],
            ],
        ];
        $this->postJson($url, $payload)->assertJsonValidationErrors('project_plan.bid_comparison_file');
        $this->postJson($url, array_replace_recursive($payload, ['project_plan' => ['bid_comparison_file' => 'invented.pdf']]))
            ->assertJsonValidationErrors('project_plan.bid_comparison_file');

        $unawardedPlan = $payload['project_plan'];
        $unawardedPlan['contractors'][0]['awarded'] = 'no';
        $this->post($url, [
            'payload' => json_encode(['submit_action' => 'draft', 'project_plan' => $unawardedPlan]),
            'files' => $this->bidderUploads(2) + [
                'pp_bid_comparison_input' => UploadedFile::fake()->createWithContent('comparison.pdf', "%PDF-1.4\ncomparison\n%%EOF"),
            ],
        ], ['Accept' => 'application/json'])->assertJsonValidationErrors('project_plan.contractors')->assertJsonMissingValidationErrors('files.pp_bid_comparison_input');

        $singleAwardPlan = $payload['project_plan'];
        $singleAwardPlan['contractors'] = [$singleAwardPlan['contractors'][0]];
        $this->post($url, [
            'payload' => json_encode(['submit_action' => 'draft', 'project_plan' => $singleAwardPlan]),
            'files' => [
                'pp_bid_comparison_input' => UploadedFile::fake()->createWithContent('comparison.pdf', "%PDF-1.4\ncomparison\n%%EOF"),
            ],
        ], ['Accept' => 'application/json'])->assertJsonValidationErrors('files.pp_bid_comparison_input');

        $this->post($url, [
            'payload' => json_encode(['submit_action' => 'draft', 'project_plan' => $singleAwardPlan]),
            'files' => $this->bidderUploads(1) + [
                'pp_bid_comparison_input' => UploadedFile::fake()->createWithContent('comparison.pdf', "%PDF-1.4\ncomparison\n%%EOF"),
            ],
        ], ['Accept' => 'application/json'])->assertJsonValidationErrors('files.pp_bid_comparison_input');

        $bidderFiles = $this->bidderUploads(2);
        foreach (['comparison.pdf', 'updated-comparison.pdf'] as $file) {
            $report = UploadedFile::fake()->createWithContent($file, "%PDF-1.4\n{$file}\n%%EOF");
            $updated = $this->post($url, [
                'payload' => json_encode($payload),
                'files' => $bidderFiles + ['pp_bid_comparison_input' => $report],
            ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('files.pp_bid_comparison_input.name', $file);
            $bidderFiles = [];
            $this->get($updated->json('files.pp_bid_comparison_input.url'))->assertOk();
            $this->get($saved->json('edit_url'))->assertOk()
                ->assertViewHas('formState', fn (array $state) => $state['project_plan']['bid_comparison_file'] === $file);
        }

        $this->postJson($url, $payload)->assertOk();
        $this->postJson($url, ['submit_action' => 'draft', 'project_plan' => ['bid_comparison_file' => '']])
            ->assertJsonValidationErrors('project_plan.bid_comparison_file');
        $this->postJson($url, $payload)->assertOk();
    }

    public function test_additional_dealer_documents_persist_with_optional_fields_and_site_files(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $entry = $this->actingAs($dnd)->postJson(route('dnd.dealer-development.store'),
            $this->identityPayload($this->createCompany()) + $this->confirmedAward() + ['submit_action' => 'draft'])
            ->assertOk()->json();
        $documents = [];
        foreach ([[false, false], [true, false], [false, true], [true, true]] as $index => [$validity, $number]) {
            $documents[] = [
                'id' => str_repeat((string) ($index + 1), 32),
                'name' => 'Additional Document '.($index + 1),
                'has_validity' => $validity,
                'has_document_number' => $number,
                'validity' => $validity ? '2027-01-15' : null,
                'document_number' => $number ? '007-A' : null,
            ];
        }
        $payload = ['submit_action' => 'progress', 'section' => 'documents', 'documents' => ['additional_documents' => $documents]];
        $inputId = 'dd_additional_document_'.$documents[3]['id'];
        $metadata = $this->postJson($entry['update_url'], $payload)->assertOk()
            ->assertJsonPath('documents_completed', false)
            ->assertJsonPath('additional_documents.3.document_number', '007-A')->json();

        $payload['section_scope'] = 'documents';
        $payload['section_revision'] = $metadata['section_revisions']['documents'];
        $unknownInput = 'dd_additional_document_'.str_repeat('a', 32);
        $this->post($entry['update_url'], [
            'payload' => json_encode($payload),
            'files' => [$unknownInput => UploadedFile::fake()->createWithContent('unknown.pdf', "%PDF-1.4\nDocument\n%%EOF")],
        ], ['Accept' => 'application/json'])->assertJsonValidationErrors('files.'.$unknownInput);

        $saved = $this->post($entry['update_url'], [
            'payload' => json_encode($payload),
            'files' => [$inputId => UploadedFile::fake()->createWithContent('additional.pdf', "%PDF-1.4\nDocument\n%%EOF")],
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('additional_documents.3.file_name', 'additional.pdf')
            ->assertJsonPath('files.'.$inputId.'.name', 'additional.pdf');
        $this->get($saved->json('files.'.$inputId.'.downloadUrl'))->assertOk();

        $this->postJson($entry['update_url'], ['submit_action' => 'draft', 'section' => 'lease-details'])->assertOk()
            ->assertJsonCount(4, 'additional_documents')
            ->assertJsonPath('additional_documents.0.has_validity', false)
            ->assertJsonPath('additional_documents.1.validity', '2027-01-15')
            ->assertJsonPath('additional_documents.2.document_number', '007-A')
            ->assertJsonPath('additional_documents.3.file_name', 'additional.pdf');
        $this->get($entry['edit_url'])->assertOk()
            ->assertSeeInOrder(['Manage documents', 'id="section-additional-documents"', 'Have you submitted all requirements to the distributor?'], false)
            ->assertViewHas('formState', fn (array $state) => $state['documents']['additional_documents'][3]['file_name'] === 'additional.pdf');

        $application = DealerApplication::findOrFail($entry['dealer_application_id']);
        $application->update(['status' => 'completed']);
        $this->get(route('dnd.dealer-development.completed', $application))->assertOk()
            ->assertSeeInOrder(['Additional Document 4', '007-A', 'Have you submitted all requirements to the distributor?']);
    }

    public function test_document_requests_do_not_become_overdue_with_time(): void
    {
        $dnd = User::factory()->dnd()->create();
        $saved = $this->actingAs($dnd)->postJson(route('dnd.dealer-development.store'),
            $this->identityPayload($this->createCompany()) + [
                'submit_action' => 'draft',
                'facility_classification' => '3S (Sales, Service, Spare Parts)',
                'facility_type' => 'Main Dealership',
                'facility_hub' => 'Standalone',
            ])->assertOk();
        Storage::fake('local');
        $this->actingAs($dnd)->post($saved->json('update_url'), [
            'payload' => json_encode([
                'submit_action' => 'progress',
                'section' => 'documents',
                'documents' => [
                    'business_plan' => ['status' => 'approved', 'final_plan_file' => 'plan.pdf'],
                    'notice_of_award' => ['status' => 'signed_and_notarized', 'award_file' => 'award.pdf'],
                ],
            ]),
            'files' => [
                'bp_final_file_input' => UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\nplan\n%%EOF"),
                'noa_award_file_input' => UploadedFile::fake()->createWithContent('award.pdf', "%PDF-1.4\naward\n%%EOF"),
            ],
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonMissingPath('dealer_activity');
        $application = DealerApplication::findOrFail($saved->json('dealer_application_id'));
        $dnd->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => DndFileRequestInbox::TYPE,
            'data' => ['dealer_application_id' => $application->id, 'company_id' => $application->site->company_id,
                'file_types' => array_keys(CorporateDocument::BIR_TYPES)],
        ]);
        $this->get($saved->json('edit_url'))->assertOk()->assertDontSee('Overdue document requests');
        $this->travel(config('compliance.sla.default_response_hours') + 1)->hours();
        $this->get($saved->json('edit_url'))->assertOk()->assertDontSee('Overdue document requests')->assertViewMissing('overdueDepartments');
    }

    public function test_dealer_activity_is_admin_only_and_scoped_to_the_application(): void
    {
        $officer = User::factory()->dnd()->create();
        $entry = $this->actingAs($officer)->postJson(route('dnd.dealer-development.store'),
            $this->identityPayload($this->createCompany()) + ['submit_action' => 'draft'])->assertOk()->json();
        $this->get($entry['edit_url'])->assertOk()->assertDontSee('dealer-activity-title')->assertViewMissing('dealerActivity');
        AuditLog::create([
            'module' => AuditLog::MODULE_DEALER_DEVELOPMENT,
            'subject_type' => DealerApplication::class, 'subject_id' => $entry['dealer_application_id'] + 1,
            'action' => 'dealer_application_updated', 'description' => 'Unrelated application activity',
        ]);
        $this->actingAs(User::factory()->admin()->create())->get($entry['edit_url'])->assertOk()
            ->assertSeeInOrder(['Section checklist', 'Activity history'])
            ->assertDontSee('Unrelated application activity')
            ->assertViewHas('dealerActivity', fn ($items) => $items[0]['actor'] === $officer->name);
    }

    public function test_saved_business_plan_replacement_and_removal_retire_the_upload(): void
    {
        $disk = Storage::fake('local');
        $entry = $this->actingAs(User::factory()->dnd()->create())->postJson(route('dnd.dealer-development.store'),
            $this->identityPayload($this->createCompany()) + [
                'submit_action' => 'draft',
                'facility_classification' => '3S (Sales, Service, Spare Parts)',
                'facility_type' => 'Main Dealership',
                'facility_hub' => 'Standalone',
            ])->assertOk()->json();
        $dealer = DealerApplication::findOrFail($entry['dealer_application_id']);
        $payload = ['submit_action' => 'progress', 'section' => 'documents'];
        $upload = fn () => $this->post($entry['update_url'], [
            'payload' => json_encode($payload),
            'files' => ['bp_final_file_input' => UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\nPlan\n%%EOF")],
        ], ['Accept' => 'application/json'])->assertOk();
        $upload();
        $old = $dealer->refresh()->bpFile;
        $oldUrl = route('dnd.dealer-development.files.download', $old);
        $disk->assertExists($old->file_path);
        $this->post($entry['update_url'], [
            'payload' => json_encode($payload),
            'files' => ['bp_final_file_input' => UploadedFile::fake()->create('invalid.txt', 1, 'text/plain')],
        ], ['Accept' => 'application/json'])->assertJsonValidationErrors('files.bp_final_file_input');
        $dnd = auth()->user();
        $this->actingAs(User::factory()->bir()->create())->postJson($entry['update_url'], $payload + [
            'documents' => ['business_plan' => ['final_plan_file' => '']],
        ])->assertForbidden();
        $this->actingAs($dnd)->get($oldUrl)->assertOk();
        $upload();
        $current = $dealer->refresh()->bpFile;
        $disk->assertMissing($old->file_path);
        $this->assertModelMissing($old);
        $this->get($oldUrl)->assertNotFound();
        $disk->assertExists($current->file_path);
        $this->assertSame(['plan.pdf'], app(DocumentDirectory::class)->files($dealer)->pluck('file_name')->all());
        $this->postJson($entry['update_url'], $payload + [
            'documents' => ['business_plan' => ['final_plan_file' => '']],
        ])->assertOk();
        $this->assertNull($dealer->refresh()->bp_file_id);
        $this->assertModelMissing($current);
        $disk->assertMissing($current->file_path);
        $this->assertEmpty(app(DocumentDirectory::class)->files($dealer));
    }

    public function test_only_system_admin_can_remove_added_documents_and_their_attachments(): void
    {
        $disk = Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $admin = User::factory()->admin()->create();
        $entry = $this->actingAs($dnd)->postJson(route('dnd.dealer-development.store'),
            $this->identityPayload($this->createCompany()) + [
                'submit_action' => 'draft',
                'facility_classification' => '3S (Sales, Service, Spare Parts)',
                'facility_type' => 'Main Dealership',
                'facility_hub' => 'Standalone',
            ])
            ->assertOk()->json();
        $application = DealerApplication::findOrFail($entry['dealer_application_id']);
        $removedId = str_repeat('a', 32);
        $retainedId = str_repeat('b', 32);
        $removedInput = DealerApplication::ADDITIONAL_DOCUMENT_FILE_PREFIX.$removedId;
        $pdf = fn (string $filename) => UploadedFile::fake()->createWithContent($filename, "%PDF-1.4\nDocument\n%%EOF");
        $payload = [
            'submit_action' => 'progress', 'section' => 'documents',
            'documents' => ['additional_documents' => [
                ['id' => $removedId, 'name' => 'Additional Site Letter', 'has_validity' => false, 'has_document_number' => false],
                ['id' => $retainedId, 'name' => 'Additional Site Plan', 'has_validity' => false, 'has_document_number' => false],
            ]],
        ];
        $saved = $this->post($entry['update_url'], [
            'payload' => json_encode($payload),
            'files' => [$removedInput => $pdf('letter.pdf'), 'bp_final_file_input' => $pdf('business-plan.pdf')],
        ], ['Accept' => 'application/json'])->assertOk()->json();
        $removedPath = $application->site->files()->where('context', $removedInput)->sole()->file_path;
        $url = route('dnd.dealer-development.additional-documents.destroy', $application);
        $selection = ['ids' => [$removedId], 'section_revision' => $saved['section_revisions']['documents']];

        $this->get($entry['edit_url'])->assertOk()->assertSee('Manage documents');
        $this->actingAs($admin)->get($entry['edit_url'])->assertOk()->assertSee('Manage documents');
        $this->deleteJson($url, array_replace($selection, ['ids' => [$removedId, str_repeat('c', 32)]]))
            ->assertJsonValidationErrors('ids');
        $disk->assertExists($removedPath);
        $this->deleteJson($url, $selection)->assertOk()
            ->assertJsonCount(1, 'additional_documents')
            ->assertJsonPath('additional_documents.0.id', $retainedId);

        $disk->assertMissing($removedPath);
        $this->get($saved['files'][$removedInput]['downloadUrl'])->assertNotFound();
        $this->get($saved['files']['bp_final_file_input']['downloadUrl'])->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'dealer_development.additional_documents_removed', 'subject_id' => $application->id]);
        $this->postJson($entry['update_url'], $payload + ['section_revision' => $selection['section_revision']])->assertConflict();
    }

    private function fileCompanyDocuments(DealerApplication $application, array $types): void
    {
        $company = $application->site->company;
        foreach ($types as $type => $label) {
            $name = $type.'.pdf';
            $path = $application->site_id.'/'.$name;
            Storage::disk('local')->put($path, 'Test PDF');
            $company->corporateDocuments()->create([
                'site_id' => $application->site_id, 'document_type' => $type, 'document_label' => $label,
                'file_path' => $path, 'original_file_name' => $name,
                'file_sha256' => hash('sha256', 'Test PDF'), 'is_current' => true,
            ]);
        }
    }

    private function uploadSecretaryCertificate(string $url, array $payload, string $filename, bool $withPrerequisites = false, ?string $agreement = null): TestResponse
    {
        $files = ['sc_notarized_file_input' => UploadedFile::fake()->createWithContent($filename, "%PDF-1.4\nTest Secretary Certificate\n%%EOF")];
        if ($withPrerequisites) {
            $payload = array_replace_recursive($payload, $this->awardDocuments());
            $files += $this->awardUploads();
        }
        if ($agreement !== null) {
            $files['da_executed_file_input'] = UploadedFile::fake()->createWithContent($agreement, "%PDF-1.4\nAgreement\n%%EOF");
        }

        return $this->post($url, [
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'files' => $files,
        ], ['Accept' => 'application/json']);
    }

    public function test_create_dealer_starts_with_all_sections_expanded_for_new_and_existing_drafts(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        foreach ([[], ['dealer_name' => 'Existing draft']] as $draft) {
            $page = $this->withSession(['dnd_dealer_development_draft' => $draft])
                ->get(route('dnd.dealer-development.create'))->assertOk();
            foreach (['dealer-information', 'documents', 'lease-details', 'project-plan-billing'] as $section) {
                $page->assertSee('data-dd-section="'.$section.'"', false)
                    ->assertDontSee('aria-controls="'.$section.'-content"', false);
            }
        }
    }

    public function test_project_duration_cards_remain_visible_before_dates_are_entered(): void
    {
        $this->actingAs(User::factory()->dnd()->create())
            ->get(route('dnd.dealer-development.create'))
            ->assertOk()
            ->assertSee('Project Plan Duration')
            ->assertSee("projectDuration?.total || '—'", false)
            ->assertSee("projectDuration?.elapsed || '—'", false)
            ->assertDontSee('x-show="projectDuration"', false);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('dnd.dealer-development.create'))
            ->assertRedirect(route('login'));
    }

    public function test_inactive_dnd_user_cannot_access_dealer_development_create_page(): void
    {
        $inactive = User::factory()->dnd()->inactive()->create();

        $this->actingAs($inactive)
            ->get(route('dnd.dealer-development.create'))
            ->assertRedirect(route('login'));
    }

    public function test_dnd_user_can_view_create_new_entry_page_with_dealer_info_and_spec_002_documents_section(): void
    {
        $dnd = User::factory()->dnd()->create();

        $response = $this->actingAs($dnd)
            ->get(route('dnd.dealer-development.create'))
            ->assertOk();

        // Topbar header (no subtitle or breadcrumbs)
        $response
            ->assertSee('<h1 class="gateway-topbar-title dd-entry-title">Dealer Development</h1>', false)
            ->assertDontSee('aria-label="Breadcrumb"', false)
            ->assertDontSee('Create an initial dealer development record and complete the required sections progressively.');

        // Four lifecycle cards in workflow order
        $response
            ->assertSeeInOrder([
                'Dealer Information',
                'Dealer Documents',
                'Lease Documents',
                'Project Plan',
            ], false)
            ->assertSee('of 4 sections complete')
            ->assertSee('0%');
        $rail = str($response->getContent())->after('id="dealer-lifecycle-title"')->before('</aside>');
        $this->assertSame(2, substr_count((string) $rail, '>Validity</span>'));
        $this->assertSame(2, substr_count((string) $rail, '<span aria-hidden="true">—</span>'));
        $response->assertSee('describeDateRangeValidity(this.lease.start_date, this.applicableLeaseEndDate, false, 6)', false)
            ->assertSee('describeDateRangeValidity(this.projectPlan.start_date, this.projectPlan.actual_end_date, true)', false);

        // Existing Dealer Information fields remain intact (without hint texts)
        $response
            ->assertSeeInOrder([
                'Company Name',
                '<span>Manage</span>',
                'Dealer Name',
                '<span>Facility Classification</span>',
                '<span>Facility Type</span>',
                '<span>Facility Hub</span>',
                '<label for="remarks" class="ui-field-label">',
            ], false)
            ->assertViewHas('facilityClassificationOptions', fn (array $options) => array_values($options) === [
                '3S', '2S', '1S', 'Mall Inline', 'Car Display only', 'Service only', 'Stock Yard',
            ])
            ->assertViewHas('facilityTypeOptions', fn (array $options) => array_values($options) === ['Main Branch', 'Satellite Branch', 'Stock Yard'])
            ->assertViewHas('facilityHubOptions', fn (array $options) => $options === ['Standalone', 'Bacoor hub', 'Otis hub', 'Carmona hub', 'Talisay Cebu hub']);
        $dealerInfo = str($response->getContent())->after('id="section-dealer-information"')->before('id="section-documents"');
        $this->assertStringNotContainsString('proposed_location', (string) $dealerInfo);
        $this->assertStringNotContainsString('ui-field-hint', (string) $dealerInfo);
        $response->assertSee('id="bp_final_file_input-error"', false)
            ->assertDontSee('Uploading the final Business Plan sets the status to Approved.')
            ->assertSee('id="sc_notarized_file_input-error"', false)
            ->assertDontSee('Signed and Notarized requires a certificate before saving.');

        // Dealer Documents uploads in workflow order.
        $response
            ->assertSee('id="section-documents"', false)
            ->assertSeeInOrder([
                'class="dd-part-title">Business Plan</h3>',
                'class="dd-dropzone-title">Business Plan</span>',
                'id="bp_confirmed"',
                'class="dd-part-title">Notice of Award</h3>',
                'class="dd-company-document-label">Upload Locked</span>',
                'class="dd-dropzone-title">Notice of Award</span>',
                'id="noa_confirmed"',
                'class="dd-part-title">Secretary Certificate or Board Resolution</h3>',
                'class="dd-company-document-label">Upload Locked</span>',
                'class="dd-dropzone-title">Secretary Certificate or Board Resolution</span>',
                'aria-label="Company Documents"',
                '<h3 class="dd-part-title" :id="\'company-document-\' + doc.type"',
                'class="dd-dropzone dd-company-document"',
                'Team to upload',
                'Have you submitted all requirements to the distributor?',
                '>Yes</span>',
                '>No</span>',
                'class="dd-part-title">Dealer Agreement</h3>',
                'class="dd-company-document-label">Upload Locked</span>',
                'class="dd-dropzone-title">Dealer Agreement</span>',
            ], false)
            ->assertDontSee('Final Draft Received')
            ->assertDontSee('Business Plan Copy Sent')
            ->assertDontSee('Receiving Distributor')
            ->assertDontSee('id="sc_signatory_name"', false)
            ->assertDontSee('id="sc_applying_company"', false)
            ->assertDontSee('value="draft_generated"', false)
            ->assertDontSee('Secretary Certificate Template.pdf')
            ->assertDontSee('id="secCertDraftDialog"', false)
            ->assertDontSee('Download Word Template');

        $dealerDocuments = str($response->getContent())->after('id="section-documents"')->before('id="section-lease-details"');
        foreach (['bp', 'noa', 'sc', 'da'] as $prefix) {
            $this->assertStringNotContainsString('id="'.$prefix.'_status"', (string) $dealerDocuments);
            $this->assertStringNotContainsString('id="'.$prefix.'_date"', (string) $dealerDocuments);
        }
        $this->assertDoesNotMatchRegularExpression('/>Part [A-F]\./', (string) $dealerDocuments);
        $this->assertStringContainsString('Dealer Documents', (string) $dealerDocuments);
        $this->assertStringNotContainsString('id="other_docs_dispatched_date"', (string) $dealerDocuments);
        $this->assertStringContainsString('id="section-corporate-documents"', (string) $dealerDocuments);
        $this->assertStringContainsString('id="part-d-other-documents"', (string) $dealerDocuments);
        $companyDocuments = $dealerDocuments->after('id="part-d-other-documents"')->before('id="part-e-dispatch"');
        $this->assertStringContainsString('x-text="formatFileDate(doc.uploaded_at_datetime)"', (string) $companyDocuments);
        $this->assertStringContainsString('class="dd-view-pdf-btn dd-document-view-action"', (string) $companyDocuments);
        $this->assertStringNotContainsString('ui-badge-resolved', (string) $companyDocuments);
        foreach (['Business Plan', 'Notice of Award', 'Secretary Certificate or Board Resolution', 'Dealer Agreement'] as $title) {
            $response->assertSeeInOrder(['aria-label="View '.$title.'"', 'aria-label="Replace '.$title.'"'], false);
        }
        $this->assertStringNotContainsString('dd-corporate-docs-table', (string) $dealerDocuments);
        $this->assertSame(1, substr_count((string) $dealerDocuments, 'data-dd-section-actions='));
        $this->assertStringContainsString('data-dd-section-actions="documents"', (string) $dealerDocuments);
        $this->assertStringNotContainsString('data-dd-edit-section', (string) $dealerDocuments);
        $this->assertStringContainsString('dd-dispatch-bar', (string) $dealerDocuments);

        $response->assertSee('aria-label="Replace Pre-termination Document"', false);
        $this->assertSame(24, substr_count($response->getContent(), 'class="dd-dropzone-input"'));
        $this->assertSame(25, substr_count($response->getContent(), 'class="dd-dropzone-file-trigger"'));
        $this->assertSame(25, preg_match_all('/\bdd-attached-file(?=[ "\s])/', $response->getContent()));
        $this->assertSame(12, substr_count($response->getContent(), 'dd-attached-file-inline-actions'));
        $this->assertSame(24, substr_count($response->getContent(), 'aria-label="Replace '));
        $this->assertSame(24, substr_count($response->getContent(), 'aria-label="Remove file for '));
        $response->assertDontSee('class="dd-inline-upload"', false);
        $response->assertDontSee('class="dd-lease-doc-card"', false);
        $response->assertDontSee('class="dd-blueprint-card"', false);
        $response
            ->assertSee('id="uploadedFilePreviewDialog"', false)
            ->assertSee('id="uploadedFilePreviewDialog-title"', false)
            ->assertSee('dd-preview-header-row', false)
            ->assertSee('uploadedFilePreview.sizeLabel', false)
            ->assertSee('dd-file-preview-frame', false)
            ->assertSee('printUploadedFile()', false)
            ->assertSee('downloadUploadedFile()', false)
            ->assertSee('closeUploadedFileModal()', false);
        $this->assertSame(1, substr_count($response->getContent(), 'dd-file-preview-dialog'));
        $response->assertSee('@click="openCorporateDocPreview(doc)"', false)
            ->assertSee(':href="doc.download_url"', false);

        // Lease Details section (Section 3)
        $response
            ->assertSee('id="section-lease-details"', false)
            ->assertSee('href="#section-lease-details"', false)
            ->assertDontSee('id="lease-primary-docs-heading"', false)
            ->assertDontSee('Official Site Plan Blueprint')
            ->assertDontSee('lease_site_plan_input', false)
            ->assertSeeInOrder([
                'aria-label="Primary Property Documents"',
                'Lease Contract',
                'Tax Declaration',
                'Real Property Tax',
                'Site Address</span>',
                'Total Lot Area (sqm)',
                'City / Municipality',
                'Region',
                'Lease Term</h3>',
                'Lease Start Date',
                'Lease End Date',
                'Starting Monthly Rent (PHP)',
                'Annual Escalation (%)',
                'Escalation Start Date',
                'Total Lease Term',
                'Remaining Lease Period',
            ], false)
            ->assertDontSee('class="ui-panel-footer', false)
            ->assertDontSee('Save and Continue')
            ->assertSee('Save Changes')
            ->assertDontSee('data-dd-section-actions="corporate-documents"', false)
            ->assertSeeInOrder(['Complete this dealer entry?', 'Cancel', 'Save and Complete'])
            ->assertSee('South Luzon')
            ->assertSee('NCR District 1');

        // Project Plan section (Section 4 — SPEC-001 Construction / Project Plan)
        $response
            ->assertSee('id="section-project-plan-billing"', false)
            ->assertSee('href="#section-project-plan-billing"', false)
            ->assertDontSee('Enter the contractor name and upload both required documents to enable Awarded')
            ->assertDontSee("projectPlan.building_permit_file || 'No file uploaded'", false)
            ->assertDontSee("projectPlan.occupancy_permit_file || 'No file uploaded'", false)
            ->assertDontSee('pp_contractor_award_requirements')
            ->assertSee('id="pp-bidding-alert"', false)
            ->assertSee('id="pp-timeline-alert"', false)
            ->assertSee('Show requirements for Project Type')
            ->assertSee('Show requirements for Project Start Date')
            ->assertSee('Show requirements for Project End Date')
            ->assertSee(':readonly="!awardedContractor"', false)
            ->assertSee(':readonly="!canStartSoa"', false)
            ->assertDontSee('id="pp-timeline-heading"', false)
            ->assertSeeInOrder([
                'Project Plan',
                'id="pp-site-occular-heading">Site Occular</h3>',
                'Site Occular by Gateway &amp; Architect',
                'type="checkbox"',
                'id="pp_ocular_inspection_completed"',
                'I confirm that the site inspection for',
                'id="pp-architectural-design-heading">Architectural Design</h3>',
                'id="pp_final_architectural_plan_input"',
                'id="pp_architectural_confirmed"',
                '<h3 id="pp-contractors-heading" class="dd-part-title">Bidding</h3>',
                'title="Remove last contractor"',
                '@click="requestContractorRemoval(projectPlan.contractors.length - 1)"',
                'Add Contractor',
                '<th scope="col">Site Occular Report',
                '<th scope="col">Bid Proposal',
                '<th scope="col">Awarded',
                'Bid Comparison Report',
                'dd-dealer-document-upload',
                'id="pp_bid_comparison_input"',
                'Bid Comparison Report',
                'Previous Contractor Comparisons',
                'Project Award',
                'Contractor Name',
                'Total Project Cost',
                'id="pp-retention-heading">Retention',
                'Percentage',
                'Retention Amount',
                'aria-label="Project Timeline &amp; Scope"',
                'Project Type',
                'Project Start Date',
                'Project End Date',
                'Project Plan Duration',
                'Actual Project Duration',
                'id="pp_building_permit_heading">Building Permit</h4>',
                'for="pp_building_permit_number" class="ui-field-label">Permit Number',
                'for="pp_building_permit_date" class="ui-field-label">Validity Date',
                'aria-label="Upload Building Permit"',
                'Statement of Accounts',
                '<th scope="col">SOA File',
                '<th scope="col">CV',
                '<th scope="col">SOA Amount',
                '<th scope="col">Gateway Paid',
                '<th scope="col">Outstanding</th>',
                '<th scope="row" colspan="4">Total</th>',
                'aria-label="Not Yet Billed" aria-expanded="false"',
                'x-bind:inert="!(expanded)"',
                '<dl class="dd-soa-balance-unbilled">',
                '<dt>Not Yet Billed</dt>',
                'Remaining Project Balance',
                'id="pp_occupancy_permit_heading">Occupancy Permit</h4>',
                'for="pp_occupancy_permit_number" class="ui-field-label">Permit Number',
                'aria-label="Upload Occupancy Permit"',
                'Construction Plans',
                'Mechanical Plan',
                'Electrical Plan',
                'Structural Plan',
                'Plumbing Plan',
                'Electronics Plan',
                'Project Turnover Date',
                'name="project_plan[turnover_date]"',
                'Are all punch-list items resolved?',
                'name="project_plan[punch_list_resolved]"',
                'Certificate of Completion',
            ], false)
            ->assertDontSee('Project accepted by Gateway')
            ->assertDontSee('id="pp-permits-disciplines-heading"', false)
            ->assertDontSee('Comparison of contractor proposals');

        // The review step has no panel or page-level draft controls.
        $response
            ->assertDontSee('id="section-review"', false)
            ->assertDontSee('id="upcoming-heading"', false)
            ->assertDontSee('@click="handleCancel()"', false)
            ->assertDontSee("submitSection('draft', activeStepId)", false)
            ->assertDontSee('href="#section-review"', false)
            ->assertDontSee('Business Plan status');
    }

    public function test_system_admin_can_also_access_dealer_development_create_page(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('dnd.dealer-development.create'))
            ->assertOk()
            ->assertSee('Dealer Information')
            ->assertSee('Documents');
    }

    public function test_additional_facility_classifications_save_and_reload(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        $company = $this->createCompany();

        foreach (['Mall Inline', 'Car Display only', 'Service only', 'Stock Yard'] as $classification) {
            $response = $this->postJson(route('dnd.dealer-development.store'), $this->identityPayload($company, $classification) + [
                'submit_action' => 'continue',
                'section' => 'dealer-information',
                'proposed_location' => 'Makati City',
                'facility_classification' => $classification,
                'facility_type' => 'Main Dealership',
                'facility_hub' => 'Standalone',
                'remarks' => 'Confirm site details.',
            ])->assertOk();

            $this->assertDatabaseHas('sites', [
                'operating_name' => $classification,
                'facility_classification' => $classification,
                'has_workshop' => $classification === 'Service only',
            ]);
            $this->get($response->json('edit_url'))->assertOk()
                ->assertViewHas('formState', fn (array $state) => $state['facility_classification'] === $classification);
        }
    }

    public function test_facility_hub_is_required_to_complete_dealer_information_and_remarks_are_optional(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        $payload = $this->identityPayload($this->createCompany()) + [
            'submit_action' => 'continue',
            'section' => 'dealer-information',
            'facility_classification' => 'Stock Yard',
            'facility_type' => 'Stock Yard',
        ];

        $this->postJson(route('dnd.dealer-development.store'), $payload + ['remarks' => 'Follow up.'])
            ->assertJsonValidationErrors('facility_hub');
        $saved = $this->postJson(route('dnd.dealer-development.store'), $payload + ['facility_hub' => 'Carmona hub'])
            ->assertOk()->assertJsonPath('dealer_information_completed', true);
        $dealer = DealerApplication::findOrFail($saved->json('dealer_application_id'));
        $this->assertNull($dealer->remarks);
        $this->assertDatabaseHas('sites', [
            'id' => $dealer->site_id,
            'facility_type' => 'stockyard',
            'facility_hub' => 'Carmona hub',
        ]);
        $this->get($saved->json('edit_url'))->assertOk()
            ->assertSee('value="Carmona hub" selected', false)
            ->assertSee('value="Stock Yard" selected', false)
            ->assertSee('Remarks (optional)')
            ->assertViewHas('savedCompleteSections', ['dealer-information']);

        $this->get(route('dashboard'))->assertOk()
            ->assertViewHas('workflow', fn (array $workflow) => $workflow['rows']->sole()['progress']['Dealer Information'] === 'Completed');

        $updateUrl = $saved->json('update_url');
        $this->postJson($updateUrl, ['submit_action' => 'progress', 'facility_hub' => 'Otis hub'])->assertOk();
        $this->postJson($updateUrl, ['submit_action' => 'progress', 'remarks' => 'Follow up.'])->assertOk();
        $this->assertSame('Otis hub', $dealer->site->refresh()->facility_hub);
        $this->postJson($updateUrl, ['submit_action' => 'progress', 'facility_hub' => 'Invalid hub'])
            ->assertJsonValidationErrors('facility_hub');
        $this->postJson($updateUrl, ['submit_action' => 'progress', 'facility_hub' => ''])
            ->assertOk()->assertJsonPath('dealer_information_completed', false);
        $this->assertNull($dealer->site->refresh()->facility_hub);
        $this->assertSame('Follow up.', $dealer->refresh()->remarks);
        $this->get($saved->json('edit_url'))->assertOk()->assertViewHas('savedCompleteSections', []);
        $this->get(route('dashboard'))->assertOk()
            ->assertViewHas('workflow', fn (array $workflow) => $workflow['rows']->sole()['progress']['Dealer Information'] === 'Pending');

        $this->postJson($updateUrl, ['submit_action' => 'progress', 'remarks' => ''])->assertOk();
        $this->assertNull($dealer->refresh()->remarks);
    }

    public function test_dnd_can_add_reusable_facility_options_in_each_field(): void
    {
        $url = route('dnd.dealer-development.facility-options.store');
        $this->actingAs(User::factory()->bir()->create())
            ->postJson($url, ['field' => 'facility_hub', 'name' => 'North hub'])->assertForbidden();
        $this->actingAs(User::factory()->dnd()->create());

        $options = [
            'facility_classification' => '3S Plus',
            'facility_type' => 'Service Center',
            'facility_hub' => 'North hub',
        ];
        $this->postJson($url, ['field' => 'facility_type', 'name' => 'stockyard'])
            ->assertJsonValidationErrors('name');
        foreach ($options as $field => $name) {
            $this->postJson($url, ['field' => $field, 'name' => ' '.$name.' '])
                ->assertCreated()->assertJsonPath('option', $name);
            $this->postJson($url, ['field' => $field, 'name' => strtolower($name)])
                ->assertJsonValidationErrors('name');
        }

        $saved = $this->postJson(route('dnd.dealer-development.store'), $this->identityPayload($this->createCompany()) + [
            'submit_action' => 'continue',
            'proposed_location' => 'Quezon City',
        ] + $options)->assertOk()->assertJsonPath('dealer_information_completed', true);
        $dealer = DealerApplication::findOrFail($saved->json('dealer_application_id'));
        $this->assertDatabaseHas('sites', ['id' => $dealer->site_id] + $options);
        $this->get($saved->json('edit_url'))->assertOk()->assertViewHas('formState', fn (array $state) => array_intersect_key($state, $options) == $options);
        $this->get(route('dnd.dealer-development.create'))->assertOk()
            ->assertSee('3S Plus')->assertSee('Service Center')->assertSee('North hub');
    }

    public function test_dnd_and_system_admin_can_remove_unused_custom_facility_options(): void
    {
        $create = route('dnd.dealer-development.create');
        $store = route('dnd.dealer-development.facility-options.store');
        $remove = route('dnd.dealer-development.facility-options.destroy');
        $custom = ['field' => 'facility_hub', 'name' => 'North hub'];

        $dnd = User::factory()->dnd()->create();
        $this->actingAs($dnd)->postJson($store, $custom)->assertCreated();
        $this->get($create)->assertSee(['Manage facility classification', 'Manage facility type', 'Manage facility hub', 'Remove selected']);
        $this->actingAs(User::factory()->bir()->create())->deleteJson($remove, $custom)->assertForbidden();

        // DND can remove unused custom option.
        $this->actingAs($dnd)->deleteJson($remove, $custom)->assertNoContent();
        $this->assertDatabaseMissing('facility_options', $custom);
        $this->postJson($store, $custom)->assertCreated();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get($create)->assertSee(['Manage facility classification', 'Manage facility type', 'Manage facility hub'])
            ->assertSee('Remove selected');
        $this->postJson($store, ['field' => 'facility_hub', 'name' => 'South hub'])->assertCreated();
        $this->deleteJson($remove, ['field' => 'facility_hub', 'name' => 'Carmona hub'])->assertNotFound();
        $this->deleteJson($remove, ['field' => 'company', 'name' => 'North hub'])->assertJsonValidationErrors('field');
        $payload = $this->identityPayload($this->createCompany()) + ['submit_action' => 'progress'];
        $saved = $this->postJson(route('dnd.dealer-development.store'), $payload + ['facility_hub' => 'North hub'])->assertOk();
        $this->deleteJson($remove, $custom)->assertJsonValidationErrors('name');
        $this->assertDatabaseHas('facility_options', $custom);
        $selected = ['field' => 'facility_hub', 'names' => ['North hub', 'South hub']];
        $this->deleteJson($remove, $selected)->assertJsonValidationErrors('names');
        $this->assertDatabaseHas('facility_options', ['field' => 'facility_hub', 'name' => 'South hub']);
        $this->get($create)->assertOk()->assertSee('Manage Options')->assertSee('type="checkbox"', false);

        $this->postJson($saved->json('update_url'), ['submit_action' => 'progress', 'facility_hub' => 'Carmona hub'])->assertOk();
        $this->deleteJson($remove, $selected)->assertNoContent();
        $this->assertDatabaseMissing('facility_options', $custom);
        $this->assertDatabaseMissing('facility_options', ['field' => 'facility_hub', 'name' => 'South hub']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'facility_option_deleted', 'user_id' => $admin->id]);
        $this->get($create)->assertDontSee('North hub');
        $this->postJson(route('dnd.dealer-development.store'), $payload + ['facility_hub' => 'North hub'])->assertJsonValidationErrors('facility_hub');
    }

    public function test_dnd_and_admin_can_rename_custom_facility_options_and_sync_existing_sites(): void
    {
        $store = route('dnd.dealer-development.facility-options.store');
        $update = route('dnd.dealer-development.facility-options.update');

        $this->actingAs(User::factory()->bir()->create())
            ->putJson($update, ['field' => 'facility_hub', 'current_name' => 'North hub', 'name' => 'Northern hub'])
            ->assertForbidden();

        $dnd = User::factory()->dnd()->create();
        $this->actingAs($dnd);
        $this->postJson($store, ['field' => 'facility_hub', 'name' => 'North hub'])->assertCreated();
        $this->postJson($store, ['field' => 'facility_hub', 'name' => 'East hub'])->assertCreated();

        // Assign custom option to a dealer site.
        $payload = $this->identityPayload($this->createCompany()) + ['submit_action' => 'progress'];
        $saved = $this->postJson(route('dnd.dealer-development.store'), $payload + ['facility_hub' => 'North hub'])->assertOk();
        $dealer = DealerApplication::findOrFail($saved->json('dealer_application_id'));

        // Cannot rename built-in default or collide with existing default/custom option.
        $this->putJson($update, ['field' => 'facility_hub', 'current_name' => 'Carmona hub', 'name' => 'New hub'])->assertNotFound();
        $this->putJson($update, ['field' => 'facility_hub', 'current_name' => 'North hub', 'name' => 'Carmona hub'])->assertJsonValidationErrors('name');
        $this->putJson($update, ['field' => 'facility_hub', 'current_name' => 'North hub', 'name' => 'east hub'])->assertJsonValidationErrors('name');

        // Renaming custom option updates facility_options, all assigned sites, and audit logs.
        $this->putJson($update, ['field' => 'facility_hub', 'current_name' => 'North hub', 'name' => '  Northern Hub  '])
            ->assertOk()
            ->assertJsonPath('old', 'North hub')
            ->assertJsonPath('option', 'Northern Hub')
            ->assertJsonPath('updated_sites', 1);

        $this->assertDatabaseMissing('facility_options', ['field' => 'facility_hub', 'name' => 'North hub']);
        $this->assertDatabaseHas('facility_options', ['field' => 'facility_hub', 'name' => 'Northern Hub']);
        $this->assertSame('Northern Hub', $dealer->site->fresh()->facility_hub);
        $this->assertDatabaseHas('audit_logs', ['action' => 'facility_option_renamed', 'user_id' => $dnd->id]);
    }

    public function test_4s_classification_is_only_available_to_retain_on_legacy_records(): void
    {
        $dnd = User::factory()->dnd()->create();
        $this->actingAs($dnd);
        $legacyClassification = '4S (Sales, Service, Spare Parts, Body & Paint)';
        $currentClassification = '3S (Sales, Service, Spare Parts)';
        $payload = $this->identityPayload($this->createCompany()) + ['submit_action' => 'progress'];

        $this->get(route('dnd.dealer-development.create'))->assertOk()->assertDontSee($legacyClassification);
        $this->postJson(route('dnd.dealer-development.store'), $payload + ['facility_classification' => $legacyClassification])
            ->assertJsonValidationErrors('facility_classification');
        $saved = $this->postJson(route('dnd.dealer-development.store'), $payload + ['facility_classification' => $currentClassification])->assertOk();
        $dealer = DealerApplication::findOrFail($saved->json('dealer_application_id'));
        $dealer->site->update(['facility_classification' => '4S']);

        $this->get($saved->json('edit_url'))->assertOk()
            ->assertSee('value="'.e($legacyClassification).'" disabled selected', false);
        $this->actingAs($dnd)->postJson($saved->json('update_url'), [
            'submit_action' => 'progress', 'facility_classification' => $legacyClassification, 'remarks' => 'Existing dealership.',
        ])->assertOk();
        $this->assertSame('4S', $dealer->site->refresh()->facility_classification);

        $this->postJson($saved->json('update_url'), ['submit_action' => 'progress', 'facility_classification' => $currentClassification])->assertOk();
        $this->assertSame('3S', $dealer->site->refresh()->facility_classification);
        $this->postJson($saved->json('update_url'), ['submit_action' => 'progress', 'facility_classification' => $legacyClassification])
            ->assertJsonValidationErrors('facility_classification');
    }

    public function test_save_as_draft_allows_incomplete_data(): void
    {
        $dnd = User::factory()->dnd()->create();
        $company = $this->createCompany();

        $response = $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.store'), [
                'submit_action' => 'draft',
                'section' => 'dealer-information',
                'company_id' => (string) $company->id,
                'company_name' => $company->legal_name,
                'dealer_name' => 'Gateway Partial Dealer',
                'facility_classification' => '',
                'facility_type' => '',
                'remarks' => 'Early draft note',
            ])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'action' => 'draft',
                'status' => 'incomplete',
                'dealer_information_completed' => false,
                'completed_count' => 0,
                'completion_percent' => 0,
            ]);

        $editUrl = $response->json('edit_url');
        $this->assertNotEmpty($editUrl);

        $this->actingAs($dnd)
            ->get($editUrl)
            ->assertOk()
            ->assertSee('Gateway Partial Dealer')
            ->assertSee('placeholder="Add remarks about this dealer"', false)
            ->assertSee('>Early draft note</textarea>', false);

        $this->postJson($response->json('update_url'), [
            'submit_action' => 'draft',
            'section' => 'dealer-information',
            'remarks' => '',
        ])->assertOk();

        $this->get($editUrl)->assertOk()->assertDontSee('Early draft note');
    }

    public function test_dealer_sections_can_save_and_upload_before_a_lease_exists(): void
    {
        Storage::fake('local');
        config(['compliance.features.permits_licenses' => true, 'compliance.features.dnd_document_notifications' => true]);
        $this->actingAs(User::factory()->dnd()->create());
        $company = $this->createCompany('No Lease Yet Company');
        $response = $this->postJson(route('dnd.dealer-development.store'), [
            'submit_action' => 'progress', 'section' => 'dealer-information',
            'company_id' => (string) $company->id, 'company_name' => $company->legal_name,
            'dealer_name' => 'No Lease Yet Dealer',
            'facility_classification' => '3S (Sales, Service, Spare Parts)',
            'facility_type' => 'Main Dealership',
            'facility_hub' => 'Standalone',
        ])->assertOk();
        $dealer = DealerApplication::findOrFail($response->json('dealer_application_id'));
        $this->assertNull($dealer->site->lease);

        $this->post($response->json('update_url'), [
            'payload' => json_encode(['submit_action' => 'progress', 'section' => 'documents'], JSON_THROW_ON_ERROR),
            'files' => ['bp_final_file_input' => UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\nReview\n%%EOF")],
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('ok', true);
        $this->assertNotNull($dealer->fresh()->bp_file_id);
        $this->assertNull($dealer->fresh()->site->lease);
    }

    public function test_save_and_continue_validates_all_required_dealer_information_fields(): void
    {
        $dnd = User::factory()->dnd()->create();

        $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.store'), [
                'submit_action' => 'continue',
                'section' => 'dealer-information',
                'company_name' => '',
                'dealer_name' => '',
                'proposed_location' => '',
                'facility_classification' => '',
                'facility_type' => '',
                'remarks' => '',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'company_name',
                'dealer_name',
                'facility_classification',
                'facility_type',
                'facility_hub',
            ])
            ->assertJsonMissingValidationErrors('remarks');
    }

    public function test_documents_can_save_an_incomplete_draft(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        $company = $this->createCompany();
        $identity = $this->identityPayload($company);
        $route = route('dnd.dealer-development.store');
        $draftResponse = $this->postJson($route, $identity + ['section' => 'documents', 'submit_action' => 'draft'])
            ->assertOk();
        $updateUrl = $draftResponse->json('update_url');

        $this->postJson($updateUrl, ['section' => 'documents', 'submit_action' => 'continue'])
            ->assertOk()->assertJsonPath('documents_completed', false);
        $this->postJson($updateUrl, [
            'section' => 'documents',
            'submit_action' => 'continue',
            'documents' => ['business_plan' => ['status' => 'approved']],
        ])->assertOk()->assertJsonPath('documents_completed', false)->assertJsonPath('next_section', null);
    }

    public function test_lease_details_validates_on_save_and_allows_incomplete_draft(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $company = $this->createCompany();
        $identity = $this->identityPayload($company);
        $route = route('dnd.dealer-development.store');

        // Partial draft is allowed without blocking on required lease fields
        $draftResponse = $this->postJson($route, $identity + $this->confirmedAward() + [
            'section' => 'lease-details',
            'submit_action' => 'draft',
            'lease' => [
                'site_address' => 'Km. 72 Pres. Jose P. Laurel Hwy, Brgy. Marawoy',
                'city' => 'Lipa City',
            ],
        ])->assertOk()
            ->assertJsonPath('status', 'incomplete')
            ->assertJsonPath('lease_details_completed', false);

        $updateUrl = $draftResponse->json('update_url');

        // Save Lease Details requires site identity, area, region, dates and rent
        $this->postJson($updateUrl, [
            'section' => 'lease-details',
            'submit_action' => 'continue',
            'lease' => [
                'site_address' => '',
                'lot_area' => '0',
                'city' => '',
                'region' => 'Invalid Region',
                'start_date' => '2025-03-01',
                'end_date' => '2025-03-01',
                'monthly_rent' => '-100',
                'annual_escalation' => '150',
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors([
                'lease.site_address',
                'lease.lot_area',
                'lease.city',
                'lease.region',
                'lease.end_date',
                'lease.monthly_rent',
                'lease.annual_escalation',
            ]);

        // Valid commercial/site fields save cleanly even before property documents are uploaded
        $this->postJson($updateUrl, [
            'section' => 'lease-details',
            'submit_action' => 'continue',
            'lease' => [
                'lease_contract_file' => 'missing-lease.pdf',
                'tax_declaration_file' => 'missing-tax.pdf',
                'rpt_file' => 'missing-rpt.pdf',
                'site_address' => 'Km. 72 Pres. Jose P. Laurel Hwy, Brgy. Marawoy',
                'lot_area' => '4500',
                'city' => 'Lipa City',
                'region' => 'South Luzon',
                'start_date' => '2025-03-01',
                'end_date' => '2035-02-28',
                'monthly_rent' => '450000.00',
                'annual_escalation' => '5.0',
            ],
        ])->assertOk()
            ->assertJsonPath('lease_details_completed', false)
            ->assertJsonPath('next_section', 'project-plan-billing');
    }

    public function test_owned_dealer_saves_property_details_without_lease_contract_or_terms(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $draft = $this->postJson(route('dnd.dealer-development.store'), $this->identityPayload($this->createCompany()) + [
            'section' => 'dealer-information', 'submit_action' => 'draft', 'property_tenure' => 'owned',
        ])->assertOk();
        $application = DealerApplication::findOrFail($draft->json('dealer_application_id'));
        $this->assertSame('owned', $application->site->property_tenure);
        $this->postJson($draft->json('update_url'), ['section' => 'dealer-information', 'submit_action' => 'progress',
            'property_tenure' => 'invalid'])->assertUnprocessable()->assertJsonValidationErrors('property_tenure');
        $this->get($draft->json('edit_url'))->assertOk()->assertViewHas('formState', fn ($state) => $state['property_tenure'] === 'owned')
            ->assertSee('>Site Details</span>', false);
        $this->get(route('dnd.dealer-development.index'))->assertOk()->assertSee('Site Details');
        $this->get(route('dashboard'))->assertOk()->assertSee('Site Details');

        $this->uploadSecretaryCertificate($draft->json('update_url'), [
            'section' => 'documents', 'submit_action' => 'progress',
        ], 'certificate.pdf', withPrerequisites: true)->assertOk();

        $this->post($draft->json('update_url'), [
            'payload' => json_encode(['section' => 'lease-details', 'submit_action' => 'continue', 'lease' => [
                'site_address' => '123 Owned Road', 'lot_area' => '500', 'city' => 'Lipa', 'region' => 'South Luzon',
                'tax_declaration_file' => 'tax.pdf', 'rpt_file' => 'rpt.pdf',
            ]]),
            'files' => [
                'tax_declaration_file_input' => UploadedFile::fake()->createWithContent('tax.pdf', "%PDF-1.4\ntax\n%%EOF"),
                'rpt_file_input' => UploadedFile::fake()->createWithContent('rpt.pdf', "%PDF-1.4\nrpt\n%%EOF"),
            ],
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('lease_details_completed', true);
        $site = $application->fresh()->site;
        $this->get($draft->json('edit_url'))->assertOk()
            ->assertViewHas('savedCompleteSections', fn ($sections) => in_array('lease-details', $sections, true));
        $evaluation = app(GreenPrerequisiteEvaluator::class)->evaluate($site);
        $this->assertTrue($evaluation['items'][SitePermit::TYPE_LEASE_CONTRACT]['passes_gate']);
        $this->assertSame('not_applicable', $evaluation['items'][SitePermit::TYPE_LEASE_CONTRACT]['status']);
        $this->assertSame(11, $evaluation['total_count']);

        $this->postJson($draft->json('update_url'), ['section' => 'dealer-information', 'submit_action' => 'progress',
            'property_tenure' => 'leased'])->assertOk();
        $site = $application->fresh()->site;
        $this->assertSame('leased', $site->property_tenure);
        $this->assertSame('missing', app(GreenPrerequisiteEvaluator::class)
            ->evaluate($site)['items'][SitePermit::TYPE_LEASE_CONTRACT]['status']);
        $application->fresh()->update(['status' => 'completed']);
        $this->postJson($draft->json('update_url'), ['section' => 'project-plan-billing', 'section_scope' => 'all',
            'submit_action' => 'progress', 'property_tenure' => 'owned'])->assertOk();
        $this->assertSame('owned', $application->fresh()->site->property_tenure);
    }

    public function test_project_plan_choices_preserve_legacy_inspection_and_approval_until_changed(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $draft = $this->post(route('dnd.dealer-development.store'), [
            'payload' => json_encode($this->identityPayload($this->createCompany()) + $this->awardDocuments() + [
                'section' => 'project-plan-billing',
                'submit_action' => 'draft',
                'project_plan' => [
                    'ocular_inspection_status' => 'completed_architect',
                    'architectural_approval_status' => 'approved_both',
                ],
            ]),
            'files' => $this->awardUploads() + [
                'pp_ocular_inspection_report_input' => UploadedFile::fake()->createWithContent('ocular.pdf', "%PDF-1.4\n%%EOF"),
                'pp_final_architectural_plan_input' => UploadedFile::fake()->createWithContent('architecture.pdf', "%PDF-1.4\n%%EOF"),
            ],
        ], ['Accept' => 'application/json'])->assertOk();

        $checkedInspection = '/<input\s+type="checkbox"\s+id="pp_ocular_inspection_completed"[^>]*\schecked(?=\s|>)/';
        $page = $this->get($draft->json('edit_url'))->assertOk()->assertSee('pp_architectural_confirmed')->assertDontSee('Who Approved the Architectural Design?');
        $this->assertMatchesRegularExpression($checkedInspection, $page->getContent());

        $update = ['section' => 'project-plan-billing', 'submit_action' => 'draft'];
        $this->postJson($draft->json('update_url'), $update)->assertOk();
        $this->assertDatabaseHas('site_project_plans', [
            'ocular_inspection_status' => 'completed_architect',
            'architectural_approval_status' => 'approved_both',
        ]);

        $this->postJson($draft->json('update_url'), $update + [
            'project_plan' => [
                'ocular_inspection_status' => 'pending',
                'architectural_approval_status' => 'approved_distributor',
            ],
        ])->assertOk();
        $this->assertDatabaseHas('site_project_plans', [
            'ocular_inspection_status' => 'pending',
            'architectural_approval_status' => 'approved_distributor',
        ]);
        $page = $this->get($draft->json('edit_url'))->assertOk()->assertDontSee('Both approved');
        $this->assertDoesNotMatchRegularExpression($checkedInspection, $page->getContent());
    }

    public function test_architectural_plan_upload_requires_approval_and_preserves_existing_plans(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $draft = $this->postJson(route('dnd.dealer-development.store'), $this->identityPayload($this->createCompany()) + $this->confirmedAward() + [
            'submit_action' => 'draft',
        ])->assertOk()->json();
        $progress = ['submit_action' => 'progress', 'section' => 'project-plan-billing'];
        $upload = fn (array $plan, UploadedFile $file) => $this->post($draft['update_url'], [
            'payload' => json_encode($progress + ['project_plan' => $plan]),
            'files' => ['pp_final_architectural_plan_input' => $file],
        ], ['Accept' => 'application/json']);
        $pdf = fn (string $name) => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\nFinal plans\n%%EOF");

        $upload([], $pdf('plans.pdf'))->assertJsonValidationErrors('files.pp_final_architectural_plan_input');
        $this->postJson($draft['update_url'], $progress + ['project_plan' => ['final_architectural_plan_file' => 'plans.pdf']])
            ->assertJsonValidationErrors('files.pp_final_architectural_plan_input');

        $upload(['architectural_approval_status' => 'approved'], $pdf('plans.pdf'))->assertOk()
            ->assertJsonPath('files.pp_final_architectural_plan_input.name', 'plans.pdf');
        $this->postJson($draft['update_url'], $progress + ['project_plan' => ['architectural_approval_status' => 'pending']])
            ->assertOk()->assertJsonPath('files.pp_final_architectural_plan_input.name', 'plans.pdf');
        $upload([], $pdf('replacement.pdf'))->assertJsonValidationErrors('files.pp_final_architectural_plan_input');
        $upload(['architectural_approval_status' => 'approved_gateway'], UploadedFile::fake()->create('plans.zip', 10, 'application/zip'))
            ->assertOk()->assertJsonPath('files.pp_final_architectural_plan_input.name', 'plans.zip');
    }

    public function test_required_project_plan_fields_unlock_certificate_upload(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $files = [];
        foreach (['mechanical', 'electrical', 'structural', 'plumbing'] as $key) {
            $files["pp_discipline_{$key}_file"] = UploadedFile::fake()->createWithContent("$key.pdf", "%PDF-1.4\n$key plan\n%%EOF");
        }
        $draft = $this->post(route('dnd.dealer-development.store'), [
            'payload' => json_encode($this->identityPayload($this->createCompany()) + $this->awardDocuments() + [
                'section' => 'project-plan-billing',
                'submit_action' => 'draft',
                'project_plan' => ['project_type' => 'renovation'],
            ]),
            'files' => $this->awardUploads() + $files,
        ], ['Accept' => 'application/json'])->assertOk();

        $plan = DealerApplication::sole()->site->projectPlan;
        $savedPlanIds = array_column($plan->disciplines, 'plan_file_id');
        $this->assertCount(4, array_filter($savedPlanIds));
        $this->assertSame('compliant', $plan->disciplines['mechanical']['status']);
        $this->assertSame('pending', $plan->gateway_acceptance_status);
        $this->get($draft->json('edit_url'))->assertOk()->assertSee('mechanical.pdf')
            ->assertDontSee('Compliance status', false)
            ->assertDontSee('Project accepted by Gateway')
            ->assertSeeInOrder(['Are all punch-list items resolved?', 'Certificate of Completion', 'Upload Locked']);

        $update = ['section' => 'project-plan-billing', 'submit_action' => 'continue'];
        $uploadCertificate = fn () => UploadedFile::fake()->createWithContent('certificate.pdf', "%PDF-1.4\nCertificate\n%%EOF");
        $turnover = [
            'project_type' => 'renovation',
            'start_date' => '2026-11-01',
            'actual_end_date' => '2026-11-20',
            'turnover_date' => '2026-11-24',
            'punch_list_resolved' => true,
        ];
        foreach (array_keys($turnover) as $field) {
            $missing = array_replace($turnover, [$field => $field === 'punch_list_resolved' ? false : '']);
            $this->post($draft->json('update_url'), [
                'payload' => json_encode($update + ['project_plan' => $missing]),
                'files' => ['pp_certificate_of_completion_input' => $uploadCertificate()],
            ], ['Accept' => 'application/json'])->assertJsonValidationErrors('files.pp_certificate_of_completion_input');
        }
        $this->assertNull($plan->refresh()->certificate_of_completion_file_id);

        $this->postJson($draft->json('update_url'), $update + ['project_plan' => [
            'certificate_of_completion_file' => 'certificate.pdf',
            'disciplines' => ['electronics' => ['status' => 'not_applicable', 'plan_file' => 'electronics.pdf']],
        ]])->assertOk()->assertJsonPath('project_plan_completed', false);
        $this->assertSame('pending', $plan->refresh()->gateway_acceptance_status);
        $this->assertNull($plan->certificate_of_completion_file_id);
        $this->assertNull($plan->disciplines['electronics']['plan_file_id']);

        $this->post($draft->json('update_url'), [
            'payload' => json_encode($update + ['project_plan' => $turnover]),
            'files' => ['pp_certificate_of_completion_input' => $uploadCertificate()],
        ], ['Accept' => 'application/json'])->assertJsonValidationErrors('files.pp_certificate_of_completion_input');

        $permit = [
            'building_permit_number' => 'BP-2026-01',
            'building_permit_date' => '2026-10-01',
        ];
        $this->post($draft->json('update_url'), [
            'payload' => json_encode($update + ['project_plan' => $turnover + $permit + [
                'soas' => [['date' => '2026-11-01', 'amount' => '500', 'paid' => '0']],
                'ocular_inspection_status' => 'completed',
                'architectural_approval_status' => 'approved_gateway',
                'contractors' => [['name' => 'Alpha Builders', 'awarded' => 'yes', 'total_contract_cost' => '1000.00']],
            ]]),
            'files' => $this->bidderUploads(1) + [
                'pp_soa_statement_0' => UploadedFile::fake()->createWithContent('statement.pdf', "%PDF-1.4\n%%EOF"),
                'pp_soa_voucher_0' => UploadedFile::fake()->createWithContent('voucher.pdf', "%PDF-1.4\n%%EOF"),
                'pp_ocular_inspection_report_input' => UploadedFile::fake()->createWithContent('ocular.pdf', "%PDF-1.4\n%%EOF"),
                'pp_final_architectural_plan_input' => UploadedFile::fake()->createWithContent('architecture.pdf', "%PDF-1.4\n%%EOF"),
                'pp_building_permit_file_input' => UploadedFile::fake()->createWithContent('building.pdf', "%PDF-1.4\n%%EOF"),
            ],
        ], ['Accept' => 'application/json'])->assertOk();

        $engineeringPlan = fn () => UploadedFile::fake()->createWithContent('electronics.pdf', "%PDF-1.4\nElectronics plan\n%%EOF");
        $this->post($draft->json('update_url'), [
            'payload' => json_encode($update),
            'files' => [
                'pp_discipline_electronics_file' => $engineeringPlan(),
                'pp_certificate_of_completion_input' => $uploadCertificate(),
            ],
        ], ['Accept' => 'application/json'])->assertJsonValidationErrors('files.pp_certificate_of_completion_input');

        $this->post($draft->json('update_url'), [
            'payload' => json_encode($update + ['project_plan' => [
                'occupancy_permit_number' => 'OP-2026-01',
            ]]),
            'files' => ['pp_occupancy_permit_file_input' => UploadedFile::fake()->createWithContent('occupancy.pdf', "%PDF-1.4\n%%EOF")],
        ], ['Accept' => 'application/json'])->assertOk();
        $this->post($draft->json('update_url'), [
            'payload' => json_encode($update),
            'files' => ['pp_certificate_of_completion_input' => $uploadCertificate()],
        ], ['Accept' => 'application/json'])->assertJsonValidationErrors('files.pp_certificate_of_completion_input');
        $this->assertNull($plan->refresh()->certificate_of_completion_file_id);

        $rows = [
            ['date' => '2026-11-01', 'amount' => '500', 'paid' => '0'],
            ['date' => '2026-11-20', 'amount' => '400', 'paid' => '0'],
        ];
        $soaFiles = [];
        foreach ([0, 1] as $index) {
            foreach (['statement', 'voucher'] as $field) {
                $soaFiles["pp_soa_{$field}_{$index}"] = UploadedFile::fake()->createWithContent("{$field}-{$index}.pdf", "%PDF-1.4\n%%EOF");
            }
        }
        $url = $draft->json('update_url');
        $this->post($url, [
            'payload' => json_encode($update + ['project_plan' => ['retention_percentage' => '10', 'soas' => $rows]]),
            'files' => $soaFiles,
        ], ['Accept' => 'application/json'])->assertOk();
        $this->postJson($url, $update + ['project_plan' => [
            'soas' => [...$rows, ['amount' => '0', 'paid' => '0', 'date' => '2026-11-21']],
        ]])->assertJsonValidationErrors('project_plan.soas');
        $this->postJson($url, $update + ['project_plan' => ['retention_percentage' => '100']])
            ->assertJsonValidationErrors('project_plan.soas');
        $rows[1]['amount'] = '400.01';
        $this->postJson($url, $update + ['project_plan' => [
            'soas' => $rows, 'certificate_of_completion_file' => 'claimed.pdf',
        ]])->assertJsonValidationErrors('project_plan.soas');
        $this->assertSame('400', $plan->refresh()->soas[1]['amount']);

        $this->post($draft->json('update_url'), [
            'payload' => json_encode($update),
            'files' => [
                'pp_discipline_electronics_file' => $engineeringPlan(),
                'pp_certificate_of_completion_input' => $uploadCertificate(),
            ],
        ], ['Accept' => 'application/json'])->assertOk();

        $plan->refresh();
        $this->assertNull($plan->occupancy_permit_date);
        $this->assertSame('pending', $plan->gateway_acceptance_status);
        $this->assertSame(array_slice($savedPlanIds, 0, 4), array_slice(array_column($plan->disciplines, 'plan_file_id'), 0, 4));
        $this->assertSame('compliant', $plan->disciplines['electronics']['status']);
        $this->get($draft->json('edit_url'))->assertOk()
            ->assertViewHas('formState', fn (array $state) => $state['project_plan']['certificate_of_completion_file'] === 'certificate.pdf');

        $rows[1]['amount'] = '500';
        $this->postJson($url, $update + ['project_plan' => ['soas' => $rows]])->assertOk();
        $this->postJson($url, $update + ['project_plan' => ['certificate_of_completion_file' => '']])
            ->assertJsonValidationErrors('project_plan.soas');
        $savedCertificateId = $plan->certificate_of_completion_file_id;
        $this->postJson($draft->json('update_url'), ['submit_action' => 'progress'] + $update + ['project_plan' => [
            'punch_list_resolved' => false,
        ]])->assertOk()->assertJsonPath('project_plan_completed', false);
        $this->assertSame('pending', $plan->refresh()->gateway_acceptance_status);
        $this->assertSame($savedCertificateId, $plan->certificate_of_completion_file_id);
    }

    public function test_started_building_and_occupancy_permits_require_all_fields_before_saving(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $saved = $this->postJson(route('dnd.dealer-development.store'), $this->identityPayload($this->createCompany()) + $this->confirmedAward() + [
            'submit_action' => 'draft',
        ])->assertOk();
        $url = $saved->json('update_url');

        foreach (['building', 'occupancy'] as $permit) {
            $prefix = $permit.'_permit';
            $plan = [$prefix.'_number' => 'PERMIT-42'];
            if ($permit === 'building') {
                $plan[$prefix.'_date'] = '2026-12-11';
            }
            $input = 'pp_'.$prefix.'_file_input';
            $payload = ['submit_action' => 'draft', 'project_plan' => $plan];
            $this->postJson($url, ['submit_action' => 'progress', 'project_plan' => [$prefix.'_number' => 'PERMIT-42']])
                ->assertJsonValidationErrors($permit === 'building' ? ["project_plan.{$prefix}_date", "project_plan.{$prefix}_file"] : "project_plan.{$prefix}_file");
            $this->postJson($url, array_replace_recursive($payload, ['project_plan' => [$prefix.'_file' => 'filename-only.pdf']]))
                ->assertJsonValidationErrors("project_plan.{$prefix}_file");

            $file = fn () => UploadedFile::fake()->createWithContent($permit.'.pdf', "%PDF-1.4\n%%EOF");
            $this->post($url, ['payload' => json_encode(['submit_action' => 'draft']), 'files' => [$input => $file()]],
                ['Accept' => 'application/json'])->assertJsonValidationErrors($permit === 'building' ? ["project_plan.{$prefix}_number", "project_plan.{$prefix}_date"] : "project_plan.{$prefix}_number");

            $this->post($url, ['payload' => json_encode($payload), 'files' => [$input => $file()]],
                ['Accept' => 'application/json'])->assertOk()->assertJsonPath('files.'.$input.'.name', $permit.'.pdf');
            $this->postJson($url, $payload)->assertOk()->assertJsonPath('files.'.$input.'.name', $permit.'.pdf');
            $this->postJson($url, array_replace_recursive($payload, ['project_plan' => [$prefix.'_file' => '']]))
                ->assertJsonValidationErrors("project_plan.{$prefix}_file");
        }
    }

    public function test_project_plan_enforces_spec_001_prerequisites_and_allows_incomplete_draft(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $company = $this->createCompany();
        $identity = $this->identityPayload($company);
        $route = route('dnd.dealer-development.store');

        // Partial draft is allowed without blocking on required project plan fields
        $draftResponse = $this->postJson($route, $identity + $this->confirmedAward() + [
            'section' => 'project-plan-billing',
            'submit_action' => 'draft',
            'project_plan' => [
                'project_type' => 'ground_up',
            ],
        ])->assertOk()
            ->assertJsonPath('status', 'incomplete')
            ->assertJsonPath('project_plan_completed', false);

        $updateUrl = $draftResponse->json('update_url');

        $this->postJson($updateUrl, [
            'section' => 'project-plan-billing', 'submit_action' => 'draft',
            'project_plan' => [
                'actual_end_date' => '2026-05-01',
                'turnover_date' => '2026-05-03',
                'punch_list_resolved' => true,
                'ocular_inspection_status' => 'completed',
                'ocular_inspection_report_file' => 'claimed.pdf',
                'architectural_approval_status' => 'approved',
                'final_architectural_plan_file' => 'claimed.pdf',
            ],
        ])->assertJsonValidationErrors([
            'project_plan.turnover_date',
            'project_plan.punch_list_resolved',
            'files.pp_ocular_inspection_report_input',
            'files.pp_final_architectural_plan_input',
        ]);
        $this->postJson($updateUrl, [
            'section' => 'project-plan-billing', 'submit_action' => 'draft',
            'project_plan' => [
                'start_date' => '2026-04-01', 'actual_end_date' => '2026-05-01',
                'turnover_date' => '2026-05-03', 'punch_list_resolved' => true,
            ],
        ])->assertJsonValidationErrors('project_plan.punch_list_resolved');
        $this->get($draftResponse->json('edit_url'))->assertOk()
            ->assertDontSee('id="pp_project_status"', false);

        // Saving Project Plan enforces construction start, revision, turnover, and acceptance gates.
        $this->postJson($updateUrl, [
            'section' => 'project-plan-billing',
            'submit_action' => 'continue',
            'project_plan' => [
                'project_type' => '',
                'project_status' => 'turned_over',
                'revised_target_date' => '2027-06-30',
                'target_revision_reason' => '',
                'turnover_date' => '2027-06-15',
                'actual_end_date' => '',
                'punch_list_resolved' => false,
                'contractors' => [
                    ['name' => 'Alpha Builders', 'awarded' => 'yes', 'award_reason' => '', 'proposal_file' => ''],
                    ['name' => 'Beta Builders', 'awarded' => 'yes', 'award_reason' => 'Second', 'proposal_file' => 'b.pdf'],
                ],
                'building_permit_number' => '',
                'gateway_acceptance_status' => 'accepted',
                'certificate_of_completion_file' => '',
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors([
                'project_plan.project_type',
                'project_plan.target_revision_reason',
                'project_plan.contractors',
                'project_plan.building_permit_number',
                'project_plan.building_permit_date',
                'project_plan.building_permit_file',
                'project_plan.actual_end_date',
                'project_plan.punch_list_resolved',
            ]);

        $this->post($updateUrl, [
            'payload' => json_encode(['submit_action' => 'progress', 'project_plan' => [
                'building_permit_number' => 'BP-2026-0042',
                'building_permit_date' => '2026-01-20',
            ]]),
            'files' => ['pp_building_permit_file_input' => UploadedFile::fake()->createWithContent('BP_2026_0042.pdf', "%PDF-1.4\n%%EOF")],
        ], ['Accept' => 'application/json'])->assertOk();

        // Turnover succeeds with single bid + resolved punch-list even while occupancy permit is still pending
        $this->post($updateUrl, ['payload' => json_encode([
            'section' => 'project-plan-billing',
            'submit_action' => 'continue',
            'project_plan' => [
                'project_type' => 'ground_up',
                'project_status' => 'turned_over',
                'start_date' => '2026-02-01',
                'target_completion_date' => '2026-10-31',
                'revised_target_date' => '2026-11-15',
                'target_revision_reason' => 'Typhoon weather delay',
                'actual_end_date' => '2026-11-10',
                'punch_list_resolved' => true,
                'turnover_date' => '2026-11-12',
                'soas' => [['date' => '2026-11-11', 'amount' => '4000000', 'paid' => '0']],
                'contractors' => [
                    [
                        'name' => 'Vanguard BuildCorp',
                        'awarded' => 'yes',
                        'total_contract_cost' => '5000000.00',
                    ],
                ],
                'building_permit_number' => 'BP-2026-0042',
                'building_permit_date' => '2026-01-20',
                'building_permit_file' => 'BP_2026_0042.pdf',
                'occupancy_permit_number' => '',
                'occupancy_permit_date' => '',
                'occupancy_permit_file' => '',
                'gateway_acceptance_status' => 'pending',
            ],
        ]), 'files' => $this->bidderUploads(1) + [
            'pp_soa_statement_0' => UploadedFile::fake()->createWithContent('statement.pdf', "%PDF-1.4\n%%EOF"),
            'pp_soa_voucher_0' => UploadedFile::fake()->createWithContent('voucher.pdf', "%PDF-1.4\n%%EOF"),
        ]], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('project_plan_completed', false)
            ->assertJsonPath('next_section', null);

        $evidence = [
            'pp_ocular_inspection_report_input',
            'pp_final_architectural_plan_input',
            'pp_certificate_of_completion_input',
            'pp_occupancy_permit_file_input',
            'pp_discipline_mechanical_file',
            'pp_discipline_electrical_file',
            'pp_discipline_structural_file',
            'pp_discipline_plumbing_file',
            'pp_discipline_electronics_file',
        ];
        $uploads = [];
        foreach ($evidence as $input) {
            $uploads[$input] = UploadedFile::fake()->createWithContent("$input.pdf", "%PDF-1.4\nProject evidence\n%%EOF");
        }
        $this->post($updateUrl, [
            'payload' => json_encode([
                'submit_action' => 'continue',
                'section' => 'project-plan-billing',
                'project_plan' => [
                    'ocular_inspection_status' => 'completed',
                    'ocular_inspection_report_file' => 'pp_ocular_inspection_report_input.pdf',
                    'architectural_approval_status' => 'approved_gateway',
                    'final_architectural_plan_file' => 'pp_final_architectural_plan_input.pdf',
                    'occupancy_permit_number' => 'OP-2026-0042',
                    'occupancy_permit_date' => '2026-11-13',
                    'gateway_acceptance_status' => 'accepted',
                ],
            ]),
            'files' => $uploads,
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('project_plan_completed', false);

        $billFiles = [];
        foreach (['statement', 'voucher'] as $field) {
            $billFiles["pp_soa_{$field}_0"] = UploadedFile::fake()->createWithContent("{$field}.pdf", "%PDF-1.4\n%%EOF");
        }
        $this->post($updateUrl, [
            'payload' => json_encode(['submit_action' => 'progress', 'project_plan' => [
                'retention_percentage' => '20',
                'soas' => [['date' => '2026-12-01', 'amount' => '4000000', 'paid' => '4000000']],
            ]]),
            'files' => $billFiles,
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('project_plan_completed', false);

        $billState = $this->get($draftResponse->json('edit_url'))->viewData('formState')['project_plan']['soas'];
        $final = ['date' => '2026-12-02', 'amount' => '1000000', 'paid' => '1000000', 'is_retention' => true];
        $finalFiles = [];
        foreach (['statement', 'voucher'] as $field) {
            $finalFiles["pp_soa_{$field}_1"] = UploadedFile::fake()->createWithContent("final-{$field}.pdf", "%PDF-1.4\n%%EOF");
        }
        $this->post($updateUrl, [
            'payload' => json_encode(['submit_action' => 'progress', 'project_plan' => ['soas' => [$billState[0], $final]]]),
            'files' => $finalFiles,
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('project_plan_completed', true);
        $savedSoas = $this->get($draftResponse->json('edit_url'))->viewData('formState')['project_plan']['soas'];
        $this->assertTrue($savedSoas[1]['is_retention']);
        $tampered = $savedSoas;
        $tampered[1]['amount'] = '999999';
        $tampered[1]['paid'] = '999999';
        $this->postJson($updateUrl, ['submit_action' => 'progress', 'project_plan' => ['soas' => $tampered]])
            ->assertJsonValidationErrors('project_plan.soas');
        $savedSoas[1]['paid'] = '500000';
        $this->postJson($updateUrl, ['submit_action' => 'progress', 'project_plan' => ['soas' => $savedSoas]])
            ->assertOk()->assertJsonPath('project_plan_completed', false);

        $contractors = DealerApplication::firstOrFail()->site->projectPlan->contractors;
        $winner = $contractors->firstWhere('awarded', true);
        $this->assertNull($winner->award_reason);
        $winner->update(['award_reason' => 'Historical award reason', 'total_contract_cost' => null]);
        $this->postJson($updateUrl, [
            'submit_action' => 'progress',
            'section' => 'project-plan-billing',
        ])->assertJsonValidationErrors('project_plan.soas');
    }

    public function test_save_and_continue_succeeds_for_dealer_info_documents_and_lease_details_and_updates_completion(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $company = $this->createCompany('Gateway South Mobility Holdings Inc.');

        // Step 1: Dealer Information completed (1 of 4 = 25%)
        $step1 = $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.store'), [
                'submit_action' => 'continue',
                'section' => 'dealer-information',
                'company_id' => (string) $company->id,
                'company_name' => $company->legal_name,
                'dealer_name' => 'Gateway Motors Lipa',
                'proposed_location' => 'Km. 72 Pres. Jose P. Laurel Hwy, Lipa City, Batangas',
                'facility_classification' => '3S (Sales, Service, Spare Parts)',
                'facility_type' => 'Main Dealership',
                'facility_hub' => 'Standalone',
                'remarks' => 'Confirm showroom opening schedule.',
            ])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'action' => 'continue',
                'section' => 'dealer-information',
                'status' => 'incomplete',
                'dealer_information_completed' => true,
                'documents_completed' => false,
                'lease_details_completed' => false,
                'project_plan_completed' => false,
                'completed_count' => 1,
                'completion_percent' => 25,
                'next_section' => 'documents',
            ]);

        $updateUrl = $step1->json('update_url');
        $editUrl = $step1->json('edit_url');
        $application = DealerApplication::findOrFail($step1->json('dealer_application_id'));
        $this->fileCompanyDocuments($application, CorporateDocument::SHARED_TYPES + CorporateDocument::BIR_TYPES);
        $completeUrl = route('dnd.dealer-development.complete', $application);
        $completedUrl = route('dnd.dealer-development.completed', $application);
        $this->postJson($completeUrl)->assertUnprocessable();
        $this->get($completedUrl)->assertNotFound();

        // Step 2: Documents milestones completed (2 of 4 = 50%)
        $this->uploadSecretaryCertificate($updateUrl, [
            'submit_action' => 'continue',
            'section' => 'documents',
            'documents' => [
                'business_plan' => [
                    'status' => 'approved',
                    'date' => '2026-11-27',
                    'final_plan_file' => 'Final_Business_Plan.pdf',
                ],
                'notice_of_award' => [
                    'status' => 'received',
                    'award_file' => 'Notice_of_Award.pdf',
                ],
                'secretary_certificate' => [
                    'notarization_status' => 'notarized',
                ],
                'other_documents' => [
                    'dispatched' => 'yes',
                    'dispatched_date' => '2026-11-27',
                ],
                'dealer_agreement' => [
                    'status' => 'executed',
                    'date' => '2026-11-27',
                    'executed_file' => 'Dealer_Agreement_Executed.pdf',
                ],
            ],
        ], 'Secretary_Certificate_Notarized.pdf', withPrerequisites: true, agreement: 'Dealer_Agreement_Executed.pdf')
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'action' => 'continue',
                'section' => 'documents',
                'dealer_information_completed' => true,
                'documents_completed' => true,
                'lease_details_completed' => false,
                'project_plan_completed' => false,
                'completed_count' => 2,
                'completion_percent' => 50,
                'next_section' => 'lease-details',
            ]);

        // Step 3: Lease Details completed (3 of 4 = 75%)
        $this->actingAs($dnd)
            ->postJson($updateUrl, [
                'submit_action' => 'continue',
                'section' => 'lease-details',
                'lease' => [
                    'site_address' => 'Km. 72 Pres. Jose P. Laurel Hwy, Brgy. Marawoy',
                    'lot_area' => '4500',
                    'city' => 'Lipa City',
                    'region' => 'South Luzon',
                    'start_date' => '2025-03-01',
                    'end_date' => '2035-02-28',
                    'monthly_rent' => '450000.00',
                    'annual_escalation' => '5.0',
                ],
                'files' => [
                    'lease_contract_file_input' => UploadedFile::fake()->createWithContent('Lease_Contract_Lipa_2025.pdf', "%PDF-1.4\nLease\n%%EOF"),
                    'tax_declaration_file_input' => UploadedFile::fake()->createWithContent('Tax_Declaration_Lipa_2025.pdf', "%PDF-1.4\nTax\n%%EOF"),
                    'rpt_file_input' => UploadedFile::fake()->createWithContent('RPT_Receipt_2026.pdf', "%PDF-1.4\nRPT\n%%EOF"),
                ],
            ])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'action' => 'continue',
                'section' => 'lease-details',
                'dealer_information_completed' => true,
                'documents_completed' => true,
                'lease_details_completed' => true,
                'project_plan_completed' => false,
                'completed_count' => 3,
                'completion_percent' => 75,
                'next_section' => 'project-plan-billing',
            ]);

        $leaseFile = $application->fresh()->site->lease->leaseContractFile;
        Storage::disk('local')->delete($leaseFile->file_path);
        $this->postJson($updateUrl, ['submit_action' => 'progress', 'section' => 'lease-details'])
            ->assertOk()->assertJsonPath('lease_details_completed', false);
        $this->postJson($updateUrl, [
            'submit_action' => 'progress', 'section' => 'lease-details',
            'files' => ['lease_contract_file_input' => UploadedFile::fake()->createWithContent('replacement.pdf', "%PDF-1.4\nLease\n%%EOF")],
        ])->assertOk()->assertJsonPath('lease_details_completed', true);

        // All four sections are ready, and final confirmation is still pending.
        $projectPlanFiles = $this->bidderUploads(1) + [
            'pp_soa_statement_0' => UploadedFile::fake()->createWithContent('statement.pdf', "%PDF-1.4\n%%EOF"),
            'pp_soa_voucher_0' => UploadedFile::fake()->createWithContent('voucher.pdf', "%PDF-1.4\n%%EOF"),
            'pp_ocular_inspection_report_input' => UploadedFile::fake()->createWithContent('Ocular_Inspection_Lipa.pdf', "%PDF-1.4\n%%EOF"),
            'pp_final_architectural_plan_input' => UploadedFile::fake()->createWithContent('Final_Arch_Lipa.pdf', "%PDF-1.4\n%%EOF"),
            'pp_certificate_of_completion_input' => UploadedFile::fake()->createWithContent('Certificate_of_Completion_Lipa.pdf', "%PDF-1.4\nCertificate\n%%EOF"),
            'pp_building_permit_file_input' => UploadedFile::fake()->createWithContent('BP_2026_0042.pdf', "%PDF-1.4\n%%EOF"),
            'pp_occupancy_permit_file_input' => UploadedFile::fake()->createWithContent('OP_2026_0099.pdf', "%PDF-1.4\n%%EOF"),
        ];
        foreach (['mechanical', 'electrical', 'structural', 'plumbing', 'electronics'] as $key) {
            $projectPlanFiles["pp_discipline_{$key}_file"] = UploadedFile::fake()->createWithContent("$key.pdf", "%PDF-1.4\n$key plan\n%%EOF");
        }
        $this->actingAs($dnd)
            ->post($updateUrl, ['files' => $projectPlanFiles, 'payload' => json_encode([
                'submit_action' => 'continue',
                'section' => 'project-plan-billing',
                'project_plan' => [
                    'project_type' => 'ground_up',
                    'project_status' => 'completed',
                    'start_date' => '2026-01-15',
                    'target_completion_date' => '2026-10-31',
                    'actual_end_date' => '2026-10-28',
                    'punch_list_resolved' => true,
                    'turnover_date' => '2026-10-30',
                    'ocular_inspection_status' => 'completed',
                    'ocular_inspection_report_file' => 'Ocular_Inspection_Lipa.pdf',
                    'architectural_approval_status' => 'approved_gateway',
                    'final_architectural_plan_file' => 'Final_Arch_Lipa.pdf',
                    'contractors' => [
                        [
                            'name' => 'Vanguard BuildCorp',
                            'awarded' => 'yes',
                            'total_contract_cost' => '5000000.00',
                            'proposal_file' => 'Vanguard_Bid.pdf',
                            'inspection_report_file' => 'Vanguard_Inspection.pdf',
                        ],
                    ],
                    'soas' => [['date' => '2026-10-28', 'amount' => '5000000', 'paid' => '5000000']],
                    'building_permit_number' => 'BP-2026-0042',
                    'building_permit_date' => '2026-01-10',
                    'building_permit_file' => 'BP_2026_0042.pdf',
                    'occupancy_permit_number' => 'OP-2026-0099',
                    'occupancy_permit_date' => '2026-11-05',
                    'occupancy_permit_file' => 'OP_2026_0099.pdf',
                    'gateway_acceptance_status' => 'accepted',
                ],
            ])], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'action' => 'continue',
                'section' => 'project-plan-billing',
                'status' => 'incomplete',
                'ready_to_complete' => true,
                'completion_url' => $completeUrl,
                'dealer_information_completed' => true,
                'documents_completed' => true,
                'lease_details_completed' => true,
                'project_plan_completed' => true,
                'completed_count' => 4,
                'completion_percent' => 99,
                'next_section' => null,
            ]);

        $this->actingAs($dnd)
            ->get($editUrl)
            ->assertOk()
            ->assertSee('aria-valuenow="99"', false)
            ->assertSee('Gateway Motors Lipa')
            ->assertSee('Km. 72 Pres. Jose P. Laurel Hwy, Brgy. Marawoy')
            ->assertSee('BP-2026-0042');

        $application->refresh();
        $this->assertSame('incomplete', $application->status);
        $this->assertSame('draft', $application->site->status);
        $siteFileCount = $application->site->files()->count();
        $this->get(route('dnd.dealer-development.index', ['status' => 'incomplete']))
            ->assertOk()->assertSee('Gateway Motors Lipa');
        $this->get(route('dashboard', ['activity' => 'ready_to_complete']))->assertOk()
            ->assertSee('Gateway Motors Lipa')
            ->assertViewHas('workflow', fn (array $data) => $data['counts']['ready_to_complete'] === 1 && $data['counts']['in_progress'] === 0);

        $this->postJson($completeUrl)->assertOk()->assertJsonPath('redirect_url', $completedUrl);
        $this->postJson($completeUrl)->assertOk()->assertJsonPath('redirect_url', $completedUrl);
        $this->assertSame('completed', $application->refresh()->status);
        $this->assertSame('active', $application->site->status);
        $this->assertSame($siteFileCount, $application->site->files()->count());
        $this->get(route('dashboard', ['activity' => 'completed']))->assertOk()
            ->assertSee($completedUrl)
            ->assertViewHas('workflow', fn (array $data) => $data['counts']['ready_to_complete'] === 0 && $data['counts']['completed'] === 1);
        $this->get($completedUrl)->assertOk()->assertSee('Completed')->assertDontSee('Save and Complete');
        $this->get(route('dnd.dealer-development.index', ['status' => 'completed']))
            ->assertOk()->assertSee($completedUrl);

        $this->postJson($updateUrl, [
            'submit_action' => 'continue',
            'section' => 'project-plan-billing',
            'project_plan' => ['certificate_of_completion_file' => ''],
        ])->assertOk()
            ->assertJsonPath('project_plan_completed', false)
            ->assertJsonPath('completion_percent', 75);
    }

    public function test_document_dates_follow_status_transitions_in_manila(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $company = $this->createCompany();
        $identity = $this->identityPayload($company);
        $this->travelTo(Carbon::parse('2026-11-28 01:00:00', 'Asia/Manila'));
        $draft = $this->postJson(route('dnd.dealer-development.store'), $identity + ['submit_action' => 'draft'])->assertOk();
        $appId = $draft->json('dealer_application_id');
        $this->fileCompanyDocuments(DealerApplication::findOrFail($appId), CorporateDocument::SHARED_TYPES + CorporateDocument::BIR_TYPES);
        $url = $draft->json('update_url');
        $base = $identity + ['submit_action' => 'draft', 'section' => 'documents'];
        $first = $this->uploadSecretaryCertificate($url, $base + [
            'documents' => [
                'business_plan' => ['status' => 'approved', 'final_plan_file' => 'Final_Business_Plan.pdf'],
                'notice_of_award' => ['status' => 'received'],
                'secretary_certificate' => ['notarization_status' => 'notarized'],
                'other_documents' => ['dispatched' => 'yes'],
            ],
            'status_changed_at' => [
                'business_plan' => '2026-11-27T15:59:59.000Z',
                'notice_of_award' => '2026-11-27T15:59:59.000Z',
                'secretary_certificate' => '2026-11-27T15:59:59.000Z',
            ],
        ], 'Secretary_Certificate_Notarized.pdf', withPrerequisites: true)->assertOk()
            ->assertJsonPath('document_dates.business_plan', '2026-11-27')
            ->assertJsonPath('document_dates.notice_of_award', '2026-11-27')
            ->assertJsonPath('document_dates.secretary_certificate', '2026-11-27')
            ->assertJsonPath('document_dates.other_documents', '2026-11-28');

        $updateUrl = $first->json('update_url');
        $this->post($updateUrl, [
            'payload' => json_encode($base, JSON_THROW_ON_ERROR),
            'files' => ['da_executed_file_input' => UploadedFile::fake()->createWithContent('Agreement.pdf', "%PDF-1.4\nAgreement\n%%EOF")],
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('document_dates.dealer_agreement', '2026-11-28');
        $this->postJson($updateUrl, $base + ['documents' => [
            'dealer_agreement' => ['status' => 'pending', 'executed_file' => ''],
        ]])->assertOk()->assertJsonPath('document_dates.dealer_agreement', '');

        $this->postJson($updateUrl, $base + ['documents' => [
            'business_plan' => ['status' => 'approved', 'date' => '2000-01-01'],
            'notice_of_award' => ['award_file' => 'Notice_of_Award.pdf'],
            'secretary_certificate' => ['notarization_status' => 'notarized', 'date' => '2000-01-01'],
            'other_documents' => ['dispatched' => 'not_yet'],
            'dealer_agreement' => ['status' => 'pending'],
        ]])->assertOk()
            ->assertJsonPath('document_dates.business_plan', '2026-11-27')
            ->assertJsonPath('document_dates.notice_of_award', '2026-11-27')
            ->assertJsonPath('document_dates.secretary_certificate', '2026-11-27')
            ->assertJsonPath('document_dates.other_documents', '')
            ->assertJsonPath('document_dates.dealer_agreement', '');

        $app = DealerApplication::query()->with('noaFile')->findOrFail($appId);
        $this->assertSame('Notice_of_Award.pdf', $app->noaFile?->original_file_name);
        $this->assertSame('signed_and_notarized', $app->noa_status);

        $this->postJson($updateUrl, $base + ['documents' => [
            'notice_of_award' => ['award_file' => ''],
            'secretary_certificate' => ['notarization_status' => 'pending_notarization'],
        ]])->assertOk()
            ->assertJsonPath('document_dates.notice_of_award', '')
            ->assertJsonPath('document_dates.secretary_certificate', '2026-11-28');
    }

    public function test_confirming_the_final_business_plan_records_the_approval_date(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $saved = $this->postJson(route('dnd.dealer-development.store'), $this->identityPayload($this->createCompany()) + [
            'submit_action' => 'progress', 'section' => 'documents',
            'facility_classification' => '3S (Sales, Service, Spare Parts)',
            'facility_type' => 'Main Dealership',
            'facility_hub' => 'Standalone',
            'documents' => ['business_plan' => ['status' => 'revise']],
        ])->assertOk();
        $this->get($saved->json('edit_url'))->assertOk()
            ->assertSee('id="bp_final_file_input"', false)
            ->assertDontSee('x-show="isBusinessPlanApproved || documents.business_plan.final_plan_file"', false);

        $this->post($saved->json('update_url'), [
            'payload' => json_encode(['submit_action' => 'progress', 'section' => 'documents']),
            'files' => ['bp_final_file_input' => UploadedFile::fake()->create('invalid.txt', 1, 'text/plain')],
        ], ['Accept' => 'application/json'])->assertJsonValidationErrors('files.bp_final_file_input');
        $this->post($saved->json('update_url'), [
            'payload' => json_encode(['submit_action' => 'progress', 'section' => 'documents']),
            'files' => ['bp_final_file_input' => UploadedFile::fake()->create('plan.pptx', 10, 'application/vnd.openxmlformats-officedocument.presentationml.presentation')],
        ], ['Accept' => 'application/json'])->assertJsonValidationErrors('files.bp_final_file_input');
        $this->post($saved->json('update_url'), [
            'payload' => json_encode(['submit_action' => 'progress', 'section' => 'documents']),
            'files' => ['bp_final_file_input' => UploadedFile::fake()->create('plan.pdf', 10241, 'application/pdf')],
        ], ['Accept' => 'application/json'])->assertJsonValidationErrors('files.bp_final_file_input');
        $entry = DealerApplication::findOrFail($saved->json('dealer_application_id'));
        $this->assertSame('revise', $entry->bp_status);

        $this->post($saved->json('update_url'), [
            'payload' => json_encode(['submit_action' => 'continue', 'section' => 'documents']),
            'files' => [
                'bp_final_file_input' => UploadedFile::fake()->create('Final Plan.png', 10, 'image/png'),
            ],
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('document_dates.business_plan', '');
        $this->assertNull($entry->refresh()->bp_status);
        $this->postJson($saved->json('update_url'), ['submit_action' => 'progress', 'section' => 'documents',
            'documents' => ['business_plan' => ['status' => 'approved']],
        ])->assertOk()
            ->assertJsonPath('document_dates.business_plan', now(config('compliance.sla.timezone'))->toDateString());

        $entry->refresh();
        $this->assertSame('approved', $entry->bp_status);
        $this->assertSame('Final Plan.png', $entry->bpFile->original_file_name);
        Storage::disk('local')->assertExists($entry->bpFile->file_path);
    }

    public function test_notice_of_award_and_remaining_documents_unlock_in_sequence(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $company = $this->createCompany();
        $identity = $this->identityPayload($company);
        $url = route('dnd.dealer-development.store');
        $base = $identity + [
            'submit_action' => 'continue',
            'section' => 'documents',
            'facility_classification' => '3S (Sales, Service, Spare Parts)',
            'facility_type' => 'Main Dealership',
            'facility_hub' => 'Standalone',
        ];

        $receipt = $this->post($url, [
            'payload' => json_encode($base),
            'files' => ['bp_final_file_input' => UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\nPlan\n%%EOF")],
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('documents_completed', false);
        $this->get($receipt->json('edit_url'))->assertOk()
            ->assertSee('aria-label="Notice of Award upload" disabled', false)
            ->assertSeeInOrder([
                'id="bp-confirmation-text"',
                'I confirm that the Business Plan for',
                'is final and approved.',
                'id="noa-confirmation-text"',
                'I confirm receipt of the signed Notice of Award for',
            ], false);

        $updateUrl = $receipt->json('update_url');
        $awardUpload = fn (array $documents) => $this->post($updateUrl, [
            'payload' => json_encode($base + ['documents' => $documents]),
            'files' => ['noa_award_file_input' => UploadedFile::fake()->createWithContent('notice.pdf', "%PDF-1.4\nAward\n%%EOF")],
        ], ['Accept' => 'application/json']);
        $awardUpload([])->assertJsonValidationErrors('documents.notice_of_award.award_file');
        $leaseEdit = ['submit_action' => 'progress', 'section' => 'lease-details', 'lease' => ['site_address' => 'Manila']];
        $projectEdit = ['submit_action' => 'progress', 'section' => 'project-plan-billing', 'project_plan' => ['project_type' => 'ground_up']];
        $bypass = $projectEdit;
        $bypass['section'] = 'dealer-information';
        $this->postJson($updateUrl, $leaseEdit)->assertJsonValidationErrors('documents.notice_of_award.award_file');
        $this->postJson($updateUrl, $leaseEdit + [
            'documents' => ['notice_of_award' => ['status' => 'signed_and_notarized', 'award_file' => 'filename-only.pdf']],
        ])->assertJsonValidationErrors('documents.notice_of_award.award_file');
        $this->postJson($updateUrl, $projectEdit)->assertJsonValidationErrors('documents.notice_of_award.award_file');
        $this->postJson($updateUrl, $bypass)->assertJsonValidationErrors('documents.notice_of_award.award_file');
        $awardUpload(['business_plan' => ['status' => 'approved']])->assertOk();
        $this->postJson($updateUrl, $leaseEdit)->assertJsonValidationErrors('documents.notice_of_award.award_file');
        $this->postJson($updateUrl, $projectEdit)->assertJsonValidationErrors('documents.notice_of_award.award_file');
        $this->uploadSecretaryCertificate($updateUrl, $base, 'Locked.pdf')->assertJsonValidationErrors('files.sc_notarized_file_input');
        $this->postJson($updateUrl, $base + ['documents' => ['other_documents' => ['dispatched' => 'yes']]])
            ->assertJsonValidationErrors('documents.other_documents.dispatched');

        $first = $this->uploadSecretaryCertificate($updateUrl, $base + ['documents' => [
            'notice_of_award' => ['status' => 'signed_and_notarized'],
            'secretary_certificate' => ['notarization_status' => 'notarized'],
            'other_documents' => ['dispatched' => 'not_yet'],
        ]], 'Certificate.pdf')->assertOk()->assertJsonPath('documents_completed', false)
            ->assertJsonPath('next_section', 'lease-details');

        $updateUrl = $first->json('update_url');
        $application = DealerApplication::findOrFail($first->json('dealer_application_id'));
        $this->postJson($updateUrl, $leaseEdit)->assertOk();
        $this->postJson($updateUrl, $projectEdit)->assertOk();
        $this->assertNotContains('documents', $first->json('saved_complete_sections'));
        $agreementUpload = fn () => $this->post($updateUrl, [
            'payload' => json_encode(['submit_action' => 'draft', 'section' => 'documents'], JSON_THROW_ON_ERROR),
            'files' => ['da_executed_file_input' => UploadedFile::fake()->createWithContent('Agreement.pdf', "%PDF-1.4\nAgreement\n%%EOF")],
        ], ['Accept' => 'application/json']);

        $this->fileCompanyDocuments($application, CorporateDocument::SHARED_TYPES);
        $this->postJson($updateUrl, ['submit_action' => 'continue', 'section' => 'documents', 'documents' => [
            'business_plan' => ['status' => 'approved'],
            'notice_of_award' => ['status' => 'signed_and_notarized'],
        ]])->assertOk()->assertJsonPath('documents_completed', false);

        $documentsStep = fn () => collect($this->get($first->json('edit_url'))->assertOk()->viewData('steps'))
            ->firstWhere('id', 'documents')['status'];
        $this->assertNotSame('completed', $documentsStep());
        $this->get($first->json('edit_url'))->assertOk()
            ->assertSee('x-show="!isDealerAgreementUnlocked"', false)->assertSee('Complete the documents above and confirm submission to the distributor.');
        $agreementUpload()->assertJsonValidationErrors('files.da_executed_file_input');
        $this->assertNull($application->refresh()->da_file_id);
        $this->fileCompanyDocuments($application, CorporateDocument::BIR_TYPES);
        $this->assertNotSame('completed', $documentsStep());
        $this->postJson($updateUrl, $base + ['documents' => [
            'other_documents' => ['dispatched' => 'yes'],
        ]])->assertOk();
        $agreementUpload()->assertOk()->assertJsonPath('documents_completed', true);
        $agreementId = $application->refresh()->da_file_id;
        $this->assertSame('completed', $documentsStep());
        $this->postJson($updateUrl, ['submit_action' => 'draft', 'section' => 'documents'])
            ->assertOk()->assertJsonPath('documents_completed', true);

        $notDispatched = $this->postJson($updateUrl, ['submit_action' => 'progress', 'section' => 'documents', 'documents' => [
            'other_documents' => ['dispatched' => 'not_yet'],
        ]])->assertOk()->assertJsonPath('documents_completed', false);
        $this->assertNotContains('documents', $notDispatched->json('saved_complete_sections'));
        $agreementUpload()->assertJsonValidationErrors('files.da_executed_file_input');
        $this->assertSame($agreementId, $application->refresh()->da_file_id);
        $this->get(route('dnd.dealer-development.files.download', $agreementId))->assertOk();
        $this->get($first->json('edit_url'))->assertOk()->assertViewHas('savedCompleteSections',
            fn (array $sections) => ! in_array('documents', $sections, true));

        $dispatched = $this->postJson($updateUrl, ['submit_action' => 'progress', 'section' => 'documents', 'documents' => [
            'other_documents' => ['dispatched' => 'yes'],
        ]])->assertOk()->assertJsonPath('documents_completed', true);
        $this->assertContains('documents', $dispatched->json('saved_complete_sections'));

        Storage::disk('local')->delete($application->fresh()->noaFile->file_path);
        $this->postJson($updateUrl, $projectEdit)->assertJsonValidationErrors('documents.notice_of_award.award_file');
        $this->postJson($updateUrl, ['submit_action' => 'continue', 'section' => 'documents', 'documents' => [
            'notice_of_award' => ['award_file' => ''],
        ]])->assertOk()->assertJsonPath('documents_completed', false);
        $this->postJson($updateUrl, $leaseEdit)->assertJsonValidationErrors('documents.notice_of_award.award_file');
        $this->assertSame('Manila', $application->fresh()->site->lease->site_address);
    }

    public function test_secretary_certificate_signed_and_notarized_requires_notarized_file(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $company = $this->createCompany();
        $identity = $this->identityPayload($company);
        $url = route('dnd.dealer-development.store');
        $base = $identity + ['submit_action' => 'draft', 'section' => 'documents'];

        $this->postJson($url, $base + ['documents' => [
            'secretary_certificate' => [
                'notarization_status' => 'notarized',
                'notarized_file' => '',
            ],
        ]])->assertJsonValidationErrors('documents.secretary_certificate.notarized_file');

        $this->postJson($url, $base + ['documents' => [
            'secretary_certificate' => [
                'notarization_status' => 'notarized',
                'notarized_file' => 'Signed_SecCert.pdf',
            ],
        ]])->assertJsonValidationErrors('documents.secretary_certificate.notarized_file');

        $this->postJson($url, $base + ['documents' => [
            'secretary_certificate' => ['notarization_status' => 'draft_generated'],
        ]])->assertJsonValidationErrors('documents.secretary_certificate.notarization_status');

        $this->post($url, [
            'payload' => json_encode($base, JSON_THROW_ON_ERROR),
            'files' => [
                'sc_notarized_file_input' => UploadedFile::fake()->create('Certificate.docx', 50, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
            ],
        ], ['Accept' => 'application/json'])->assertJsonValidationErrors('files.sc_notarized_file_input');
    }

    public function test_uploading_secretary_certificate_selects_signed_status_and_saves_with_the_file(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $this->travelTo(Carbon::parse('2026-12-01 09:00:00', 'Asia/Manila'));
        $base = ['submit_action' => 'draft', 'section' => 'documents'];

        $upload = $this->uploadSecretaryCertificate(
            route('dnd.dealer-development.store'),
            $this->identityPayload($this->createCompany()) + $base,
            'Signed_SecCert.pdf',
            withPrerequisites: true,
        )->assertOk()->assertJsonPath('document_dates.secretary_certificate', '2026-12-01');

        $app = DealerApplication::query()->with('secCertFile')->findOrFail($upload->json('dealer_application_id'));
        $this->assertSame('notarized', $app->sec_cert_status);
        Storage::disk('local')->assertExists($app->secCertFile->file_path);
        $this->get($upload->json('files.sc_notarized_file_input.url'))->assertOk();

        $page = $this->get($upload->json('edit_url'))->assertOk();
        $this->assertSame('notarized', $page->viewData('formState')['documents']['secretary_certificate']['notarization_status']);

        $this->uploadSecretaryCertificate($upload->json('update_url'), $base + ['documents' => [
            'secretary_certificate' => ['notarization_status' => 'pending_notarization'],
        ]], 'Pending_SecCert.pdf')->assertOk();
        $this->assertSame('pending_notarization', $app->refresh()->sec_cert_status);
        $this->assertSame('Pending_SecCert.pdf', $app->secCertFile?->original_file_name);

        $this->postJson($upload->json('update_url'), $base + ['documents' => [
            'secretary_certificate' => ['notarization_status' => 'pending_notarization', 'notarized_file' => ''],
        ]])->assertOk()->assertJsonPath('document_dates.secretary_certificate', '');
        $app->refresh();
        $this->assertSame('pending_notarization', $app->sec_cert_status);
        $this->assertNull($app->sec_cert_file_id);
        $this->assertNull($app->sec_cert_date);
    }

    public function test_reused_secretary_certificate_keeps_its_file_under_signed_status(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $company = $this->createCompany();
        $identity = $this->identityPayload($company);
        $this->actingAs($dnd);

        $response = $this->uploadSecretaryCertificate(route('dnd.dealer-development.store'), $identity + [
            'submit_action' => 'draft',
            'section' => 'documents',
        ], 'Existing_Certificate.pdf', withPrerequisites: true)->assertOk();

        $app = DealerApplication::query()->with('secCertFile')->findOrFail($response->json('dealer_application_id'));
        $app->update([
            'sec_cert_status' => 'reused',
            'sec_cert_date' => '2026-11-27',
            'sec_cert_signatory' => 'Historical Signatory',
            'sec_cert_reused' => true,
        ]);

        $this->postJson($response->json('update_url'), [
            'submit_action' => 'draft',
            'section' => 'documents',
        ])->assertOk()
            ->assertJsonPath('document_dates.secretary_certificate', '2026-11-27');
        $app->refresh();
        $this->assertSame('notarized', $app->sec_cert_status);
        $this->assertSame('Existing_Certificate.pdf', $app->secCertFile?->original_file_name);
        $this->assertSame('Historical Signatory', $app->sec_cert_signatory);
        $this->assertTrue($app->sec_cert_reused);
    }

    public function test_previously_generated_secretary_certificate_opens_as_pending(): void
    {
        $this->actingAs(User::factory()->dnd()->create());
        $draft = $this->postJson(route('dnd.dealer-development.store'), $this->identityPayload($this->createCompany()) + [
            'submit_action' => 'draft',
            'section' => 'documents',
        ])->assertOk();
        $app = DealerApplication::findOrFail($draft->json('dealer_application_id'));
        $app->update(['sec_cert_status' => 'draft_generated', 'sec_cert_signatory' => 'Historical Signatory']);

        $page = $this->get($draft->json('edit_url'))->assertOk();
        $certificate = $page->viewData('formState')['documents']['secretary_certificate'];
        $this->assertSame('pending_notarization', $certificate['notarization_status']);
        $this->assertArrayNotHasKey('signatory_name', $certificate);
    }

    public function test_company_removal_is_admin_only_and_preserves_used_companies(): void
    {
        $used = $this->createCompany();
        $free = $this->createCompany('Unused Company');
        $url = route('dnd.dealer-development.companies.remove');
        $this->actingAs(User::factory()->dnd()->create())->postJson(route('dnd.dealer-development.store'),
            $this->identityPayload($used) + ['submit_action' => 'progress'])->assertOk();
        $this->deleteJson($url, ['ids' => [$used->id, $free->id]])->assertUnprocessable();
        $this->assertTrue($used->refresh()->is_active);
        $this->assertTrue($free->refresh()->is_active);
        $this->deleteJson($url, ['ids' => [$free->id]])->assertOk();
        $this->assertFalse($free->refresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'company_deactivated']);
    }

    public function test_system_admin_can_edit_the_selected_company_from_dealer_information(): void
    {
        $company = $this->createCompany();
        $other = $this->createCompany('Another Company');
        $dnd = User::factory()->dnd()->create();
        $saved = $this->actingAs($dnd)->postJson(route('dnd.dealer-development.store'),
            $this->identityPayload($company) + ['submit_action' => 'progress'])->assertOk();
        $url = route('dnd.dealer-development.companies.update', $company);
        $changes = ['name' => 'Updated Legal Company', 'address' => '10 Main Street, Makati City'];

        $this->get($saved->json('edit_url'))->assertOk()->assertSee('aria-controls="editCompanyDialog"', false);
        $this->putJson($url, $changes)->assertOk();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get($saved->json('edit_url'))->assertOk()
            ->assertSee('Manage')->assertSee('aria-controls="editCompanyDialog"', false);
        $this->putJson($url, ['name' => strtolower($other->legal_name), 'address' => $changes['address']])->assertJsonValidationErrors('name');
        $this->putJson($url, ['name' => $changes['name'], 'address' => ''])->assertJsonValidationErrors('address');
        $this->putJson($url, $changes)->assertOk()
            ->assertJsonPath('company.id', (string) $company->id)
            ->assertJsonPath('company.name', $changes['name'])
            ->assertJsonPath('company.address', $changes['address']);

        $this->assertDatabaseHas('companies', [
            'id' => $company->id, 'legal_name' => $changes['name'], 'legal_address' => $changes['address'],
            'document_acronym' => $company->document_acronym,
        ]);
        $this->assertSame($company->id, DealerApplication::sole()->site->company_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'company_updated', 'user_id' => $dnd->id, 'subject_id' => $company->id]);
        $this->get($saved->json('edit_url'))->assertOk()->assertSee($changes['name'])->assertSee($changes['address']);
    }

    public function test_add_new_company_validates_and_persists_to_session(): void
    {
        $dnd = User::factory()->dnd()->create();

        $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.companies.store'), [
                'name' => '',
                'address' => '',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'address']);

        $this->postJson(route('dnd.dealer-development.companies.store'), [
            'name' => 'Gateway Iloilo Motors Corp.',
            'address' => '   ',
        ])->assertUnprocessable()->assertJsonValidationErrors(['address']);

        $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.companies.store'), [
                'name' => 'Gateway Iloilo Motors Corp.',
                'address' => 'Diversion Road, Mandurriao, Iloilo City',
            ])
            ->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('company.name', 'Gateway Iloilo Motors Corp.')
            ->assertJsonPath('company.address', 'Diversion Road, Mandurriao, Iloilo City');

        // Duplicate name rejected
        $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.companies.store'), [
                'name' => 'gateway iloilo motors corp.',
                'address' => 'Another Address',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function test_company_roster_seeder_fills_missing_addresses_without_overwriting_existing_addresses(): void
    {
        $fairview = Company::create(['legal_name' => 'Gateway Fairview Motors Corp.', 'document_acronym' => 'GFMC', 'legal_address' => 'Existing address']);
        $cebu = Company::create(['legal_name' => 'Gateway Motors (Cebu) Inc.', 'document_acronym' => 'GMCI', 'legal_address' => '']);

        $this->seed(CompanyDocumentRosterSeeder::class);

        $this->assertSame('Existing address', $fairview->fresh()->legal_address);
        $this->assertSame('North Reclamation Area, Subangdaku, Mandaue City, Cebu', $cebu->fresh()->legal_address);
        $this->assertSame(0, Company::whereIn('document_acronym', ['GFMC', 'GMCI', 'MGGMC', 'MGGSC', 'AUTOWELT'])->where('legal_address', '')->count());
    }

    public function test_guest_is_redirected_from_dealer_development_main_page(): void
    {
        $this->get(route('dnd.dealer-development.index'))
            ->assertRedirect(route('login'));
    }

    public function test_dnd_user_can_view_dealer_development_main_page_with_filters_and_table(): void
    {
        $dnd = User::factory()->dnd()->create();

        $response = $this->actingAs($dnd)
            ->get(route('dnd.dealer-development.index'))
            ->assertOk()
            ->assertSee('<h1 class="gateway-topbar-title">Dealer Development</h1>', false)
            ->assertDontSee('aria-label="Breadcrumb"', false)
            ->assertDontSee('Monitor existing dealer development records, track section progress, and initiate new dealership entries.')
            ->assertSeeInOrder(['Showing 0 of 0 entries', 'Create New Dealer', 'No dealer development records yet.'])
            ->assertSee('href="'.route('dnd.dealer-development.create').'"', false)
            ->assertSeeInOrder(['Search Dealers', 'Company', 'Submit Documents', 'Receive Documents', 'Progress', 'Last Updated', 'Apply', 'Reset'])
            ->assertDontSee('Gateway MG Otis Manila')
            ->assertSee('Select Create New Dealer to start your first entry.')
            ->assertDontSee('No dealer development records match your current filters.');
        $this->assertSame(1, substr_count($response->getContent(), '<span>Create New Dealer</span>'));

        $this->get(route('dnd.dealer-development.index', ['search' => 'Manila']))
            ->assertOk()
            ->assertSee('No dealer development records match your current filters.')
            ->assertDontSee('No dealer development records yet.');
    }

    public function test_dealer_development_main_page_filters_by_search_company_stage_and_status(): void
    {
        $dnd = User::factory()->dnd()->create();

        $this->actingAs($dnd);
        foreach (['Gateway Nissan Mandaue Flagship', 'Gateway Geely San Fernando'] as $index => $dealer) {
            $company = $this->createCompany($index ? 'Gateway North Luzon Automotive Corp.' : 'Gateway Cebu');
            $this->postJson(route('dnd.dealer-development.store'), $this->identityPayload($company, $dealer) + [
                'section' => 'dealer-information', 'submit_action' => 'continue',
                'proposed_location' => 'Showroom', 'facility_classification' => '3S (Sales, Service, Spare Parts)',
                'facility_type' => 'Main Dealership',
                'facility_hub' => 'Standalone',
                'remarks' => 'Confirm showroom opening schedule.',
            ])->assertOk();
        }

        $this->get(route('dnd.dealer-development.index'))
            ->assertOk()
            ->assertSee('Showing 2 of 2 entries');

        $this->get(route('dnd.dealer-development.index', [
            'search' => 'mandaue',
            'status' => 'incomplete',
        ]))
            ->assertOk()
            ->assertSee('Gateway Nissan Mandaue Flagship')
            ->assertDontSee('Gateway Geely San Fernando')
            ->assertSeeInOrder(['data-label="Dealer Development Progress"', 'Dealer Information', 'Completed', 'Dealer Documents', 'Not Started', 'Lease Documents', 'Not Started', 'Project Plan', 'Not Started'], false)
            ->assertDontSee('<th scope="col">Current Stage</th>', false)
            ->assertDontSee('<th scope="col">Status</th>', false)
            ->assertDontSee('data-label="Status"', false)
            ->assertDontSee('data-label="Actions"', false)
            ->assertDontSee('dd-table-count-pill', false)
            ->assertDontSee('aria-label="Active filters"', false)
            ->assertSeeInOrder(['class="ui-table-toolbar"', 'Showing 1 of 2 entries', 'Create New Dealer', 'class="ui-table-wrap"'], false)
            ->assertSee('mandaue')
            ->assertSee('Completed');

        $this->actingAs($dnd)
            ->get(route('dnd.dealer-development.index', [
                'company' => 'Gateway North Luzon Automotive Corp.',
                'stage' => 'documents',
            ]))
            ->assertOk()
            ->assertSee('Gateway Geely San Fernando')
            ->assertDontSee('Gateway Nissan Mandaue Flagship');

        $this->actingAs($dnd)
            ->get(route('dnd.dealer-development.index', [
                'search' => 'non-existent-dealer-xyz',
            ]))
            ->assertOk()
            ->assertSee('No dealer development records match your current filters.')
            ->assertSee('Try adjusting your search or filter criteria, or start a new dealer development entry.')
            ->assertSee('Reset Filters');
    }

    public function test_saved_dealer_and_subsequent_edits_appear_in_the_permits_frontend(): void
    {
        $dnd = User::factory()->dnd()->create();
        $company = $this->createCompany('Gateway North Luzon Automotive Corp.');

        $saved = $this->actingAs($dnd)
            ->postJson(route('dnd.dealer-development.store'), [
                'submit_action' => 'continue',
                'section' => 'dealer-information',
                'company_id' => (string) $company->id,
                'company_name' => $company->legal_name,
                'dealer_name' => 'Gateway Kia Clark Pampanga',
                'facility_classification' => '3S (Sales, Service, Spare Parts)',
                'facility_type' => 'Main Dealership',
                'facility_hub' => 'Standalone',
                'remarks' => 'Strategic North Luzon hub.',
            ])
            ->assertOk();

        $this->actingAs($dnd)
            ->get(route('dnd.dealer-development.index'))
            ->assertOk()
            ->assertSee('Gateway Kia Clark Pampanga')
            ->assertSee('Gateway North Luzon Automotive Corp.')
            ->assertDontSee('Clark Freeport Zone, Pampanga')
            ->assertSee($saved->json('edit_url'));

        $site = DealerApplication::sole()->site;
        $permits = User::factory()->permitsLicenses()->create();
        $this->actingAs($permits)->get(route('permits-licenses.sites.show', $site))->assertNotFound();

        Storage::fake('local');
        $this->actingAs($dnd)->post($saved->json('update_url'), [
            'payload' => json_encode([
                'submit_action' => 'progress',
                'section' => 'documents',
                'documents' => [
                    'business_plan' => ['status' => 'approved', 'final_plan_file' => 'plan.pdf'],
                    'notice_of_award' => ['status' => 'signed_and_notarized', 'award_file' => 'award.pdf'],
                ],
            ]),
            'files' => [
                'bp_final_file_input' => UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\nplan\n%%EOF"),
                'noa_award_file_input' => UploadedFile::fake()->createWithContent('award.pdf', "%PDF-1.4\naward\n%%EOF"),
            ],
        ], ['Accept' => 'application/json'])->assertOk();
        $this->actingAs($dnd)->postJson($saved->json('update_url'), [
            'submit_action' => 'progress',
            'section' => 'lease-details',
            'lease' => ['site_address' => 'Clark Freeport Zone, Pampanga'],
        ])->assertOk();

        $this->actingAs($permits)
            ->get(route('permits-licenses.dealer-compliance.index'))->assertOk()
            ->assertViewIs('permits-licenses.prototype.dealer-compliance.index')
            ->assertSee($site->dealerApplication->reference_code)
            ->assertSee($site->operating_name)->assertSee($site->company->legal_name)
            ->assertSee(route('permits-licenses.sites.show', $site));
        $this->get(route('permits-licenses.sites.show', $site))->assertOk()
            ->assertViewHas('site', fn ($site) => $site->lease_reference_address === 'Clark Freeport Zone, Pampanga')
            ->assertViewHas('activeTab', 'supporting-documents');
        $this->get(route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'supporting-documents']))->assertOk()
            ->assertSee('DND documents');

        $this->actingAs($dnd)->postJson($saved->json('update_url'), [
            'submit_action' => 'draft',
            'section' => 'dealer-information',
        ] + $this->identityPayload($company, 'Renamed Clark Dealer'))->assertOk();
        $this->actingAs($permits)->get(route('permits-licenses.dealer-compliance.index'))
            ->assertOk()->assertSee('Renamed Clark Dealer')->assertDontSee('Gateway Kia Clark Pampanga')
            ->assertViewHas('rows', fn ($rows) => $rows->count() === 1 && $rows->first()['site']->is($site));
    }

    public function test_multipart_file_upload_persists_to_storage_and_downloads_on_edit(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $company = $this->createCompany('Gateway Storage Corp.');

        $payload = json_encode([
            'submit_action' => 'continue',
            'section' => 'documents',
            'company_id' => (string) $company->id,
            'company_name' => $company->legal_name,
            'dealer_name' => 'Gateway Clark Showroom',
            'proposed_location' => 'Clark, Pampanga',
            'facility_classification' => '3S (Sales, Service, Spare Parts)',
            'facility_type' => 'Main Dealership',
            'facility_hub' => 'Standalone',
            'documents' => [
                'business_plan' => [
                    'status' => 'approved',
                    'final_plan_file' => 'business_plan.pdf',
                ],
                'notice_of_award' => [
                    'status' => 'signed_and_notarized',
                    'award_file' => 'notice_of_award.pdf',
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $response = $this->actingAs($dnd)
            ->post(route('dnd.dealer-development.store'), [
                'payload' => $payload,
                'files' => [
                    'bp_final_file_input' => UploadedFile::fake()->create('business_plan.pdf', 120, 'application/pdf'),
                    'noa_award_file_input' => UploadedFile::fake()->create('notice_of_award.pdf', 90, 'application/pdf'),
                ],
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $file = $response->json('files.noa_award_file_input');
        $savedAward = DealerApplication::findOrFail($response->json('dealer_application_id'))->noaFile;
        $this->assertNotEmpty($file['url']);
        $this->assertNotEmpty($file['downloadUrl']);
        $this->assertSame($savedAward->created_at->toDateString(), $file['uploaded_at']);

        $this->actingAs($dnd)
            ->get($file['url'])
            ->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename=notice_of_award.pdf');

        $this->get($file['downloadUrl'])
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=notice_of_award.pdf');
    }

    public function test_lifecycle_links_every_section_and_lists_company_files_individually(): void
    {
        $page = $this->actingAs(User::factory()->dnd()->create())
            ->get(route('dnd.dealer-development.create'))->assertOk();
        foreach (['dealer-information', 'documents', 'lease-details', 'project-plan-billing'] as $section) {
            $page->assertSee('data-lifecycle-step="'.$section.'"', false)
                ->assertSee('id="section-'.$section.'"', false);
        }
        $page->assertSee('<h1 class="gateway-topbar-title dd-entry-title">Dealer Development</h1>', false)
            ->assertSee('Create Dealer')
            ->assertSee('Track this dealer from proposal to turnover.')
            ->assertDontSee('data-lifecycle-step="corporate-documents"', false)
            ->assertSee('id="section-corporate-documents"', false)
            ->assertSee('doc in corporateDocumentsList', false)
            ->assertSee('openCorporateDocPreview(doc)', false);
    }

    public function test_creating_dealer_rejects_duplicate_dealer_name(): void
    {
        $dnd = User::factory()->dnd()->create();
        $company = Company::create([
            'legal_name' => 'Gateway Motors Corp.',
            'legal_address' => 'Manila',
            'is_active' => true,
        ]);

        $first = $this->actingAs($dnd)->postJson(route('dnd.dealer-development.store'), [
            'submit_action' => 'draft',
            'section' => 'dealer-information',
            'company_id' => (string) $company->id,
            'company_name' => $company->legal_name,
            'dealer_name' => 'Gateway Cebu North',
        ])->assertOk();

        // Creating another dealer with the same name (case-insensitive) is rejected
        $this->actingAs($dnd)->postJson(route('dnd.dealer-development.store'), [
            'submit_action' => 'draft',
            'section' => 'dealer-information',
            'company_id' => (string) $company->id,
            'company_name' => $company->legal_name,
            'dealer_name' => '  gateway cebu north  ',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['dealer_name']);

        // Updating the same dealer with its own name is still allowed
        $this->actingAs($dnd)->postJson($first->json('update_url'), [
            'submit_action' => 'draft',
            'section' => 'dealer-information',
            'company_id' => (string) $company->id,
            'company_name' => $company->legal_name,
            'dealer_name' => 'Gateway Cebu North',
        ])->assertOk();
    }
}
