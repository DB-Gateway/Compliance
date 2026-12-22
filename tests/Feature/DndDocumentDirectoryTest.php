<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\DndDocumentFolder;
use App\Models\DndStorageItem;
use App\Models\Site;
use App\Models\SiteLease;
use App\Models\User;
use App\Notifications\BusinessPermitFilesReceived;
use App\Services\Dnd\DocumentDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DndDocumentDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_year_storage_has_header_actions_and_keeps_nested_items_in_the_selected_year(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $company = Company::create(['legal_name' => 'Central', 'legal_address' => 'Manila']);
        $dealer = $this->dealer($company, 3);
        $root = route('dnd.documents.index', [$company, $dealer]);
        $year = $this->get($root)->assertOk()->assertSeeInOrder(['directory-create-menu', 'View options', 'Sort items', 'pl-fm-body', 'id="dnd-directory-item-menu"'], false)
            ->viewData('folders')->first()['name'];
        $url = route('dnd.documents.index', [$company, $dealer, $year]);
        $store = route('dnd.storage.store', [$company, $dealer]);
        $this->get($url)->assertOk()->assertSeeInOrder(['directory-create-menu', 'View options', 'Sort items', 'pl-fm-body', 'id="dnd-directory-item-menu"'], false)
            ->assertSee('@contextmenu.window="openContextMenu($event)"', false);
        $this->post($store, ['year' => '1900', 'kind' => 'folder', 'title' => 'Invalid'])->assertNotFound();
        $this->post($store, ['year' => $year, 'kind' => 'folder', 'title' => 'Year notes'])->assertRedirect($url);
        $parent = DndStorageItem::sole();
        $nested = $url.'?storage='.$parent->id;
        $this->post($store, ['year' => $year, 'storage' => $parent->id, 'kind' => 'upload', 'title' => 'Site note',
            'attachment' => UploadedFile::fake()->create('note.pdf', 5, 'application/pdf')])->assertRedirect($nested);
        $this->get($root)->assertDontSee('Year notes');
        $this->get($url)->assertOk()->assertSee($nested)->assertDontSee('note.pdf');
        $this->get($nested)->assertOk()->assertSee('note.pdf')->assertDontSee('id="dnd-documents-lease"', false);
        $this->get($root.'?storage='.$parent->id)->assertNotFound();
    }

    public function test_storage_actions_protect_nonempty_folders_and_only_delete_confirmed_files(): void
    {
        $this->withoutVite();
        $disk = Storage::fake('local');
        $user = User::factory()->dnd()->create();
        $this->actingAs($user)->post(route('dnd.storage.store'), ['kind' => 'folder', 'title' => 'Plans']);
        $folder = DndStorageItem::sole();
        $this->post(route('dnd.storage.store'), ['kind' => 'upload', 'title' => 'Draft', 'storage' => $folder->id,
            'attachment' => UploadedFile::fake()->create('source.pdf', 8, 'application/pdf')]);
        $file = DndStorageItem::where('kind', 'upload')->sole();
        $this->get(route('dnd.documents.index', ['storage' => $folder->id]))->assertOk()
            ->assertSee('Rename')->assertSee('Delete')->assertSee('Properties')->assertSee('@dblclick', false);
        $rename = route('dnd.storage.rename', $file);
        $delete = route('dnd.storage.destroy', $file);
        $this->actingAs(User::factory()->bir()->create())->patch($rename, ['title' => 'Other'])->assertForbidden();
        $this->delete($delete, ['confirm' => 1])->assertForbidden();
        $this->actingAs($user)->patch($rename, ['title' => 'Final'])->assertRedirect();
        $this->assertSame('Final', $file->fresh()->title);
        $this->assertSame('source.pdf', $file->fresh()->filename);
        $replace = route('dnd.storage.replace', $file);
        $replacement = ['confirm' => 1, 'revision' => hash('sha256', $file->path),
            'attachment' => UploadedFile::fake()->create('revised.pdf', 8, 'application/pdf')];
        $this->patch($replace, $replacement)->assertRedirect();
        $disk->assertMissing($file->path);
        $this->patch($replace, $replacement)->assertSessionHasErrors('attachment');
        $file->refresh();
        $this->assertSame('Final', $file->title);
        $this->assertSame('revised.pdf', $file->filename);
        $this->post(route('dnd.storage.store'), ['kind' => 'folder', 'title' => 'Other', 'storage' => $folder->id]);
        $this->patch($rename, ['title' => 'other'])->assertSessionHasErrors('title');
        $this->delete(route('dnd.storage.destroy', $folder), ['confirm' => 1])->assertSessionHasErrors('folder');
        $this->delete($delete)->assertSessionHasErrors('confirm');
        $this->actingAs(User::factory()->dnd()->create());
        $this->delete($delete, ['confirm' => 1, 'revision' => $replacement['revision']])->assertSessionHasErrors('revision');
        $this->delete($delete, ['confirm' => 1])->assertSessionHasErrors('revision');
        $disk->assertExists($file->path);
        $this->delete($delete, ['confirm' => 1, 'revision' => $file->properties()['revision']])->assertRedirect();
        $disk->assertMissing($file->path);
        $this->get(route('dnd.storage.file', $file))->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['action' => 'dnd_storage_deleted', 'subject_id' => $file->id]);
    }

    public function test_custom_storage_is_nested_private_and_independent_of_workflow_files(): void
    {
        $this->withoutVite();
        $disk = Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $company = Company::create(['legal_name' => 'Metro', 'legal_address' => 'Manila']);
        $dealer = $this->dealer($company, 1);
        $other = $this->dealer($company, 2);
        $location = [$company, $dealer];
        $create = route('dnd.storage.store', $location);
        $this->get(route('dnd.documents.index', $location))->assertOk()
            ->assertSeeTextInOrder(['Folder', 'File'])
            ->assertDontSee('Site visit report')->assertDontSee('Memo')->assertDontSee('Custom document');
        $folder = ['kind' => 'folder', 'title' => 'Field notes'];
        $this->post($create, $folder)->assertRedirect();
        $this->post($create, $folder)->assertSessionHasErrors('title');
        $parent = DndStorageItem::sole();
        $inside = route('dnd.documents.index', [...$location, 'storage' => $parent->id]);
        $this->post($create, ['kind' => 'visit', 'title' => 'Report', 'body' => 'Notes'])->assertSessionHasErrors('kind');
        $payload = ['kind' => 'upload', 'title' => 'April inspection', 'storage' => $parent->id,
            'attachment' => UploadedFile::fake()->create('April inspection.pdf', 8, 'application/pdf')];
        $this->post(route('dnd.storage.store', [$company, $other]), $payload)->assertNotFound();
        $this->post($create, $payload)->assertRedirect($inside);
        $this->get($inside)->assertOk()->assertSee('April inspection.pdf')
            ->assertSee('data-toast-variant="success"', false)->assertSee('Document saved.')
            ->assertDontSee('ui-alert-success')->assertDontSee('>DND storage</h3>', false)
            ->assertDontSee('>DND storage</h2>', false);
        $this->post($create, ['kind' => 'folder', 'title' => 'Follow-up', 'storage' => $parent->id])->assertRedirect($inside);
        $child = DndStorageItem::where('title', 'Follow-up')->sole();
        $this->get(route('dnd.documents.index', [...$location, 'storage' => $child->id]))
            ->assertOk()->assertSee($inside)->assertSee('This folder is empty.')->assertDontSee('April inspection.pdf');
        $this->get($inside.'&search=absent')->assertDontSee('April inspection.pdf');
        $this->get(route('dnd.documents.index', [$company, $other]))->assertDontSee('Field notes');
        $item = DndStorageItem::where('kind', 'upload')->sole();
        $disk->assertExists($item->path);
        $file = route('dnd.storage.file', $item);
        $this->get($file)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get($file.'?download=1')->assertDownload('April inspection.pdf');
        $this->assertDatabaseCount('site_files', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'dnd_storage_created', 'subject_id' => $item->id]);
        $this->actingAs(User::factory()->bir()->create())->get($file)->assertForbidden();
        $this->post($create, $folder)->assertForbidden();
    }

    public function test_directory_root_upload_is_validated_and_creates_no_company(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $create = route('dnd.storage.store');
        $data = ['kind' => 'upload'];
        $this->post($create, $data + ['attachment' => UploadedFile::fake()->create('bad.exe')])->assertSessionHasErrors('attachment');
        $this->post($create, $data + ['attachment' => UploadedFile::fake()->create('brief.pdf', 8, 'application/pdf')])->assertRedirect();
        $companyView = route('dnd.documents.index', ['group' => 'company']);
        $this->get($companyView)->assertOk()->assertSee('brief.pdf')
            ->assertSeeInOrder(['id="storage-attachment-title"', 'Upload file', 'Drop or choose a file'], false)
            ->assertDontSee('dd-document-upload-action')->assertDontSee('Document title');
        $this->assertDatabaseHas('dnd_storage_items', ['title' => 'brief.pdf', 'filename' => 'brief.pdf']);
        $this->post($create, $data + ['attachment' => UploadedFile::fake()->create('brief.pdf', 8, 'application/pdf')])
            ->assertSessionHasErrors('attachment');
        $this->assertDatabaseCount('companies', 0);
    }

    public function test_directory_create_requires_an_address_and_registers_a_company(): void
    {
        $this->withoutVite();
        $company = Company::create(['legal_name' => 'Original Motors', 'legal_address' => 'Manila']);
        $this->actingAs(User::factory()->dnd()->create());
        $folder = DndDocumentFolder::create(['name' => 'Reference Material']);
        DndDocumentFolder::create(['company_id' => $company->id, 'name' => 'Motors Archive']);
        $this->get(route('dnd.documents.index', ['custom_folder' => $folder->id]))
            ->assertOk()->assertSee('Reference Material')->assertSee('This folder is empty.');
        $directory = route('dnd.documents.index', ['group' => 'company']);
        $create = route('dnd.documents.companies.store');
        $this->get($directory)->assertOk()->assertSee('Create Company')->assertSee('Motors Archive')
            ->assertDontSee('Rename Motors Archive')->assertDontSee('Create New Folder');
        $this->from($directory)->post($create, ['name' => 'New Motors'])
            ->assertRedirect($directory)->assertSessionHasErrors('address');
        $this->assertDatabaseMissing('companies', ['legal_name' => 'New Motors']);
        $this->from($directory)->post($create, ['name' => 'original motors', 'address' => 'Manila'])
            ->assertRedirect($directory)->assertSessionHasErrors('name');
        $this->post($create, ['name' => 'New Motors', 'address' => 'Quezon City'])->assertRedirect($directory);
        $newCompany = Company::where('legal_name', 'New Motors')->sole();
        $this->assertSame('Quezon City', $newCompany->legal_address);
        $this->get($directory)->assertOk()->assertSee('New Motors');
        $this->assertDatabaseHas('audit_logs', ['action' => 'company_created', 'subject_id' => $newCompany->id]);
        $this->patch('/dnd/documents/folders/'.$folder->id, ['name' => 'Renamed'])->assertNotFound();
        $this->actingAs(User::factory()->bir()->create())
            ->post($create, ['name' => 'Unauthorized', 'address' => 'Manila'])->assertForbidden();
    }

    public function test_year_documents_show_validity_only_for_the_file_with_a_recorded_expiry(): void
    {
        $this->withoutVite();
        $disk = Storage::fake('local');
        foreach (['current-lease', 'previous-lease', 'permit', 'old-permit', 'additional'] as $name) {
            $disk->put("test/{$name}.pdf", 'Document');
        }
        $this->travelTo(CarbonImmutable::parse('2026-06-01', 'Asia/Manila'));
        $this->actingAs(User::factory()->dnd()->create());
        $company = Company::create(['legal_name' => 'Directory Motors', 'legal_address' => 'Manila']);
        $dealer = $this->dealer($company, 1);
        $lease = SiteLease::create(['site_id' => $dealer->site_id]);
        $current = $lease->files()->create([
            'context' => 'lease_contract_file_input', 'original_file_name' => 'current-lease.pdf', 'file_path' => 'test/current-lease.pdf',
        ]);
        $previous = $lease->files()->create([
            'context' => 'lease_contract_file_input', 'original_file_name' => 'previous-lease.pdf', 'file_path' => 'test/previous-lease.pdf',
        ]);
        $lease->update([
            'lease_contract_file_id' => $current->id, 'start_date' => '2026-05-31', 'end_date' => '2027-06-01',
            'pretermination_date' => '2026-06-11',
        ]);
        $lease->priorTerms()->create(['terms' => [
            'lease_contract_file_id' => $previous->id, 'start_date' => '2025-01-01', 'end_date' => '2026-05-30',
        ]]);
        $permit = $dealer->site->files()->create([
            'context' => 'pp_building_permit_file_input', 'original_file_name' => 'permit.pdf', 'file_path' => 'test/permit.pdf',
        ]);
        $dealer->site->projectPlan()->create(['building_permit_file_id' => $permit->id, 'building_permit_date' => '2026-06-01']);
        $oldPermit = $dealer->site->files()->create([
            'context' => 'pp_building_permit_file_input', 'original_file_name' => 'old-permit.pdf', 'file_path' => 'test/old-permit.pdf',
        ]);
        $id = str_repeat('a', 32);
        $additional = $dealer->site->files()->create([
            'context' => DealerApplication::ADDITIONAL_DOCUMENT_FILE_PREFIX.$id,
            'original_file_name' => 'additional.pdf', 'file_path' => 'test/additional.pdf',
        ]);
        $dealer->update(['additional_documents' => [[
            'id' => $id, 'name' => 'Additional approval', 'file_id' => $additional->id,
            'has_validity' => true, 'validity' => '2026-06-15',
        ]]]);

        $page = $this->get(route('dnd.documents.index', ['company' => $company, 'dealerApplication' => $dealer, 'year' => 2026]))
            ->assertOk()->assertDontSee('>Uploaded</th>', false)->assertDontSee('>Actions</th>', false)
            ->assertSee('10 days left')->assertSee('Expired')->assertSee('Expires today')->assertSee('14 days left');
        $files = $page->viewData('files')->getCollection()->keyBy('id');
        $this->assertSame('2026-06-11', $files->get('site-'.$current->id)['expiry']->toDateString());
        $this->assertSame('2026-05-30', $files->get('site-'.$previous->id)['expiry']->toDateString());
        $this->assertFalse($files->has('site-'.$oldPermit->id));
    }

    public function test_directory_omits_missing_and_unlinked_files_and_lists_shared_paths_once(): void
    {
        Storage::fake('local')->put('test/shared.pdf', 'Document');
        Storage::disk('local')->put('test/orphan.pdf', 'Old upload');
        $company = Company::create(['legal_name' => 'Clean Directory Motors', 'legal_address' => 'Manila']);
        $dealer = $this->dealer($company, 1);
        $upload = fn (string $context, string $path) => $dealer->site->files()->create([
            'context' => $context, 'original_file_name' => basename($path), 'file_path' => $path,
        ]);
        $plan = $upload('bp_final_file_input', 'test/shared.pdf');
        $award = $upload('noa_award_file_input', 'test/shared.pdf');
        $missing = $upload('da_executed_file_input', 'test/missing.pdf');
        $upload('sc_notarized_file_input', 'test/orphan.pdf');
        $dealer->update(['bp_file_id' => $plan->id, 'noa_file_id' => $award->id, 'da_file_id' => $missing->id]);

        $files = app(DocumentDirectory::class)->files($dealer);
        $this->assertSame(['shared.pdf'], $files->pluck('file_name')->all());
    }

    public function test_directory_groups_change_the_folder_path_to_the_same_dealer_years(): void
    {
        $this->withoutVite();
        Storage::fake('local')->put('test/newer.pdf', 'Plan');
        $this->actingAs(User::factory()->dnd()->create());
        $firstCompany = Company::create(['legal_name' => 'First Motors', 'legal_address' => 'Manila']);
        $secondCompany = Company::create(['legal_name' => 'Second Motors', 'legal_address' => 'Manila']);
        $emptyCompany = Company::create(['legal_name' => 'Empty Motors', 'legal_address' => 'Manila']);
        $first = $this->dealer($firstCompany, 1);
        $second = $this->dealer($firstCompany, 2);
        $third = $this->dealer($secondCompany, 3);
        $first->forceFill(['created_at' => '2021-03-01 00:00:00'])->save();
        $first->site->update(['facility_hub' => 'Standalone', 'facility_classification' => '3S (Sales, Service, Spare Parts)']);
        $second->site->update(['facility_classification' => '2S']);
        $first->site->files()->make([
            'context' => 'bp_final_file_input', 'original_file_name' => 'newer.pdf', 'file_path' => 'test/newer.pdf',
        ])->forceFill(['created_at' => '2026-05-01 00:00:00'])->save();
        $first->update(['bp_file_id' => $first->site->files()->sole()->id]);
        $second->site->forceFill(['dealer_operational_status' => Site::DEALER_STATUS_CLOSED])->save();
        $third->update(['status' => 'completed']);
        SiteLease::create(['site_id' => $first->site_id, 'region' => 'North Luzon']);
        SiteLease::create(['site_id' => $third->site_id, 'region' => 'North Luzon']);
        $directory = route('dnd.documents.index');

        $this->get(route('dnd.documents.index', ['group' => 'company']))->assertOk()
            ->assertViewHas('group', 'company')->assertSee('Documents Directory')->assertSee('3 companies')
            ->assertSeeInOrder(['Empty Motors', '0 dealers', 'First Motors', '2 dealers', 'Second Motors', '1 dealer'])
            ->assertSee('name="group"', false)->assertDontSee('name="dealer"', false);
        $this->get(route('dnd.documents.index', $emptyCompany))->assertOk()->assertSee('No dealers in this company folder.');

        $dealers = $this->get($directory)->assertOk()->assertViewHas('group', 'dealer')
            ->assertSee('3 dealers')->assertSee('Company')->assertDontSee('Empty Motors')
            ->assertDontSee($first->reference_code)->viewData('folders');
        $this->assertSame([$first->reference_code, $second->reference_code, $third->reference_code], $dealers->pluck('reference')->all());
        $this->assertSame('2021–2026', $dealers->first()['year_span']);
        $this->get(route('dnd.documents.index', ['group' => 'dealer', 'search' => $first->reference_code]))
            ->assertOk()->assertViewHas('folders', fn ($folders) => $folders->pluck('reference')->all() === [$first->reference_code]);
        $year = $this->get($dealers->first()['url'])->assertOk()
            ->assertSeeInOrder(['aria-label="Sort items"', $first->reference_code], false)->viewData('folders')->first();
        $this->get($year['url'])->assertOk()
            ->assertSeeInOrder(['aria-label="Sort items"', $first->reference_code, 'Dealer Documents', 'newer.pdf', 'Lease Documents', 'Project Documents'], false);

        $regions = $this->get(route('dnd.documents.index', ['group' => 'region']))->assertOk()->viewData('folders');
        $this->assertSame([
            'Region not recorded', 'North Luzon', 'NCR District 1', 'NCR District 2', 'NCR District 3',
            'NCR District 4', 'South Luzon', 'Visayas', 'North Mindanao', 'South Mindanao',
        ], $regions->pluck('name')->all());
        $descending = $this->get(route('dnd.documents.index', ['group' => 'region', 'sort' => 'name_desc']))->assertOk()->viewData('folders');
        $this->assertSame(['Region not recorded', 'South Mindanao'], $descending->take(2)->pluck('name')->all());
        $regions = $regions->keyBy('name');
        $this->assertSame(2, $regions['North Luzon']['dealer_count']);
        $this->assertSame(0, $regions['Visayas']['dealer_count']);
        $this->get($regions['Visayas']['url'])->assertOk()->assertSee('No dealers in this folder.');
        $north = $this->get($regions['North Luzon']['url'])->assertOk()->viewData('folders');
        $this->assertSame([$first->reference_code, $third->reference_code], $north->pluck('reference')->all());
        $this->get($north->first()['url'])->assertOk()->assertSeeInOrder(['North Luzon', 'Directory Dealer 1']);
        $this->get($regions['Region not recorded']['url'])->assertOk()->assertViewHas('folders', fn ($folders) => $folders->pluck('reference')->all() === [$second->reference_code]);

        $statuses = $this->get(route('dnd.documents.index', ['group' => 'status']))->assertOk()->viewData('folders');
        $this->assertSame(['Active', 'Closed'], $statuses->pluck('name')->all());
        $this->assertSame([2, 1], $statuses->pluck('dealer_count')->all());
        $this->get($statuses->first()['url'])->assertOk()->assertViewHas('folders', fn ($folders) => $folders->pluck('reference')->all() === [$first->reference_code, $third->reference_code]);
        $closed = $this->get($statuses->last()['url'])->assertOk()->viewData('folders');
        $this->assertSame([$second->reference_code], $closed->pluck('reference')->all());
        $this->get($closed->first()['url'])->assertOk()->assertSee('Back to Closed');
        foreach (['hub' => 'Standalone', 'class' => '3S'] as $group => $label) {
            $folders = $this->get(route('dnd.documents.index', ['group' => $group]))->assertOk()->viewData('folders')->keyBy('name');
            $this->assertSame($group === 'class' ? 2 : 1, $folders[$label]['dealer_count']);
            $this->get($folders[$label]['url'])->assertOk()->assertViewHas('folders', fn ($folders) => $folders->first()['year_span'] === '2021–2026');
        }
    }

    public function test_company_and_year_folders_keep_dealer_uploads_separate_and_reflect_workflow_saves(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-12-31 16:30:00', 'UTC'));
        $this->actingAs(User::factory()->dnd()->create());
        $company = Company::create(['legal_name' => 'Directory Motors', 'legal_address' => 'Manila']);
        $first = $this->dealer($company, 1);
        $second = $this->dealer($company, 2);
        $other = Company::create(['legal_name' => 'Other Motors', 'legal_address' => 'Manila']);
        $folder = ['company' => $company, 'dealerApplication' => $first];

        $this->get(route('dnd.documents.index', ['group' => 'company']))->assertOk()->assertSee('Directory Motors');
        $this->get(route('dnd.documents.index', $company))->assertOk()
            ->assertSee('Directory Dealer 1')->assertSee('Directory Dealer 2');
        $this->get(route('dnd.documents.index', ['company' => $other, 'dealerApplication' => $first]))->assertNotFound();

        Storage::disk('local')->put('test/previous.pdf', 'Previous plan');
        $first->site->files()->make([
            'context' => 'bp_final_file_input', 'original_file_name' => 'previous.pdf', 'file_path' => 'test/previous.pdf',
        ])->forceFill(['created_at' => '2026-06-01 00:00:00'])->save();
        $second->site->files()->create([
            'context' => 'bp_final_file_input', 'original_file_name' => 'other-dealer.pdf', 'file_path' => 'test/previous.pdf',
        ]);

        $this->post(route('dnd.dealer-development.update', $first), [
            'section' => 'documents', 'submit_action' => 'progress',
            'files' => ['bp_final_file_input' => UploadedFile::fake()->createWithContent('new-plan.pdf', "%PDF-1.4\nPlan\n%%EOF")],
        ], ['Accept' => 'application/json'])->assertOk();

        $this->get(route('dnd.documents.index', $folder))->assertOk()->assertSee('2027');
        $year = route('dnd.documents.index', $folder + ['year' => 2027]);
        $this->get($year)->assertOk()
            ->assertSeeInOrder(['Dealer Documents', 'Lease Documents', 'Project Documents'])
            ->assertSee('new-plan.pdf')->assertDontSee('previous.pdf')->assertDontSee('other-dealer.pdf');
        $this->get(route('dnd.documents.index', $folder + ['year' => 2026]))->assertNotFound();
        Storage::disk('local')->assertExists('test/previous.pdf');
        $this->get(route('dnd.documents.index', $folder + ['year' => 2030]))->assertNotFound();

        $file = $first->site->files()->where('original_file_name', 'new-plan.pdf')->firstOrFail();
        $download = route('dnd.dealer-development.files.download', [$file, 'download' => 1]);
        $this->get($year)->assertSee($download);
        $this->get($download)->assertDownload('new-plan.pdf');
        $this->actingAs(User::factory()->bir()->create())->get($year)->assertForbidden();
    }

    public function test_project_folders_follow_saved_contractors_and_soa_rows_even_after_reordering(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $this->travelTo(now()->setDate(2026, 6, 10));
        $this->actingAs(User::factory()->dnd()->create());
        $company = Company::create(['legal_name' => 'Central', 'legal_address' => 'Manila']);
        $dealer = $this->dealer($company, 1);
        $upload = function (string $context, string $name) use ($dealer) {
            $path = "test/{$context}.pdf";
            Storage::disk('local')->put($path, 'Document');

            return $dealer->site->files()->create([
                'context' => $context, 'original_file_name' => $name, 'file_path' => $path,
            ]);
        };
        $bid = $upload('pp_contractor_proposal_4', 'bid.pdf');
        $voucher = $upload('pp_soa_voucher_7', 'CV.pdf');
        $plan = $dealer->site->projectPlan()->create([
            'bid_comparison_file_id' => $upload('pp_bid_comparison_input', 'comparison.pdf')->id,
            'soas' => [
                ['statement_id' => $upload('pp_soa_statement_1', 'first.pdf')->id, 'voucher_id' => $voucher->id],
                ['statement_id' => $upload('pp_soa_statement_2', 'second.pdf')->id],
                ['is_retention' => true, 'voucher_id' => $upload('pp_soa_voucher_3', 'CV.pdf')->id],
            ],
        ]);
        $plan->contractors()->create([
            'name' => 'Dial A', 'sort_order' => 0, 'proposal_file_id' => $bid->id,
            'inspection_report_file_id' => $upload('pp_contractor_inspection_4', 'inspection.pdf')->id,
        ]);
        $plan->contractors()->create([
            'name' => 'Dial B', 'sort_order' => 1,
            'proposal_file_id' => $upload('pp_contractor_proposal_0', 'other.pdf')->id,
        ]);
        $url = route('dnd.documents.index', [$company, $dealer, 2026]);
        $page = $this->get($url)->assertOk()
            ->assertSeeInOrder(['Dial A', 'Dial B', 'SOA 1', 'SOA 2', 'Final SOA'])
            ->assertSee('Bid Comparison Report')->assertDontSee('SOA 3');
        $rows = $page->viewData('files')->getCollection()->keyBy('title');
        $this->assertCount(6, $rows);
        $this->assertEqualsCanonicalizing(['bid.pdf', 'inspection.pdf'], $rows['Dial A']['children']->pluck('file_name')->all());
        $this->assertSame(['other.pdf'], $rows['Dial B']['children']->pluck('file_name')->all());
        $this->assertContains('site-'.$voucher->id, $rows['SOA 1']['children']->pluck('id'));
        $this->assertNotContains('site-'.$voucher->id, $rows['Final SOA']['children']->pluck('id'));
        $this->get($url.'?search=dial+a')->assertOk()->assertSee('bid.pdf')->assertSee('inspection.pdf')
            ->assertDontSee('other.pdf')->assertDontSee('comparison.pdf');
        $this->get($url.'?search=second.pdf')->assertOk()->assertSee('SOA 2')->assertDontSee('first.pdf');
        $this->get($url.'?section=lease')->assertOk()->assertDontSee('Dial A');
        $this->actingAs(User::factory()->admin()->create())->get($url)->assertOk()->assertSee('Final SOA');
        $this->actingAs(User::factory()->bir()->create())->get($url)->assertForbidden();
    }

    public function test_year_folder_includes_shared_lease_uploads_and_paginates_matching_projects(): void
    {
        $this->withoutVite();
        Storage::fake('local')->put('test/stored.pdf', 'Document');
        $this->travelTo(CarbonImmutable::parse('2026-07-01', 'Asia/Manila'));
        $this->actingAs(User::factory()->dnd()->create());
        $company = Company::create(['legal_name' => 'Directory Motors', 'legal_address' => 'Manila']);
        $first = $this->dealer($company, 1);
        $second = $this->dealer($company, 2);
        $lease = SiteLease::create(['site_id' => $first->site_id]);
        $second->site->update(['current_lease_id' => $lease->id]);
        $shared = $lease->files()->create([
            'context' => 'lease_contract_file_input', 'original_file_name' => 'shared-lease.pdf', 'file_path' => 'test/stored.pdf',
        ]);
        $lease->update(['lease_contract_file_id' => $shared->id]);
        $folder = ['company' => $company, 'dealerApplication' => $second, 'year' => 2026];
        $this->get(route('dnd.documents.index', $folder))->assertOk()->assertSee('shared-lease.pdf');

        $soas = [];
        foreach (range(1, 26) as $number) {
            Storage::disk('local')->put("test/permit-{$number}.pdf", 'Document');
            $statement = $second->site->files()->create([
                'context' => 'pp_soa_statement_'.$number, 'original_file_name' => "permit-{$number}.pdf", 'file_path' => "test/permit-{$number}.pdf",
            ]);
            $soas[] = ['statement_id' => $statement->id];
        }
        Storage::disk('local')->put('test/permit-voucher.pdf', 'Voucher');
        $soas[0]['voucher_id'] = $second->site->files()->create([
            'context' => 'pp_soa_voucher_0', 'original_file_name' => 'permit-voucher.pdf', 'file_path' => 'test/permit-voucher.pdf',
        ])->id;
        $second->site->projectPlan()->create(['soas' => $soas]);
        $second->site->files()->create([
            'context' => 'pp_building_permit_file_input', 'original_file_name' => 'placeholder.pdf', 'file_path' => '',
        ]);

        $page = $this->get(route('dnd.documents.index', $folder + ['search' => 'permit', 'section' => 'project', 'sort' => 'name_asc']))
            ->assertOk()->assertDontSee('shared-lease.pdf')->assertSee('permit-voucher.pdf')->assertSee('permit-1.pdf')
            ->assertDontSee('permit-26.pdf')->viewData('files');
        $this->assertSame(26, $page->total());
        $this->assertCount(25, $page);
        $this->assertStringContainsString('section=project', $page->nextPageUrl());
        $this->assertCount(1, $this->get($page->nextPageUrl())->assertOk()
            ->assertSee('permit-26.pdf')->assertDontSee('permit-voucher.pdf')->viewData('files'));
    }

    public function test_dealer_editor_and_directory_stay_in_sync_after_document_changes(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $user = User::factory()->dnd()->create();
        $company = Company::create(['legal_name' => 'Sync Motors', 'legal_address' => 'Manila']);
        $created = $this->actingAs($user)->postJson(route('dnd.dealer-development.store'), [
            'submit_action' => 'progress', 'company_id' => (string) $company->id, 'dealer_name' => 'Sync Dealer',
        ])->assertOk();
        $dealer = DealerApplication::findOrFail($created->json('dealer_application_id'));
        $this->post(route('dnd.dealer-development.update', $dealer), [
            'section' => 'documents', 'submit_action' => 'progress',
            'files' => ['bp_final_file_input' => UploadedFile::fake()->createWithContent('plan-v1.pdf', "%PDF-1.4\nPlan\n%%EOF")],
        ], ['Accept' => 'application/json'])->assertOk();
        $year = today()->year;
        $directory = route('dnd.documents.index', [$company, $dealer, $year]);
        $edit = route('dnd.dealer-development.edit', $dealer);

        $this->get($directory)->assertOk()->assertSee('plan-v1.pdf');
        $this->get($edit)->assertOk()->assertSee('plan-v1.pdf');

        $this->post(route('dnd.dealer-development.update', $dealer), [
            'section' => 'documents', 'submit_action' => 'progress',
            'files' => ['bp_final_file_input' => UploadedFile::fake()->createWithContent('plan-v2.pdf', "%PDF-1.4\nPlan 2\n%%EOF")],
        ], ['Accept' => 'application/json'])->assertOk();
        $this->get($directory)->assertOk()->assertSee('plan-v2.pdf')->assertDontSee('plan-v1.pdf');
        $this->get($edit)->assertOk()->assertSee('plan-v2.pdf')->assertDontSee('plan-v1.pdf');

        $current = $dealer->fresh()->bpFile;
        $this->patch(route('dnd.documents.evidence', [$dealer, $current]), [
            'confirm' => 1,
            'attachment' => UploadedFile::fake()->createWithContent('plan-v3.pdf', "%PDF-1.4\nPlan 3\n%%EOF"),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($directory)->assertOk()->assertSee('plan-v3.pdf')->assertDontSee('plan-v2.pdf');
        $this->get($edit)->assertOk()->assertSee('plan-v3.pdf')->assertDontSee('plan-v2.pdf');

        $this->delete(route('dnd.documents.evidence', [$dealer, $dealer->fresh()->bp_file_id]), ['confirm' => 1])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->get($directory)->assertOk()->assertDontSee('plan-v3.pdf');
        $this->get($edit)->assertOk()->assertDontSee('plan-v3.pdf');
        $this->assertNull($dealer->fresh()->bp_file_id);
    }

    public function test_confirmed_directory_changes_update_the_current_dealer_document(): void
    {
        $this->withoutVite();
        $disk = Storage::fake('local');
        $user = User::factory()->dnd()->create();
        $company = Company::create(['legal_name' => 'Metro', 'legal_address' => 'Manila']);
        $dealer = $this->dealer($company, 71);
        $otherDealer = $this->dealer($company, 72);
        $disk->put('dnd-sites/original.pdf', 'original');
        $file = $dealer->site->files()->create(['context' => 'sc_notarized_file_input', 'file_path' => 'dnd-sites/original.pdf', 'original_file_name' => 'original.pdf']);
        $dealer->update(['status' => 'incomplete', 'sec_cert_status' => 'notarized', 'sec_cert_file_id' => $file->id]);
        $this->actingAs($user)->get(route('dnd.documents.index', [$company, $dealer, today()->year]))
            ->assertOk()->assertSee(route('dnd.documents.evidence', [$dealer, $file], absolute: false));
        $url = route('dnd.documents.evidence', [$dealer, $file]);
        $this->delete($url)->assertSessionHasErrors('confirm');
        $this->delete(route('dnd.documents.evidence', [$otherDealer, $file]), ['confirm' => 1])->assertNotFound();
        $this->actingAs(User::factory()->bir()->create())->delete($url, ['confirm' => 1])->assertForbidden();
        $dealer->update(['corporate_dispatch_history' => [['authorization_file_id' => $file->id]]]);
        $this->actingAs($user)->delete($url, ['confirm' => 1])->assertSessionHasErrors('confirm');
        $disk->assertExists($file->file_path);
        $this->assertSame($file->id, (int) $dealer->fresh()->sec_cert_file_id);
        $dealer->update(['corporate_dispatch_history' => []]);
        $this->actingAs($user)->patch($url, ['confirm' => 1,
            'attachment' => UploadedFile::fake()->create('replacement.pdf', 8, 'application/pdf')])->assertRedirect();
        $current = $dealer->fresh()->secCertFile;
        $this->assertSame('replacement.pdf', $current->original_file_name);
        $this->assertSame('notarized', $dealer->fresh()->sec_cert_status);
        $disk->assertMissing($file->file_path);
        $disk->assertExists($current->file_path);
        $this->delete(route('dnd.documents.evidence', [$dealer, $current]), ['confirm' => 1])->assertRedirect();
        $this->assertNull($dealer->fresh()->sec_cert_file_id);
        $this->assertSame('pending_notarization', $dealer->fresh()->sec_cert_status);
        $disk->assertMissing($current->file_path);
    }

    public function test_project_and_shared_lease_attachments_can_be_managed_from_linked_dealers(): void
    {
        $this->withoutVite();
        $disk = Storage::fake('local');
        $this->actingAs(User::factory()->dnd()->create());
        $company = Company::create(['legal_name' => 'Shared Dealers', 'legal_address' => 'Manila']);
        $first = $this->dealer($company, 73);
        $second = $this->dealer($company, 74);
        $lease = SiteLease::create(['site_id' => $first->site_id]);
        $second->site->update(['current_lease_id' => $lease->id]);
        $disk->put('test/shared.pdf', 'lease');
        $file = $lease->files()->create(['context' => 'lease_contract_file_input', 'file_path' => 'test/shared.pdf', 'original_file_name' => 'shared.pdf']);
        $lease->update(['lease_contract_file_id' => $file->id]);
        $url = route('dnd.documents.evidence', [$second, $file]);
        $this->delete($url, ['confirm' => 1, 'confirm_shared' => 1])->assertForbidden();
        $disk->assertExists('test/shared.pdf');
        foreach ([$first, $second] as $dealer) {
            $this->post(route('dnd.dealer-development.update', $dealer), [
                'section' => 'documents', 'submit_action' => 'progress',
                'documents' => [
                    'business_plan' => ['status' => 'approved'],
                    'notice_of_award' => ['status' => 'signed_and_notarized'],
                ],
                'files' => [
                    'bp_final_file_input' => UploadedFile::fake()->create('plan.pdf', 1, 'application/pdf'),
                    'noa_award_file_input' => UploadedFile::fake()->create('award.pdf', 1, 'application/pdf'),
                ],
            ], ['Accept' => 'application/json'])->assertOk();
        }
        config(['compliance.features.permits_licenses' => true, 'compliance.features.dnd_document_notifications' => true]);
        $permits = User::factory()->permitsLicenses()->create();
        $this->delete($url, ['confirm' => 1])->assertSessionHasErrors('confirm_shared');
        $this->patch($url, ['confirm' => 1, 'confirm_shared' => 1,
            'attachment' => UploadedFile::fake()->create('new-shared.pdf', 8, 'application/pdf')])->assertRedirect();
        $replacement = $lease->fresh()->leaseContractFile;
        $this->assertSame(1, $permits->notifications()->where('type', BusinessPermitFilesReceived::class)->count());
        $this->assertSame($lease->id, $replacement->site_lease_id);
        $disk->assertMissing('test/shared.pdf');
        $this->get(route('dnd.documents.index', [$company, $first, today()->year]))->assertOk()->assertSee('new-shared.pdf');
        $disk->put('test/statement.pdf', 'statement');
        $statement = $first->site->files()->create(['context' => 'pp_soa_statement_0', 'file_path' => 'test/statement.pdf', 'original_file_name' => 'statement.pdf']);
        $plan = $first->site->projectPlan()->firstOrFail();
        $plan->update(['soas' => [['statement_id' => $statement->id, 'amount' => '500']]]);
        $this->delete(route('dnd.documents.evidence', [$first, $statement]), ['confirm' => 1])->assertRedirect();
        $this->assertSame([['statement_id' => null, 'amount' => '500']], $plan->fresh()->soas);
        $disk->assertMissing('test/statement.pdf');
    }

    private function dealer(Company $company, int $number): DealerApplication
    {
        $site = Site::create([
            'company_id' => $company->id,
            'reference_code' => sprintf('DEALER-2026-%03d', $number),
            'operating_name' => "Directory Dealer {$number}",
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
        ]);

        return DealerApplication::create(['site_id' => $site->id, 'reference_code' => $site->reference_code]);
    }
}
