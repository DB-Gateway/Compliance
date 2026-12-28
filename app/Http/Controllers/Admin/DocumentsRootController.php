<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DealerApplication;
use App\Services\DocumentDirectory\DocumentDirectoryHelper;
use App\Services\PermitsLicenses\PermitsDocumentDirectory;
use App\Services\SalesSupport\SalesSupportDocumentDirectory;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

final class DocumentsRootController extends Controller
{
    public function __invoke(
        Request $request,
        PermitsDocumentDirectory $permitsDirectory,
        SalesSupportDocumentDirectory $salesSupportDirectory,
    ): Response {
        $search = trim((string) $request->query('search', ''));
        $sort = trim((string) $request->query('sort', 'name_asc'));
        $sort = in_array($sort, ['name_asc', 'name_desc', 'updated_desc'], true) ? $sort : 'name_asc';

        $accounts = [
            [
                'name' => 'Dealer Development',
                'url' => route('dnd.documents.index'),
                'dealer_count' => DealerApplication::count(),
                'date' => Carbon::make(DealerApplication::max('updated_at')),
            ],
        ];

        if (config('compliance.features.permits_licenses', true)) {
            $permitsSites = $permitsDirectory->visibleSites();
            $accounts[] = [
                'name' => 'Permits & Licenses',
                'url' => route('permits-licenses.documents.index'),
                'dealer_count' => $permitsSites->count(),
                'date' => $permitsSites->max('updated_at'),
            ];
        }

        if (config('compliance.features.sales_support', false)) {
            $salesSupportSites = $salesSupportDirectory->visibleSites();
            $accounts[] = [
                'name' => 'Sales Support',
                'url' => route('sales-support.documents.index'),
                'dealer_count' => $salesSupportSites->count(),
                'date' => $salesSupportSites->max('updated_at'),
            ];
        }

        $folders = collect($accounts);

        if ($search !== '') {
            $folders = $folders->filter(
                fn (array $folder): bool => Str::contains($folder['name'], $search, ignoreCase: true),
            );
        }

        $folders = DocumentDirectoryHelper::sortCollection($folders, $sort, 'name', 'date')->values();

        return response()
            ->view('documents-directory.admin-root', compact('folders', 'search', 'sort'))
            ->header('Cache-Control', 'private, no-store');
    }
}
