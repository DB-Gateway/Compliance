<?php

namespace App\Services\SalesSupport;

use App\Models\Company;
use App\Models\LtoAccreditation;
use App\Models\LtoDraftItem;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class CompanyDocumentDirectory
{
    public const CATEGORIES = [
        'applications' => 'LTO Accreditation',
        'renewals' => 'LTO Renewal',
        'business-permits' => 'Business Permit',
    ];

    public function __construct(private readonly LtoBusinessPermitDocuments $businessPermits) {}

    public function listing(): array
    {
        return Company::orderBy('legal_name')->get()
            ->map(fn (Company $company) => $this->folder($company))
            ->all();
    }

    public function contents(Company $company, User $user): array
    {
        $sites = $company->sites()->with(['dealerApplication.bpFile', 'businessPermitApplications'])->get();
        $accreditations = LtoAccreditation::whereIn('site_id', $sites->modelKeys())->get()->keyBy('site_id');

        $applicationReferences = $sites->pluck('dealerApplication.reference_code')->filter()->reject(
            fn (string $reference) => $reference === LtoDraftItem::REFERENCE
        );
        $renewalReferences = $sites->whereIn('id', $accreditations->keys())
            ->map(fn (Site $site) => LtoDraftItem::renewalReference($site->reference_code));
        $drafts = LtoDraftItem::where('user_id', $user->id)
            ->whereIn('reference', $applicationReferences->merge($renewalReferences))
            ->get(['id', 'reference', 'item_key', 'renewal_cycle', 'version', 'files', 'updated_at'])
            ->groupBy('reference');

        $applicationLabels = $this->itemLabels(LtoDraftItem::sections());
        $renewalLabels = $this->itemLabels(LtoDraftItem::renewalSections());
        $files = [];

        foreach ($sites as $site) {
            $dealer = $site->dealerApplication;
            $accreditation = $accreditations->get($site->id);
            $applicationDraft = $applicationReferences->contains($dealer?->reference_code)
                ? $drafts->get($dealer->reference_code, collect())
                : collect();

            array_push($files, ...$this->draftFiles($site, $applicationDraft, $applicationLabels, 'applications'));

            if ($accreditation) {
                $reference = LtoDraftItem::renewalReference($site->reference_code);
                array_push($files, ...$this->draftFiles($site, $drafts->get($reference, collect()), $renewalLabels, 'renewals', $accreditation));
            }

            if ($accreditation || $applicationDraft->isNotEmpty() || $dealer?->hasApprovedBusinessPlan()) {
                foreach ($this->businessPermits->forSite($site) as $document) {
                    if ($document['available']) {
                        $files[] = $this->file(
                            $site, 'business-permits', $site->id.'-'.$document['key'], $document['title'],
                            $document['file_name'], $document['file_path'], $document['download_url'], $document['updated_at'],
                        );
                    }
                }
            }
        }

        return $this->folder($company, $files);
    }

    private function folder(Company $company, array $files = []): array
    {
        return [
            'key' => (string) $company->id,
            'code' => $company->documentAcronym(),
            'name' => $company->documentFolderName().($company->is_active ? '' : ' — Archived'),
            'folder_url' => route('sales-support.documents.show', $company),
            'categories' => collect(self::CATEGORIES)
                ->only(array_column($files, 'category_key'))
                ->map(fn ($name, $key) => compact('key', 'name'))->values()->all(),
            'files' => $files,
        ];
    }

    private function itemLabels(array $sections): Collection
    {
        return collect($sections)
            ->flatMap(fn (array $section) => collect($section['items'])->values())
            ->pluck('label', 'key')
            ->put(LtoDraftItem::ACCREDITATION_KEY, 'LTO Accreditation Certificate');
    }

    private function draftFiles(Site $site, Collection $drafts, Collection $labels, string $category, ?LtoAccreditation $accreditation = null): array
    {
        $files = [];
        foreach ($drafts as $draft) {
            $label = $labels->get($draft->item_key);
            if (! $label || ! LtoDraftItem::allowsUpload($draft->item_key)) {
                continue;
            }

            $presentation = $draft->presentation($accreditation ? fn (int $index) => route('sales-support.renewals.file', [
                $accreditation, $draft->item_key, $index, 'version' => $draft->version,
                ...($draft->renewal_cycle > 1 ? ['cycle' => $draft->renewal_cycle] : []),
            ]) : null);

            $attachments = array_values($draft->files ?? []);
            foreach ($presentation['files'] as $index => $file) {
                $files[] = $this->file(
                    $site, $category, $draft->id.'-'.$index, $label, $file['name'],
                    $attachments[$index]['path'], $file['url'], $draft->updated_at?->toDateString(),
                );
            }
        }

        return $files;
    }

    private function file(Site $site, string $category, string $id, string $title, string $name, string $path, string $url, ?string $updatedAt): array
    {
        return [
            'id' => $category.'-'.$id,
            'title' => $title.' · '.$site->operating_name,
            'category_key' => $category,
            'category_label' => self::CATEGORIES[$category],
            'file_name' => $name,
            'updated_at' => $updatedAt,
            'available' => Storage::disk('local')->fileExists($path),
            'preview_url' => $url.(str_contains($url, '?') ? '&' : '?').'preview=1',
            'download_url' => $url,
        ];
    }
}
