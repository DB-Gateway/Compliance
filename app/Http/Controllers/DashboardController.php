<?php

namespace App\Http\Controllers;

use App\Models\BusinessPermitApplication;
use App\Models\Company;
use App\Models\Site;
use App\Models\SitePermit;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, GreenPrerequisiteEvaluator $evaluator): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->isSystemAdministrator()) {
            return redirect()->route('admin.dashboard');
        }

        if ($user->isPermitsLicenses() && config('compliance.features.permits_licenses', true)) {
            return $this->permitsLicensesDashboard($evaluator);
        }

        return view('dashboard', ['pageTitle' => 'DND Compliance Dashboard']);
    }

    public function admin(): View
    {
        return view('dashboard', ['pageTitle' => 'System Admin Dashboard']);
    }

    private function permitsLicensesDashboard(GreenPrerequisiteEvaluator $evaluator): View
    {
        $sites = Site::query()
            ->with([
                'company:id,legal_name',
                'currentPermits.uploader:id,name',
                'currentPermits.addressReviewer:id,name',
                'prerequisiteDecisions.decider:id,name',
                'businessPermitApplications',
            ])
            ->orderByDesc('id')
            ->get();

        $readyCount = 0;
        $blockedCount = 0;
        $expiringItems = collect();
        $addressPendingItems = collect();
        $today = now(config('compliance.sla.timezone', 'Asia/Manila'))->startOfDay();

        foreach ($sites as $site) {
            $eval = $evaluator->evaluate($site, $today);
            if ($eval['ready_for_business_permit']) {
                $readyCount++;
            } else {
                $blockedCount++;
            }

            foreach ($site->currentPermits as $permit) {
                if ($permit->requiresAddressCheck() && ! $permit->isAddressCleared()) {
                    $addressPendingItems->push([
                        'site' => $site,
                        'permit' => $permit,
                        'kind' => 'Site Permit',
                    ]);
                }

                $window = $permit->permit_type === SitePermit::TYPE_PCO_DENR_ACCREDITATION ? 6 : 2;
                if ($permit->expiry_date !== null && ($permit->isExpired($today) || $permit->isExpiringWithinMonths($window, $today))) {
                    $expiringItems->push([
                        'site' => $site,
                        'label' => $permit->typeLabel(),
                        'number' => $permit->permit_number,
                        'expiry_date' => $permit->expiry_date,
                        'is_expired' => $permit->isExpired($today),
                        'url' => route('permits-licenses.sites.show', $site),
                    ]);
                }
            }
        }

        $applications = BusinessPermitApplication::query()
            ->with('site:id,operating_name,reference_code')
            ->orderByDesc('id')
            ->get();

        $pendingAppsCount = $applications->whereIn('status', [
            BusinessPermitApplication::STATUS_PREPARING,
            BusinessPermitApplication::STATUS_SUBMITTED,
            BusinessPermitApplication::STATUS_LGU_CORRECTION,
        ])->count();

        $issuedApps = $applications->where('status', BusinessPermitApplication::STATUS_ISSUED);
        $pendingCtcOrReceiptCount = $issuedApps->filter(fn (BusinessPermitApplication $app) => ! $app->hasReceipt() || ! $app->hasCtc())->count();

        foreach ($issuedApps as $bp) {
            if ($bp->site && $bp->confirmed_expiry_date !== null && ($bp->isExpired($today) || $bp->isExpiringWithinMonths(2, $today))) {
                $expiringItems->push([
                    'site' => $bp->site,
                    'label' => "Business Permit ({$bp->permit_year})",
                    'number' => $bp->issued_permit_number ?: $bp->application_reference,
                    'expiry_date' => $bp->confirmed_expiry_date,
                    'is_expired' => $bp->isExpired($today),
                    'url' => route('permits-licenses.sites.show', ['site' => $bp->site_id, 'tab' => 'business-permits']),
                ]);
            }
        }

        return view('permits-licenses.dashboard', [
            'pageTitle' => 'Permits & Licenses Dashboard',
            'metrics' => [
                'sites_total' => $sites->count(),
                'sites_ready' => $readyCount,
                'sites_blocked' => $blockedCount,
                'companies_total' => Company::count(),
                'expiring_total' => $expiringItems->count(),
                'address_pending_total' => $addressPendingItems->count(),
                'active_applications' => $pendingAppsCount,
                'issued_pending_post' => $pendingCtcOrReceiptCount,
            ],
            'expiringItems' => $expiringItems->sortBy('expiry_date')->take(10)->values(),
            'addressPendingItems' => $addressPendingItems->take(10)->values(),
        ]);
    }
}
