<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class ChecklistValidity
{
    public static function formatRemaining(CarbonInterface $expiry, CarbonInterface $today): string
    {
        $timezone = $today->getTimezone();
        $expiryDay = Carbon::parse($expiry->toDateString(), $timezone)->startOfDay();
        $todayDay = Carbon::parse($today->toDateString(), $timezone)->startOfDay();

        if ($expiryDay->equalTo($todayDay)) {
            return 'Due today';
        }

        $isOverdue = $expiryDay->lt($todayDay);
        $diff = $isOverdue ? $expiryDay->diff($todayDay) : $todayDay->diff($expiryDay);

        $parts = [];
        if ($diff->y > 0) {
            $parts[] = $diff->y.' '.($diff->y === 1 ? 'year' : 'years');
        }
        if ($diff->m > 0) {
            $parts[] = $diff->m.' '.($diff->m === 1 ? 'month' : 'months');
        }
        $parts[] = $diff->d.' '.($diff->d === 1 ? 'day' : 'days');

        return implode(' ', $parts).' '.($isOverdue ? 'overdue' : 'left');
    }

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
            'label' => $expiry === null
                ? ($permanent ? 'n/a' : '—')
                : self::formatRemaining($expiry, $today),
        ];
    }
}
