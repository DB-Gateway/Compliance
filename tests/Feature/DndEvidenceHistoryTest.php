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

class DndEvidenceHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_reassignment_requires_fresh_applicant_authorization_and_agreement(): void
    {
        Storage::fake('local');
        $entry = $this->createEntry(User::factory()->dnd()->create());
        $url = route('dnd.dealer-development.update', $entry);
        $originalCompany = $entry->site->company;
        $newCompany = Company::create(['legal_name' => 'Replacement Applicant', 'legal_address' => 'Manila']);
        foreach (CorporateDocument::BIR_TYPES + CorporateDocument::SHARED_TYPES as $type => $label) {
            $this->fileCorporateDocument($originalCompany, $entry->site_id, $type, 1);
            $this->fileCorporateDocument($newCompany, $entry->site_id, $type, 2);
        }
        $save = fn (array $documents, array $files = []) => $this->post($url, [
            'payload' => json_encode(['submit_action' => 'progress', 'section' => 'documents', 'documents' => $documents], JSON_THROW_ON_ERROR),
            'files' => $files,
        ], ['Accept' => 'application/json']);
        $dispatch = ['other_documents' => ['dispatched' => 'yes']];
        $save($dispatch + ['business_plan' => ['status' => 'approved'], 'notice_of_award' => ['status' => 'signed_and_notarized']], [
            'bp_final_file_input' => $this->pdf('plan.pdf'), 'noa_award_file_input' => $this->pdf('award.pdf'),
            'sc_notarized_file_input' => $this->pdf('old-authorization.pdf'), 'da_executed_file_input' => $this->pdf('old-agreement.pdf'),
        ])->assertOk();
        $entry->refresh();
        $oldAuthorization = $entry->sec_cert_file_id;
        $oldAgreement = $entry->da_file_id;

        $this->postJson($url, ['submit_action' => 'progress', 'section' => 'dealer-information', 'company_id' => (string) $newCompany->id])
            ->assertOk()->assertJsonPath('documents_after_company_change.secretary_certificate.notarized_file', '')
            ->assertJsonPath('documents_after_company_change.dealer_agreement.executed_file', '');
        $this->assertNull($entry->refresh()->sec_cert_file_id);
        $this->assertNull($entry->da_file_id);
        $this->assertSame($oldAuthorization, $entry->corporate_dispatch_history[0]['authorization_file_id']);
        $this->assertDatabaseHas('site_files', ['id' => $oldAgreement]);
        $save($dispatch)->assertJsonValidationErrors('documents.other_documents.dispatched');
        $save($dispatch, ['sc_notarized_file_input' => $this->pdf('new-authorization.pdf')])->assertOk();
        $save([], ['da_executed_file_input' => $this->pdf('new-agreement.pdf')])->assertOk();
        $entry->refresh();
        $this->assertSame($newCompany->id, $entry->corporate_dispatch_history[1]['company_id']);
        $this->assertSame($entry->sec_cert_file_id, $entry->corporate_dispatch_history[1]['authorization_file_id']);
        $this->assertNotSame($oldAuthorization, $entry->sec_cert_file_id);
        $this->assertNotSame($oldAgreement, $entry->da_file_id);
    }

    public function test_dispatch_keeps_the_exact_statement_version_after_bir_replaces_it(): void
    {
        Storage::fake('local');
        $dnd = User::factory()->dnd()->create();
        $entry = $this->createEntry($dnd);
        $url = route('dnd.dealer-development.update', $entry);
        $site = $entry->site;
        $company = $site->company;
        $package = [];
        foreach (CorporateDocument::BIR_TYPES + CorporateDocument::SHARED_TYPES as $type => $label) {
            $package[$type] = $this->fileCorporateDocument($company, $site->id, $type, 1);
        }

        $this->post($url, [
            'payload' => json_encode([
                'submit_action' => 'progress', 'section' => 'documents',
                'documents' => [
                    'business_plan' => ['status' => 'approved'],
                    'notice_of_award' => ['status' => 'signed_and_notarized'],
                    'other_documents' => ['dispatched' => 'yes'],
                ],
            ], JSON_THROW_ON_ERROR),
            'files' => [
                'bp_final_file_input' => $this->pdf('plan.pdf'),
                'noa_award_file_input' => $this->pdf('award.pdf'),
                'sc_notarized_file_input' => $this->pdf('authorization.pdf'),
            ],
        ], ['Accept' => 'application/json'])->assertOk();

        $statement = $package[CorporateDocument::TYPE_FINANCIAL_STATEMENT];
        $statement->update(['is_current' => false]);
        $replacement = $this->fileCorporateDocument($company, $site->id, $statement->document_type, 2);
        $entry->update(['status' => 'completed']);

        $dossier = $this->get(route('dnd.dealer-development.completed', $entry))->assertOk()->viewData('dossier');
        $current = collect($dossier['documents']['corporate_rows'])->firstWhere('type', $statement->document_type);
        $history = collect($dossier['documents']['dispatch_history'][0]['documents'])->firstWhere('type', $statement->document_type);
        $this->assertSame(route('corporate-documents.download', $replacement), $current['files'][0]['download_url']);
        $this->assertSame('On File', $current['status_date']);
        $this->assertSame(route('corporate-documents.download', $statement), $history['download_url']);
        $this->assertSame(1, $history['version_number']);
        $this->assertSame(route('dnd.dealer-development.files.download', [$entry->fresh()->sec_cert_file_id, 'download' => 1]),
            $dossier['documents']['dispatch_history'][0]['authorization_download_url']);

        $this->postJson($url, ['submit_action' => 'progress', 'section' => 'documents', 'documents' => [
            'other_documents' => ['dispatched' => 'not_yet'],
        ]])->assertOk();
        $this->postJson($url, ['submit_action' => 'progress', 'section' => 'documents', 'documents' => [
            'other_documents' => ['dispatched' => 'yes'],
        ], 'corporate_dispatch_document_ids' => array_values(array_map(fn ($doc) => $doc->id, $package))])->assertConflict();
        $this->assertCount(1, $entry->refresh()->corporate_dispatch_history);
    }

    public function test_legacy_dispatch_shows_its_date_without_claiming_current_versions_were_sent(): void
    {
        Storage::fake('local');
        $entry = $this->createEntry(User::factory()->dnd()->create());
        $entry->update(['status' => 'completed', 'other_docs_dispatched' => 'yes', 'other_docs_dispatched_date' => '2026-11-01']);
        $statement = $this->fileCorporateDocument($entry->site->company, $entry->site_id, CorporateDocument::TYPE_FINANCIAL_STATEMENT, 2);

        $dossier = $this->get(route('dnd.dealer-development.completed', $entry))->assertOk()
            ->assertSee('No document versions were recorded for this dispatch.')->viewData('dossier');
        $this->assertSame([], $dossier['documents']['dispatch_history']);
        $this->assertTrue($dossier['documents']['dispatch_without_versions']);
        $current = collect($dossier['documents']['corporate_rows'])->firstWhere('type', $statement->document_type);
        $this->assertSame('On File', $current['status_date']);
    }

    public function test_correcting_signed_lease_expiry_updates_the_current_term(): void
    {
        Storage::fake('local');
        $entry = $this->createEntry(User::factory()->dnd()->create());
        $url = route('dnd.dealer-development.update', $entry);
        $save = fn (array $lease, array $files = []) => $this->post($url, [
            'payload' => json_encode(['submit_action' => 'progress', 'section' => 'lease-details', 'lease' => $lease], JSON_THROW_ON_ERROR),
            'files' => $files,
        ], ['Accept' => 'application/json'])->assertOk();

        $save(['start_date' => '2026-12-01', 'end_date' => '2027-12-01', 'monthly_rent' => '10000'], [
            'lease_contract_file_input' => $this->pdf('original.pdf'),
        ]);
        $save(['end_date' => '2031-11-30']);
        $lease = $entry->site->lease()->firstOrFail();
        $this->assertSame('2031-11-30', $lease->end_date->toDateString());
        $this->assertNull($lease->renewal_draft);
        $this->assertSame(0, $lease->priorTerms()->count());

        // Recover a correction that an earlier save left in the renewal draft.
        $draft = $lease->termSnapshot();
        $draft['end_date'] = '2032-11-30';
        $lease->update(['renewal_draft' => $draft]);
        $save(['end_date' => '2032-11-30']);
        $this->assertSame('2032-11-30', $lease->refresh()->end_date->toDateString());
        $this->assertNull($lease->renewal_draft);
    }

    public function test_signed_renewal_keeps_the_prior_term_when_dates_autosave_before_upload(): void
    {
        Storage::fake('local');
        $entry = $this->createEntry(User::factory()->dnd()->create());
        $url = route('dnd.dealer-development.update', $entry);
        $save = fn (array $lease, array $files = []) => $this->post($url, [
            'payload' => json_encode(['submit_action' => 'progress', 'section' => 'lease-details', 'lease' => $lease], JSON_THROW_ON_ERROR),
            'files' => $files,
        ], ['Accept' => 'application/json'])->assertOk();

        $save(['start_date' => '2023-01-01', 'end_date' => '2026-12-31', 'monthly_rent' => '30000'], [
            'lease_contract_file_input' => $this->pdf('original.pdf'),
        ]);
        $lease = $entry->site->lease()->firstOrFail();
        $firstFileId = $lease->lease_contract_file_id;

        $save(['start_date' => '2027-01-01', 'end_date' => '2030-12-31', 'monthly_rent' => '45000']);
        $this->assertSame('2026-12-31', $lease->refresh()->end_date->toDateString());
        $this->get(route('dnd.dealer-development.edit', $entry))->assertOk()
            ->assertViewHas('formState', fn (array $form) => $form['lease']['end_date'] === '2030-12-31');

        $save([], ['lease_contract_file_input' => $this->pdf('renewed.pdf')]);
        $this->assertSame('2030-12-31', $lease->refresh()->end_date->toDateString());
        $this->assertSame('45000.00', $lease->monthly_rent);
        $prior = $lease->priorTerms()->sole();
        $this->assertSame('2026-12-31', $prior->terms['end_date']);
        $this->assertSame('30000.00', $prior->terms['monthly_rent']);
        $this->assertSame($firstFileId, $prior->terms['lease_contract_file_id']);
        $this->get(route('dnd.dealer-development.files.download', $firstFileId))->assertOk();
        $entry->update(['status' => 'completed']);
        $this->get(route('dnd.dealer-development.completed', $entry))->assertOk()->assertSee('Prior Signed Lease Terms');
    }

    public function test_signed_replacement_can_be_filed_before_the_new_expiry_without_switching_the_current_term(): void
    {
        Storage::fake('local');
        $this->travelTo(now('Asia/Manila')->setDate(2026, 12, 14));
        $entry = $this->createEntry(User::factory()->dnd()->create());
        $url = route('dnd.dealer-development.update', $entry);
        $save = fn (array $lease, array $files = []) => $this->post($url, [
            'payload' => json_encode(['submit_action' => 'progress', 'section' => 'lease-details', 'lease' => $lease], JSON_THROW_ON_ERROR),
            'files' => $files,
        ], ['Accept' => 'application/json'])->assertOk();

        $save(['start_date' => '2023-01-01', 'end_date' => '2027-05-31', 'monthly_rent' => '30000'], [
            'lease_contract_file_input' => $this->pdf('original.pdf'),
        ]);
        $lease = $entry->site->lease()->firstOrFail();
        $initialFileId = $lease->lease_contract_file_id;
        $save(['renewal_intent' => 'extend', 'renewal_duration_months' => '6']);
        $save(['monthly_rent' => '45000']);
        $this->assertSame('30000.00', $lease->refresh()->monthly_rent);
        $save([], ['lease_contract_file_input' => $this->pdf('extension.pdf')]);
        $this->assertSame($initialFileId, $lease->refresh()->lease_contract_file_id);
        $this->assertSame('2027-05-31', $lease->end_date->toDateString());
        $this->assertSame('extend', $lease->renewal_intent);

        $save(['end_date' => '2027-11-30']);
        $this->assertNotSame($initialFileId, $lease->refresh()->lease_contract_file_id);
        $this->assertSame('2027-11-30', $lease->end_date->toDateString());
        $this->assertSame('45000.00', $lease->monthly_rent);
        $this->assertNull($lease->renewal_intent);
        $this->assertNull($lease->renewal_draft);
        $this->assertSame('30000.00', $lease->priorTerms()->sole()->terms['monthly_rent']);
    }

    private function createEntry(User $dnd): DealerApplication
    {
        config(['compliance.features.permits_licenses' => true]);
        $company = Company::create(['legal_name' => 'Audit Applicant', 'legal_address' => 'Manila']);
        $response = $this->actingAs($dnd)->postJson(route('dnd.dealer-development.store'), [
            'submit_action' => 'progress', 'company_id' => (string) $company->id, 'dealer_name' => 'Audit Dealer',
        ])->assertOk();

        return DealerApplication::findOrFail($response->json('dealer_application_id'));
    }

    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\nEvidence {$name}\n%%EOF");
    }

    private function fileCorporateDocument(Company $company, int $siteId, string $type, int $version): CorporateDocument
    {
        $path = "synthetic/{$type}-{$version}.pdf";
        Storage::disk('local')->put($path, "%PDF-1.4\nEvidence {$type} {$version}\n%%EOF");

        return $company->corporateDocuments()->create([
            'site_id' => $siteId, 'document_type' => $type, 'version_number' => $version,
            'document_label' => CorporateDocument::TYPES[$type], 'file_path' => $path,
            'original_file_name' => basename($path), 'mime_type' => 'application/pdf', 'file_sha256' => str_repeat('a', 64),
        ]);
    }
}
