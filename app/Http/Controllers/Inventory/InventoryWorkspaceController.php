<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InventoryWorkspaceController extends Controller
{
    private const EMPTY_MESSAGES = [
        'all' => 'No renewal unsold-unit tasks yet.',
        'pending' => 'No pending renewal tasks.',
        'completed' => 'No completed renewal tasks yet.',
    ];

    public function dashboard(Request $request): View
    {
        $status = $request->query('status');
        $filter = is_string($status) && isset(self::EMPTY_MESSAGES[$status]) ? $status : 'all';

        return view('inventory.dashboard', [
            'pageTitle' => 'Inventory Dashboard',
            'workspaceEnabled' => (bool) config('compliance.features.inventory', true),
            'filter' => $filter,
            'emptyMessage' => self::EMPTY_MESSAGES[$filter],
        ]);
    }

    public function tasks(Request $request): View
    {
        $search = $request->query('search');
        $status = $request->query('status');
        $filters = [
            'search' => is_string($search) ? trim($search) : '',
            'status' => in_array($status, ['pending', 'completed'], true) ? $status : '',
        ];

        return view('inventory.tasks.index', [
            'pageTitle' => 'Renewal Unsold-Unit Tasks',
            'filters' => $filters,
            'rows' => collect(),
        ]);
    }
}
