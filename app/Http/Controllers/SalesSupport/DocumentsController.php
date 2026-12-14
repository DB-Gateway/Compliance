<?php

namespace App\Http\Controllers\SalesSupport;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\SalesSupport\CompanyDocumentDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DocumentsController extends Controller
{
    public function __invoke(Request $request, CompanyDocumentDirectory $directory, ?Company $company = null): View|JsonResponse
    {
        $filters = ['company' => $company ? (string) $company->id : ''];
        foreach (['search', 'category', 'folder', 'sort', 'view'] as $key) {
            $value = $request->query($key);
            $filters[$key] = is_string($value) ? trim($value) : '';
        }
        $filters['sort'] = in_array($filters['sort'], ['name_asc', 'name_desc', 'updated_desc'], true) ? $filters['sort'] : 'name_asc';
        foreach (['category', 'folder'] as $key) {
            if (! $company || ! isset(CompanyDocumentDirectory::CATEGORIES[$filters[$key]])) {
                $filters[$key] = '';
            }
        }
        $folder = $company ? $directory->contents($company, $request, $filters) : null;
        if ($folder && $request->expectsJson()) {
            return response()->json($folder)->header('Cache-Control', 'private, no-store');
        }

        return view('permits-licenses.prototype.company-documents.index', [
            'pageTitle' => 'Documents',
            'readOnly' => true,
            'showCompletedDealers' => false,
            'directoryUrl' => route('sales-support.documents.index'),
            'folders' => $folder ? [$folder] : $directory->listing(),
            'initialFilters' => $filters,
        ]);
    }
}
