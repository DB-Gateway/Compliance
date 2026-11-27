<?php

namespace App\Services\PermitsLicenses;

use App\Models\BusinessPermitApplication;
use App\Models\PermitReminderDispatch;
use App\Models\SitePermit;
use App\Models\User;
use App\Notifications\PermitExpiryReminderNotification;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Evaluates permit expiry reminder windows in Asia/Manila and dispatches
 * deduplicated in-app notifications to active Permits & Licenses accounts.
 */
class PermitReminderDispatcher
{
    private const TWO_MONTH_PERMIT_TYPES = [
        SitePermit::TYPE_BFP_FSIC,
        SitePermit::TYPE_SANITARY_PERMIT,
        SitePermit::TYPE_DTI_PERMIT,
        SitePermit::TYPE_CGLI_INSURANCE,
        SitePermit::TYPE_PERFORMANCE_BOND,
    ];

    /**
     * @return array{dispatched: int, recipients: int}
     */
    public function dispatch(?CarbonInterface $asOf = null): array
    {
        if (! config('compliance.features.workflow_notifications', true)) {
            return ['dispatched' => 0, 'recipients' => 0];
        }

        $today = ($asOf ? CarbonImmutable::instance($asOf) : CarbonImmutable::now(config('compliance.sla.timezone', 'Asia/Manila')))->startOfDay();
        $recipients = $this->resolveRecipients();

        if ($recipients->isEmpty()) {
            return ['dispatched' => 0, 'recipients' => 0];
        }

        $dispatched = 0;

        // 1. Current site permits with 2-month reminder windows
        $twoMonthCutoff = $today->addMonthsNoOverflow(2);
        $twoMonthPermits = SitePermit::query()
            ->with('site')
            ->where('is_current', true)
            ->whereIn('permit_type', self::TWO_MONTH_PERMIT_TYPES)
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', $twoMonthCutoff->toDateString())
            ->get();

        foreach ($twoMonthPermits as $permit) {
            if (! $permit->site) {
                continue;
            }

            if ($this->recordAndSend(
                $permit,
                PermitReminderDispatch::WINDOW_TWO_MONTHS,
                $permit->expiry_date->toDateString(),
                $recipients,
                [
                    'title' => "{$permit->typeLabel()} Renewal Due",
                    'message' => sprintf(
                        '%s (%s) %s on %s.',
                        $permit->site->operating_name,
                        $permit->permit_number ?: 'No permit number',
                        $permit->isExpired($today) ? 'expired' : 'expires',
                        $permit->expiry_date->format('M d, Y')
                    ),
                    'site_id' => $permit->site_id,
                    'site_name' => $permit->site->operating_name,
                    'permit_type' => $permit->permit_type,
                    'permit_label' => $permit->typeLabel(),
                    'reminder_window' => PermitReminderDispatch::WINDOW_TWO_MONTHS,
                    'expiry_date' => $permit->expiry_date->toDateString(),
                    'severity' => $permit->isExpired($today) ? 'danger' : 'warning',
                    'action_url' => route('permits-licenses.sites.show', $permit->site_id),
                ]
            )) {
                $dispatched++;
            }
        }

        // 2. PCO DENR Accreditation: 6-month first reminder + 2-month follow-up if still pending renewal
        $sixMonthCutoff = $today->addMonthsNoOverflow(6);
        $pcoPermits = SitePermit::query()
            ->with('site')
            ->where('is_current', true)
            ->where('permit_type', SitePermit::TYPE_PCO_DENR_ACCREDITATION)
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', $sixMonthCutoff->toDateString())
            ->get();

        foreach ($pcoPermits as $pco) {
            if (! $pco->site) {
                continue;
            }

            // 6-month initial reminder
            if ($this->recordAndSend(
                $pco,
                PermitReminderDispatch::WINDOW_SIX_MONTHS,
                $pco->expiry_date->toDateString(),
                $recipients,
                [
                    'title' => 'PCO Accreditation Renewal Reminder (6 Months)',
                    'message' => sprintf(
                        '%s — PCO %s accreditation (%s) expires on %s.',
                        $pco->site->operating_name,
                        $pco->pco_name ?: 'assigned PCO',
                        $pco->permit_number ?: 'No number',
                        $pco->expiry_date->format('M d, Y')
                    ),
                    'site_id' => $pco->site_id,
                    'site_name' => $pco->site->operating_name,
                    'permit_type' => $pco->permit_type,
                    'permit_label' => $pco->typeLabel(),
                    'reminder_window' => PermitReminderDispatch::WINDOW_SIX_MONTHS,
                    'expiry_date' => $pco->expiry_date->toDateString(),
                    'severity' => 'warning',
                    'action_url' => route('permits-licenses.sites.show', $pco->site_id),
                ]
            )) {
                $dispatched++;
            }

            // 2-month follow-up if still not superseded by a renewed PCO certificate
            if ($pco->expiry_date->startOfDay()->lte($twoMonthCutoff)) {
                if ($this->recordAndSend(
                    $pco,
                    PermitReminderDispatch::WINDOW_TWO_MONTHS_FOLLOWUP,
                    $pco->expiry_date->toDateString(),
                    $recipients,
                    [
                        'title' => 'PCO Accreditation Follow-Up (2 Months)',
                        'message' => sprintf(
                            'Follow-up: %s — PCO %s accreditation %s on %s and renewal is still pending.',
                            $pco->site->operating_name,
                            $pco->pco_name ?: 'assigned PCO',
                            $pco->isExpired($today) ? 'expired' : 'expires',
                            $pco->expiry_date->format('M d, Y')
                        ),
                        'site_id' => $pco->site_id,
                        'site_name' => $pco->site->operating_name,
                        'permit_type' => $pco->permit_type,
                        'permit_label' => $pco->typeLabel(),
                        'reminder_window' => PermitReminderDispatch::WINDOW_TWO_MONTHS_FOLLOWUP,
                        'expiry_date' => $pco->expiry_date->toDateString(),
                        'severity' => 'danger',
                        'action_url' => route('permits-licenses.sites.show', $pco->site_id),
                    ]
                )) {
                    $dispatched++;
                }
            }
        }

        // 3. Latest issued Business Permit per site within 2 months of confirmed expiry date
        $latestIssuedIds = BusinessPermitApplication::query()
            ->where('status', BusinessPermitApplication::STATUS_ISSUED)
            ->whereNotNull('confirmed_expiry_date')
            ->selectRaw('MAX(id) as latest_id')
            ->groupBy('site_id')
            ->pluck('latest_id');

        if ($latestIssuedIds->isNotEmpty()) {
            $expiringBps = BusinessPermitApplication::query()
                ->with('site')
                ->whereIn('id', $latestIssuedIds)
                ->whereDate('confirmed_expiry_date', '<=', $twoMonthCutoff->toDateString())
                ->get();

            foreach ($expiringBps as $bp) {
                if (! $bp->site) {
                    continue;
                }

                if ($this->recordAndSend(
                    $bp,
                    PermitReminderDispatch::WINDOW_TWO_MONTHS,
                    $bp->confirmed_expiry_date->toDateString(),
                    $recipients,
                    [
                        'title' => "Business Permit Renewal Due ({$bp->permit_year})",
                        'message' => sprintf(
                            '%s — Business Permit %s %s on %s.',
                            $bp->site->operating_name,
                            $bp->issued_permit_number ?: $bp->application_reference,
                            $bp->isExpired($today) ? 'expired' : 'expires',
                            $bp->confirmed_expiry_date->format('M d, Y')
                        ),
                        'site_id' => $bp->site_id,
                        'site_name' => $bp->site->operating_name,
                        'permit_type' => 'business_permit',
                        'permit_label' => 'Business Permit',
                        'reminder_window' => PermitReminderDispatch::WINDOW_TWO_MONTHS,
                        'expiry_date' => $bp->confirmed_expiry_date->toDateString(),
                        'severity' => $bp->isExpired($today) ? 'danger' : 'warning',
                        'action_url' => route('permits-licenses.sites.show', ['site' => $bp->site_id, 'tab' => 'business-permits']),
                    ]
                )) {
                    $dispatched++;
                }
            }
        }

        return [
            'dispatched' => $dispatched,
            'recipients' => $recipients->count(),
        ];
    }

    /**
     * @return Collection<int, User>
     */
    private function resolveRecipients(): Collection
    {
        $permitsUsers = User::query()
            ->where('system_role', User::ROLE_PERMITS_LICENSES)
            ->where('account_status', User::STATUS_ACTIVE)
            ->get();

        if ($permitsUsers->isNotEmpty()) {
            return $permitsUsers;
        }

        return User::query()
            ->where('system_role', User::ROLE_SYSTEM_ADMIN)
            ->where('account_status', User::STATUS_ACTIVE)
            ->get();
    }

    /**
     * @param  Collection<int, User>  $recipients
     * @param  array<string, mixed>  $payload
     */
    private function recordAndSend(
        object $remindable,
        string $window,
        string $expiryDate,
        Collection $recipients,
        array $payload
    ): bool {
        $shouldNotify = DB::transaction(function () use ($remindable, $window, $expiryDate): bool {
            $exists = PermitReminderDispatch::query()
                ->where('remindable_type', $remindable::class)
                ->where('remindable_id', $remindable->getKey())
                ->where('reminder_window', $window)
                ->whereDate('expiry_date', $expiryDate)
                ->exists();

            if ($exists) {
                return false;
            }

            PermitReminderDispatch::create([
                'remindable_type' => $remindable::class,
                'remindable_id' => $remindable->getKey(),
                'reminder_window' => $window,
                'expiry_date' => $expiryDate,
                'dispatched_at' => now(),
            ]);

            return true;
        });

        if (! $shouldNotify) {
            return false;
        }

        Notification::send($recipients, new PermitExpiryReminderNotification($payload));

        return true;
    }
}
