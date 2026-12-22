<?php

namespace App\Services\Dnd;

use App\Http\Controllers\Dnd\DealerDevelopmentController;
use App\Models\AuditLog;
use App\Models\Site;
use App\Models\SiteLease;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class LinkedLeases
{
    public static function sharedDealerSummaries(Collection $sites): array
    {
        return $sites->filter(fn (Site $site) => $site->isDealerActive())
            ->map(fn (Site $site) => [
                'id' => $site->id,
                'name' => $site->operating_name,
                'dealer_application_id' => $site->dealerApplication?->id,
            ])->values()->all();
    }

    public function resolve(User $user, Site $target, int $leaseId, string $revision, bool $addressVerified): SiteLease
    {
        if (! $addressVerified) {
            throw ValidationException::withMessages(['lease.address_verified' => 'Confirm that this lease covers the dealer site.']);
        }
        $option = collect($this->eligible($user, $target))->firstWhere('id', (string) $leaseId);
        if (! $option || $option['revision'] !== $revision) {
            throw ValidationException::withMessages(['lease.existing_lease_id' => 'The selected lease changed or is no longer eligible. Refresh and select an available lease.']);
        }

        return SiteLease::with(['leaseContractFile', 'taxDeclarationFile', 'rptFile', 'sitePlanFile', 'preterminationFile'])->findOrFail($leaseId);
    }

    public function eligible(User $user, Site $target): array
    {
        if (! $this->canShare($target)) {
            return [];
        }

        return SiteLease::query()
            ->withWhereHas('activeDealerSites', fn ($query) => $query->where($this->sourceCriteria($target))
                ->with('dealerApplication')->orderBy('operating_name'))
            ->with(['leaseContractFile', 'taxDeclarationFile', 'rptFile', 'sitePlanFile', 'preterminationFile', 'linkedSites.dealerApplication'])
            ->whereRaw(SiteLease::APPLICABLE_END_SQL.' >= ?', [CarbonImmutable::today(config('compliance.sla.timezone'))->toDateString()])
            ->whereNotNull('site_address')->where('site_address', '<>', '')
            ->whereNotNull('lot_area')->where('lot_area', '>', 0)
            ->whereNotNull('city')->where('city', '<>', '')
            ->whereNotNull('region')->where('region', '<>', '')
            ->whereNotNull('start_date')->whereNotNull('monthly_rent')->where('monthly_rent', '>', 0)
            ->whereHas('leaseContractFile', fn ($q) => $q->whereNotNull('file_path')->where('file_path', '<>', ''))
            ->whereHas('taxDeclarationFile', fn ($q) => $q->whereNotNull('file_path')->where('file_path', '<>', ''))
            ->whereHas('rptFile', fn ($q) => $q->whereNotNull('file_path')->where('file_path', '<>', ''))
            ->whereDoesntHave('linkedSites', fn ($q) => $q->whereKey($target->id))
            ->get()->filter(fn (SiteLease $lease) => $lease->activeDealerSites->isNotEmpty() && $this->isCompleteLease($lease))->map(fn (SiteLease $lease) => [
                'id' => (string) $lease->id,
                'dealer' => $lease->activeDealerSites->implode('operating_name', ', '),
                'reference' => $lease->activeDealerSites->implode('reference_code', ', '),
                'facility_hub' => $lease->activeDealerSites->first()->facility_hub,
                'linked_dealers' => $lease->activeDealerSites->map(fn (Site $site) => ['id' => $site->id, 'name' => $site->operating_name, 'dealer_application_id' => $site->dealerApplication?->id])->values()->all(),
                'shared_lease_dealers' => self::sharedDealerSummaries($lease->linkedSites),
                'address' => $lease->site_address,
                'city' => $lease->city,
                'region' => $lease->region,
                'lot_area' => (string) $lease->lot_area,
                'monthly_rent' => (string) $lease->monthly_rent,
                'annual_escalation' => (string) $lease->annual_escalation,
                'escalation_start_date' => $lease->escalation_start_date?->toDateString(),
                'pretermination_date' => $lease->pretermination_date?->toDateString(),
                'pretermination_file' => $lease->preterminationFile?->original_file_name,
                'lease_contract_file' => $lease->leaseContractFile?->original_file_name,
                'tax_declaration_file' => $lease->taxDeclarationFile?->original_file_name,
                'rpt_file' => $lease->rptFile?->original_file_name,
                'site_plan_file' => $lease->sitePlanFile?->original_file_name,
                'start_date' => $lease->start_date?->toDateString(),
                'end_date' => $lease->end_date?->toDateString(),
                'applicable_end_date' => $lease->applicableEndDate()->toDateString(),
                'revision' => $this->revision($lease),
            ])->values()->all();
    }

    public function link(Site $target, int $leaseId, string $revision, bool $addressVerified, bool $replacePending = false): SiteLease
    {
        $this->resolve(auth()->user(), $target, $leaseId, $revision, $addressVerified);

        return DB::transaction(function () use ($target, $leaseId, $revision, $replacePending): SiteLease {
            $target = Site::query()->lockForUpdate()->findOrFail($target->id);
            $lease = SiteLease::query()->with('site')->lockForUpdate()->findOrFail($leaseId);
            if ($target->lease && (int) $target->lease->id !== $lease->id && $this->hasLeaseContent($target->lease)) {
                $previous = SiteLease::query()->lockForUpdate()->findOrFail($target->lease->id);
                if (! $replacePending || $previous->linkedSites()->count() > 1 || $this->isCompleteLease($previous)) {
                    throw ValidationException::withMessages(['lease.existing_lease_id' => 'This dealer already has a completed or shared lease.']);
                }
            }
            if ($this->revision($lease) !== $revision || ! $this->canShare($target)
                || (int) $target->current_lease_id === $lease->id
                || ! $lease->activeDealerSites()->where($this->sourceCriteria($target))->lockForUpdate()->first()
                || ! $this->isCompleteLease($lease)
                || $lease->applicableEndDate()->toDateString() < CarbonImmutable::today(config('compliance.sla.timezone'))->toDateString()) {
                throw ValidationException::withMessages(['lease.existing_lease_id' => 'The selected lease changed or is no longer eligible. Refresh and select an available lease.']);
            }
            $target->forceFill(['current_lease_id' => $lease->id, 'lease_reference_address' => $lease->site_address,
                'city' => $lease->city, 'region' => $lease->region])->save();

            app(AuditLogger::class)->record(
                action: 'lease.linked', module: AuditLog::MODULE_DEALER_DEVELOPMENT,
                description: "Linked {$target->operating_name} to an existing lease after address verification.",
                subject: $lease, newValues: ['site_id' => $target->id, 'lease_id' => $lease->id, 'address_verified' => true],
            );

            return $lease;
        }, 3);
    }

    private function canShare(Site $target): bool
    {
        return $target->isDealerActive() && $target->property_tenure === Site::TENURE_LEASED
            && filled($target->facility_hub) && strcasecmp(trim($target->facility_hub), 'Standalone') !== 0;
    }

    private function sourceCriteria(Site $target): array
    {
        return ['facility_hub' => $target->facility_hub, 'property_tenure' => Site::TENURE_LEASED];
    }

    public function revision(SiteLease $lease): string
    {
        return hash('sha256', json_encode([$lease->only([...SiteLease::TERM_FIELDS, 'site_address', 'lot_area', 'city', 'region', 'renewal_intent', 'renewal_duration_months', 'renewal_end_date', 'renewal_draft']), $lease->lease_contract_file_id, $lease->tax_declaration_file_id, $lease->rpt_file_id, $lease->site_plan_file_id, $lease->pretermination_file_id]));
    }

    private function hasLeaseContent(SiteLease $lease): bool
    {
        return collect(['site_address', 'lot_area', 'city', 'region', 'start_date', 'end_date', 'monthly_rent',
            'lease_contract_file_id', 'tax_declaration_file_id', 'rpt_file_id', 'site_plan_file_id'])
            ->contains(fn (string $field) => filled($lease->{$field}));
    }

    private function isCompleteLease(SiteLease $lease): bool
    {
        $files = [$lease->leaseContractFile, $lease->taxDeclarationFile, $lease->rptFile];

        return filled($lease->site_address) && filled($lease->city)
            && array_key_exists((string) $lease->region, DealerDevelopmentController::regionOptions())
            && (float) $lease->lot_area > 0 && $lease->start_date && $lease->end_date
            && $lease->end_date->gt($lease->start_date) && (float) $lease->monthly_rent > 0
            && collect($files)->every(fn ($file) => $file && filled($file->file_path) && Storage::disk('local')->fileExists($file->file_path));
    }
}
