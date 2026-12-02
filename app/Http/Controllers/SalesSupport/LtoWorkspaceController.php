<?php

namespace App\Http\Controllers\SalesSupport;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LtoWorkspaceController extends Controller
{
    private const EMPTY_MESSAGES = [
        'all' => 'No LTO activity yet.',
        'applications' => 'No new LTO applications yet.',
        'renewals' => 'No LTO renewals yet.',
        'expiring' => 'No expiring accreditations on record.',
        'expired' => 'No expired accreditations on record.',
    ];

    public function dashboard(Request $request): View
    {
        $activity = $request->query('activity');
        $filter = is_string($activity) && isset(self::EMPTY_MESSAGES[$activity]) ? $activity : 'all';

        return view('sales-support.dashboard', [
            'pageTitle' => 'Sales Support Dashboard',
            'workspaceEnabled' => config('compliance.features.sales_support'),
            'filter' => $filter,
            'emptyMessage' => self::EMPTY_MESSAGES[$filter],
        ]);
    }

    public function applications(): View
    {
        return view('sales-support.requirements', [
            'pageTitle' => 'LTO Application',
            'requirements' => [
                'MAIRDOE account number',
                'Signed and notarized new application form',
                'Notarized Secretary’s Certificate and IDs of the corporate secretary and actual signatory',
                'Valid Business Permit, Certified True Copy, and receipt',
                'Blank invoice PDF',
                'Required site photos, signage photos, and inspection certificate',
            ],
        ]);
    }

    public function renewals(): View
    {
        return view('sales-support.requirements', [
            'pageTitle' => 'LTO Renewal',
            'requirements' => [
                'Prior accreditation number and expiry date, if available',
                'Signed and notarized renewal form',
                'Notarized Secretary’s Certificate and supporting IDs',
                'Valid Business Permit, Certified True Copy, and receipt',
                'Inventory’s completed unsold-unit list or confirmation of no unsold units',
            ],
        ]);
    }
}
