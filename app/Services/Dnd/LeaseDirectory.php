<?php

namespace App\Services\Dnd;

use App\Models\SiteLease;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

final class LeaseDirectory
{
    public const STATUSES = ['Active', 'Expiring', 'Expired'];

    public const FILTER_STATUSES = [...self::STATUSES, 'Not available'];

    public function statusCounts(): array
    {
        $today = CarbonImmutable::today(config('compliance.sla.timezone', 'Asia/Manila'));

        $end = SiteLease::APPLICABLE_END_SQL;
        return SiteLease::query()->whereHas('activeDealerSites')
            ->selectRaw("CASE WHEN start_date IS NULL OR end_date IS NULL THEN 'Not available'
                WHEN DATE({$end}) < ? THEN 'Expired'
                WHEN DATE(start_date) > ? THEN 'Active'
                WHEN DATE({$end}) <= ? THEN 'Expiring'
                ELSE 'Active' END AS lease_status, COUNT(*) AS total", [
                $today->toDateString(), $today->toDateString(), SiteLease::noticeCutoff($today)->toDateString(),
            ])
            ->groupBy('lease_status')->pluck('total', 'lease_status')->map(fn ($count) => (int) $count)->all();
    }

    public function rows(): \Illuminate\Support\Collection
    {
        $today = CarbonImmutable::today(config('compliance.sla.timezone', 'Asia/Manila'));
        return SiteLease::query()->whereHas('activeDealerSites')
            ->with(['activeDealerSites.dealerApplication', 'activeDealerSites.company', 'leaseContractFile', 'taxDeclarationFile', 'rptFile'])
            ->get()->map(function (SiteLease $lease) use ($today): array {
                $start = $lease->start_date?->toDateString();
                $expiry = $lease->applicableEndDate();
                $end = $expiry?->toDateString();
                $termBand = null;
                if ($start && $end && $end > $start) {
                    $termStart = CarbonImmutable::parse($start, $today->timezone);
                    $termBand = match (true) {
                        $end < $termStart->addMonthsNoOverflow(12)->toDateString() => 'under_1',
                        $end < $termStart->addMonthsNoOverflow(36)->toDateString() => '1_to_3',
                        $end < $termStart->addMonthsNoOverflow(60)->toDateString() => '3_to_5',
                        default => '5_plus',
                    };
                }
                $status = match (true) {
                    ! $start || ! $end => 'Not available',
                    $end < $today->toDateString() => 'Expired',
                    $start > $today->toDateString() => 'Active',
                    $end <= SiteLease::noticeCutoff($today)->toDateString() => 'Expiring',
                    default => 'Active',
                };
                $documents = collect([$lease->leaseContractFile, $lease->taxDeclarationFile, $lease->rptFile]);
                $available = $documents->filter(fn ($file) => $file && filled($file->file_path) && Storage::disk('local')->exists($file->file_path))->count();
                $progress = [
                    'Documents' => $available === 3 ? 'Completed' : ($available ? 'Pending' : 'Not Started'),
                    'Site Location' => filled($lease->site_address) && filled($lease->city) && filled($lease->region) && (float) $lease->lot_area > 0 ? 'Completed' : (filled($lease->site_address) || filled($lease->city) || filled($lease->region) || $lease->lot_area ? 'Pending' : 'Not Started'),
                    'Lease Term' => $start && $end && $end > $start && (float) $lease->monthly_rent > 0 ? 'Completed' : ($start || $end || $lease->monthly_rent ? 'Pending' : 'Not Started'),
                ];
                $sites = $lease->activeDealerSites;
                $address = trim((string) $lease->site_address);
                foreach ([$lease->city, $lease->region] as $part) {
                    if (filled($part) && ! str_contains(mb_strtolower($address), mb_strtolower(trim($part)))) {
                        $address .= ($address !== '' ? ', ' : '').trim($part);
                    }
                }
                $days = $expiry ? (int) $today->diffInDays(CarbonImmutable::parse($end, $today->timezone)->startOfDay(), false) : null;
                $validity = null;
                if ($days !== null && $days < 0) {
                    $validity = abs($days).' '.(abs($days) === 1 ? 'Day' : 'Days').' Ago';
                } elseif ($days === 0) {
                    $validity = 'Due today';
                } elseif ($days !== null) {
                    $interval = $today->diff(CarbonImmutable::parse($end, $today->timezone)->startOfDay());
                    $parts = array_filter([
                        $interval->y ? $interval->y.' '.($interval->y === 1 ? 'Year' : 'Years') : null,
                        $interval->m ? $interval->m.' '.($interval->m === 1 ? 'Month' : 'Months') : null,
                        $interval->d ? $interval->d.' '.($interval->d === 1 ? 'Day' : 'Days') : null,
                    ]);
                    $validity = implode(', ', $parts);
                }
                return ['id' => $lease->id, 'address' => $address ?: '—', 'sites' => $sites, 'validity' => $validity,
                    'start' => $lease->start_date, 'end' => $expiry, 'updated' => $lease->updated_at,
                    'hub' => $sites->pluck('facility_hub')->filter()->unique()->implode(', '),
                    'term_type' => $lease->hasPretermination() ? 'Pre-termination' : 'Original Term',
                    ...LeaseRent::amounts($lease, $today),
                    'status' => $status, 'progress' => $progress, 'term_band' => $termBand];
            })->sortBy(fn ($row) => mb_strtolower($row['address']))->values();
    }
}
