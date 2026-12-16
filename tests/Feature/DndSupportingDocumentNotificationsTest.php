<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

class DndSupportingDocumentNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'compliance.features.workflow_notifications' => false,
            'compliance.features.dnd_document_notifications' => true,
        ]);
    }

    public function test_bir_uploads_and_replacements_notify_only_active_dnd_owners_for_the_company(): void
    {
        Storage::fake('local');
        $owner = User::factory()->dnd()->create();
        $otherOwner = User::factory()->dnd()->create();
        $unrelated = User::factory()->dnd()->create();
        $suspended = User::factory()->dnd()->create();
        $formerOwner = User::factory()->dnd()->create();
        $bir = User::factory()->bir()->create();
        $company = Company::create(['legal_name' => 'Test Motor Company Inc.', 'legal_address' => 'Makati City']);
        $otherCompany = Company::create(['legal_name' => 'Other Motor Company', 'legal_address' => 'Pasig City']);

        $first = $this->createEntry($owner, $company, 'First Dealer');
        $newest = $this->createEntry($owner, $company, 'Newer Dealer');
        $otherEntry = $this->createEntry($otherOwner, $company, 'Other Dealer');
        $this->createEntry($unrelated, $otherCompany, 'Unrelated Dealer');
        $this->createEntry($formerOwner, $company, 'Former Officer Dealer');
        $this->createEntry($suspended, $company, 'Suspended Officer Dealer');
        $formerOwner->update(['system_role' => User::ROLE_PERMITS_LICENSES]);
        $suspended->update(['account_status' => User::STATUS_SUSPENDED]);

        $this->actingAs($bir)->post(route('bir.supporting-documents.store', $first), [
            'applicant_company_id' => $first->site->company_id,
            'files' => [CorporateDocument::TYPE_FINANCIAL_STATEMENT => $this->pdf('statement.pdf')],
        ])->assertRedirect();

        // Older uploads captured the uploader's host, which can have a different signed-in account.
        $stored = $owner->notifications()->sole();
        $this->assertSame('First Dealer', $stored->data['dealer_name']);
        $stored->update(['data' => array_merge(array_diff_key($stored->data, ['dealer_name' => true]), [
            'action_url' => 'http://127.0.0.2:8000'.route('dnd.dealer-development.edit', [
                'dealerApplication' => $newest, 'section' => 'documents',
            ], false).'#part-d-other-documents',
        ])]);

        $items = $this->actingAs($owner)->getJson(route('notifications.count'))
            ->assertOk()
            ->assertJsonPath('unread', 1)
            ->assertJsonPath('notifications.0.title', 'Financial Statement available')
            ->assertJsonPath('notifications.0.dealer_name', 'First Dealer')
            ->assertJsonPath('notifications.0.message', 'BIR added this file for Test Motor Company Inc.')
            ->assertJsonPath('notifications.0.action_url', $this->documentsUrl($newest))
            ->assertJsonCount(1, 'notifications')
            ->json('notifications');

        $this->actingAs($otherOwner)->getJson(route('notifications.count'))
            ->assertJsonPath('unread', 0)
            ->assertJsonCount(0, 'notifications');
        $this->post(route('notifications.item-read', $items[0]['id']))->assertNotFound();

        $this->actingAs($owner)->get($this->documentsUrl($newest))
            ->assertOk()
            ->assertSee('data-dd-section="documents"', false)
            ->assertSee('id="part-d-other-documents"', false);
        $this->post($items[0]['read_url'])->assertRedirect($this->documentsUrl($newest));
        $this->getJson(route('notifications.count'))->assertJsonPath('unread', 0);

        $this->actingAs($bir)->post(route('bir.supporting-documents.store', $first), [
            'applicant_company_id' => $first->site->company_id,
            'files' => [CorporateDocument::TYPE_FINANCIAL_STATEMENT => $this->pdf('corrected-statement.pdf')],
        ])->assertRedirect();

        $this->actingAs($owner)->get(route('notifications.index'))
            ->assertSee('Financial Statement updated')
            ->assertSeeInOrder(['Document Updates', 'First Dealer'])
            ->assertSee('BIR uploaded a new version for Test Motor Company Inc.');
        $this->assertSame(1, $owner->unreadNotifications()->count());
        $this->assertSame(0, $otherOwner->unreadNotifications()->count());
        foreach ([$unrelated, $suspended, $formerOwner, $bir] as $user) {
            $this->assertFalse($user->notifications()->exists());
        }
    }

    public function test_permits_uploads_group_files_by_submission_and_name_what_changed(): void
    {
        Storage::fake('local');
        $owner = User::factory()->dnd()->create();
        $permits = User::factory()->permitsLicenses()->create();
        $company = Company::create(['legal_name' => 'Test Motor Company', 'legal_address' => 'Makati City']);
        $entry = $this->createRequestReadyEntry($owner, $company, 'Test Dealer');

        $this->actingAs($permits)->post(route('permits-licenses.sites.supporting-documents.store', $entry->site_id), [
            'applicant_company_id' => $entry->site->company_id,
            'files' => [
                CorporateDocument::TYPE_VAT_2303 => $this->pdf('vat.pdf'),
                CorporateDocument::TYPE_SEC_REGISTRATION => $this->pdf('sec.pdf'),
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $feed = route('notifications.count');
        $this->actingAs($owner)->get(route('dnd.dealer-development.edit', $entry))->assertOk()
            ->assertSee('data-document-read="'.route('notifications.item-read', $owner->unreadNotifications()->sole()->id).'"', false);
        $this->getJson(route('notifications.count', ['dnd_record' => $entry->id]))
            ->assertJsonPath('dnd_reads.0.ids', $owner->unreadNotifications()->sole()->data['document_ids'])
            ->assertJsonCount(2, 'dnd_reads.0.ids');
        $this->getJson(route('notifications.count', ['dnd_record' => 'files']))
            ->assertJsonCount(2, 'dnd_reads.0.ids');
        $this->getJson(route('notifications.count', ['dnd_record' => $entry->id + 1]))
            ->assertJsonCount(0, 'dnd_reads');
        $this->actingAs($owner)->getJson($feed)->assertOk()
            ->assertJsonPath('unread', 1)->assertJsonCount(1, 'notifications')
            ->assertJsonPath('notifications.0.title', '2 requested documents received')
            ->assertJsonPath('notifications.0.category', 'Sent Requests')
            ->assertJsonPath('notifications.0.dealer_name', 'Test Dealer')
            ->assertJsonPath('notifications.0.message', 'Permits & Licenses added VAT Form 2303 and SEC Registration for Test Motor Company.')
            ->assertJsonPath('notifications.0.action_url', route('dnd.dealer-development.edit', [
                'dealerApplication' => $entry,
                'section' => 'corporate-documents',
                'highlight' => 'vat_2303,sec_registration',
            ]).'#part-d-other-documents');

        $this->actingAs($permits)->post(route('permits-licenses.sites.supporting-documents.store', $entry->site_id), [
            'applicant_company_id' => $entry->site->company_id,
            'files' => [
                CorporateDocument::TYPE_VAT_2303 => $this->pdf('vat-replacement.pdf'),
                CorporateDocument::TYPE_GIS => $this->pdf('gis.pdf'),
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->post(route('permits-licenses.sites.supporting-documents.store', $entry->site_id), [
            'applicant_company_id' => $entry->site->company_id,
            'files' => [
                CorporateDocument::TYPE_VAT_2303 => $this->pdf('vat-v3.pdf'),
                CorporateDocument::TYPE_SEC_REGISTRATION => $this->pdf('sec-v2.pdf'),
                CorporateDocument::TYPE_GIS => $this->pdf('gis-v2.pdf'),
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $fallbackEntry = $this->createEntry($owner, $company, 'Dealer using the company GIS');
        $this->actingAs($permits)->post(route('permits-licenses.corporate-documents.store'), [
            'company_id' => $company->id,
            'document_type' => CorporateDocument::TYPE_GIS,
            'document_file' => $this->pdf('gis-replacement.pdf'),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->post(route('permits-licenses.corporate-documents.store'), [
            'company_id' => $company->id,
            'document_type' => CorporateDocument::TYPE_SECRETARY_CERTIFICATE,
            'document_file' => $this->pdf('secretary-certificate.pdf'),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $items = collect($this->actingAs($owner)->getJson($feed)->assertOk()
            ->assertJsonPath('unread', 4)->assertJsonCount(4, 'notifications')->json('notifications'))->keyBy('title');
        $this->assertSame('Permits & Licenses added GIS and updated VAT Form 2303 for Test Motor Company.', $items['2 requested documents submitted']['message']);
        $this->assertSame('Permits & Licenses updated VAT Form 2303, SEC Registration and GIS for Test Motor Company.', $items['3 requested documents updated']['message']);
        $this->assertSame('Permits & Licenses added this file for Test Motor Company.', $items['GIS available']['message']);
        $this->assertSame(route('dnd.dealer-development.edit', [
            'dealerApplication' => $fallbackEntry,
            'section' => 'corporate-documents',
            'highlight' => CorporateDocument::TYPE_GIS,
        ]).'#part-d-other-documents', $items['GIS available']['action_url']);
        $gis = $owner->unreadNotifications()->whereKey($items['GIS available']['id'])->sole();
        $this->get(route('corporate-documents.download', [$gis->data['document_ids'][0], 'preview' => 1]))->assertOk();
        $this->assertNotNull($gis->fresh()->read_at);
        $this->assertSame(3, $owner->unreadNotifications()->count());
    }

    public function test_company_upload_notifies_each_owner_once_at_a_dealer_using_the_new_document(): void
    {
        Storage::fake('local');
        $owner = User::factory()->dnd()->create();
        $overrideOwner = User::factory()->dnd()->create();
        $permits = User::factory()->permitsLicenses()->create();
        $company = Company::create(['legal_name' => 'Company with a Shared GIS', 'legal_address' => 'Manila']);
        $this->createEntry($owner, $company, 'Older dealer on the company GIS');
        $eligible = $this->createEntry($owner, $company, 'Newest dealer on the company GIS');
        $overridden = $this->createEntry($owner, $company, 'Dealer with an override');
        $missingOverride = $this->createEntry($overrideOwner, $company, 'Dealer with a missing override');
        foreach ([$overridden, $missingOverride] as $entry) {
            $this->actingAs($permits)->post(route('permits-licenses.sites.supporting-documents.store', $entry->site_id), [
                'applicant_company_id' => $entry->site->company_id,
                'files' => [CorporateDocument::TYPE_GIS => $this->pdf('site-gis.pdf')],
            ])->assertSessionHasNoErrors()->assertRedirect();
        }
        $siteDocument = $company->currentCorporateDocuments()->where('site_id', $missingOverride->site_id)->sole();
        Storage::disk('local')->delete($siteDocument->file_path);

        $this->actingAs(User::factory()->admin()->create())->post(route('permits-licenses.company-documents.store', $company), [
            'document_type' => CorporateDocument::TYPE_GIS,
            'document_file' => $this->pdf('company-gis.pdf'),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $notices = $owner->notifications()->get()->keyBy('data.dealer_application_id');
        $this->assertSame(2, $owner->notifications()->count());
        $this->assertSame([CorporateDocument::TYPE_GIS], $notices->get($eligible->id)?->data['document_types']);
        $this->assertSame(route('dnd.dealer-development.edit', [
            'dealerApplication' => $eligible,
            'section' => 'corporate-documents',
            'highlight' => CorporateDocument::TYPE_GIS,
        ]).'#part-d-other-documents', $notices->get($eligible->id)?->data['action_url']);
        $this->assertSame($missingOverride->id, $overrideOwner->notifications()->sole()->data['dealer_application_id']);
    }

    public function test_permits_batch_failure_rolls_back_documents_and_sends_no_notification(): void
    {
        Storage::fake('local');
        $owner = User::factory()->dnd()->create();
        $permits = User::factory()->permitsLicenses()->create();
        $company = Company::create(['legal_name' => 'Test Motor Company', 'legal_address' => 'Makati City']);
        $entry = $this->createEntry($owner, $company, 'Test Dealer');

        Event::listen('eloquent.creating: '.CorporateDocument::class, function (CorporateDocument $document): void {
            if ($document->document_type === CorporateDocument::TYPE_SEC_REGISTRATION) {
                throw new RuntimeException('Simulated failure saving the second document.');
            }
        });

        $this->actingAs($permits)->post(route('permits-licenses.sites.supporting-documents.store', $entry->site_id), [
            'applicant_company_id' => $entry->site->company_id,
            'files' => [
                CorporateDocument::TYPE_VAT_2303 => $this->pdf('vat.pdf'),
                CorporateDocument::TYPE_SEC_REGISTRATION => $this->pdf('sec.pdf'),
            ],
        ])->assertServerError();

        $this->assertDatabaseCount('corporate_documents', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_financial_statement_writes_are_limited_to_bir_and_administrators_across_company_forms(): void
    {
        Storage::fake('local');
        $owner = User::factory()->dnd()->create();
        $company = Company::create(['legal_name' => 'Statement Company', 'legal_address' => 'Makati']);
        $entry = $this->createEntry($owner, $company, 'Dealer');
        $this->actingAs(User::factory()->bir()->create())->post(route('bir.supporting-documents.store', $entry), [
            'applicant_company_id' => $entry->site->company_id,
            'files' => [CorporateDocument::TYPE_FINANCIAL_STATEMENT => $this->pdf('original.pdf')],
        ])->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->permitsLicenses()->create());
        $this->post(route('permits-licenses.company-documents.store', $company), [])->assertForbidden();
        $this->post(route('permits-licenses.corporate-documents.store'), [
            'company_id' => $company->id, 'document_type' => CorporateDocument::TYPE_FINANCIAL_STATEMENT,
            'document_file' => $this->pdf('replacement.pdf'),
        ])->assertSessionHasErrors('document_type', null, 'uploadCorporateDocument');
        $this->assertSame(1, $company->corporateDocuments()->sole()->version_number);
        $this->get(route('permits-licenses.company-documents.show', $company))->assertForbidden();
        $this->actingAs($owner)->get(route('permits-licenses.company-documents.show', $company))->assertOk()
            ->assertDontSee('<option value="financial_statement"', false)->assertSee($company->currentCorporateDocuments()->sole()->downloadName());
        $fallbackEntry = $this->createEntry($owner, $company, 'Dealer using the company statement');
        $this->actingAs(User::factory()->admin()->create())->post(route('permits-licenses.company-documents.store', $company), [
            'document_type' => CorporateDocument::TYPE_FINANCIAL_STATEMENT, 'document_file' => $this->pdf('corrected.pdf'),
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, $company->currentCorporateDocuments()->whereNull('site_id')->sole()->version_number);
        $this->assertTrue($owner->notifications()->get()->contains(
            fn ($n) => ($n->data['title'] ?? null) === 'Financial Statement available'
                && $n->data['dealer_application_id'] === $fallbackEntry->id
                && str_contains((string) ($n->data['message'] ?? ''), 'System Administrator')
        ));
    }

    public function test_rejected_uploads_and_disabled_document_notifications_do_not_alert_dnd(): void
    {
        Storage::fake('local');
        $owner = User::factory()->dnd()->create();
        $bir = User::factory()->bir()->create();
        $company = Company::create(['legal_name' => 'Test Motor Company', 'legal_address' => 'Makati City']);
        $entry = $this->createEntry($owner, $company, 'Test Dealer');
        $url = route('bir.supporting-documents.store', $entry);

        $this->actingAs($bir)->post($url, [
            'applicant_company_id' => $company->id,
            'files' => [CorporateDocument::TYPE_FINANCIAL_STATEMENT => UploadedFile::fake()->create('invalid.txt')],
        ])->assertSessionHasErrors('files.financial_statement', null, 'uploadSupportingDocuments');
        $this->assertDatabaseCount('notifications', 0);

        config(['compliance.features.dnd_document_notifications' => false]);
        $this->post($url, [
            'applicant_company_id' => $company->id,
            'files' => [CorporateDocument::TYPE_FINANCIAL_STATEMENT => $this->pdf('statement.pdf')],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('corporate_documents', 1);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_manual_document_visits_offer_only_matching_unread_notifications(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $permits = User::factory()->permitsLicenses()->create();
        $other = User::factory()->permitsLicenses()->create();
        $company = Company::create(['legal_name' => 'Dealer Company', 'legal_address' => 'Manila']);
        $entry = $this->createRequestReadyEntry($dnd, $company, 'North');
        $this->createRequestReadyEntry($dnd, $company, 'South');
        $notice = $permits->unreadNotifications()->where('data->dealer_application_id', $entry->id)->sole();
        $url = route('permits-licenses.sites.show', ['site' => $entry->site_id]);
        $marker = 'data-document-read="'.route('notifications.item-read', $notice->id).'"';
        $this->actingAs($permits)->get($url.'?tab=permits')->assertOk()->assertDontSee($marker, false);
        $this->get($url.'?tab=supporting-documents')->assertOk()->assertSee($marker, false)
            ->assertDontSee($permits->unreadNotifications()->whereKeyNot($notice->id)->sole()->id);
        $version = hash('sha256', $notice->getRawOriginal('data'));
        $read = route('notifications.item-read', $notice->id);
        $this->postJson($read, ['document_version' => 'stale'])->assertStatus(409);
        $this->assertSame(2, $permits->unreadNotifications()->count());
        $this->postJson($read, ['document_version' => $version])->assertJsonPath('unread', 1);
        $this->get($url.'?tab=supporting-documents')->assertDontSee($marker, false);
        $this->assertSame(2, $other->unreadNotifications()->count());
    }

    public function test_permits_inbox_bundles_missing_files_for_each_dealer_and_preserves_read_state(): void
    {
        Storage::fake('local');
        $officer = User::factory()->dnd()->create();
        $company = Company::create(['legal_name' => 'Dealer Company', 'legal_address' => 'Manila']);
        $permits = User::factory()->permitsLicenses()->create();
        $entry = $this->createRequestReadyEntry($officer, $company, 'DND Dealer');
        $url = route('permits-licenses.sites.show', ['site' => $entry->site_id, 'tab' => 'supporting-documents']).'#supporting-other-docs-upload';
        $feed = route('notifications.count');
        $item = $this->actingAs($permits)->getJson($feed)->assertOk()->assertJsonPath('unread', 1)
            ->assertJsonPath('notifications.0.title', '3 documents requested by DND')
            ->assertJsonPath('notifications.0.category', 'Received Requests')
            ->assertJsonCount(1, 'notifications')->assertJsonPath('notifications.0.action_url', $url)
            ->json('notifications.0');
        foreach (CorporateDocument::SHARED_TYPES as $label) {
            $this->assertStringContainsString($label, $item['message']);
        }
        $this->assertStringNotContainsString('Financial Statement', $item['message']);
        $this->post($item['read_url'])->assertRedirect($url);
        $this->get($url)->assertOk()
            ->assertSee('id="supporting-other-docs-upload"', false)
            ->assertSee('name="files[vat_2303]"', false)
            ->assertSee('name="files[sec_registration]"', false)
            ->assertSee('name="files[gis]"', false)
            ->assertDontSee('Dealer Development Requirements');
        $this->actingAs($officer)->postJson(route('dnd.dealer-development.update', $entry), [
            'company_id' => (string) $company->id,
            'dealer_name' => 'DND Dealer',
            'section' => 'dealer-information',
            'submit_action' => 'draft',
        ])->assertOk();
        $this->actingAs($permits)->getJson($feed)->assertJsonPath('unread', 0)->assertJsonCount(1, 'notifications');

        $this->post(route('permits-licenses.sites.supporting-documents.store', $entry->site_id), [
            'applicant_company_id' => $entry->site->company_id,
            'files' => ['vat_2303' => $this->pdf('vat.pdf'), 'gis' => $this->pdf('gis.pdf')],
        ])->assertSessionHasNoErrors();
        $this->get(route('notifications.index'))->assertOk()->assertSee('SEC Registration')->assertDontSee('VAT Registration');
        $this->getJson($feed)->assertJsonPath('notifications.0.id', $item['id'])->assertJsonPath('unread', 0);
        $second = User::factory()->permitsLicenses()->create();
        $this->actingAs($second)->getJson($feed)->assertJsonCount(0, 'notifications');
        $this->artisan('compliance:reconcile-dnd-file-requests')->assertSuccessful();
        $single = $this->actingAs($second)->getJson($feed)->assertJsonCount(1, 'notifications')
            ->assertJsonPath('unread', 1)->assertJsonPath('notifications.0.action_url', $url)->json('notifications.0');
        $this->assertStringContainsString('SEC Registration', $single['message']);
        $this->assertStringNotContainsString('GIS', $single['message']);

        $this->post(route('permits-licenses.sites.supporting-documents.store', $entry->site_id), [
            'applicant_company_id' => $entry->site->company_id,
            'files' => ['sec_registration' => $this->pdf('sec.pdf')],
        ])->assertSessionHasNoErrors();
        $this->getJson($feed)->assertJsonCount(0, 'notifications')->assertJsonPath('unread', 0);
    }

    public function test_bir_inbox_links_to_financial_statement_upload_and_clears_requests_when_filed(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $bir = User::factory()->bir()->create();
        $otherBir = User::factory()->bir()->create();
        $inactiveBir = User::factory()->bir()->inactive()->create();
        $company = Company::create(['legal_name' => 'Dealer Company', 'legal_address' => 'Manila']);
        $entry = $this->createRequestReadyEntry($dnd, $company, 'Gateway Manila');
        $otherEntry = $this->createRequestReadyEntry($dnd, $company, 'Gateway Makati');
        $uploadUrl = route('bir.supporting-documents.show', $entry).'#supporting-other-docs-upload';
        $feed = route('notifications.count');

        $this->actingAs($dnd)->getJson($feed)->assertOk()->assertJsonCount(0, 'notifications');
        $this->actingAs($inactiveBir)->getJson($feed)->assertRedirect(route('login'));
        $this->assertFalse($inactiveBir->notifications()->exists());

        $items = $this->actingAs($bir)->getJson($feed)->assertOk()
            ->assertJsonPath('unread', 2)->assertJsonCount(2, 'notifications')->json('notifications');
        $item = collect($items)->firstWhere('action_url', $uploadUrl);
        $this->assertNotNull($item);
        $this->assertSame('Financial Statement requested by DND', $item['title']);
        $this->assertSame('Received Requests', $item['category']);
        $this->assertSame('Upload Financial Statement for Dealer Company.', $item['message']);
        $this->get(route('notifications.index'))->assertOk()->assertSee('Financial Statement requested by DND');
        $this->get(route('bir.supporting-documents.show', $entry))->assertOk()
            ->assertSee('data-document-read="'.$item['read_url'].'"', false);
        $this->post($item['read_url'])->assertRedirect($uploadUrl);
        $this->get($uploadUrl)->assertOk()->assertSee('id="supporting-other-docs-upload"', false)
            ->assertSee('name="files[financial_statement]"', false);

        $this->actingAs($dnd)->postJson(route('dnd.dealer-development.update', $entry), [
            'company_id' => (string) $company->id,
            'dealer_name' => 'Gateway Manila',
            'section' => 'dealer-information',
            'submit_action' => 'draft',
        ])->assertOk();
        $items = $this->actingAs($bir)->getJson($feed)->assertJsonCount(2, 'notifications')
            ->assertJsonPath('unread', 1)->json('notifications');
        $this->assertFalse(collect($items)->firstWhere('id', $item['id'])['is_unread']);
        $this->actingAs($otherBir)->getJson($feed)->assertJsonPath('unread', 2);
        $this->post(route('notifications.item-read', $item['id']))->assertNotFound();

        $this->post(route('bir.supporting-documents.store', $otherEntry), [
            'applicant_company_id' => $otherEntry->site->company_id,
            'files' => [CorporateDocument::TYPE_FINANCIAL_STATEMENT => $this->pdf('statement.pdf')],
        ])->assertSessionHasNoErrors();

        $this->getJson($feed)->assertJsonPath('unread', 1)->assertJsonCount(1, 'notifications');
        $this->actingAs($bir)->getJson($feed)->assertJsonPath('unread', 0)->assertJsonCount(1, 'notifications');

        $this->actingAs($otherBir)->post(route('bir.supporting-documents.store', $entry), [
            'applicant_company_id' => $entry->site->company_id,
            'files' => [CorporateDocument::TYPE_FINANCIAL_STATEMENT => $this->pdf('statement-2.pdf')],
        ])->assertSessionHasNoErrors();

        $this->getJson($feed)->assertJsonPath('unread', 0)->assertJsonCount(0, 'notifications');
        $this->actingAs($bir)->getJson($feed)->assertJsonPath('unread', 0)->assertJsonCount(0, 'notifications');
        $this->actingAs($dnd)->getJson($feed)
            ->assertJsonPath('notifications.0.title', 'Financial Statement received')
            ->assertJsonPath('notifications.0.category', 'Sent Requests');
    }

    public function test_bir_inbox_tracks_only_outstanding_financial_statements_for_active_companies(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $bir = User::factory()->bir()->create();
        $company = Company::create(['legal_name' => 'Dealer Company', 'legal_address' => 'Manila']);
        $entry = $this->createRequestReadyEntry($dnd, $company, 'Gateway Manila');
        $feed = route('notifications.count');

        $this->actingAs($bir)->post(route('bir.supporting-documents.store', $entry), [
            'applicant_company_id' => $entry->site->company_id,
            'files' => [CorporateDocument::TYPE_FINANCIAL_STATEMENT => $this->pdf('statement.pdf')],
        ])->assertSessionHasNoErrors();
        $this->getJson($feed)->assertJsonCount(0, 'notifications');

        Storage::disk('local')->delete($company->currentCorporateDocuments()->sole()->file_path);
        $this->getJson($feed)->assertJsonCount(0, 'notifications');
        $this->get(route('notifications.index'))->assertOk()->assertDontSee('Financial Statement requested by DND');
        $this->artisan('compliance:reconcile-dnd-file-requests')->assertSuccessful();
        $this->getJson($feed)->assertJsonPath('unread', 1);
        $entry->update(['other_docs_dispatched' => 'yes']);
        $this->getJson($feed)->assertJsonCount(1, 'notifications')->assertJsonPath('unread', 1);

        $entry->update(['other_docs_dispatched' => 'not_yet']);
        $this->getJson($feed)->assertJsonPath('unread', 1);
        $company->update(['is_active' => false]);
        $this->artisan('compliance:reconcile-dnd-file-requests')->assertSuccessful();
        $this->getJson($feed)->assertJsonCount(0, 'notifications');

        $company->update(['is_active' => true]);
        $this->artisan('compliance:reconcile-dnd-file-requests')->assertSuccessful();
        $this->getJson($feed)->assertJsonPath('unread', 1);
        config(['compliance.features.dnd_document_notifications' => false]);
        $this->getJson($feed)->assertJsonCount(0, 'notifications');
    }

    public function test_requests_require_both_saved_uploads_and_confirmations(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $bir = User::factory()->bir()->create();
        $permits = User::factory()->permitsLicenses()->create();
        $company = Company::create(['legal_name' => 'Business Plan Gate', 'legal_address' => 'Manila']);
        $entry = $this->createEntry($dnd, $company, 'Gateway Manila');
        $feed = route('notifications.count');
        $birShow = route('bir.supporting-documents.show', $entry);
        $permitsShow = route('permits-licenses.sites.show', $entry->site_id);

        $this->actingAs($bir)->getJson($feed)->assertJsonCount(0, 'notifications');
        $this->get($birShow)->assertViewHas('lackingSupportingDocKeys', []);
        $this->actingAs($permits)->getJson($feed)->assertJsonCount(0, 'notifications');
        $this->get($permitsShow)->assertNotFound();

        $entry->update(['bp_status' => 'approved']);
        $this->actingAs($bir)->getJson($feed)->assertJsonCount(0, 'notifications');
        $this->actingAs($permits)->getJson($feed)->assertJsonCount(0, 'notifications');

        $this->saveRequestPrerequisites($dnd, $entry, confirmAward: false);
        $this->actingAs($bir)->getJson($feed)->assertJsonCount(0, 'notifications');
        $this->actingAs($permits)->getJson($feed)->assertJsonCount(0, 'notifications');
        $this->actingAs($dnd)->postJson(route('dnd.dealer-development.update', $entry), [
            'submit_action' => 'progress', 'section' => 'documents',
            'documents' => ['notice_of_award' => ['status' => 'signed_and_notarized']],
        ])->assertOk();
        $this->actingAs($bir)->getJson($feed)->assertJsonCount(1, 'notifications');
        $this->get($birShow)->assertViewHas('lackingSupportingDocKeys', [CorporateDocument::TYPE_FINANCIAL_STATEMENT]);
        $this->actingAs($permits)->getJson($feed)->assertJsonCount(1, 'notifications');
        $this->get($permitsShow)->assertViewHas('lackingSupportingDocKeys', array_keys(CorporateDocument::SHARED_TYPES));

        $entry->update(['bp_status' => 'submitted', 'other_docs_dispatched' => 'yes']);
        $this->artisan('compliance:reconcile-dnd-file-requests')->assertSuccessful();
        $this->actingAs($bir)->getJson($feed)->assertJsonCount(0, 'notifications');
        $this->actingAs($permits)->getJson($feed)->assertJsonCount(0, 'notifications');

        $entry->update(['bp_status' => 'approved']);
        Storage::disk('local')->delete($entry->fresh()->bpFile->file_path);
        $this->artisan('compliance:reconcile-dnd-file-requests')->assertSuccessful();
        $this->actingAs($bir)->getJson($feed)->assertJsonCount(0, 'notifications');
        $this->actingAs($permits)->getJson($feed)->assertJsonCount(0, 'notifications');
    }

    public function test_confirming_both_uploads_creates_requests_for_active_department_accounts(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $bir = User::factory()->bir()->create();
        $permits = User::factory()->permitsLicenses()->create();
        $inactivePermits = User::factory()->permitsLicenses()->inactive()->create();
        $company = Company::create(['legal_name' => 'Gateway Motors', 'legal_address' => 'Manila']);
        $entry = $this->createEntry($dnd, $company, 'Gateway Manila');
        $entry->update(['other_docs_dispatched' => 'yes']);

        $this->assertFalse($bir->notifications()->exists());
        $this->assertFalse($permits->notifications()->exists());
        $this->saveRequestPrerequisites($dnd, $entry, confirmAward: false)
            ->assertJsonPath('document_request_departments', []);
        $this->saveRequestPrerequisites($dnd, $entry)
            ->assertJsonPath('document_request_departments', ['BIR', 'Permits & Licenses']);

        $birRequest = $bir->notifications()->sole();
        $permitsRequest = $permits->notifications()->sole();
        $this->assertSame($entry->id, $birRequest->data['dealer_application_id']);
        $this->assertSame([CorporateDocument::TYPE_FINANCIAL_STATEMENT], $birRequest->data['file_types']);
        $this->assertSame(array_keys(CorporateDocument::SHARED_TYPES), $permitsRequest->data['file_types']);
        $this->assertFalse($inactivePermits->notifications()->exists());

        $birRequest->markAsRead();
        $this->saveRequestPrerequisites($dnd, $entry)
            ->assertJsonPath('document_request_departments', []);
        $this->assertNotNull($bir->notifications()->sole()->read_at);
        $this->assertSame($permitsRequest->id, $permits->notifications()->sole()->id);

        $this->postJson(route('dnd.dealer-development.update', $entry), [
            'submit_action' => 'progress', 'section' => 'documents',
            'documents' => ['notice_of_award' => ['status' => 'pending']],
        ])->assertOk();
        $this->assertFalse($bir->notifications()->exists());
        $this->assertFalse($permits->notifications()->exists());
        $this->assertNotNull($entry->refresh()->noa_file_id);
    }

    public function test_request_feedback_names_only_departments_that_received_a_request(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        User::factory()->bir()->inactive()->create();
        $permits = User::factory()->permitsLicenses()->create();
        $company = Company::create(['legal_name' => 'Gateway Motors', 'legal_address' => 'Manila']);
        $dealer = $this->createEntry($dnd, $company, 'Gateway Manila');

        $this->saveRequestPrerequisites($dnd, $dealer)
            ->assertJsonPath('document_request_departments', ['Permits & Licenses']);
        $this->assertSame($dealer->id, $permits->notifications()->sole()->data['dealer_application_id']);
    }

    public function test_stale_bir_and_permits_forms_cannot_file_evidence_under_a_replacement_applicant(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $bir = User::factory()->bir()->create();
        $permits = User::factory()->permitsLicenses()->create();
        $previous = Company::create(['legal_name' => 'Previous Applicant', 'legal_address' => 'Manila']);
        $replacement = Company::create(['legal_name' => 'New Applicant', 'legal_address' => 'Makati']);
        $entry = $this->createRequestReadyEntry($dnd, $previous, 'Dealer Changing Applicants');

        $birPage = route('bir.supporting-documents.show', $entry);
        $permitsPage = route('permits-licenses.sites.show', ['site' => $entry->site_id, 'tab' => 'supporting-documents']);
        $this->actingAs($bir)->get($birPage)->assertOk()->assertSee('name="applicant_company_id" value="'.$previous->id.'"', false);
        $this->actingAs($permits)->get($permitsPage)->assertOk()->assertSee('name="applicant_company_id" value="'.$previous->id.'"', false);
        $this->actingAs($dnd)->postJson(route('dnd.dealer-development.update', $entry), [
            'section' => 'dealer-information', 'submit_action' => 'progress', 'company_id' => (string) $replacement->id,
        ])->assertOk();

        $this->actingAs($bir)->from($birPage)->post(route('bir.supporting-documents.store', $entry), [
            'applicant_company_id' => $previous->id,
            'files' => [CorporateDocument::TYPE_FINANCIAL_STATEMENT => $this->pdf('old-statement.pdf')],
        ])->assertSessionHasErrors('applicant_company_id', null, 'uploadSupportingDocuments');
        $this->actingAs($permits)->from($permitsPage)->post(route('permits-licenses.sites.supporting-documents.store', $entry->site_id), [
            'applicant_company_id' => $previous->id,
            'files' => [CorporateDocument::TYPE_GIS => $this->pdf('old-gis.pdf')],
        ])->assertSessionHasErrors('applicant_company_id', null, 'uploadSupportingDocuments');

        $this->assertDatabaseCount('corporate_documents', 0);
        $this->assertEmpty(Storage::disk('local')->allFiles('compliance-evidence/corporate-documents'));

        $this->get($permitsPage)->assertSee('name="applicant_company_id" value="'.$replacement->id.'"', false);
        $this->post(route('permits-licenses.sites.supporting-documents.store', $entry->site_id), [
            'applicant_company_id' => $replacement->id,
            'files' => [CorporateDocument::TYPE_GIS => $this->pdf('new-gis.pdf')],
        ])->assertSessionHasNoErrors();
        $this->assertSame($replacement->id, CorporateDocument::sole()->company_id);
    }

    public function test_reassigning_the_applicant_withdraws_the_old_company_evidence_and_reopens_requests(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $bir = User::factory()->bir()->create();
        $permits = User::factory()->permitsLicenses()->create();
        $oldCompany = Company::create(['legal_name' => 'Original Applicant', 'legal_address' => 'Manila']);
        $newCompany = Company::create(['legal_name' => 'Replacement Applicant', 'legal_address' => 'Makati']);
        $entry = $this->createRequestReadyEntry($dnd, $oldCompany, 'Dealer Changing Applicants');

        $this->actingAs($bir)->post(route('bir.supporting-documents.store', $entry), [
            'applicant_company_id' => $entry->site->company_id,
            'files' => [CorporateDocument::TYPE_FINANCIAL_STATEMENT => $this->pdf('statement.pdf')],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($permits)->post(route('permits-licenses.sites.supporting-documents.store', $entry->site_id), [
            'applicant_company_id' => $entry->site->company_id,
            'files' => [
                CorporateDocument::TYPE_VAT_2303 => $this->pdf('vat.pdf'),
                CorporateDocument::TYPE_SEC_REGISTRATION => $this->pdf('sec.pdf'),
                CorporateDocument::TYPE_GIS => $this->pdf('gis.pdf'),
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $feed = route('notifications.count');
        foreach ([$bir, $permits] as $officer) {
            $this->actingAs($officer)->getJson($feed)->assertJsonCount(0, 'notifications');
        }

        $entry->update(['other_docs_dispatched' => 'yes']);
        $this->actingAs($dnd)->postJson(route('dnd.dealer-development.update', $entry), [
            'section' => 'dealer-information',
            'submit_action' => 'progress',
            'company_id' => (string) $newCompany->id,
        ])->assertOk()->assertJsonPath('documents_completed', false)->assertJsonCount(0, 'company_documents');

        $this->assertSame($newCompany->id, $entry->fresh()->site->company_id);
        $this->assertNotSame('yes', $entry->fresh()->other_docs_dispatched);
        $this->assertSame(4, $oldCompany->corporateDocuments()->where('site_id', $entry->site_id)->count());
        $this->assertSame(0, $newCompany->corporateDocuments()->count());
        $this->assertSame($newCompany->id, $bir->notifications()->sole()->data['company_id']);
        $this->assertSame($newCompany->id, $permits->notifications()->sole()->data['company_id']);
        $this->actingAs($bir)->get(route('bir.supporting-documents.show', $entry))
            ->assertViewHas('lackingSupportingDocKeys', [CorporateDocument::TYPE_FINANCIAL_STATEMENT]);
        $this->actingAs($permits)->get(route('permits-licenses.sites.show', $entry->site_id))
            ->assertViewHas('lackingSupportingDocKeys', array_keys(CorporateDocument::SHARED_TYPES));
    }

    public function test_company_folder_upload_satisfies_requests_without_overriding_site_evidence(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $permits = User::factory()->permitsLicenses()->create();
        $company = Company::create(['legal_name' => 'Shared Applicant', 'legal_address' => 'Manila']);
        $first = $this->createRequestReadyEntry($dnd, $company, 'Dealer with its own GIS');
        $second = $this->createRequestReadyEntry($dnd, $company, 'Dealer using the company GIS');

        $this->actingAs($permits)->post(route('permits-licenses.sites.supporting-documents.store', $first->site_id), [
            'applicant_company_id' => $first->site->company_id,
            'files' => [CorporateDocument::TYPE_GIS => $this->pdf('site-gis.pdf')],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->get(route('permits-licenses.sites.show', $second->site_id))
            ->assertViewHas('lackingSupportingDocKeys', array_keys(CorporateDocument::SHARED_TYPES));

        $this->actingAs(User::factory()->admin()->create())->post(route('permits-licenses.company-documents.store', $company), [
            'document_type' => CorporateDocument::TYPE_GIS,
            'document_file' => $this->pdf('company-gis.pdf'),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($permits);
        $missing = [CorporateDocument::TYPE_VAT_2303, CorporateDocument::TYPE_SEC_REGISTRATION];
        foreach ([$first, $second] as $entry) {
            $this->get(route('permits-licenses.sites.show', $entry->site_id))->assertViewHas('lackingSupportingDocKeys', $missing);
        }
        $this->get(route('permits-licenses.dealer-compliance.index', ['document_request' => 'received']))
            ->assertOk()->assertViewHas('rows', fn ($rows) => $rows->pluck('documentRequests.received.count')->all() === [2, 2]);
        $this->getJson(route('notifications.count'))->assertOk()->assertJsonCount(2, 'notifications');
        foreach ($permits->notifications()->get() as $notification) {
            $this->assertSame($missing, $notification->data['file_types']);
        }

        $this->actingAs($dnd);
        foreach ([$first, $second] as $entry) {
            $expectedScope = $entry->is($first) ? $first->site_id : null;
            $document = $company->currentCorporateDocuments()->where('site_id', $expectedScope)->sole();
            $this->get(route('dnd.dealer-development.edit', $entry))->assertOk()
                ->assertViewHas('companyDocumentsByCompany', fn (array $byCompany) => array_column($byCompany[$company->id], 'id') === [(string) $document->id]);
        }
        $this->getJson(route('notifications.count'))->assertJsonCount(2, 'notifications');

        $siteDocument = $company->currentCorporateDocuments()->where('site_id', $first->site_id)->sole();
        Storage::disk('local')->delete($siteDocument->file_path);
        $this->actingAs($permits)->get(route('permits-licenses.sites.show', $first->site_id))
            ->assertViewHas('lackingSupportingDocKeys', array_keys(CorporateDocument::SHARED_TYPES));
        $this->get(route('permits-licenses.sites.show', $second->site_id))
            ->assertViewHas('lackingSupportingDocKeys', $missing);
    }

    public function test_company_wide_financial_statement_resolves_requests_for_its_company(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $bir = User::factory()->bir()->create();
        $admin = User::factory()->admin()->create();
        $company = Company::create(['legal_name' => 'Company with Shared Statement', 'legal_address' => 'Manila']);
        $other = Company::create(['legal_name' => 'Company without Statement', 'legal_address' => 'Makati']);
        $first = $this->createRequestReadyEntry($dnd, $company, 'First Dealer');
        $second = $this->createRequestReadyEntry($dnd, $company, 'Second Dealer');
        $unrelated = $this->createRequestReadyEntry($dnd, $other, 'Unrelated Dealer');

        $feed = route('notifications.count');
        $this->actingAs($bir)->getJson($feed)->assertJsonPath('unread', 3);
        $this->actingAs($admin)->post(route('permits-licenses.company-documents.store', $company), [
            'document_type' => CorporateDocument::TYPE_FINANCIAL_STATEMENT,
            'document_file' => $this->pdf('company-statement.pdf'),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($bir)->getJson($feed)->assertJsonPath('unread', 1);
        $this->assertSame($unrelated->id, $bir->notifications()->sole()->data['dealer_application_id']);
        foreach ([$first, $second] as $entry) {
            $this->get(route('bir.supporting-documents.show', $entry))
                ->assertViewHas('lackingSupportingDocKeys', []);
        }
        $this->get(route('bir.supporting-documents.show', $unrelated))
            ->assertViewHas('lackingSupportingDocKeys', [CorporateDocument::TYPE_FINANCIAL_STATEMENT]);
    }

    private function createRequestReadyEntry(User $owner, Company $company, string $dealer): DealerApplication
    {
        $entry = $this->createEntry($owner, $company, $dealer);
        $this->saveRequestPrerequisites($owner, $entry);

        return $entry->refresh();
    }

    private function saveRequestPrerequisites(User $owner, DealerApplication $entry, bool $confirmAward = true): TestResponse
    {
        return $this->actingAs($owner)->post(route('dnd.dealer-development.update', $entry), [
            'payload' => json_encode([
                'submit_action' => 'progress',
                'section' => 'documents',
                'documents' => [
                    'business_plan' => ['status' => 'approved'],
                    'notice_of_award' => ['status' => $confirmAward ? 'signed_and_notarized' : 'pending'],
                ],
            ], JSON_THROW_ON_ERROR),
            'files' => [
                'bp_final_file_input' => $this->pdf('business-plan.pdf'),
                'noa_award_file_input' => $this->pdf('notice-of-award.pdf'),
            ],
        ], ['Accept' => 'application/json'])->assertOk();
    }

    private function createEntry(User $owner, Company $company, string $dealer): DealerApplication
    {
        $this->actingAs($owner)->postJson(route('dnd.dealer-development.store'), [
            'company_id' => (string) $company->id,
            'company_name' => $company->legal_name,
            'dealer_name' => $dealer,
            'section' => 'dealer-information',
            'submit_action' => 'draft',
        ])->assertOk();

        return DealerApplication::latest('id')->firstOrFail();
    }

    private function documentsUrl(DealerApplication $entry): string
    {
        return route('dnd.dealer-development.edit', ['dealerApplication' => $entry, 'section' => 'documents']).'#part-d-other-documents';
    }

    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n{$name}\n%%EOF");
    }
}
