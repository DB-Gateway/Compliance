<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
            'files' => [CorporateDocument::TYPE_FINANCIAL_STATEMENT => $this->pdf('statement.pdf')],
        ])->assertRedirect();

        $items = $this->actingAs($owner)->getJson(route('notifications.count'))
            ->assertOk()
            ->assertJsonPath('unread', 1)
            ->assertJsonPath('notifications.0.title', 'Financial Statement available')
            ->assertJsonPath('notifications.0.message', 'BIR added this file for Test Motor Company Inc.')
            ->assertJsonPath('notifications.0.action_url', $this->documentsUrl($newest))
            ->assertJsonCount(1, 'notifications')
            ->json('notifications');

        $this->actingAs($otherOwner)->getJson(route('notifications.count'))
            ->assertJsonPath('unread', 1)
            ->assertJsonPath('notifications.0.action_url', $this->documentsUrl($otherEntry));
        $this->post(route('notifications.item-read', $items[0]['id']))->assertNotFound();

        $this->actingAs($owner)->get($this->documentsUrl($newest))
            ->assertOk()
            ->assertSee('aria-controls="documents-content" aria-expanded="true"', false)
            ->assertSee('id="part-d-other-documents"', false);
        $this->post($items[0]['read_url'])->assertRedirect($this->documentsUrl($newest));
        $this->getJson(route('notifications.count'))->assertJsonPath('unread', 0);

        $this->actingAs($bir)->post(route('bir.supporting-documents.store', $first), [
            'files' => [CorporateDocument::TYPE_FINANCIAL_STATEMENT => $this->pdf('corrected-statement.pdf')],
        ])->assertRedirect();

        $this->actingAs($owner)->get(route('notifications.index'))
            ->assertSee('Financial Statement updated')
            ->assertSee('BIR uploaded a new version for Test Motor Company Inc.');
        $this->assertSame(1, $owner->unreadNotifications()->count());
        $this->assertSame(2, $otherOwner->unreadNotifications()->count());
        foreach ([$unrelated, $suspended, $formerOwner, $bir] as $user) {
            $this->assertFalse($user->notifications()->exists());
        }
    }

    public function test_permits_upload_paths_notify_for_required_company_files(): void
    {
        Storage::fake('local');
        $owner = User::factory()->dnd()->create();
        $permits = User::factory()->permitsLicenses()->create();
        $company = Company::create(['legal_name' => 'Test Motor Company', 'legal_address' => 'Makati City']);
        $entry = $this->createEntry($owner, $company, 'Test Dealer');

        $this->actingAs($permits)->post(route('permits-licenses.sites.supporting-documents.store', $entry->site_id), [
            'files' => [
                CorporateDocument::TYPE_VAT_2303 => $this->pdf('vat.pdf'),
                CorporateDocument::TYPE_SEC_REGISTRATION => $this->pdf('sec.pdf'),
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        foreach ([CorporateDocument::TYPE_GIS, CorporateDocument::TYPE_SECRETARY_CERTIFICATE] as $type) {
            $this->post(route('permits-licenses.corporate-documents.store'), [
                'company_id' => $company->id,
                'document_type' => $type,
                'document_file' => $this->pdf("{$type}.pdf"),
            ])->assertSessionHasNoErrors()->assertRedirect();
        }

        $items = $this->actingAs($owner)->getJson(route('notifications.count'))
            ->assertOk()->assertJsonPath('unread', 3)->json('notifications');
        $this->assertEqualsCanonicalizing(['VAT Form 2303 available', 'SEC Registration available', 'GIS available'], array_column($items, 'title'));
        $this->assertSame(['Permits & Licenses added this file for Test Motor Company.'], array_values(array_unique(array_column($items, 'message'))));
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
            'files' => [CorporateDocument::TYPE_FINANCIAL_STATEMENT => UploadedFile::fake()->create('invalid.txt')],
        ])->assertSessionHasErrors('files.financial_statement', null, 'uploadSupportingDocuments');
        $this->assertDatabaseCount('notifications', 0);

        config(['compliance.features.dnd_document_notifications' => false]);
        $this->post($url, [
            'files' => [CorporateDocument::TYPE_FINANCIAL_STATEMENT => $this->pdf('statement.pdf')],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('corporate_documents', 1);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_permits_inbox_bundles_missing_files_for_each_dealer_and_preserves_read_state(): void
    {
        Storage::fake('local');
        $officer = User::factory()->dnd()->create();
        $company = Company::create(['legal_name' => 'Dealer Company', 'legal_address' => 'Manila']);
        $entry = $this->createEntry($officer, $company, 'DND Dealer');
        $permits = User::factory()->permitsLicenses()->create();
        $url = route('permits-licenses.sites.show', ['site' => $entry->site_id, 'tab' => 'supporting-documents']);
        $feed = route('notifications.count');
        $item = $this->actingAs($permits)->getJson($feed)->assertOk()->assertJsonPath('unread', 1)
            ->assertJsonCount(1, 'notifications')->assertJsonPath('notifications.0.action_url', $url)
            ->json('notifications.0');
        foreach (CorporateDocument::SHARED_TYPES as $label) {
            $this->assertStringContainsString($label, $item['message']);
        }
        $this->assertStringNotContainsString('Financial Statement', $item['message']);
        $this->post($item['read_url'])->assertRedirect($url);
        $this->actingAs($officer)->postJson(route('dnd.dealer-development.update', $entry), [
            'company_id' => (string) $company->id,
            'dealer_name' => 'DND Dealer',
            'section' => 'dealer-information',
            'submit_action' => 'draft',
        ])->assertOk();
        $this->actingAs($permits)->getJson($feed)->assertJsonPath('unread', 0)->assertJsonCount(1, 'notifications');

        $this->post(route('permits-licenses.sites.supporting-documents.store', $entry->site_id), [
            'files' => ['vat_2303' => $this->pdf('vat.pdf'), 'gis' => $this->pdf('gis.pdf')],
        ])->assertSessionHasNoErrors();
        $this->get(route('notifications.index'))->assertOk()->assertSee('SEC Registration')->assertDontSee('VAT Registration');
        $this->getJson($feed)->assertJsonPath('notifications.0.id', $item['id'])->assertJsonPath('unread', 0);
        $second = User::factory()->permitsLicenses()->create();
        $single = $this->actingAs($second)->getJson($feed)->assertJsonCount(1, 'notifications')
            ->assertJsonPath('unread', 1)->json('notifications.0');
        $this->assertStringContainsString('SEC Registration', $single['message']);
        $this->assertStringNotContainsString('GIS', $single['message']);

        $this->post(route('permits-licenses.sites.supporting-documents.store', $entry->site_id), [
            'files' => ['sec_registration' => $this->pdf('sec.pdf')],
        ])->assertSessionHasNoErrors();
        $this->getJson($feed)->assertJsonCount(0, 'notifications')->assertJsonPath('unread', 0);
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
