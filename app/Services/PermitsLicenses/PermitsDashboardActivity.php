<?php

namespace App\Services\PermitsLicenses;

use App\Models\AuditLog;
use App\Models\BusinessPermitApplication;
use App\Models\Site;
use App\Models\SitePermit;
use App\Support\WorkflowPagination;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class PermitsDashboardActivity
{
    public function __construct(private readonly DocumentRenewalService $renewals) {}

    public function build(Request $request, Collection $sites, array $evaluations, array $dueBySite, CarbonInterface $today): array
    {
        $search = trim($request->string('search')->toString());
        $region = trim($request->string('region')->toString());
        $company = trim($request->string('company')->toString());
        $date = trim($request->string('date')->toString());
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) || ! checkdate((int) ($parts[2] ?? 0), (int) ($parts[3] ?? 0), (int) ($parts[1] ?? 0))) {
            $date = '';
        }

        $filter = $request->string('activity')->toString();
        if (! in_array($filter, ['permits', 'renewals'], true)) {
            $filter = 'all';
        }

        $renewedPermitIds = AuditLog::query()
            ->where('subject_type', SitePermit::class)
            ->where('action', 'site_permit_renewed')
            ->whereIntegerInRaw('subject_id', $sites->flatMap(fn (Site $site) => $site->currentPermits->modelKeys())->all())
            ->pluck('subject_id')->flip();

        $rows = collect();
        foreach ($sites as $site) {
            $application = $site->businessPermitApplications->first();
            $rows->push($this->siteActivity($site) + ['site_model' => $site, 'permit' => $application]);

            $due = $dueBySite[$site->id];
            $issued = $site->latestIssuedBusinessPermit();
            if ($application?->application_type === BusinessPermitApplication::TYPE_RENEWAL && ! $application->isIssued()) {
                $rows->push($this->renewalRow($site, $application, 'In Progress'));
            } elseif ($issued && $due->containsStrict($issued)) {
                $rows->push($this->renewalRow($site, $issued, 'Not Started'));
            } elseif ($issued?->application_type === BusinessPermitApplication::TYPE_RENEWAL) {
                $rows->push($this->renewalRow($site, $issued, 'Completed'));
            }

            foreach ($site->currentPermits as $permit) {
                if (! in_array($permit->permit_type, SitePermit::EXPIRING_TYPES_REQUIRING_DATE, true)) {
                    continue;
                }
                if ($due->containsStrict($permit)) {
                    $rows->push($this->renewalRow($site, $permit, 'Not Started'));
                } elseif ($renewedPermitIds->has($permit->id)) {
                    $rows->push($this->renewalRow($site, $permit, 'Completed'));
                }
            }
        }

        $regions = $rows->pluck('region')->filter()->unique()->sort()->values();
        $companies = $rows->filter(fn (array $row) => $row['company_id'] && $row['company'])
            ->unique('company_id')->sortBy('company', SORT_NATURAL | SORT_FLAG_CASE)
            ->mapWithKeys(fn (array $row) => [$row['company_id'] => $row['company']])->all();
        $matching = $rows->filter(fn (array $row) => ($region === '' || $row['region'] === $region)
            && ($company === '' || (string) $row['company_id'] === $company)
            && ($date === '' || $row['updated']?->copy()->timezone(config('compliance.sla.timezone', 'Asia/Manila'))->toDateString() === $date)
            && ($search === '' || Str::contains(
                implode(' ', [$row['reference'], $row['site'], $row['company'], $row['subject']]),
                $search,
                ignoreCase: true,
            )));
        $counts = $matching->countBy('type');
        $activityRows = $matching->when($filter !== 'all', fn ($rows) => $rows->where('type', $filter))
            ->sortByDesc('updated')->values();
        $pagination = WorkflowPagination::fromRows($request, $activityRows, [
            'search' => $search,
            'region' => $region,
            'company' => $company,
            'date' => $date,
            'activity' => $filter === 'all' ? '' : $filter,
        ])->fragment('recent-activity')->through(function (array $row) use ($evaluations, $today) {
            $site = $row['site_model'];
            $permit = $row['permit'];
            if ($row['type'] === 'permits') {
                return $this->formatSiteRow($row, $site, $evaluations[$site->id], $permit, $today);
            }

            $status = $row['renewal_status'];
            $progress = ['Not Started' => 'Pending', 'In Progress' => 'Pending', 'Completed' => 'Pending'];
            $progress[$status] = $status === 'Completed' ? 'Completed' : 'Current';
            unset($row['site_model'], $row['permit'], $row['renewal_status']);

            return $row + ['progress' => $progress, 'url' => route('permits-licenses.renewals.document.show', [
                'site' => $site,
                'documentType' => $permit instanceof BusinessPermitApplication
                    ? DocumentRenewalService::TYPE_BUSINESS_PERMIT : $permit->permit_type,
            ])];
        });

        return [
            'rows' => $pagination->getCollection(),
            'pagination' => $pagination,
            'total' => $rows->count(),
            'counts' => ['all' => $matching->count(), 'permits' => $counts->get('permits', 0), 'renewals' => $counts->get('renewals', 0)],
            'search' => $search,
            'region' => $region,
            'regions' => $regions,
            'company' => $company,
            'companies' => $companies,
            'date' => $date,
            'filter' => $filter,
        ];
    }

    public function siteRow(
        Site $site,
        array $evaluation,
        ?BusinessPermitApplication $application,
        CarbonInterface $today,
    ): array {
        return $this->formatSiteRow($this->siteActivity($site), $site, $evaluation, $application, $today);
    }

    private function siteActivity(Site $site): array
    {
        return $this->siteDetails($site) + [
            'type' => 'permits',
            'reference' => $site->reference_code,
            'subject' => '',
            'updated' => collect([$site->updated_at, $site->dealerApplication?->updated_at])
                ->concat($site->currentPermits->pluck('updated_at'))
                ->concat($site->prerequisiteDecisions->pluck('updated_at'))
                ->concat($site->businessPermitApplications->pluck('updated_at'))->max(),
        ];
    }

    private function formatSiteRow(
        array $row,
        Site $site,
        array $evaluation,
        ?BusinessPermitApplication $application,
        CarbonInterface $today,
    ): array {
        $items = collect($evaluation['items']);
        $baseline = $items->only(SitePermit::DND_HANDOFF_TYPES);
        $other = $items->except([...SitePermit::DND_HANDOFF_TYPES, SitePermit::TYPE_BFP_FSIC])->values();
        foreach (['cgli', 'performance_bond'] as $type) {
            $item = $evaluation['dti_renewal'][$type];
            $other->push($item + ['passes_gate' => in_array($item['status'], ['valid', 'not_applicable'], true)]);
        }

        unset($row['site_model'], $row['permit']);

        return $row + [
            'url' => route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']),
            'progress' => [
                'Requirements from DND' => $this->permitGroupStatus($baseline),
                'Business Permits' => match (true) {
                    $application === null => 'Not Started',
                    $application->isLtoBusinessPermitReady($today) => 'Completed',
                    default => 'Pending',
                },
                'BFP Permit' => $this->permitGroupStatus($items->only([SitePermit::TYPE_BFP_FSIC])),
                'BIR Permit' => match ($evaluation['site_bir']['status']) {
                    'recorded' => 'Completed',
                    'missing' => 'Not Started',
                    default => 'Pending',
                },
                'Other Permits' => $this->permitGroupStatus($other),
            ],
        ];
    }

    private function permitGroupStatus(Collection $items): string
    {
        $applicable = $items->where('status', '!=', 'not_applicable');

        return match (true) {
            $applicable->isEmpty() => 'Not Applicable',
            $applicable->every('passes_gate', true) => 'Completed',
            $applicable->contains(fn (array $item) => $item['permit'] || ($item['dnd_file'] ?? null) || ($item['decision'] ?? null)) => 'Pending',
            default => 'Not Started',
        };
    }

    private function renewalRow(Site $site, SitePermit|BusinessPermitApplication $permit, string $status): array
    {
        $business = $permit instanceof BusinessPermitApplication;

        return $this->siteDetails($site) + [
            'type' => 'renewals',
            'reference' => $business ? $permit->application_reference : ($permit->permit_number ?: $site->reference_code),
            'subject' => $business ? 'Business Permit' : $this->renewals->documentLabel($permit->permit_type),
            'updated' => $permit->updated_at,
            'site_model' => $site,
            'permit' => $permit,
            'renewal_status' => $status,
        ];
    }

    private function siteDetails(Site $site): array
    {
        return ['site' => $site->operating_name, 'company_id' => $site->company_id, 'company' => $site->company?->legal_name, 'region' => $site->region];
    }
}
