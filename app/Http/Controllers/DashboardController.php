<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Bir\SupportingDocumentsController as BirSupportingDocumentsController;
use App\Http\Controllers\Dnd\DealerDevelopmentController;
use App\Models\BusinessPermitApplication;
use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\Site;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(
        Request $request,
        GreenPrerequisiteEvaluator $evaluator,
        DealerDevelopmentController $dealerDevelopment,
        BirSupportingDocumentsController $birSupportingDocuments
    ): View|RedirectResponse {
        $user = $request->user();

        if ($user->isSystemAdministrator()) {
            return redirect()->route('admin.dashboard');
        }

        if ($user->isPermitsLicenses() && config('compliance.features.permits_licenses', true)) {
            return $this->permitsLicensesDashboard($evaluator);
        }

        if ($user->isBir()) {
            return $birSupportingDocuments->dashboard($request);
        }

        if ($user->isDnd()) {
            return $dealerDevelopment->dashboard($request);
        }

        return view('dashboard', ['pageTitle' => 'DND Compliance Dashboard']);
    }

    public function admin(): View
    {
        return view('dashboard', ['pageTitle' => 'System Admin Dashboard']);
    }

    public function permits(GreenPrerequisiteEvaluator $evaluator): View
    {
        return $this->permitsLicensesDashboard($evaluator);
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

            }

            foreach ($site->expiringPermits($today) as $permit) {
                $business = $permit instanceof BusinessPermitApplication;
                $expiringItems->push([
                    'site' => $site,
                    'label' => $business ? "Business Permit ({$permit->permit_year})" : $permit->typeLabel(),
                    'number' => $business ? ($permit->issued_permit_number ?: $permit->application_reference) : $permit->permit_number,
                    'expiry_date' => $business ? $permit->confirmed_expiry_date : $permit->expiry_date,
                    'is_expired' => $permit->isExpired($today),
                    'url' => route('permits-licenses.sites.show', $business ? ['site' => $site, 'tab' => 'business-permits'] : ['site' => $site]),
                ]);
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
                'companies_total' => Company::count(),
                'company_doc_gaps' => $this->companyDocumentGapCount(),
                'expiring_total' => $expiringItems->count(),
                'address_pending_total' => $addressPendingItems->count(),
                'active_applications' => $pendingAppsCount,
                'issued_pending_post' => $pendingCtcOrReceiptCount,
            ],
            'expiringItems' => $expiringItems->sortBy('expiry_date')->take(10)->values(),
            'addressPendingItems' => $addressPendingItems->take(10)->values(),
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
