<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Bir\SupportingDocumentsController as BirSupportingDocumentsController;
use App\Http\Controllers\Dnd\DealerDevelopmentController;
use App\Http\Controllers\SalesSupport\LtoWorkspaceController;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\BusinessPermitApplication;
use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\Site;
use App\Models\User;
use App\Services\ListFilters;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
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

        if ($user->isDnd()) {
            return $dealerDevelopment->dashboard($request);
        }

        return view('dashboard', ['pageTitle' => 'DND Compliance Dashboard']);
    }

    public function admin(): View
    {
        $timezone = ListFilters::timezone();
        $today = now($timezone)->startOfDay();

        return view('dashboard', [
            'pageTitle' => 'System Admin Dashboard',
            'accountCounts' => User::query()->selectRaw('account_status, count(*) as total')
                ->groupBy('account_status')->pluck('total', 'account_status'),
            'roleCount' => count(config('compliance.roles', [])),
            'areaCount' => Area::count(),
            'branchCount' => Branch::count(),
            'todayEvents' => AuditLog::where('created_at', '>=', $today->copy()->utc())
                ->where('created_at', '<', $today->copy()->addDay()->utc())->count(),
            'recentEvents' => AuditLog::with('user:id,name')->latest()->orderByDesc('id')->limit(10)->get(),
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
        $sites = Site::query()
            ->with([
                ...array_values(GreenPrerequisiteEvaluator::DND_FILE_RELATIONS),
                'company:id,legal_name',
                'dealerApplication:id,site_id,updated_at',
                'currentPermits.uploader:id,name',
                'currentPermits.addressReviewer:id,name',
                'prerequisiteDecisions.decider:id,name',
                'businessPermitApplications',
            ])
            ->orderByDesc('id')
            ->get();

        $evaluations = [];
        $readyCount = 0;
        $blockedCount = 0;
        $expiringCount = 0;
        $expiredCount = 0;
        $today = now(config('compliance.sla.timezone', 'Asia/Manila'))->startOfDay();

        foreach ($sites as $site) {
            $eval = $evaluations[$site->id] = $evaluator->evaluate($site, $today);
            if ($eval['ready_for_business_permit']) {
                $readyCount++;
            } else {
                $blockedCount++;
            }

            foreach ($site->expiringPermits($today) as $permit) {
                $expiringCount++;
                $expiredCount += (int) $permit->isExpired($today);
            }
        }

        $applications = BusinessPermitApplication::query()
            ->whereHas('site')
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

        return view('permits-licenses.dashboard', [
            'pageTitle' => 'Permits & Licenses Dashboard',
            'metrics' => [
                'sites_total' => $sites->count(),
                'sites_ready' => $readyCount,
                'sites_blocked' => $blockedCount,
                'company_doc_gaps' => $this->companyDocumentGapCount(),
                'expiring_total' => $expiringCount,
                'expired_total' => $expiredCount,
                'active_applications' => $pendingAppsCount,
                'issued_pending_post' => $pendingCtcOrReceiptCount,
            ],
            'activity' => $activity->build($request, $sites, $evaluations, $today),
        ]);
    }

    private function companyDocumentGapCount(): int
    {
        $required = array_keys(CorporateDocument::SHARED_TYPES);

        return Company::query()
            ->where('is_active', true)
            ->with('currentCorporateDocuments:id,company_id,document_type')
            ->get()
            ->filter(function (Company $company) use ($required): bool {
                $present = $company->currentCorporateDocuments->pluck('document_type');

                return collect($required)->contains(fn (string $type): bool => ! $present->contains($type));
            })
            ->count();
    }
}
