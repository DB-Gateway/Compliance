<?php

namespace Tests\Feature;

use App\Models\BusinessPermitApplication;
use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\LtoAccreditation;
use App\Models\LtoDraftItem;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\CompanyDocumentRosterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SalesSupportDocumentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_support_can_open_the_five_existing_company_folders(): void
    {
        $this->seed(CompanyDocumentRosterSeeder::class);
        $this->actingAs(User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]));
        $directory = route('sales-support.documents.index');
        $companies = Company::all();

        $this->get(route('dashboard'))->assertOk()->assertSee($directory);
        $response = $this->get($directory)->assertOk();
        $this->assertCount(5, $companies);
        foreach ($companies as $company) {
            $folder = route('sales-support.documents.show', $company);
            $response->assertViewHas('folders', fn (array $folders) => collect($folders)->contains(
                fn (array $entry) => $entry['name'] === $company->documentFolderName() && $entry['folder_url'] === $folder
            ));
            $this->get($folder)->assertOk()
                ->assertSee($company->documentFolderName())
                ->assertSee('No documents in this company folder.')
                ->assertSee($directory);
        }
        $this->get(route('sales-support.documents.show', 999))->assertNotFound();
    }

    public function test_documents_require_the_sales_support_role_feature_and_active_account(): void
    {
        $company = Company::create(['legal_name' => 'Gateway Test Company', 'legal_address' => '']);
        $directory = '/sales-support/documents';
        $folder = "$directory/{$company->id}";
        $role = ['system_role' => User::ROLE_SALES_SUPPORT];

        $this->get($directory)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->dnd()->create())->get($folder)->assertForbidden();
        $this->actingAs(User::factory()->inactive()->create($role))->get($folder)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->mustChangePassword()->create($role))
            ->get($directory)->assertRedirect(route('password.change.show'));

        $this->actingAs(User::factory()->create($role));
        $this->post($folder)->assertMethodNotAllowed();
        config(['compliance.features.sales_support' => false]);
        $this->get($directory)->assertNotFound();
        $this->get($folder)->assertNotFound();
    }

    public function test_company_folder_exposes_owned_lto_attachments_and_existing_permit_handoffs_only(): void
    {
        Storage::fake('local');
        $this->seed(CompanyDocumentRosterSeeder::class);
        $user = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $otherUser = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $company = Company::where('document_acronym', 'GFMC')->firstOrFail();
        $site = $this->site($company, 'LTO dealership');
        $unrelated = $this->site($company, 'Unrelated dealership');
        $dealer = DealerApplication::create(['reference_code' => DealerApplication::nextReferenceCode(), 'site_id' => $site->id]);
        $accreditation = LtoAccreditation::create(['site_id' => $site->id, 'expires_on' => today()->addDays(90)]);
        $renewalReference = LtoDraftItem::renewalReference($site->reference_code);
        $this->draftFile($user, $dealer->reference_code, 'signed-form', 'signed-application.pdf');
        $this->draftFile($user, $renewalReference, 'renewal-signed-form', 'signed-renewal.pdf');
        $this->draftFile($user, $dealer->reference_code, LtoDraftItem::ACCREDITATION_KEY, 'application-certificate.pdf');
        $this->draftFile($user, $renewalReference, LtoDraftItem::ACCREDITATION_KEY, 'renewal-certificate.pdf');
        $this->draftFile($otherUser, $dealer->reference_code, 'invoice', 'other-account-invoice.pdf');
        $this->draftFile($user, LtoDraftItem::REFERENCE, 'invoice', 'standalone-invoice.pdf');
        $this->receipt($site, 'official-receipt.pdf');
        $this->receipt($unrelated, 'unrelated-receipt.pdf');

        $application = route('sales-support.applications.file', [
            'signed-form', 0, 'version' => 2, 'dealer' => $dealer->reference_code,
        ]);
        $renewal = route('sales-support.renewals.file', [$accreditation, 'renewal-signed-form', 0, 'version' => 2]);
        $applicationCertificate = route('sales-support.applications.file', [
            LtoDraftItem::ACCREDITATION_KEY, 0, 'version' => 2, 'dealer' => $dealer->reference_code,
        ]);
        $renewalCertificate = route('sales-support.renewals.file', [$accreditation, LtoDraftItem::ACCREDITATION_KEY, 0, 'version' => 2]);
        $receipt = route('sales-support.business-permits.file', [$site, 'receipt']);
        $folderUrl = route('sales-support.documents.show', $company);
        $otherCompany = Company::where('document_acronym', 'AUTOWELT')->firstOrFail();

        $this->actingAs($user)->get($folderUrl)->assertOk()
            ->assertSee('signed-application.pdf')
            ->assertSee('signed-renewal.pdf')
            ->assertSee('official-receipt.pdf')
            ->assertViewHas('folders', fn (array $folders) => collect($folders[0]['files'])->pluck('download_url')->sort()->values()->all()
                === collect([$application, $renewal, $applicationCertificate, $renewalCertificate, $receipt])->sort()->values()->all())
            ->assertDontSee('other-account-invoice.pdf')
            ->assertDontSee('standalone-invoice.pdf')
            ->assertDontSee('unrelated-receipt.pdf')
            ->assertDontSee('lto-documents/');
        $this->get(route('sales-support.documents.show', $otherCompany))
            ->assertOk()->assertDontSee('signed-application.pdf')->assertDontSee('official-receipt.pdf');

        $this->get($application)->assertOk()->assertDownload('signed-application.pdf');
        $this->get($applicationCertificate)->assertOk()->assertDownload('application-certificate.pdf');
        $this->get($renewalCertificate)->assertOk()->assertDownload('renewal-certificate.pdf');
        $this->get($renewal.'&preview=1')->assertOk()->assertHeader('Content-Disposition', 'inline; filename=signed-renewal.pdf');
        $this->get($receipt.'?preview=1')->assertOk()->assertHeader('Content-Disposition', 'inline; filename="official-receipt.pdf"');
        $this->get(str_replace('version=2', 'version=1', $application))->assertNotFound();
        $this->actingAs($otherUser)->get($application)->assertNotFound();
        $this->get($folderUrl)->assertOk()->assertSee('other-account-invoice.pdf')->assertDontSee('signed-renewal.pdf');
        $this->get(route('permits-licenses.company-documents.show', $company))->assertForbidden();
    }

    private function site(Company $company, string $name): Site
    {
        return $company->sites()->create(['reference_code' => Site::nextReferenceCode(), 'operating_name' => $name]);
    }

    private function draftFile(User $owner, string $reference, string $item, string $name): void
    {
        $path = 'lto-documents/'.$name;
        Storage::disk('local')->put($path, "%PDF-1.4\nLTO fixture\n%%EOF");
        LtoDraftItem::create([
            'user_id' => $owner->id,
            'reference' => $reference,
            'item_key' => $item,
            'version' => 2,
            'fields' => [],
            'files' => [['name' => $name, 'path' => $path]],
        ]);
    }

    private function receipt(Site $site, string $name): void
    {
        $path = 'compliance-evidence/business-permits/'.$name;
        Storage::disk('local')->put($path, "%PDF-1.4\nReceipt fixture\n%%EOF");
        $site->businessPermitApplications()->create([
            'application_reference' => 'BP-DOCS-'.$site->id,
            'permit_year' => 2026,
            'application_type' => BusinessPermitApplication::TYPE_NEW,
            'status' => BusinessPermitApplication::STATUS_ISSUED,
            'receipt_number' => 'OR-'.$site->id,
            'receipt_file_path' => $path,
            'receipt_original_file_name' => $name,
        ]);
    }
}
