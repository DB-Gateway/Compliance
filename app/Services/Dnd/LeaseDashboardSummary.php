<?php

namespace App\Services\Dnd;

use App\Models\Site;
use App\Models\SiteLease;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class LeaseDashboardSummary
{
    public const WINDOWS = ['all', 'active', '3m', '6m', '12m', 'expired'];

    public function build(CarbonImmutable $today): array
    {
        $today = $today->startOfDay();
        $todayDate = $today->toDateString();
        $cutoffs = [
            '3m' => $this->cutoff($today, 3),
            '6m' => SiteLease::noticeCutoff($today),
            '12m' => $this->cutoff($today, 12),
        ];

        $leases = SiteLease::query()
            ->whereHas('activeDealerSites', fn ($query) => $query->where('property_tenure', '!=', Site::TENURE_OWNED))
            ->with([
                'activeDealerSites' => fn ($query) => $query->where('property_tenure', '!=', Site::TENURE_OWNED)
                    ->orderBy('operating_name'),
                'priorTerms',
            ])
            ->get();

        $statusCounts = [];
        $monthlyActive = 0.0;
        $currentCumulative = 0.0;
        $allTermsCumulative = 0.0;
        $missingDates = 0;
        $buckets = array_fill_keys(self::WINDOWS, 0);
        $rows = [];

        foreach ($leases as $lease) {
            $start = $lease->start_date?->toImmutable();
            $end = $lease->applicableEndDate();
            $startDate = $start?->toDateString();
            $endDate = $end?->toDateString();

            $status = match (true) {
                ! $startDate || ! $endDate => 'Not available',
                $endDate < $todayDate => 'Expired',
                $startDate > $todayDate => 'Active',
                $endDate <= $cutoffs['6m']->toDateString() => 'Expiring',
                default => 'Active',
            };
            $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;

            if (! $start || ! $end) {
                $missingDates++;
            }

            $amounts = LeaseRent::amounts($lease, $today);
            if ($amounts['current_rent'] !== null) {
                $monthlyActive += $amounts['current_rent'];
            }
            $leaseCurrentCumulative = $amounts['cumulative_rent'];
            if ($leaseCurrentCumulative !== null) {
                $currentCumulative += $leaseCurrentCumulative;
            }

            $priorCumulative = 0.0;
            $hasPriorRent = false;
            foreach ($lease->priorTerms as $priorTerm) {
                $terms = is_array($priorTerm->terms) ? $priorTerm->terms : [];
                $snapshot = (new SiteLease)->forceFill([
                    'start_date' => $terms['start_date'] ?? null,
                    'end_date' => $terms['end_date'] ?? null,
                    'monthly_rent' => $terms['monthly_rent'] ?? null,
                    'annual_escalation' => $terms['annual_escalation'] ?? null,
                    'escalation_start_date' => $terms['escalation_start_date'] ?? null,
                    'pretermination_date' => $terms['pretermination_date'] ?? null,
                ]);
                $priorAmounts = LeaseRent::amounts($snapshot, $today);
                if ($priorAmounts['cumulative_rent'] !== null) {
                    $priorCumulative += $priorAmounts['cumulative_rent'];
                    $hasPriorRent = true;
                }
            }

            $leaseAllTermsCumulative = ($leaseCurrentCumulative !== null || $hasPriorRent)
                ? (float) ($leaseCurrentCumulative ?? 0.0) + $priorCumulative
                : null;
            if ($leaseAllTermsCumulative !== null) {
                $allTermsCumulative += $leaseAllTermsCumulative;
            }

            $matchedWindows = ['all'];
            if ($status === 'Active') {
                $matchedWindows[] = 'active';
            }

            $endDay = null;
            if ($start && $end) {
                $endDay = $end->shiftTimezone($today->timezone)->startOfDay();
                if ($endDay->lt($today)) {
                    $matchedWindows[] = 'expired';
                } else {
                    foreach (['3m', '6m', '12m'] as $window) {
                        if ($endDay->lte($cutoffs[$window])) {
                            $matchedWindows[] = $window;
                        }
                    }
                }
            }

            foreach ($matchedWindows as $window) {
                $buckets[$window]++;
            }

            $rows[] = $this->formatItem(
                $lease,
                $lease->activeDealerSites,
                $today,
                $endDay,
                $status,
                $matchedWindows,
                $amounts['current_rent'],
                $leaseCurrentCumulative,
                $leaseAllTermsCumulative,
            );
        }

        // Default descending order by lease end date (furthest first, undated last), then monthly rent.
        usort($rows, function (array $a, array $b): int {
            $aDated = $a['end_timestamp'] !== null;
            $bDated = $b['end_timestamp'] !== null;
            if ($aDated !== $bDated) {
                return $aDated ? -1 : 1;
            }

            return ($b['end_timestamp'] ?? 0) <=> ($a['end_timestamp'] ?? 0)
                ?: ($b['current_rent_value'] ?? -1.0) <=> ($a['current_rent_value'] ?? -1.0)
                ?: strcasecmp($a['title'], $b['title']);
        });

        $items = array_fill_keys(self::WINDOWS, []);
        foreach ($rows as $row) {
            foreach ($row['windows'] as $window) {
                $items[$window][] = $row;
            }
        }

        return [
            'statusCounts' => $statusCounts,
            'summary' => [
                'count' => $leases->count(),
                'missing_dates' => $missingDates,
                'monthly_active' => $monthlyActive,
                'monthly_active_compact' => self::formatCompactPeso($monthlyActive),
                'monthly_active_formatted' => self::formatExactPeso($monthlyActive),
                'current_cumulative' => $currentCumulative,
                'current_cumulative_compact' => self::formatCompactPeso($currentCumulative),
                'current_cumulative_formatted' => self::formatExactPeso($currentCumulative),
                'all_terms_cumulative' => $allTermsCumulative,
                'all_terms_cumulative_compact' => self::formatCompactPeso($allTermsCumulative),
                'all_terms_cumulative_formatted' => self::formatExactPeso($allTermsCumulative),
                'buckets' => $buckets,
                'rows' => $rows,
                'items' => $items,
            ],
        ];
    }

    public static function formatCompactPeso(?float $amount): string
    {
        if ($amount === null) {
            return '—';
        }
        $abs = abs($amount);
        $sign = $amount < 0 ? '-' : '';
        if ($abs >= 999_500) {
            $scaled = rtrim(rtrim(number_format($abs / 1_000_000, 2, '.', ''), '0'), '.');

            return "{$sign}₱{$scaled}M";
        }
        if ($abs >= 1_000) {
            return "{$sign}₱".number_format($abs / 1_000, 0).'K';
        }

        return "{$sign}₱".number_format($abs, 0);
    }

    public static function formatExactPeso(float $amount): string
    {
        return '₱'.number_format($amount, 0);
    }

    private function formatItem(
        SiteLease $lease,
        Collection $sites,
        CarbonImmutable $today,
        ?CarbonImmutable $end,
        string $status,
        array $windows,
        ?float $currentRent,
        ?float $currentCumulative,
        ?float $allTermsCumulative,
    ): array {
        $dealerCount = $sites->count();
        $hub = $sites->pluck('facility_hub')
            ->filter(fn ($value) => filled($value) && strcasecmp(trim((string) $value), 'Standalone') !== 0)
            ->first();
        $title = ($dealerCount > 1 && $hub !== null)
            ? trim((string) $hub)
            : ($sites->first()?->operating_name ?: (trim((string) $lease->site_address) ?: "Lease #{$lease->id}"));

        $intent = (string) ($lease->renewal_intent ?? '');
        $statusLabel = match (true) {
            $status === 'Not available' => 'Missing dates',
            $intent === 'renew' => 'Renewing',
            $intent === 'extend' => 'Extending',
            $intent === 'end' => 'Ending',
            $status === 'Active' => 'Active',
            default => 'Needs decision',
        };
        $isExpired = $end !== null && $end->lt($today);
        $isUrgent = ($status === 'Expiring' && $intent === '') || ($isExpired && $intent !== 'end');

        return [
            'id' => $lease->id,
            'title' => $title,
            'url' => route('dnd.dealer-development.leases.show', $lease),
            'dealer_count' => $dealerCount,
            'status' => $status,
            'windows' => $windows,
            'time_left' => $end !== null ? $this->formatTimeLeft($today, $end) : null,
            'status_label' => $statusLabel,
            'is_urgent' => $isUrgent,
            'current_rent_compact' => $currentRent !== null ? self::formatCompactPeso($currentRent).'/mo' : '—',
            'current_rent_value' => $currentRent !== null ? (float) $currentRent : null,
            'current_cumulative_compact' => self::formatCompactPeso($currentCumulative),
            'current_cumulative_value' => $currentCumulative !== null ? (float) $currentCumulative : null,
            'all_terms_cumulative_compact' => self::formatCompactPeso($allTermsCumulative),
            'all_terms_cumulative_value' => $allTermsCumulative !== null ? (float) $allTermsCumulative : null,
            'end_timestamp' => $end?->timestamp,
        ];
    }

    private function formatTimeLeft(CarbonImmutable $today, CarbonImmutable $end): string
    {
        if ($end->equalTo($today)) {
            return 'Due today';
        }
        $isOverdue = $end->lt($today);
        $from = $isOverdue ? $end : $today;
        $to = $isOverdue ? $today : $end;
        $interval = $from->diff($to);
        $months = $interval->y * 12 + $interval->m;
        $suffix = $isOverdue ? 'overdue' : 'left';

        if ($months === 0) {
            $days = max(1, (int) $from->diffInDays($to));

            return $days.' '.($days === 1 ? 'day' : 'days').' '.$suffix;
        }

        return $months.' '.($months === 1 ? 'mo' : 'mos').' '.$suffix;
    }

    private function cutoff(CarbonImmutable $today, int $months): CarbonImmutable
    {
        $cutoff = $today->addMonthsNoOverflow($months);

        return $today->isLastOfMonth() ? $cutoff->endOfMonth() : $cutoff;
    }
}
