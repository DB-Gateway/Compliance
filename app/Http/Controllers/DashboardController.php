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
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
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

        $permitToday = CarbonImmutable::instance($today);
        $twoMonths = $permitToday->addMonthsNoOverflow(2)->toDateString();
        $sixMonths = $permitToday->addMonthsNoOverflow(6)->toDateString();
        $duePermitsCount = SitePermit::query()->whereHas('site')->where('is_current', true)
            ->where(fn ($query) => $query
                ->where(fn ($permit) => $permit->where('permit_type', '!=', SitePermit::TYPE_PCO_DENR_ACCREDITATION)
                    ->where('expiry_date', '<=', $twoMonths))
                ->orWhere(fn ($permit) => $permit->where('permit_type', SitePermit::TYPE_PCO_DENR_ACCREDITATION)
                    ->where('expiry_date', '<=', $sixMonths)))
            ->count();
        $latestIssued = BusinessPermitApplication::query()
            ->select('issued.id')->from('business_permit_applications as issued')
            ->whereColumn('issued.site_id', 'business_permit_applications.site_id')
            ->where('issued.status', BusinessPermitApplication::STATUS_ISSUED)
            ->orderByDesc('issued.permit_year')->orderByDesc('issued.id')->limit(1);
        $duePermitsCount += BusinessPermitApplication::query()->whereHas('site')
            ->where('status', BusinessPermitApplication::STATUS_ISSUED)
            ->where('confirmed_expiry_date', '<=', $twoMonths)
            ->where('id', '=', $latestIssued)->count();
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
        $disk = Storage::disk('local');
        $fileAvailability = [];
        $fileExists = function (string $path) use ($disk, &$fileAvailability): bool {
            return $fileAvailability[$path] ??= $disk->fileExists($path);
        };

        $sites = Site::query()->availableToPermits()
            ->with([
                ...PermitDocumentRequests::RELATIONS,
                'company:id,legal_name',
                'currentPermits',
                'prerequisiteDecisions',
                'businessPermitApplications',
            ])
            ->orderByDesc('id')
            ->get()->filter(fn (Site $site) => $site->isAvailableToPermits($fileExists));

        $dndSites = $sites->filter->isDndProposal();
        if ($dndSites->isNotEmpty()) {
            $dndSites->loadMissing(array_values(GreenPrerequisiteEvaluator::DND_FILE_RELATIONS));
        }

        $evaluations = [];
        $documentRequestCounts = array_fill_keys(array_keys(PermitDocumentRequests::TYPES), 0);
        $completedDocumentRequestCounts = ['received' => 0, 'sent' => 0];
        $permitStatusCounts = ['not_started' => 0, 'pending' => 0, 'completed' => 0];
        $businessPermitStatusCounts = ['pending' => 0, 'completed' => 0];
        $readyCount = 0;
        $blockedCount = 0;
        $activePermitsCount = 0;
        $expiringCount = 0;
        $expiredCount = 0;
        $pendingAppsCount = 0;
        $pendingCtcOrReceiptCount = 0;
        $dueBySite = [];
        $today = CarbonImmutable::today(config('compliance.sla.timezone', 'Asia/Manila'));

        foreach ($sites as $site) {
            $eval = $evaluations[$site->id] = $evaluator->evaluateLoaded($site, $today, $fileExists);
            $lifecycleStatuses = PermitLifecycle::filterStatuses($site, $eval);
            $permitStatus = PermitLifecycle::overallStatusFor($lifecycleStatuses);
            if (isset($permitStatusCounts[$permitStatus])) {
                $permitStatusCounts[$permitStatus]++;
            }
            $businessPermitStatus = $lifecycleStatuses->get('business-permit');
            if (isset($businessPermitStatusCounts[$businessPermitStatus])) {
                $businessPermitStatusCounts[$businessPermitStatus]++;
            }
            $documentRequests = PermitDocumentRequests::forSite($site, $eval, availableToPermits: true, fileExists: $fileExists);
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
            $issuedBp = $site->latestIssuedBusinessPermit();
            if ($issuedBp !== null && ! $dueBySite[$site->id]->containsStrict($issuedBp)) {
                $activePermitsCount++;
            }
            foreach ($site->currentPermits as $permit) {
                $isTracked = in_array($permit->permit_type, SitePermit::EXPIRING_TYPES_REQUIRING_DATE, true)
                    || ($permit->permit_type === SitePermit::TYPE_BUILDING_INSPECTION && $permit->expiry_date !== null);
                if ($isTracked && ! $dueBySite[$site->id]->containsStrict($permit)) {
                    $activePermitsCount++;
                }
            }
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
                'active_total' => $activePermitsCount,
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
