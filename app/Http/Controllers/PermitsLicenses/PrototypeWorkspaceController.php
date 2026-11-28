<?php

namespace App\Http\Controllers\PermitsLicenses;

use App\Http\Controllers\Controller;
use App\Support\PermitsLicensesPrototype\PrototypeFixtures;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Fixture-backed frontend controller for the Permits & Licenses workspace.
 *
 * Serves the real Permits & Licenses frontend routes from `PrototypeFixtures`
 * while backend persistence and API integration are still pending.
 */
class PrototypeWorkspaceController extends Controller
{
    public function dashboard(): View
    {
        return view('permits-licenses.prototype.dashboard', [
            'pageTitle' => 'Permits & Licenses Dashboard',
            'prototypeData' => PrototypeFixtures::dataset(),
        ]);
    }

    public function companyDocumentsIndex(Request $request): View
    {
        return view('permits-licenses.prototype.company-documents.index', [
            'pageTitle' => 'Company Documents — Permits & Licenses',
            'prototypeData' => PrototypeFixtures::dataset(),
            'initialFilters' => [
                'search' => trim((string) $request->query('search', '')),
                'status' => trim((string) $request->query('status', '')),
                'document_type' => trim((string) $request->query('document_type', '')),
                'scope' => trim((string) $request->query('scope', 'active')),
            ],
        ]);
    }

    public function companyDocumentsShow(Request $request, string $companyKey): View
    {
        $company = PrototypeFixtures::findCompany($companyKey);
        abort_if($company === null, 404);

        return view('permits-licenses.prototype.company-documents.show', [
            'pageTitle' => $company['legal_name'].' — Company Documents',
            'prototypeData' => PrototypeFixtures::dataset(),
            'companyKey' => $companyKey,
            'company' => $company,
            'backUrl' => $this->safeBackUrl(
                $request->query('back'),
                route('permits-licenses.company-documents.index')
            ),
        ]);
    }

    public function dealerComplianceIndex(Request $request): View
    {
        return view('permits-licenses.prototype.dealer-compliance.index', [
            'pageTitle' => 'Dealer Compliance — Permits & Licenses',
            'prototypeData' => PrototypeFixtures::dataset(),
            'initialFilters' => [
                'search' => trim((string) $request->query('search', '')),
                'queue' => trim((string) $request->query('queue', 'all')),
                'company' => trim((string) $request->query('company', '')),
                'brand' => trim((string) $request->query('brand', '')),
                'region' => trim((string) $request->query('region', '')),
                'classification' => trim((string) $request->query('classification', '')),
                'permit_type' => trim((string) $request->query('permit_type', '')),
            ],
        ]);
    }

    public function dealerComplianceShow(Request $request, string $dealerKey): View
    {
        $dealer = PrototypeFixtures::findDealer($dealerKey);
        abort_if($dealer === null, 404);

        $allowedTabs = ['business_local', 'business_permit_package', 'dti_insurance', 'bir', 'denr', 'supporting'];
        $tab = (string) $request->query('tab', 'business_local');
        if (! in_array($tab, $allowedTabs, true)) {
            $tab = 'business_local';
        }

        return view('permits-licenses.prototype.dealer-compliance.show', [
            'pageTitle' => $dealer['dealer_name'].' — Dealer Compliance',
            'prototypeData' => PrototypeFixtures::dataset(),
            'dealerKey' => $dealerKey,
            'dealer' => $dealer,
            'initialTab' => $tab,
            'backUrl' => $this->safeBackUrl(
                $request->query('back'),
                route('permits-licenses.dealer-compliance.index')
            ),
        ]);
    }

    public function renewalsIndex(Request $request): View
    {
        return view('permits-licenses.prototype.renewals.index', [
            'pageTitle' => 'Renewals — Permits & Licenses',
            'prototypeData' => PrototypeFixtures::dataset(),
            'initialFilters' => [
                'search' => trim((string) $request->query('search', '')),
                'window' => trim((string) $request->query('window', 'all')),
                'permit_type' => trim((string) $request->query('permit_type', '')),
                'region' => trim((string) $request->query('region', '')),
                'renewal_status' => trim((string) $request->query('renewal_status', 'all')),
            ],
        ]);
    }

    public function renewalsShow(Request $request, string $renewalKey): View
    {
        $renewal = PrototypeFixtures::findRenewal($renewalKey);

        // New drafts start from a dealer and requirement pair.
        $isDynamicStart = str_starts_with($renewalKey, 'start--');
        $startDealerKey = null;
        $startReqKey = null;

        if ($renewal === null && $isDynamicStart) {
            $parts = explode('--', $renewalKey, 3);
            if (count($parts) === 3 && PrototypeFixtures::findDealer($parts[1]) !== null) {
                $startDealerKey = $parts[1];
                $startReqKey = $parts[2];
            } else {
                abort(404);
            }
        } elseif ($renewal === null) {
            // A saved browser draft opens by its stable key, including after completion.
            $validDraft = preg_match('/^rnw-(dlr-[a-z0-9-]+)-([a-z0-9_]+)-draft$/D', $renewalKey, $parts)
                && isset(PrototypeFixtures::findDealer($parts[1])['requirements'][$parts[2]]);
            abort_unless($validDraft, 404);
        }

        return view('permits-licenses.prototype.renewals.show', [
            'pageTitle' => 'Manage Renewal — Permits & Licenses',
            'prototypeData' => PrototypeFixtures::dataset(),
            'renewalKey' => $renewalKey,
            'startDealerKey' => $startDealerKey,
            'startReqKey' => $startReqKey,
            'backUrl' => $this->safeBackUrl(
                $request->query('back'),
                route('permits-licenses.renewals.index')
            ),
        ]);
    }

    private function safeBackUrl(mixed $candidate, string $fallback): string
    {
        if (! is_string($candidate) || $candidate === '') {
            return $fallback;
        }

        if (str_starts_with($candidate, '/permits-licenses')) {
            return $candidate;
        }

        return $fallback;
    }
}
