<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class ChecklistValidity
{
    /** @return array{date: ?string, label: string, state: string} */
    public static function describe(?string $date, CarbonInterface $today, bool $permanent = false, ?CarbonInterface $noticeThrough = null): array
    {
        $expiry = $date === null ? null : Carbon::parse($date, $today->timezone);
        $days = $expiry === null ? null : (int) $today->diffInDays($expiry, false);

        return [
            'date' => $date,
            'state' => match (true) {
                $expiry === null => 'undated',
                $days < 0 => 'expired',
                $expiry->lte($noticeThrough ?? $today->copy()->addMonthsNoOverflow(2)) => 'expiring',
                default => 'current',
            },
            'label' => match (true) {
                $days === null => $permanent ? 'n/a' : '—',
                $days < 0 => 'Expired',
                $days === 0 => 'Due today',
                $days === 1 => '1 day left',
                $days >= 30 => round($days / 30, 1).' mos. left',
                default => $days.' days left',
            },
        ];
    }
}
