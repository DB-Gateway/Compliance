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
        return view('sales-support.applications.index', [
            'pageTitle' => 'New LTO Application',
            'autoDate' => now('Asia/Manila')->toDateString(),
            'dealership' => [
                'operating_name' => 'Gateway Motors Cebu South',
                'legal_name' => 'Gateway Fairviews Motor Corp.',
                'reference_code' => 'LTO-2026-0042',
                'facility_classification' => '3S Dealership',
                'location' => 'Cebu City, Central Visayas',
                'address' => 'Lot 4, South Road Properties, Brgy. Mambaling, Cebu City, 6000 Cebu',
            ],
            'supportingDocuments' => [
                [
                    'key' => 'secretary_certificate',
                    'label' => "Secretary's Certificate (Notarized)",
                    'hint' => 'PDF, JPG or PNG · max 10 MB',
                ],
                [
                    'key' => 'corporate_secretary_ids',
                    'label' => 'Corporate Secretary IDs',
                    'hint' => 'Valid government IDs · PDF, JPG or PNG',
                ],
                [
                    'key' => 'authorized_signatory_ids',
                    'label' => 'Authorized Signatory IDs',
                    'hint' => 'IDs of signatory on application form · PDF, JPG or PNG',
                ],
                [
                    'key' => 'business_permit_ctc',
                    'label' => 'Business Permit CTC',
                    'hint' => 'Certified True Copy · PDF, JPG or PNG',
                ],
                [
                    'key' => 'business_permit_receipt',
                    'label' => 'Business Permit Receipt',
                    'hint' => 'Official Receipt · PDF, JPG or PNG',
                ],
                [
                    'key' => 'invoice',
                    'label' => 'Invoice',
                    'hint' => 'Blank invoice PDF · PDF, JPG or PNG',
                ],
                [
                    'key' => 'inspection_certificate',
                    'label' => 'Inspection Certificate',
                    'hint' => 'PDF, JPG or PNG · max 10 MB',
                ],
            ],
            'requiredPhotos' => [
                [
                    'key' => 'lto_tarpaulin',
                    'label' => 'LTO Process Flow Tarpaulin',
                    'hint' => 'LTO layout · JPG or PNG',
                ],
                [
                    'key' => 'glass_door',
                    'label' => 'Glass Door Signage',
                    'hint' => 'Company name, complete address & operating hours · JPG or PNG',
                ],
                [
                    'key' => 'facade',
                    'label' => 'Front Showroom Facade',
                    'hint' => 'Company name, brand logo & address · JPG or PNG',
                ],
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
