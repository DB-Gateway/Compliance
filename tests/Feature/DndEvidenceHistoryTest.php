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

        $response = $this->get(route('dnd.dealer-development.completed', $entry))->assertOk()
            ->assertDontSee('Dispatched Document Versions')
            ->assertSee($replacement->original_file_name)
            ->assertDontSee('No document versions were recorded for this dispatch.');
        $historyRows = $response->viewData('dispatchHistory');
        $history = collect($historyRows[0]['documents'])->firstWhere('type', $statement->document_type);
        $this->assertSame(route('corporate-documents.download', $statement), $history['download_url']);
        $this->assertSame(1, $history['version_number']);
        $this->assertSame(route('dnd.dealer-development.files.download', [$entry->fresh()->sec_cert_file_id, 'download' => 1]),
            $historyRows[0]['authorization_download_url']);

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

        $this->get(route('dnd.dealer-development.completed', $entry))->assertOk()
            ->assertDontSee('No document versions were recorded for this dispatch.')
            ->assertViewHas('companyDocumentsByCompany', fn (array $companies) => $companies[(string) $entry->site->company_id][0]['file_name'] === $statement->original_file_name)
            ->assertViewHas('dispatchHistory', [])
            ->assertViewHas('dispatchWithoutVersions', true);
    }

    public function test_lease_end_date_survives_section_and_completed_entry_saves(): void
    {
        Storage::fake('local');
        $this->travelTo(now('Asia/Manila')->setDate(2026, 12, 22));
        $entry = $this->createAwardedEntry();
        $url = route('dnd.dealer-development.update', $entry);
        $edit = route('dnd.dealer-development.edit', $entry);
        $this->post($url, [
            'submit_action' => 'progress', 'section' => 'lease-details',
            'lease' => [
                'start_date' => '2026-12-03', 'end_date' => '2026-12-31',
                'pretermination_date' => '2026-12-30', 'monthly_rent' => '10000',
            ],
            'files' => ['lease_contract_file_input' => $this->pdf('original.pdf')],
        ], ['Accept' => 'application/json'])->assertOk();
        $lease = $entry->site->lease;
        $contract = $lease->lease_contract_file_id;
        $this->assertNotNull($contract);

        foreach (['incomplete' => '2027-12-31', 'completed' => '2028-11-30'] as $status => $end) {
            $entry->update(['status' => $status]);
            $scope = $status === 'completed' ? 'all' : 'lease-details';
            $form = $this->get($edit)->assertOk();
            $payload = [
                'submit_action' => 'progress',
                'section' => $status === 'completed' ? 'project-plan-billing' : 'lease-details',
                'section_scope' => $scope,
                'section_revision' => $form->viewData('sectionRevisions')[$scope],
                'lease' => ['end_date' => $end],
            ];
            $this->postJson($url, array_replace($payload, ['lease' => ['end_date' => '2026-12-29']]))
                ->assertUnprocessable()->assertJsonValidationErrors('lease.pretermination_date');
            $this->postJson($url, $payload)->assertOk()->assertJsonPath('lease_after_save.end_date', $end);
            $this->assertSame($end, $lease->refresh()->end_date->toDateString());
            $this->assertSame('2026-12-30', $lease->applicableEndDate()->toDateString());
            $this->assertSame('2026-12-03', $lease->start_date->toDateString());
            $this->assertSame($contract, $lease->lease_contract_file_id);
            $this->assertNull($lease->renewal_draft);
            $this->assertSame($end, $this->get($edit)->assertOk()->viewData('formState')['lease']['end_date']);
            $this->postJson($url, $payload)->assertConflict();
        }
    }

    public function test_correcting_signed_lease_expiry_updates_the_current_term(): void
    {
        Storage::fake('local');
        $entry = $this->createAwardedEntry();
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
        $entry = $this->createAwardedEntry();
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
        $entry = $this->createAwardedEntry();
        $url = route('dnd.dealer-development.update', $entry);
        $save = fn (array $lease, array $files = []) => $this->post($url, [
            'payload' => json_encode(['submit_action' => 'progress', 'section' => 'lease-details', 'lease' => $lease], JSON_THROW_ON_ERROR),
            'files' => $files,
        ], ['Accept' => 'application/json'])->assertOk();

        $save(['start_date' => '2023-01-01', 'end_date' => '2027-05-31', 'monthly_rent' => '30000'], [
            'lease_contract_file_input' => $this->pdf('original.pdf'),
            'tax_declaration_file_input' => $this->pdf('original-tax.pdf'),
            'rpt_file_input' => $this->pdf('original-rpt.pdf'),
            'lease_site_plan_input' => $this->pdf('original-site-plan.pdf'),
        ]);
        $lease = $entry->site->lease()->firstOrFail();
        $initialFileId = $lease->lease_contract_file_id;
        $ancillary = ['tax_declaration_file_id', 'rpt_file_id', 'site_plan_file_id'];
        $initialAncillary = $lease->only($ancillary);
        $save(['renewal_intent' => 'extend', 'renewal_duration_months' => '6']);
        $save([], [
            'tax_declaration_file_input' => $this->pdf('extension-tax.pdf'),
            'rpt_file_input' => $this->pdf('extension-rpt.pdf'),
            'lease_site_plan_input' => $this->pdf('extension-site-plan.pdf'),
        ]);
        $this->assertSame($initialAncillary, $lease->refresh()->only($ancillary));
        $draftAncillary = array_intersect_key($lease->renewal_draft, $initialAncillary);
        $this->assertCount(3, $draftAncillary);
        $this->assertSame([], array_intersect($initialAncillary, $draftAncillary));
        $this->get(route('dnd.dealer-development.edit', $entry))->assertOk()
            ->assertViewHas('initialFiles', fn (array $files) => $files['tax_declaration_file_input']['name'] === 'extension-tax.pdf');
        $entry->update(['status' => 'completed']);
        $this->get(route('dnd.dealer-development.completed', $entry))->assertOk()
            ->assertViewHas('initialFiles', fn (array $files) => $files['tax_declaration_file_input']['name'] === 'original-tax.pdf');
        $entry->update(['status' => 'incomplete']);
        $save(['monthly_rent' => '45000']);
        $this->assertSame('30000.00', $lease->refresh()->monthly_rent);
        $save([], ['lease_contract_file_input' => $this->pdf('extension.pdf')]);
        $this->assertSame($initialFileId, $lease->refresh()->lease_contract_file_id);
        $this->assertSame('2027-05-31', $lease->end_date->toDateString());
        $this->assertSame('extend', $lease->renewal_intent);

        $save(['end_date' => '2027-02-28']);
        $this->assertSame($initialFileId, $lease->refresh()->lease_contract_file_id);
        $this->assertSame('2027-05-31', $lease->end_date->toDateString());
        $this->assertSame(0, $lease->priorTerms()->count());

        $save(['end_date' => '2027-11-30']);
        $this->assertNotSame($initialFileId, $lease->refresh()->lease_contract_file_id);
        $this->assertSame('2027-11-30', $lease->end_date->toDateString());
        $this->assertSame('45000.00', $lease->monthly_rent);
        $this->assertNull($lease->renewal_intent);
        $this->assertNull($lease->renewal_draft);
        $this->assertEquals($draftAncillary, $lease->only($ancillary));
        $prior = $lease->priorTerms()->sole()->terms;
        $this->assertSame('30000.00', $prior['monthly_rent']);
        $this->assertEquals($initialAncillary, array_intersect_key($prior, $initialAncillary));

        $save(['renewal_intent' => 'renew', 'renewal_duration_months' => '12']);
        $save([], ['tax_declaration_file_input' => $this->pdf('abandoned-tax.pdf')]);
        $this->assertNotNull($lease->refresh()->renewal_draft);
        $save(['renewal_intent' => 'end']);
        $this->assertNull($lease->refresh()->renewal_draft);
        $this->assertEquals($draftAncillary, $lease->only($ancillary));
        $this->assertSame(1, $lease->priorTerms()->count());
    }

    private function createAwardedEntry(): DealerApplication
    {
        $entry = $this->createEntry(User::factory()->dnd()->create());
        $this->post(route('dnd.dealer-development.update', $entry), [
            'section' => 'documents', 'submit_action' => 'progress',
            'documents' => [
                'business_plan' => ['status' => 'approved'],
                'notice_of_award' => ['status' => 'signed_and_notarized'],
            ],
            'files' => [
                'bp_final_file_input' => $this->pdf('plan.pdf'),
                'noa_award_file_input' => $this->pdf('award.pdf'),
            ],
        ], ['Accept' => 'application/json'])->assertOk();

        return $entry;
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
