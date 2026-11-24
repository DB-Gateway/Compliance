<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->isSystemAdministrator()) {
            return redirect()->route('admin.dashboard');
        }

        return $this->renderDashboard($user, 'DND Compliance Dashboard');
    }

    public function admin(Request $request): View
    {
        return $this->renderDashboard($request->user(), 'System Admin Dashboard');
    }

    private function renderDashboard(User $user, string $pageTitle): View
    {
        $activeBranchQuery = Branch::query()->where('is_active', true);

        if (! $user->hasFullAccess() && $user->area_id) {
            $activeBranchQuery->where('area_id', $user->area_id);
        }

        $networkSummary = [
            'areas' => Area::where('is_active', true)->count(),
            'branches' => (clone $activeBranchQuery)->count(),
            'brands' => Brand::where('is_active', true)->count(),
            'active_users' => User::where('account_status', User::STATUS_ACTIVE)->count(),
            'dnd_users' => User::where('system_role', User::ROLE_DND)->count(),
        ];

        // Placeholder compliance workflow metrics until compliance domain tables & rules are approved.
        $metrics = [
            'open' => 0,
            'in_progress' => 0,
            'compliant' => 0,
            'closed' => 0,
            'overdue' => 0,
        ];

        $plannedFeatures = collect((array) config('compliance.features', []))
            ->map(fn (bool $enabled, string $key) => [
                'key' => $key,
                'label' => ucwords(str_replace('_', ' ', $key)),
                'enabled' => $enabled,
            ])
            ->values();

        return view('dashboard', [
            'pageTitle' => $pageTitle,
            'user' => $user->loadMissing(['area', 'branch']),
            'metrics' => $metrics,
            'networkSummary' => $networkSummary,
            'plannedFeatures' => $plannedFeatures,
        ]);
    }
}
