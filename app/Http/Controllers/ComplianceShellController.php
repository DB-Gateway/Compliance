<?php

namespace App\Http\Controllers;

use App\Models\Area;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ComplianceShellController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $modules = [
            [
                'key' => 'permits_licenses',
                'title' => 'Permits & Licenses',
                'description' => 'Legal company VAT/SEC/GIS repository, dealership site permits, address verification, green prerequisite gate, and business permit applications.',
                'enabled' => (bool) config('compliance.features.permits_licenses', true),
            ],
            [
                'key' => 'compliance_audits',
                'title' => 'Compliance Audits',
                'description' => 'Scheduled and ad-hoc dealership compliance inspections, scoring criteria, and evidence review.',
                'enabled' => (bool) config('compliance.features.compliance_audits', false),
            ],
            [
                'key' => 'dealer_checklists',
                'title' => 'Dealer Standard Checklists',
                'description' => 'OEM and Gateway dealership facility, signage, operational, and documentation checklists.',
                'enabled' => (bool) config('compliance.features.dealer_checklists', false),
            ],
            [
                'key' => 'corrective_actions',
                'title' => 'Corrective Actions (CAPA)',
                'description' => 'Finding remediation tracking, target deadlines, branch submissions, and DND verification.',
                'enabled' => (bool) config('compliance.features.corrective_actions', false),
            ],
            [
                'key' => 'workflow_notifications',
                'title' => 'Compliance Alerts & SLA Escalations',
                'description' => 'Role-scoped notifications for upcoming deadlines, pending reviews, and overdue items.',
                'enabled' => (bool) config('compliance.features.workflow_notifications', false),
            ],
            [
                'key' => 'document_exports',
                'title' => 'Compliance Reports & Exports',
                'description' => 'Standardized Gateway audit sheets, compliance scorecards, and printable PDF reports.',
                'enabled' => (bool) config('compliance.features.document_exports', false),
            ],
        ];

        return view('compliance.index', [
            'pageTitle' => 'Compliance Hub',
            'user' => $user,
            'modules' => $modules,
        ]);
    }

    public function dealerNetwork(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        abort_if($user->isSalesSupport() || $user->isInventory(), 403);

        if ($user->isSystemAdministrator()) {
            return redirect()->route('admin.areas-branches.index');
        }

        $areasQuery = Area::query()
            ->where('is_active', true)
            ->with(['branches' => fn ($query) => $query->where('is_active', true)->orderBy('name')->with('brands')])
            ->orderBy('name');

        if (! $user->hasFullAccess() && $user->area_id) {
            $areasQuery->whereKey($user->area_id);
        }

        return view('compliance.dealer-network', [
            'pageTitle' => 'Dealer Network',
            'areas' => $areasQuery->get(),
            'scopedToArea' => ! $user->hasFullAccess() && $user->area_id !== null,
        ]);
    }
}
