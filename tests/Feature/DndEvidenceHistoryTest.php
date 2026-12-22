<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\SitePermit;
use App\Models\User;
use App\Notifications\BusinessPermitFilesReceived;
use App\Services\Dnd\DocumentDirectory;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DndEvidenceHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_unrelated_save_keeps_missing_plan_and_award_references(): void
    {
        Storage::fake('local');
        $dealer = $this->createAwardedEntry()->refresh();
        $planId = $dealer->bp_file_id;
        $awardId = $dealer->noa_file_id;
        Storage::disk('local')->delete($dealer->bpFile->file_path);
        Storage::disk('local')->delete($dealer->noaFile->file_path);

        $this->postJson(route('dnd.dealer-development.update', $dealer), [
            'section' => 'dealer-information', 'submit_action' => 'progress',
            'remarks' => 'Keep reviewing the missing files.',
        ])->assertOk();

        $dealer->refresh();
        $this->assertSame($planId, $dealer->bp_file_id);
        $this->assertSame('approved', $dealer->bp_status);
        $this->assertSame($awardId, $dealer->noa_file_id);
        $this->assertSame('signed_and_notarized', $dealer->noa_status);
        $this->assertTrue($dealer->site->files()->whereKey($planId)->exists());
        $this->assertTrue($dealer->site->files()->whereKey($awardId)->exists());
        $this->assertFalse($dealer->hasUploadedBusinessPlan());
        $this->assertFalse($dealer->hasUploadedNoticeOfAward());

        $edit = $this->get(route('dnd.dealer-development.edit', $dealer))->assertOk();
        $this->assertSame('plan.pdf', $edit->viewData('formState')['documents']['business_plan']['final_plan_file']);
        $this->assertSame('award.pdf', $edit->viewData('formState')['documents']['notice_of_award']['award_file']);
        $this->assertFalse($edit->viewData('initialFiles')['bp_final_file_input']['available']);
        $this->assertFalse($edit->viewData('initialFiles')['noa_award_file_input']['available']);
        $this->assertNotContains('documents', $edit->viewData('savedCompleteSections'));

        $listing = $this->get(route('dnd.dealer-development.index'))->assertOk()->viewData('entries')
            ->firstWhere('dealer_application_id', $dealer->id);
        $this->assertSame('', $listing['state']['documents']['business_plan']['final_plan_file']);
        $this->assertSame('', $listing['state']['documents']['notice_of_award']['award_file']);
        $this->assertNotContains('documents', $listing['completed_section_ids']);
    }

    public function test_explicit_document_removal_still_clears_plan_and_award(): void
    {
        Storage::fake('local');
        $dealer = $this->createAwardedEntry()->refresh();

        $this->postJson(route('dnd.dealer-development.update', $dealer), [
            'section' => 'documents', 'submit_action' => 'progress',
            'documents' => [
                'business_plan' => ['status' => '', 'final_plan_file' => ''],
                'notice_of_award' => ['status' => 'pending', 'award_file' => ''],
            ],
        ])->assertOk();

        $dealer->refresh();
        $this->assertNull($dealer->bp_file_id);
        $this->assertNull($dealer->noa_file_id);
    }

    public function test_completed_save_reopens_when_required_evidence_is_missing(): void
    {
        Storage::fake('local');
        $dealer = $this->createCompletedEntry();
        $certificateId = $dealer->sec_cert_file_id;
        Storage::disk('local')->delete($dealer->secCertFile->file_path);

        $this->postJson(route('dnd.dealer-development.update', $dealer), [
            'section' => 'dealer-information', 'submit_action' => 'progress',
            'section_scope' => 'all',
            'remarks' => 'Review the missing certificate.',
        ])->assertOk()->assertJson(['status' => 'incomplete', 'documents_completed' => false]);

        $dealer->refresh();
        $this->assertSame('incomplete', $dealer->status);
        $this->assertSame($certificateId, $dealer->sec_cert_file_id);
        $this->get(route('dnd.dealer-development.completed', $dealer))->assertNotFound();
    }

    public function test_edit_keeps_missing_project_file_references_while_completion_stays_incomplete(): void
    {
        Storage::fake('local');
        $dealer = $this->createCompletedEntry();
        $permitId = $dealer->site->projectPlan->building_permit_file_id;
        $permit = $dealer->site->files()->findOrFail($permitId);
        Storage::disk('local')->delete($permit->file_path);

        $edit = $this->actingAs($dealer->creator)->get(route('dnd.dealer-development.edit', $dealer))->assertOk();
        $this->assertSame('building.pdf', $edit->viewData('formState')['project_plan']['building_permit_file']);
        $this->assertFalse($edit->viewData('initialFiles')['pp_building_permit_file_input']['available']);
        $this->assertNotContains('project-plan-billing', $edit->viewData('savedCompleteSections'));

        $this->postJson(route('dnd.dealer-development.update', $dealer), [
            'section' => 'dealer-information', 'submit_action' => 'progress',
            'remarks' => 'Keep reviewing the missing building permit.',
        ])->assertOk()->assertJsonPath('project_plan_completed', false);

        $this->assertSame($permitId, $dealer->fresh()->site->projectPlan->building_permit_file_id);
        $listing = $this->get(route('dnd.dealer-development.index'))->assertOk()->viewData('entries')
            ->firstWhere('dealer_application_id', $dealer->id);
        $this->assertSame('', $listing['state']['project_plan']['building_permit_file']);
        $this->assertNotContains('project-plan-billing', $listing['completed_section_ids']);
        $this->assertFalse(app(DocumentDirectory::class)->files($dealer->fresh())
            ->contains(fn (array $file) => $file['file_name'] === 'building.pdf'));
    }

    public function test_saved_section_progress_matches_across_save_edit_and_listing(): void
    {
        Storage::fake('local');
        $dealer = $this->createAwardedEntry()->refresh();
        $save = $this->postJson(route('dnd.dealer-development.update', $dealer), [
            'section' => 'dealer-information', 'submit_action' => 'progress',
            'facility_classification' => '3S (Sales, Service, Spare Parts)',
            'facility_type' => 'Main Branch',
            'facility_hub' => 'Standalone',
        ])->assertOk();

        $editSections = $this->get(route('dnd.dealer-development.edit', $dealer))->assertOk()
            ->viewData('savedCompleteSections');
        $listingSections = $this->get(route('dnd.dealer-development.index'))->assertOk()
            ->viewData('entries')->firstWhere('dealer_application_id', $dealer->id)['completed_section_ids'];

        $this->assertSame(['dealer-information'], $save->json('saved_complete_sections'));
        $this->assertSame($save->json('saved_complete_sections'), $editSections);
        $this->assertSame($editSections, $listingSections);

        Storage::disk('local')->delete($dealer->fresh()->bpFile->file_path);
        $reopened = $this->postJson(route('dnd.dealer-development.update', $dealer), [
            'section' => 'dealer-information', 'submit_action' => 'progress',
            'remarks' => 'Review the missing plan.',
        ])->assertOk();
        $editSections = $this->get(route('dnd.dealer-development.edit', $dealer))->assertOk()
            ->viewData('savedCompleteSections');
        $listingSections = $this->get(route('dnd.dealer-development.index'))->assertOk()
            ->viewData('entries')->firstWhere('dealer_application_id', $dealer->id)['completed_section_ids'];

        $this->assertSame(['dealer-information'], $reopened->json('saved_complete_sections'));
        $this->assertSame($reopened->json('saved_complete_sections'), $editSections);
        $this->assertSame($editSections, $listingSections);
        $this->assertNotContains('documents', $editSections);
    }

    public function test_directory_replacements_require_new_confirmations_and_dates(): void
    {
        Storage::fake('local');
        $dealer = $this->createAwardedEntry()->refresh();
        foreach (['bp', 'noa'] as $prefix) {
            $id = $dealer->{$prefix.'_file_id'};
            $this->patch(route('dnd.documents.evidence', [$dealer, $id]), [
                'confirm' => 1, 'attachment' => $this->pdf('replacement.pdf'),
            ])->assertRedirect()->assertSessionHasNoErrors();
            $this->assertNotSame($id, $dealer->refresh()->{$prefix.'_file_id'});
            $this->assertSame($prefix === 'bp' ? null : 'pending', $dealer->{$prefix.'_status'});
            $this->assertNull($dealer->{$prefix.'_date'});
            $this->assertFalse($dealer->canRequestCompanyDocuments());
        }
    }

    public function test_removing_plan_locks_both_workstreams_even_with_a_signed_award(): void
    {
        Storage::fake('local');
        $dealer = $this->createAwardedEntry()->refresh();
        $this->delete(route('dnd.documents.evidence', [$dealer, $dealer->bp_file_id]), ['confirm' => 1])
            ->assertSessionHasNoErrors();
        $this->assertTrue($dealer->refresh()->hasConfirmedNoticeOfAward());
        foreach (['lease-details' => ['lease' => ['site_address' => 'New address']],
            'project-plan-billing' => ['project_plan' => ['project_type' => 'ground_up']]] as $section => $fields) {
            $this->postJson(route('dnd.dealer-development.update', $dealer), $fields + [
                'submit_action' => 'progress', 'section' => $section,
            ])->assertJsonValidationErrors('documents.business_plan.final_plan_file');
        }
    }

    public function test_permit_checklist_rejects_empty_paths_and_respects_pretermination_inclusively(): void
    {
        Storage::fake('local');
        $dealer = $this->createAwardedEntry();
        $this->travelTo(now('Asia/Manila')->setTime(12, 0));
        $today = now('Asia/Manila');
        $this->post(route('dnd.dealer-development.update', $dealer), [
            'section' => 'lease-details', 'submit_action' => 'progress',
            'lease' => ['start_date' => $today->copy()->subYear()->toDateString(),
                'end_date' => $today->copy()->addYear()->toDateString(),
                'pretermination_date' => $today->toDateString(), 'tax_declaration_file' => 'name-only.pdf'],
            'files' => ['lease_contract_file_input' => $this->pdf('contract.pdf')],
        ], ['Accept' => 'application/json'])->assertOk();
        $items = fn () => app(GreenPrerequisiteEvaluator::class)->evaluate($dealer->fresh()->site)['items'];
        $this->assertTrue($items()[SitePermit::TYPE_LEASE_CONTRACT]['passes_gate']);
        $lease = $dealer->fresh()->site->lease;
        $this->assertNull($lease->tax_declaration_file_id);
        // Older records can still have a filename-only placeholder.
        $placeholder = $lease->files()->create([
            'context' => 'tax_declaration_file_input', 'file_path' => '', 'original_file_name' => 'legacy.pdf',
        ]);
        $lease->update(['tax_declaration_file_id' => $placeholder->id]);
        $this->assertFalse($items()[SitePermit::TYPE_TAX_DECLARATION]['passes_gate']);
        $this->travel(1)->day();
        $this->assertSame('expired', $items()[SitePermit::TYPE_LEASE_CONTRACT]['status']);
    }

    public function test_completed_form_allows_non_project_edits_and_renewal_after_expiry(): void
    {
        Storage::fake('local');
        $dealer = $this->createAwardedEntry();
        $url = route('dnd.dealer-development.update', $dealer);
        $today = now('Asia/Manila');
        $lease = ['start_date' => $today->copy()->subYear()->toDateString(),
            'end_date' => $today->copy()->subDay()->toDateString(), 'monthly_rent' => '25000'];
        $saved = $this->post($url, ['section' => 'lease-details', 'submit_action' => 'progress', 'lease' => $lease,
            'files' => ['lease_contract_file_input' => $this->pdf('contract.pdf')]], ['Accept' => 'application/json'])->assertOk();
        $dealer->update(['status' => 'completed']);
        $all = ['section' => 'project-plan-billing', 'section_scope' => 'all', 'submit_action' => 'progress',
            'section_revision' => $saved->json('section_revisions.all')];
        $this->postJson($url, $all + ['project_plan' => ['project_type' => 'ground_up']])->assertJsonValidationErrors('project_plan');
        $renewed = $today->copy()->addYear()->toDateString();
        $this->post($url, $all + ['remarks' => 'Renewed', 'lease' => [
            'start_date' => $today->toDateString(), 'end_date' => $renewed, 'monthly_rent' => '25000'],
            'files' => ['lease_contract_file_input' => $this->pdf('new.pdf')]], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('Renewed', $dealer->refresh()->remarks);
        $this->assertSame($renewed, $dealer->site->lease->end_date->toDateString());
        $this->assertSame('new.pdf', $dealer->site->lease->leaseContractFile->original_file_name);
    }

    public function test_existing_lease_uploads_notify_permits_once_per_submission(): void
    {
        Storage::fake('local');
        config(['compliance.features.dnd_document_notifications' => true]);
        $dealer = $this->createAwardedEntry();
        $recipient = User::factory()->permitsLicenses()->create();
        $url = route('dnd.dealer-development.update', $dealer);
        foreach ([['lease_contract_file_input'], ['tax_declaration_file_input', 'rpt_file_input'], ['lease_contract_file_input'], []] as $index => $slots) {
            $files = [];
            foreach ($slots as $slot) {
                $files[$slot] = $this->pdf($slot.'.pdf');
            }
            $this->post($url, ['section' => 'lease-details', 'submit_action' => 'progress', 'files' => $files],
                ['Accept' => 'application/json'])->assertOk();
            $this->assertSame(min(3, $index + 1), $recipient->notifications()->where('type', BusinessPermitFilesReceived::class)->count());
        }
    }

    public function test_lease_decision_audit_keeps_previous_intent_and_duration(): void
    {
        Storage::fake('local');
        $url = route('dnd.dealer-development.update', $this->createAwardedEntry());
        foreach ([['start_date' => now()->subYear()->toDateString(), 'end_date' => now()->addMonths(5)->toDateString()],
            ['renewal_intent' => 'extend', 'renewal_duration_months' => '12'], ['renewal_intent' => 'end']] as $lease) {
            $this->postJson($url, ['section' => 'lease-details', 'submit_action' => 'progress', 'lease' => $lease])->assertOk();
        }
        $log = AuditLog::where('action', 'lease_renewal_decision')->latest('id')->firstOrFail();
        $this->assertSame('extend', $log->old_values['renewal_intent']);
        $this->assertSame(12, (int) $log->old_values['renewal_duration_months']);
        $this->assertSame('end', $log->new_values['renewal_intent']);
    }

    public function test_new_dispatch_rejects_an_incomplete_package_without_recording_a_milestone(): void
    {
        Storage::fake('local');
        $dealer = $this->createAwardedEntry();
        $this->postJson(route('dnd.dealer-development.update', $dealer), [
            'section' => 'documents', 'submit_action' => 'progress',
            'documents' => ['other_documents' => ['dispatched' => 'yes']],
        ])->assertJsonValidationErrors('documents.other_documents.dispatched');
        $this->assertNotSame('yes', $dealer->refresh()->other_docs_dispatched);
        $this->assertEmpty($dealer->corporate_dispatch_history);
    }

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
        $this->assertDatabaseHas('site_files', ['id' => $oldAuthorization]);
        $this->assertDatabaseMissing('site_files', ['id' => $oldAgreement]);
        $change = AuditLog::where('action', 'dealer_application_updated')->latest('id')->firstOrFail();
        $this->assertSame($oldAgreement, $change->old_values['da_file_id']);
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
            ->assertDontSee('href="'.route('corporate-documents.download', $statement).'"', false)
            ->assertDontSee('aria-label="Download dispatched authorization"', false)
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
            ->assertSee('No document versions were recorded for this dispatch.')
            ->assertDontSee('Dispatched Document Versions')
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

    private function createCompletedEntry(): DealerApplication
    {
        $dnd = User::factory()->dnd()->create();
        $company = Company::create(['legal_name' => 'Completed Applicant', 'legal_address' => 'Manila']);
        $created = $this->actingAs($dnd)->postJson(route('dnd.dealer-development.store'), [
            'submit_action' => 'progress', 'section' => 'dealer-information',
            'company_id' => (string) $company->id, 'dealer_name' => 'Completed Dealer',
            'facility_classification' => '3S (Sales, Service, Spare Parts)',
            'facility_type' => 'Main Dealership', 'facility_hub' => 'Standalone',
        ])->assertOk();
        $dealer = DealerApplication::findOrFail($created->json('dealer_application_id'));
        $url = route('dnd.dealer-development.update', $dealer);
        foreach (CorporateDocument::BIR_TYPES + CorporateDocument::SHARED_TYPES as $type => $label) {
            $this->fileCorporateDocument($company, $dealer->site_id, $type, 1);
        }
        $this->post($url, [
            'section' => 'documents', 'submit_action' => 'progress',
            'documents' => [
                'business_plan' => ['status' => 'approved'],
                'notice_of_award' => ['status' => 'signed_and_notarized'],
                'secretary_certificate' => ['notarization_status' => 'notarized'],
                'other_documents' => ['dispatched' => 'yes'],
                'dealer_agreement' => ['status' => 'executed'],
            ],
            'files' => [
                'bp_final_file_input' => $this->pdf('plan.pdf'),
                'noa_award_file_input' => $this->pdf('award.pdf'),
                'sc_notarized_file_input' => $this->pdf('certificate.pdf'),
                'da_executed_file_input' => $this->pdf('agreement.pdf'),
            ],
        ], ['Accept' => 'application/json'])->assertOk();
        $this->post($url, [
            'section' => 'lease-details', 'submit_action' => 'progress',
            'lease' => [
                'site_address' => '1 Sync Street', 'lot_area' => '1200', 'city' => 'Manila',
                'region' => 'NCR District 1', 'start_date' => '2026-01-01', 'end_date' => '2028-01-01',
                'monthly_rent' => '50000',
            ],
            'files' => [
                'lease_contract_file_input' => $this->pdf('lease.pdf'),
                'tax_declaration_file_input' => $this->pdf('tax.pdf'),
                'rpt_file_input' => $this->pdf('rpt.pdf'),
            ],
        ], ['Accept' => 'application/json'])->assertOk();
        $this->post($url, [
            'section' => 'project-plan-billing', 'submit_action' => 'progress',
            'project_plan' => [
                'project_type' => 'ground_up', 'start_date' => '2026-02-01', 'actual_end_date' => '2026-03-01',
                'turnover_date' => '2026-03-05', 'punch_list_resolved' => true,
                'ocular_inspection_status' => 'completed', 'architectural_approval_status' => 'approved_gateway',
                'contractors' => [['name' => 'Awarded builder', 'awarded' => 'yes', 'total_contract_cost' => '1000.00']],
                'soas' => [['date' => '2026-02-15', 'amount' => '1000', 'paid' => '1000']],
                'building_permit_number' => 'BP-1', 'building_permit_date' => '2026-02-02',
                'occupancy_permit_number' => 'OP-1', 'occupancy_permit_date' => '2026-03-02',
            ],
            'files' => [
                'pp_ocular_inspection_report_input' => $this->pdf('ocular.pdf'),
                'pp_final_architectural_plan_input' => $this->pdf('architecture.pdf'),
                'pp_contractor_proposal_0' => $this->pdf('proposal.pdf'),
                'pp_contractor_inspection_0' => $this->pdf('inspection.pdf'),
                'pp_soa_voucher_0' => $this->pdf('voucher.pdf'),
                'pp_soa_statement_0' => $this->pdf('statement.pdf'),
                'pp_building_permit_file_input' => $this->pdf('building.pdf'),
                'pp_occupancy_permit_file_input' => $this->pdf('occupancy.pdf'),
                'pp_discipline_mechanical_file' => $this->pdf('mechanical.pdf'),
                'pp_discipline_electrical_file' => $this->pdf('electrical.pdf'),
                'pp_discipline_structural_file' => $this->pdf('structural.pdf'),
                'pp_discipline_plumbing_file' => $this->pdf('plumbing.pdf'),
                'pp_discipline_electronics_file' => $this->pdf('electronics.pdf'),
                'pp_certificate_of_completion_input' => $this->pdf('completion.pdf'),
            ],
        ], ['Accept' => 'application/json'])->assertOk();
        $this->postJson(route('dnd.dealer-development.complete', $dealer))->assertOk();

        return $dealer->refresh();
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
