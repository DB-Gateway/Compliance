<?php

namespace App\Services\Dnd;

use App\Models\SiteLease;
use Carbon\CarbonImmutable;

final class LeaseRent
{
    /** Match the forecast's lease anniversaries, monthly billing dates and centavo rounding. */
    public static function amounts(SiteLease $lease, CarbonImmutable $today): array
    {
        $start = $lease->start_date?->toImmutable();
        $end = $lease->applicableEndDate();
        $rent = (int) round((float) $lease->monthly_rent * 100);
        if (! $start || ! $end || $end->lte($start) || $rent <= 0) {
            return ['current_rent' => null, 'cumulative_rent' => null];
        }
        $today = $today->shiftTimezone($start->timezone)->startOfDay();
        if ($today->lt($start)) {
            return ['current_rent' => null, 'cumulative_rent' => 0];
        }

        $rate = (int) round((float) $lease->annual_escalation * 100);
        $increase = $lease->escalation_start_date?->toImmutable();
        if (! $increase || $increase->lt($start) || $rate <= 0) {
            $increase = null;
        } elseif ($increase->equalTo($start)) {
            $increase = $start->addYearNoOverflow();
        }

        $total = 0;
        $through = $today->min($end->addDay());
        // Anchor each billing month to the original day, including starts on the 29th–31st.
        for ($index = 0, $month = $start; $month->lte($through); $month = $next) {
            $next = $start->addMonthsNoOverflow(++$index);
            $complete = $next->lte($through);
            if ($increase && $increase->lt($next) && $increase->lte($through)) {
                $previous = $rent;
                $rent += round($rent * $rate / 10000);
                if ($complete) {
                    $days = $month->diffInDays($next);
                    $total += round($previous * $month->diffInDays($increase) / $days)
                        + round($rent * $increase->diffInDays($next) / $days);
                }
                $increase = $start->addYearsNoOverflow((int) ceil($index / 12));
            } elseif ($complete) {
                $total += $rent;
            }
        }

        return ['current_rent' => $today->lte($end) ? $rent / 100 : null, 'cumulative_rent' => $total / 100];
    }
}
