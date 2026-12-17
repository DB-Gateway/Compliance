<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Bir\SupportingDocumentsController as BirSupportingDocumentsController;
use App\Http\Controllers\Dnd\DealerDevelopmentController;
use App\Http\Controllers\Inventory\InventoryWorkspaceController;
use App\Http\Controllers\SalesSupport\LtoWorkspaceController;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\BusinessPermitApplication;
use App\Models\DealerApplication;
use App\Models\LtoAccreditation;
use App\Models\LtoDraftItem;
use App\Models\Site;
use App\Models\SitePermit;
use App\Models\User;
use App\Services\AdminDashboardActivity;
use App\Services\ListFilters;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use App\Services\PermitsLicenses\PermitDocumentRequests;
use App\Services\PermitsLicenses\PermitLifecycle;
use App\Services\PermitsLicenses\PermitsDashboardActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(
        Request $request,
        GreenPrerequisiteEvaluator $evaluator,
        DealerDevelopmentController $dealerDevelopment,
        BirSupportingDocumentsController $birSupportingDocuments,
        LtoWorkspaceController $ltoWorkspace,
        InventoryWorkspaceController $inventoryWorkspace,
        PermitsDashboardActivity $activity
    ): View|RedirectResponse {
        $user = $request->user();

        if ($user->isSystemAdministrator()) {
            return redirect()->route('admin.dashboard');
        }

        if ($user->isPermitsLicenses() && config('compliance.features.permits_licenses', true)) {
            return $this->permitsLicensesDashboard($request, $evaluator, $activity);
        }

        if ($user->isBir()) {
            return $birSupportingDocuments->dashboard($request);
        }

        if ($user->isSalesSupport()) {
            return $ltoWorkspace->dashboard($request);
        }

        if ($user->isInventory()) {
            return $inventoryWorkspace->dashboard($request);
        }

        if ($user->isDnd()) {
            return $dealerDevelopment->dashboard($request);
        }

        return view('dashboard', ['pageTitle' => 'DND Compliance Dashboard']);
    }

    public function admin(Request $request, AdminDashboardActivity $activity): View
    {
        $timezone = ListFilters::timezone();
        $today = now($timezone)->startOfDay();
        $accountCounts = User::query()->selectRaw('account_status, count(*) as total')
            ->groupBy('account_status')->pluck('total', 'account_status');

        $dealerCompleted = DealerApplication::query()->whereHas('site')->where('status', 'completed')->count();
        $dealerPending = DealerApplication::query()->whereHas('site')->where('status', '!=', 'completed')->count();

        $businessPermitCompleted = BusinessPermitApplication::query()
            ->whereHas('site')
            ->where('application_type', BusinessPermitApplication::TYPE_NEW)
            ->where('status', BusinessPermitApplication::STATUS_ISSUED)
            ->count();
        $businessPermitPending = BusinessPermitApplication::query()
            ->whereHas('site')
            ->where('application_type', BusinessPermitApplication::TYPE_NEW)
            ->where('status', '!=', BusinessPermitApplication::STATUS_ISSUED)
            ->count();

        $renewalAppsPending = BusinessPermitApplication::query()
            ->whereHas('site')
            ->where('application_type', BusinessPermitApplication::TYPE_RENEWAL)
            ->where('status', '!=', BusinessPermitApplication::STATUS_ISSUED)
            ->count();
        $renewalAppsCompleted = BusinessPermitApplication::query()
            ->whereHas('site')
            ->where('application_type', BusinessPermitApplication::TYPE_RENEWAL)
            ->where('status', BusinessPermitApplication::STATUS_ISSUED)
            ->count();

        $sitesForRenewals = Site::query()
            ->with(['currentPermits', 'businessPermitApplications'])
            ->get();
        $duePermitsCount = 0;
        foreach ($sitesForRenewals as $site) {
            $duePermitsCount += $site->expiringPermits($today)->count();
        }
        $renewedSitePermitsCompleted = SitePermit::query()
            ->whereHas('site')
            ->where('is_current', true)
            ->where('version_number', '>', 1)
            ->count();

        $ltoApplications = LtoDraftItem::query()->distinct('reference')->count('reference');
        $ltoRenewals = LtoAccreditation::dueForRenewal($today)->count();

        return view('dashboard', [
            'pageTitle' => 'System Admin Dashboard',
            'accountCounts' => $accountCounts,
            'userCount' => (int) $accountCounts->sum(),
            'roleCount' => count(config('compliance.roles', [])),
            'areaCount' => Area::count(),
            'branchCount' => Branch::count(),
            'todayEvents' => AuditLog::where('created_at', '>=', $today->copy()->utc())
                ->where('created_at', '<', $today->copy()->addDay()->utc())->count(),
            'dashboardCards' => [
                'dealer_development' => [
                    'pending' => $dealerPending,
                    'completed' => $dealerCompleted,
                ],
                'business_permit' => [
                    'pending' => $businessPermitPending,
                    'completed' => $businessPermitCompleted,
                ],
                'permits_renewal' => [
                    'pending' => $renewalAppsPending + $duePermitsCount,
                    'completed' => $renewalAppsCompleted + $renewedSitePermitsCompleted,
                ],
                'lto_accreditation' => [
                    'application' => $ltoApplications,
                    'renewal' => $ltoRenewals,
                ],
            ],
            'recentActivity' => $activity->build($request),
            'auditTimezone' => $timezone,
        ]);
    }

    public function permits(Request $request, GreenPrerequisiteEvaluator $evaluator, PermitsDashboardActivity $activity): View
    {
        return $this->permitsLicensesDashboard($request, $evaluator, $activity);
    }

    private function permitsLicensesDashboard(
        Request $request,
        GreenPrerequisiteEvaluator $evaluator,
        PermitsDashboardActivity $activity
    ): View {
        $sites = Site::query()->availableToPermits()
            ->with([
                ...array_values(GreenPrerequisiteEvaluator::DND_FILE_RELATIONS),
                ...PermitDocumentRequests::RELATIONS,
                'company:id,legal_name',
                'currentPermits.uploader:id,name',
                'currentPermits.addressReviewer:id,name',
                'prerequisiteDecisions.decider:id,name',
                'businessPermitApplications',
            ])
            ->orderByDesc('id')
            ->get()->filter->isAvailableToPermits();

        $evaluations = [];
        $documentRequestCounts = array_fill_keys(array_keys(PermitDocumentRequests::TYPES), 0);
        $completedDocumentRequestCounts = ['received' => 0, 'sent' => 0];
        $permitStatusCounts = ['not_started' => 0, 'pending' => 0, 'completed' => 0];
        $businessPermitStatusCounts = ['pending' => 0, 'completed' => 0];
        $readyCount = 0;
        $blockedCount = 0;
        $expiringCount = 0;
        $expiredCount = 0;
        $pendingAppsCount = 0;
        $pendingCtcOrReceiptCount = 0;
        $dueBySite = [];
        $today = now(config('compliance.sla.timezone', 'Asia/Manila'))->startOfDay();

        foreach ($sites as $site) {
            $eval = $evaluations[$site->id] = $evaluator->evaluate($site, $today);
            $lifecycleStatuses = PermitLifecycle::filterStatuses($site, $eval);
            $permitStatus = PermitLifecycle::overallStatusFor($lifecycleStatuses);
            if (isset($permitStatusCounts[$permitStatus])) {
                $permitStatusCounts[$permitStatus]++;
            }
            $businessPermitStatus = $lifecycleStatuses->get('business-permit');
            if (isset($businessPermitStatusCounts[$businessPermitStatus])) {
                $businessPermitStatusCounts[$businessPermitStatus]++;
            }
            $documentRequests = PermitDocumentRequests::forSite($site, $eval);
            foreach ($documentRequests as $type => $documentRequest) {
                if ($documentRequest['count'] > 0) {
                    $documentRequestCounts[$type]++;
                }
            }
            foreach (['received' => ['received', 'lto_received'], 'sent' => ['sent']] as $direction => $types) {
                $completedDocumentRequestCounts[$direction] += PermitDocumentRequests::completedCount($documentRequests, $types);
            }
            if ($eval['ready_for_business_permit']) {
                $readyCount++;
            } else {
                $blockedCount++;
            }

            $dueBySite[$site->id] = $site->expiringPermits($today);
            foreach ($dueBySite[$site->id] as $permit) {
                if ($permit instanceof SitePermit && ! in_array($permit->permit_type, SitePermit::EXPIRING_TYPES_REQUIRING_DATE, true)) {
                    continue;
                }
                $expiringCount++;
                $expiredCount += (int) $permit->isExpired($today);
            }
            foreach ($site->businessPermitApplications as $application) {
                if ($application->isIssued()) {
                    $pendingCtcOrReceiptCount += (int) (! $application->hasReceipt() || ! $application->hasCtc());
                } elseif (array_key_exists($application->status, BusinessPermitApplication::STATUSES)) {
                    $pendingAppsCount++;
                }
            }
        }

        return view('permits-licenses.dashboard', [
            'pageTitle' => 'Permits & Licenses Dashboard',
            'metrics' => [
                'sites_total' => $sites->count(),
                'sites_ready' => $readyCount,
                'sites_blocked' => $blockedCount,
                'expiring_total' => $expiringCount,
                'expired_total' => $expiredCount,
                'active_applications' => $pendingAppsCount,
                'issued_pending_post' => $pendingCtcOrReceiptCount,
            ],
            'activity' => $activity->build($request, $sites, $evaluations, $dueBySite, $today),
            'documentRequestCounts' => $documentRequestCounts,
            'completedDocumentRequestCounts' => $completedDocumentRequestCounts,
            'permitStatusCounts' => $permitStatusCounts,
            'businessPermitStatusCounts' => $businessPermitStatusCounts,
        ]);
    }

}
