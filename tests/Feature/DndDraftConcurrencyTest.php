<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DndDraftConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_saving_lease_from_another_tab_preserves_the_latest_dealer_information(): void
    {
        $created = $this->createDraft();
        $url = $created->json('update_url');
        $this->get($created->json('edit_url'))->assertOk()
            ->assertViewHas('sectionRevisions', $created->json('section_revisions'));

        $this->postJson($url, [
            'submit_action' => 'progress',
            'section' => 'dealer-information',
            'section_revision' => $created->json('section_revisions.dealer-information'),
            'remarks' => 'Newer notes from the first tab.',
        ])->assertOk();

        $this->postJson($url, [
            'submit_action' => 'progress',
            'section' => 'lease-details',
            'section_revision' => $created->json('section_revisions.lease-details'),
            'remarks' => 'Prior notes.',
            'lease' => ['site_address' => 'New lease address.'],
        ])->assertOk();

        $application = DealerApplication::findOrFail($created->json('dealer_application_id'));
        $this->assertSame('Newer notes from the first tab.', $application->remarks);
        $this->assertSame('New lease address.', $application->site->lease->site_address);
    }

    public function test_a_stale_save_in_the_same_section_conflicts_and_leaves_the_newer_save_intact(): void
    {
        $this->freezeTime();
        $created = $this->createDraft();
        $url = $created->json('update_url');
        $base = [
            'submit_action' => 'progress',
            'section' => 'dealer-information',
            'section_revision' => $created->json('section_revisions.dealer-information'),
        ];

        $saved = $this->postJson($url, $base + ['remarks' => 'Saved first.'])->assertOk();
        $this->postJson($url, $base + ['remarks' => 'Second tab.'])->assertConflict();
        $application = DealerApplication::findOrFail($created->json('dealer_application_id'));
        $this->assertSame('Saved first.', $application->remarks);

        $base['section_revision'] = $saved->json('section_revisions.dealer-information');
        $this->postJson($url, $base + ['remarks' => 'Continued editing in the first tab.'])->assertOk();
        $this->assertSame('Continued editing in the first tab.', $application->fresh()->remarks);
    }

    public function test_a_same_name_file_replacement_invalidates_only_its_section_revision(): void
    {
        Storage::fake('local');
        $this->freezeTime();
        $created = $this->createDraft();
        $url = $created->json('update_url');
        $payload = [
            'submit_action' => 'progress',
            'section' => 'lease-details',
            'section_revision' => $created->json('section_revisions.lease-details'),
        ];

        $first = $this->post($url, [
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'files' => ['lease_contract_file_input' => UploadedFile::fake()->create('lease.pdf')],
        ], ['Accept' => 'application/json'])->assertOk();
        $payload['section_revision'] = $first->json('section_revisions.lease-details');
        $second = $this->post($url, [
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'files' => ['lease_contract_file_input' => UploadedFile::fake()->create('lease.pdf')],
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertNotSame($first->json('section_revisions.lease-details'), $second->json('section_revisions.lease-details'));
        $this->assertSame($first->json('section_revisions.documents'), $second->json('section_revisions.documents'));
        $this->postJson($url, $payload + ['lease' => ['lease_contract_file' => '']])->assertConflict();
        $application = DealerApplication::findOrFail($created->json('dealer_application_id'));
        $this->assertNotNull($application->site->lease->lease_contract_file_id);
    }

    private function createDraft(): TestResponse
    {
        Storage::fake('local');
        $dnd = User::factory()->create(['system_role' => User::ROLE_DND]);
        $company = Company::create([
            'legal_name' => 'Gateway Draft Concurrency Corp.',
            'legal_address' => '123 Test Avenue',
            'is_active' => true,
        ]);

        return $this->actingAs($dnd)->postJson(route('dnd.dealer-development.store'), [
            'submit_action' => 'progress',
            'company_id' => (string) $company->id,
            'company_name' => $company->legal_name,
            'dealer_name' => 'Gateway Draft Concurrency Site',
            'documents' => [
                'business_plan' => ['status' => 'approved'],
                'notice_of_award' => ['status' => 'signed_and_notarized'],
            ],
            'files' => [
                'bp_final_file_input' => UploadedFile::fake()->create('plan.pdf', 1, 'application/pdf'),
                'noa_award_file_input' => UploadedFile::fake()->create('award.pdf', 1, 'application/pdf'),
            ],
            'remarks' => 'Prior notes.',
        ])->assertOk();
    }
}
