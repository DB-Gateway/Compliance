<?php

namespace App\Services\PermitsLicenses;

use App\Models\AuditLog;
use App\Models\BusinessPermitApplication;
use App\Models\Company;
use App\Models\Site;
use App\Models\SitePermit;
use App\Support\WorkflowPagination;
use Carbon\CarbonImmutable;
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
        $period = $request->string('updated')->toString();
        $periodOptions = ['today' => 'Today', 'yesterday' => 'Yesterday', '7d' => 'Last 7 days', '30d' => 'Last 30 days', 'month' => 'This month', 'last_month' => 'Last month', 'custom' => 'Custom range'];
        if (! isset($periodOptions[$period])) {
            $period = '';
        }
        $from = $request->string('updated_from')->toString();
        $to = $request->string('updated_to')->toString();
        if ($period === 'custom' && validator(['from' => $from, 'to' => $to], ['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from'])->fails()) {
            $period = '';
        }
        if ($period !== 'custom') {
            $from = $to = '';
        }
        $day = CarbonImmutable::instance($today)->timezone(config('compliance.sla.timezone', 'Asia/Manila'))->startOfDay();
        [$start, $end] = match ($period) {
            'today' => [$day, $day->addDay()],
            'yesterday' => [$day->subDay(), $day],
            '7d' => [$day->subDays(6), $day->addDay()],
            '30d' => [$day->subDays(29), $day->addDay()],
            'month' => [$day->startOfMonth(), $day->addMonthNoOverflow()->startOfMonth()],
            'last_month' => [$day->subMonthNoOverflow()->startOfMonth(), $day->startOfMonth()],
            'custom' => [CarbonImmutable::parse($from, $day->timezone), CarbonImmutable::parse($to, $day->timezone)->addDay()],
            default => [null, null],
        };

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

        $regions = collect(array_values(Site::REGIONS))
            ->concat($rows->pluck('region'))
            ->filter()
            ->unique()
            ->sort()
            ->values();
        $companies = Company::query()
            ->orderBy('legal_name')
            ->get(['id', 'legal_name'])
            ->mapWithKeys(fn (Company $company) => [$company->id => $company->legal_name]);
        foreach ($rows as $row) {
            if ($row['company_id'] && $row['company']) {
                $companies[$row['company_id']] = $row['company'];
            }
        }
        $companies = $companies->sort(fn (string $a, string $b) => strnatcasecmp($a, $b))->all();
        $matching = $rows->filter(fn (array $row) => ($region === '' || $row['region'] === $region)
            && ($company === '' || (string) $row['company_id'] === $company)
            && ($start === null || ($row['updated'] && $row['updated']->greaterThanOrEqualTo($start) && $row['updated']->lessThan($end)))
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
            'updated' => $period, 'updated_from' => $from, 'updated_to' => $to,
            'activity' => $filter === 'all' ? '' : $filter,
        ], 5)->fragment('recent-activity')->through(function (array $row) use ($evaluations, $today) {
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
            'updated' => $period, 'updated_from' => $from, 'updated_to' => $to, 'updated_options' => $periodOptions,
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
                'BFP Certificate' => $this->permitGroupStatus($items->only([SitePermit::TYPE_BFP_FSIC])),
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
        return ['site' => $site->operating_name, 'company_id' => $site->company_id, 'company' => $site->company?->legal_name, 'region' => $site->region, 'dealer_status' => $site->dealer_operational_status ?? 'active'];
    }
}
