<?php

namespace App\Http\Controllers\SalesSupport;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\SalesSupport\CompanyDocumentDirectory;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DocumentsController extends Controller
{
    public function __invoke(Request $request, CompanyDocumentDirectory $directory, ?Company $company = null): View
    {
        $view = $request->query('view');

        return view('permits-licenses.prototype.company-documents.index', [
            'pageTitle' => 'Documents',
            'readOnly' => true,
            'showCompletedDealers' => false,
            'directoryUrl' => route('sales-support.documents.index'),
            'folders' => $company ? [$directory->contents($company, $request->user())] : $directory->listing(),
            'initialFilters' => [
                'company' => $company ? (string) $company->id : '',
                'view' => is_string($view) ? $view : '',
                'sort' => 'name_asc',
            ],
        ]);
    }
}
