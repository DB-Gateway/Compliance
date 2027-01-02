<?php

use App\Http\Controllers\Admin\AdministrationController;
use App\Http\Controllers\Admin\AreaBranchController;
use App\Http\Controllers\Admin\AuditLogCleanupController;
use App\Http\Controllers\Admin\DocumentsRootController as AdminDocumentsRootController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\Auth\ChangePasswordController;
use App\Http\Controllers\Bir\SupportingDocumentsController as BirSupportingDocumentsController;
use App\Http\Controllers\BrowserPushController;
use App\Http\Controllers\ComplianceShellController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Dnd\DealerDevelopmentController;
use App\Http\Controllers\Dnd\DealerOperationalStatusController;
use App\Http\Controllers\Dnd\DocumentEvidenceController;
use App\Http\Controllers\Dnd\DocumentsController as DndDocumentsController;
use App\Http\Controllers\Dnd\ReportsController as DndReportsController;
use App\Http\Controllers\Dnd\StorageController as DndStorageController;
use App\Http\Controllers\DocumentDirectory\ArchivedDocumentController;
use App\Http\Controllers\Inventory\InventoryWorkspaceController;
use App\Http\Controllers\NotificationsController;
use App\Http\Controllers\PermitsLicenses\BusinessPermitController;
use App\Http\Controllers\PermitsLicenses\CorporateDocumentController;
use App\Http\Controllers\PermitsLicenses\DealerComplianceDirectoryController;
use App\Http\Controllers\PermitsLicenses\DocumentEvidenceController as PermitsDocumentEvidenceController;
use App\Http\Controllers\PermitsLicenses\DocumentRenewalController;
use App\Http\Controllers\PermitsLicenses\DocumentsController as PermitsDocumentsController;
use App\Http\Controllers\PermitsLicenses\SitePermitWorkspaceController;
use App\Http\Controllers\PermitsLicenses\StorageController as PermitsStorageController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SalesSupport\DocumentEvidenceController as SalesSupportDocumentEvidenceController;
use App\Http\Controllers\SalesSupport\DocumentsController as SalesSupportDocumentsController;
use App\Http\Controllers\SalesSupport\LtoPresetController as SalesSupportLtoPresetController;
use App\Http\Controllers\SalesSupport\LtoRepresentativePresetController;
use App\Http\Controllers\SalesSupport\LtoWorkspaceController;
use App\Http\Controllers\SalesSupport\StorageController as SalesSupportStorageController;
use App\Http\Middleware\BlockClosedDealerPermitChanges;
use App\Http\Middleware\BlockClosedDealerRequestChanges;
use App\Http\Middleware\DocumentUploadResponse;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

/*
|--------------------------------------------------------------------------
| First-login password change
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/change-password', [ChangePasswordController::class, 'create'])
        ->name('password.change.show');

    Route::put('/change-password', [ChangePasswordController::class, 'update'])
        ->name('password.change.update');
});

/*
|--------------------------------------------------------------------------
| Application (authenticated, active, password already changed)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'active', 'password.changed'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');

    Route::get('/admin/dashboard', [DashboardController::class, 'admin'])
        ->name('admin.dashboard')
        ->middleware('role:system_admin');

    Route::get('/documents', AdminDocumentsRootController::class)
        ->middleware('role:system_admin')
        ->name('admin.documents.index');

    /*
    |--------------------------------------------------------------------------
    | Compliance Workspace Shell (Business Rules Set Up for Later)
    |--------------------------------------------------------------------------
    */

    Route::get('/compliance', [ComplianceShellController::class, 'index'])
        ->name('compliance.index');

    Route::get('/dealer-network', [ComplianceShellController::class, 'dealerNetwork'])
        ->name('dealer-network.index');

    /*
    |--------------------------------------------------------------------------
    | DND — Dealer Development
    |--------------------------------------------------------------------------
    */

    Route::post('/dnd/documents/companies', [DealerDevelopmentController::class, 'storeCompany'])
        ->middleware('role:dnd,system_admin')
        ->name('dnd.documents.companies.store');

    Route::post('/dnd/documents/storage/{company?}/{dealerApplication?}', [DndStorageController::class, 'store'])
        ->middleware('role:dnd,system_admin')->whereNumber(['company', 'dealerApplication'])->name('dnd.storage.store');
    Route::patch('/dnd/documents/storage/items/{item}', [DndStorageController::class, 'rename'])
        ->middleware('role:dnd,system_admin')->whereNumber('item')->name('dnd.storage.rename');
    Route::delete('/dnd/documents/storage/items/{item}', [DndStorageController::class, 'destroy'])
        ->middleware('role:dnd,system_admin')->whereNumber('item')->name('dnd.storage.destroy');
    Route::patch('/dnd/documents/storage/items/{item}/file', [DndStorageController::class, 'replace'])
        ->middleware('role:dnd,system_admin')->whereNumber('item')->name('dnd.storage.replace');
    Route::get('/dnd/documents/storage/files/{item}', [DndStorageController::class, 'file'])
        ->middleware('role:dnd,system_admin')->whereNumber('item')->name('dnd.storage.file');

    Route::match(['patch', 'delete'], '/dnd/documents/evidence/{dealerApplication}/{file}', DocumentEvidenceController::class)
        ->middleware('role:dnd,system_admin')->whereNumber(['dealerApplication', 'file'])->name('dnd.documents.evidence');
    Route::get('/dnd/documents/archives/{archivedDocument}/file', [ArchivedDocumentController::class, 'file'])
        ->middleware('role:dnd,system_admin')
        ->whereNumber('archivedDocument')
        ->defaults('department', 'dnd')
        ->name('dnd.documents.archives.file');
    Route::post('/dnd/documents/archives/sites/{site}', [ArchivedDocumentController::class, 'store'])
        ->middleware('role:dnd,system_admin')
        ->whereNumber('site')
        ->defaults('department', 'dnd')
        ->name('dnd.documents.archives.store');
    Route::patch('/dnd/documents/archives/{archivedDocument}/file', [ArchivedDocumentController::class, 'replace'])
        ->middleware('role:dnd,system_admin')
        ->whereNumber('archivedDocument')
        ->defaults('department', 'dnd')
        ->name('dnd.documents.archives.replace');
    Route::delete('/dnd/documents/archives/{archivedDocument}', [ArchivedDocumentController::class, 'destroy'])
        ->middleware('role:dnd,system_admin')
        ->whereNumber('archivedDocument')
        ->defaults('department', 'dnd')
        ->name('dnd.documents.archives.destroy');
    Route::get('/dnd/documents/{company?}/{dealerApplication?}/{year?}', DndDocumentsController::class)
        ->middleware('role:dnd,system_admin')
        ->whereNumber(['company', 'dealerApplication'])
        ->where('year', '[0-9]{4}')
        ->name('dnd.documents.index');

    Route::middleware('role:dnd,system_admin')
        ->prefix('dnd/dealer-development')
        ->name('dnd.dealer-development.')
        ->group(function () {
            Route::get('/leases', [DealerDevelopmentController::class, 'leases'])->name('leases.index');
            Route::get('/leases/{siteLease}', [DealerDevelopmentController::class, 'showLease'])->whereNumber('siteLease')->name('leases.show');

            Route::middleware('feature:dnd_reports')
                ->prefix('reports')
                ->name('reports.')
                ->group(function () {
                    Route::get('/', [DndReportsController::class, 'index'])->name('index');
                    Route::get('/dataset', [DndReportsController::class, 'dataset'])->name('dataset');
                    Route::post('/presets', [DndReportsController::class, 'storePreset'])->name('presets.store');
                    Route::patch('/presets/{preset}', [DndReportsController::class, 'updatePreset'])->whereNumber('preset')->name('presets.update');
                    Route::delete('/presets/{preset}', [DndReportsController::class, 'destroyPreset'])->whereNumber('preset')->name('presets.destroy');
                    Route::post('/bulk-packs', [DndReportsController::class, 'storeBulkPack'])->name('bulk-packs.store');
                    Route::patch('/bulk-packs/{bulkPack}', [DndReportsController::class, 'updateBulkPack'])->whereNumber('bulkPack')->name('bulk-packs.update');
                    Route::delete('/bulk-packs/{bulkPack}', [DndReportsController::class, 'destroyBulkPack'])->whereNumber('bulkPack')->name('bulk-packs.destroy');
                    Route::post('/export', [DndReportsController::class, 'export'])->name('export');
                    Route::get('/history', [DndReportsController::class, 'history'])->name('history');
                    Route::get('/exports/{exportJob}/download', [DndReportsController::class, 'download'])->whereNumber('exportJob')->name('exports.download');
                });
            Route::get('/', [DealerDevelopmentController::class, 'index'])
                ->name('index');
            Route::post('/export', [DealerDevelopmentController::class, 'exportReport'])
                ->name('export');
            Route::delete('/', [DealerDevelopmentController::class, 'destroy'])
                ->middleware('role:system_admin')->name('destroy');

            Route::get('/create', [DealerDevelopmentController::class, 'create'])
                ->name('create');

            Route::get('/{dealerApplication}/edit', [DealerDevelopmentController::class, 'edit'])
                ->whereNumber('dealerApplication')
                ->name('edit');

            Route::get('/{dealerApplication}/leases/eligible', [DealerDevelopmentController::class, 'eligibleLeases'])
                ->whereNumber('dealerApplication')->name('leases.eligible');

            Route::get('/{dealerApplication}/completed', [DealerDevelopmentController::class, 'completed'])
                ->whereNumber('dealerApplication')
                ->name('completed');

            Route::post('/{dealerApplication}/complete', [DealerDevelopmentController::class, 'complete'])
                ->whereNumber('dealerApplication')
                ->name('complete');

            Route::post('/{dealerApplication}/dealer-status', [DealerOperationalStatusController::class, 'update'])
                ->middleware('feature:dealer_operational_status')->whereNumber('dealerApplication')->name('dealer-status.update');

            Route::post('/', [DealerDevelopmentController::class, 'store'])
                ->name('store');
            Route::post('/facility-options', [DealerDevelopmentController::class, 'storeFacilityOption'])
                ->name('facility-options.store');
            Route::put('/facility-options', [DealerDevelopmentController::class, 'updateFacilityOption'])
                ->name('facility-options.update');
            Route::delete('/facility-options', [DealerDevelopmentController::class, 'destroyFacilityOption'])
                ->name('facility-options.destroy');

            Route::post('/city-presets', [DealerDevelopmentController::class, 'storeCityPreset'])
                ->name('city-presets.store');
            Route::put('/city-presets/{locationPreset}', [DealerDevelopmentController::class, 'updateCityPreset'])
                ->whereNumber('locationPreset')
                ->name('city-presets.update');
            Route::delete('/city-presets', [DealerDevelopmentController::class, 'destroyCityPreset'])
                ->name('city-presets.destroy');

            Route::post('/companies', [DealerDevelopmentController::class, 'storeCompany'])
                ->name('companies.store');
            Route::delete('/companies', [DealerDevelopmentController::class, 'removeCompanies'])
                ->name('companies.remove');
            Route::put('/companies/{company}', [DealerDevelopmentController::class, 'updateCompany'])
                ->whereNumber('company')->name('companies.update');
            Route::get('/companies/{company}/documents/{dealerApplication?}', [DealerDevelopmentController::class, 'companyDocuments'])
                ->middleware('feature:permits_licenses')
                ->whereNumber(['company', 'dealerApplication'])->name('companies.documents');

            Route::post('/{dealerApplication}', [DealerDevelopmentController::class, 'update'])
                ->whereNumber('dealerApplication')
                ->name('update');
            Route::delete('/{dealerApplication}/additional-documents', [DealerDevelopmentController::class, 'destroyAdditionalDocuments'])
                ->whereNumber('dealerApplication')
                ->name('additional-documents.destroy');

            Route::get('/files/{siteFile}/download', [DealerDevelopmentController::class, 'downloadFile'])
                ->whereNumber('siteFile')
                ->name('files.download');
        });

    /*
    |--------------------------------------------------------------------------
    | BIR — Supporting Documents (Synced with DND Dealers)
    |--------------------------------------------------------------------------
    */

    Route::middleware(['role:bir,system_admin', BlockClosedDealerRequestChanges::class])
        ->prefix('bir')
        ->name('bir.')
        ->group(function () {
            Route::get('/supporting-documents', [BirSupportingDocumentsController::class, 'index'])
                ->name('supporting-documents.index');

            Route::get('/supporting-documents/{dealerApplication}', [BirSupportingDocumentsController::class, 'show'])
                ->whereNumber('dealerApplication')
                ->name('supporting-documents.show');

            Route::post('/supporting-documents/{dealerApplication}', [BirSupportingDocumentsController::class, 'storeSupportingDocument'])
                ->whereNumber('dealerApplication')
                ->name('supporting-documents.store');

            Route::delete('/supporting-documents/{dealerApplication}', [BirSupportingDocumentsController::class, 'destroySupportingDocument'])
                ->whereNumber('dealerApplication')
                ->name('supporting-documents.destroy');

            Route::get('/supporting-documents/{dealerApplication}/files/{siteFile}/download', [BirSupportingDocumentsController::class, 'downloadFile'])
                ->whereNumber(['dealerApplication', 'siteFile'])
                ->name('supporting-documents.files.download');
        });

    /*
    |--------------------------------------------------------------------------
    | Permits & Licenses (SPEC-003)
    |--------------------------------------------------------------------------
    */

    Route::middleware(['feature:permits_licenses', 'role:permits_licenses,dnd,system_admin'])
        ->prefix('permits-licenses')
        ->name('permits-licenses.')
        ->group(function () {
            Route::get('/company-documents/{company}', [CorporateDocumentController::class, 'show'])->middleware('role:dnd,system_admin')->whereNumber('company')
                ->name('company-documents.show');

            Route::get('/company-documents/gfmc/secretary-certificate', [CorporateDocumentController::class, 'certificate'])
                ->name('company-documents.secretary-certificate');

            Route::get('/sites/{site}/permits/{sitePermit}/download', [SitePermitWorkspaceController::class, 'downloadPermit'])
                ->name('sites.permits.download');

            Route::get('/sites/{site}/business-permits/{application}/files/{fileType}', [BusinessPermitController::class, 'downloadFile'])
                ->name('sites.business-permits.download');
        });

    Route::middleware(['feature:permits_licenses', 'role:permits_licenses,system_admin'])
        ->prefix('permits-licenses')
        ->name('permits-licenses.')
        ->group(function () {
            Route::get('/documents/storage/files/{item}', [PermitsStorageController::class, 'file'])
                ->whereNumber('item')
                ->name('documents.storage.file');

            Route::get('/documents/archives/{archivedDocument}/file', [ArchivedDocumentController::class, 'file'])
                ->whereNumber('archivedDocument')
                ->defaults('department', 'permits_licenses')
                ->name('documents.archives.file');

            Route::get('/documents/{company?}/{site?}/{year?}', PermitsDocumentsController::class)
                ->whereNumber(['company', 'site'])
                ->where('year', '[0-9]{4}')
                ->name('documents.index');
        });

    Route::middleware(['feature:permits_licenses', 'role:permits_licenses,system_admin', BlockClosedDealerPermitChanges::class])
        ->prefix('permits-licenses')
        ->name('permits-licenses.')
        ->group(function () {
            Route::post('/documents/storage/{company?}/{site?}', [PermitsStorageController::class, 'store'])
                ->whereNumber(['company', 'site'])
                ->name('documents.storage.store');

            Route::patch('/documents/storage/items/{item}', [PermitsStorageController::class, 'rename'])
                ->whereNumber('item')
                ->name('documents.storage.rename');

            Route::delete('/documents/storage/items/{item}', [PermitsStorageController::class, 'destroy'])
                ->whereNumber('item')
                ->name('documents.storage.destroy');

            Route::patch('/documents/storage/items/{item}/file', [PermitsStorageController::class, 'replace'])
                ->whereNumber('item')
                ->name('documents.storage.replace');

            Route::patch('/documents/evidence/{site}/{kind}/{id}', [PermitsDocumentEvidenceController::class, 'replace'])
                ->whereNumber(['site', 'id'])
                ->name('documents.evidence.replace');

            Route::delete('/documents/evidence/{site}/{kind}/{id}', [PermitsDocumentEvidenceController::class, 'destroy'])
                ->whereNumber(['site', 'id'])
                ->name('documents.evidence.destroy');

            Route::post('/documents/archives/sites/{site}', [ArchivedDocumentController::class, 'store'])
                ->whereNumber('site')
                ->defaults('department', 'permits_licenses')
                ->name('documents.archives.store');

            Route::patch('/documents/archives/{archivedDocument}/file', [ArchivedDocumentController::class, 'replace'])
                ->whereNumber('archivedDocument')
                ->defaults('department', 'permits_licenses')
                ->name('documents.archives.replace');

            Route::delete('/documents/archives/{archivedDocument}', [ArchivedDocumentController::class, 'destroy'])
                ->whereNumber('archivedDocument')
                ->defaults('department', 'permits_licenses')
                ->name('documents.archives.destroy');
            Route::get('/dashboard', [DashboardController::class, 'permits'])
                ->name('dashboard');

            Route::post('/company-documents/{company}', [CorporateDocumentController::class, 'store'])->middleware('role:system_admin')->whereNumber('company')
                ->middleware(DocumentUploadResponse::class)
                ->name('company-documents.store');

            Route::get('/dealer-compliance', fn () => redirect()->route('permits-licenses.dealer-compliance.index', request()->query()));

            Route::get('/', DealerComplianceDirectoryController::class)
                ->name('dealer-compliance.index');

            Route::get('/dealer-compliance/{site}', [SitePermitWorkspaceController::class, 'show'])
                ->whereNumber('site')->name('dealer-compliance.show');

            Route::get('/renewals', [DocumentRenewalController::class, 'index'])
                ->name('renewals.index');

            Route::get('/renewals/sites/{site}/{documentType}', [DocumentRenewalController::class, 'show'])
                ->name('renewals.document.show');

            Route::post('/renewals/sites/{site}/{documentType}', [DocumentRenewalController::class, 'store'])
                ->middleware(DocumentUploadResponse::class)
                ->name('renewals.document.store');

            Route::get('/renewals/sites/{site}/{documentType}/file', [DocumentRenewalController::class, 'file'])
                ->name('renewals.document.file');

            Route::get('/corporate-documents', [CorporateDocumentController::class, 'index'])
                ->name('corporate-documents.index');

            Route::post('/corporate-documents/companies', [CorporateDocumentController::class, 'storeCompany'])
                ->name('corporate-documents.companies.store');

            Route::post('/corporate-documents', [CorporateDocumentController::class, 'store'])
                ->middleware(DocumentUploadResponse::class)
                ->name('corporate-documents.store');

            Route::get('/sites', [DealerComplianceDirectoryController::class, 'redirectLegacyIndex'])
                ->name('sites.index');

            Route::post('/sites', [SitePermitWorkspaceController::class, 'store'])
                ->name('sites.store');

            Route::get('/sites/{site}', [SitePermitWorkspaceController::class, 'show'])
                ->name('sites.show');

            Route::put('/sites/{site}', [SitePermitWorkspaceController::class, 'update'])
                ->name('sites.update');

            Route::put('/sites/{site}/prerequisites/{prerequisiteKey}', [SitePermitWorkspaceController::class, 'updateDecision'])
                ->name('sites.prerequisites.update');

            Route::post('/sites/{site}/permits', [SitePermitWorkspaceController::class, 'storePermit'])
                ->name('sites.permits.store');

            Route::post('/sites/{site}/supporting-documents', [SitePermitWorkspaceController::class, 'storeSupportingDocuments'])
                ->middleware(DocumentUploadResponse::class)
                ->name('sites.supporting-documents.store');

            Route::get('/sites/{site}/files/{siteFile}/download', [SitePermitWorkspaceController::class, 'downloadSiteFile'])
                ->whereNumber('siteFile')
                ->name('sites.files.download');

            Route::post('/sites/{site}/permits/{sitePermit}/confirm-address', [SitePermitWorkspaceController::class, 'confirmPermitAddress'])
                ->name('sites.permits.confirm-address');

            Route::post('/sites/{site}/business-permits', [BusinessPermitController::class, 'store'])
                ->name('sites.business-permits.store');

            Route::post('/sites/{site}/business-permits/record', [BusinessPermitController::class, 'record'])
                ->name('sites.business-permits.record');

            Route::post('/sites/{site}/business-permits/{application}/submit', [BusinessPermitController::class, 'submit'])
                ->name('sites.business-permits.submit');

            Route::post('/sites/{site}/business-permits/{application}/lgu-correction', [BusinessPermitController::class, 'flagCorrection'])
                ->name('sites.business-permits.lgu-correction');

            Route::post('/sites/{site}/business-permits/{application}/issue', [BusinessPermitController::class, 'issue'])
                ->name('sites.business-permits.issue');

            Route::post('/sites/{site}/business-permits/{application}/confirm-address', [BusinessPermitController::class, 'confirmAddress'])
                ->name('sites.business-permits.confirm-address');

            Route::post('/sites/{site}/business-permits/{application}/receipt', [BusinessPermitController::class, 'recordReceipt'])
                ->name('sites.business-permits.receipt');

            Route::post('/sites/{site}/business-permits/{application}/ctc', [BusinessPermitController::class, 'recordCtc'])
                ->name('sites.business-permits.ctc');

        });

    Route::middleware(['feature:permits_licenses', 'role:permits_licenses,dnd,bir,system_admin'])
        ->get('/corporate-documents/{corporateDocument}/download', [CorporateDocumentController::class, 'download'])
        ->name('corporate-documents.download');

    Route::middleware(['feature:sales_support', 'role:sales_support,system_admin'])
        ->prefix('sales-support')
        ->name('sales-support.')
        ->group(function () {
            Route::get('/documents/storage/files/{item}', [SalesSupportStorageController::class, 'file'])
                ->whereNumber('item')
                ->name('documents.storage.file');

            Route::post('/documents/storage/{company?}/{site?}', [SalesSupportStorageController::class, 'store'])
                ->whereNumber(['company', 'site'])
                ->name('documents.storage.store');

            Route::patch('/documents/storage/items/{item}', [SalesSupportStorageController::class, 'rename'])
                ->whereNumber('item')
                ->name('documents.storage.rename');

            Route::delete('/documents/storage/items/{item}', [SalesSupportStorageController::class, 'destroy'])
                ->whereNumber('item')
                ->name('documents.storage.destroy');

            Route::patch('/documents/storage/items/{item}/file', [SalesSupportStorageController::class, 'replace'])
                ->whereNumber('item')
                ->name('documents.storage.replace');

            Route::patch('/documents/evidence/{site}/draft/{draft}/{index}', [SalesSupportDocumentEvidenceController::class, 'replace'])
                ->whereNumber(['site', 'draft', 'index'])
                ->name('documents.evidence.replace');

            Route::delete('/documents/evidence/{site}/draft/{draft}/{index}', [SalesSupportDocumentEvidenceController::class, 'destroy'])
                ->whereNumber(['site', 'draft', 'index'])
                ->name('documents.evidence.destroy');

            Route::get('/documents/files/{site}/draft/{draft}/{index}', [SalesSupportDocumentsController::class, 'draftFile'])
                ->whereNumber(['site', 'draft', 'index'])
                ->name('documents.files.draft');

            Route::get('/documents/files/{site}/permit/{fileType}', [SalesSupportDocumentsController::class, 'permitFile'])
                ->whereNumber('site')
                ->whereIn('fileType', ['ctc', 'receipt'])
                ->name('documents.files.permit');

            Route::get('/documents/files/{site}/permit-snapshot/{draft}/{fileType}', [SalesSupportDocumentsController::class, 'permitSnapshotFile'])
                ->whereNumber(['site', 'draft'])
                ->whereIn('fileType', ['ctc', 'receipt'])
                ->name('documents.files.permit-snapshot');

            Route::get('/documents/files/{site}/inventory/{task}', [SalesSupportDocumentsController::class, 'inventoryFile'])
                ->whereNumber(['site', 'task'])
                ->name('documents.files.inventory');

            Route::get('/documents/archives/{archivedDocument}/file', [ArchivedDocumentController::class, 'file'])
                ->whereNumber('archivedDocument')
                ->defaults('department', 'sales_support')
                ->name('documents.archives.file');

            Route::post('/documents/archives/sites/{site}', [ArchivedDocumentController::class, 'store'])
                ->whereNumber('site')
                ->defaults('department', 'sales_support')
                ->name('documents.archives.store');

            Route::patch('/documents/archives/{archivedDocument}/file', [ArchivedDocumentController::class, 'replace'])
                ->whereNumber('archivedDocument')
                ->defaults('department', 'sales_support')
                ->name('documents.archives.replace');

            Route::delete('/documents/archives/{archivedDocument}', [ArchivedDocumentController::class, 'destroy'])
                ->whereNumber('archivedDocument')
                ->defaults('department', 'sales_support')
                ->name('documents.archives.destroy');

            Route::get('/documents/presets/{category}', [SalesSupportLtoPresetController::class, 'index'])
                ->whereIn('category', ['authorized-representatives', 'corporate-secretaries'])
                ->name('documents.presets.index');

            Route::post('/documents/presets/{category}', [SalesSupportLtoPresetController::class, 'store'])
                ->whereIn('category', ['authorized-representatives', 'corporate-secretaries'])
                ->name('documents.presets.store');

            Route::patch('/documents/presets/{category}/{preset}', [SalesSupportLtoPresetController::class, 'update'])
                ->whereIn('category', ['authorized-representatives', 'corporate-secretaries'])
                ->whereNumber('preset')
                ->name('documents.presets.update');

            Route::delete('/documents/presets/{category}/{preset}', [SalesSupportLtoPresetController::class, 'destroy'])
                ->whereIn('category', ['authorized-representatives', 'corporate-secretaries'])
                ->whereNumber('preset')
                ->name('documents.presets.destroy');

            Route::get('/documents/presets/{preset}/files/{kind}/{fileId}', [SalesSupportLtoPresetController::class, 'file'])
                ->whereNumber('preset')
                ->whereIn('kind', ['id', 'certificate'])
                ->name('documents.presets.file');

            Route::get('/documents/{company?}/{site?}/{year?}', SalesSupportDocumentsController::class)
                ->whereNumber(['company', 'site'])
                ->where('year', '[0-9]{4}|photos')
                ->name('documents.index');
        });

    Route::middleware(['feature:sales_support', 'role:sales_support'])
        ->prefix('sales-support')
        ->name('sales-support.')
        ->group(function () {
            Route::get('/lto-application', [LtoWorkspaceController::class, 'applications'])
                ->name('applications.index');
            Route::get('/lto-application/create', [LtoWorkspaceController::class, 'createApplication'])
                ->name('applications.create');
            Route::get('/lto-representative-presets', [LtoRepresentativePresetController::class, 'index'])->name('representative-presets.index');
            Route::post('/lto-representative-presets', [LtoRepresentativePresetController::class, 'store'])->name('representative-presets.store');
            Route::put('/lto-representative-presets/{preset}', [LtoRepresentativePresetController::class, 'update'])->whereNumber('preset')->name('representative-presets.update');
            Route::delete('/lto-representative-presets/{preset}', [LtoRepresentativePresetController::class, 'destroy'])->whereNumber('preset')->name('representative-presets.destroy');
            Route::delete('/lto-representative-presets', [LtoRepresentativePresetController::class, 'destroyMany'])->name('representative-presets.destroy-many');
            Route::post('/lto-application/printable-form', [LtoWorkspaceController::class, 'printableForm'])
                ->name('applications.printable-form');
            Route::post('/lto-application/items/{item}', [LtoWorkspaceController::class, 'save'])
                ->name('applications.save');
            Route::get('/lto-application/items/{item}/files/{index}', [LtoWorkspaceController::class, 'file'])
                ->whereNumber('index')->name('applications.file');
            Route::get('/lto-renewal', [LtoWorkspaceController::class, 'renewals'])
                ->name('renewals.index');
            Route::post('/lto-renewal', [LtoWorkspaceController::class, 'storeAccreditation'])
                ->name('renewals.store');
            Route::get('/lto-renewal/{accreditation}', [LtoWorkspaceController::class, 'showRenewal'])
                ->whereNumber('accreditation')->name('renewals.show');
            Route::post('/lto-renewal/{accreditation}/printable-form', [LtoWorkspaceController::class, 'printableRenewalForm'])
                ->whereNumber('accreditation')->name('renewals.printable-form');
            Route::post('/lto-renewal/{accreditation}/notify-inventory', [LtoWorkspaceController::class, 'notifyInventory'])
                ->middleware('feature:inventory')->whereNumber('accreditation')->name('renewals.notify-inventory');
            Route::get('/lto-renewal/{accreditation}/unsold-units/file', [LtoWorkspaceController::class, 'inventoryFile'])
                ->whereNumber('accreditation')->name('renewals.inventory-file');
            Route::get('/lto-renewal/{accreditation}/permit-evidence/{fileType}', [LtoWorkspaceController::class, 'renewalPermitEvidenceFile'])
                ->whereNumber('accreditation')->whereIn('fileType', ['ctc', 'receipt'])->name('renewals.permit-evidence');
            Route::post('/lto-renewal/{accreditation}/items/{item}', [LtoWorkspaceController::class, 'saveRenewalItem'])
                ->whereNumber('accreditation')->name('renewals.save');
            Route::get('/lto-renewal/{accreditation}/items/{item}/files/{index}', [LtoWorkspaceController::class, 'renewalFile'])
                ->whereNumber('accreditation')->whereNumber('index')->name('renewals.file');
            Route::get('/business-permits/{site}/{fileType}', [LtoWorkspaceController::class, 'businessPermitFile'])
                ->whereNumber('site')->whereIn('fileType', ['ctc', 'receipt'])->name('business-permits.file');
        });

    Route::middleware(['feature:inventory', 'role:inventory', BlockClosedDealerRequestChanges::class])
        ->prefix('inventory')
        ->name('inventory.')
        ->group(function () {
            Route::get('/renewal-tasks', [InventoryWorkspaceController::class, 'tasks'])
                ->name('tasks.index');
            Route::prefix('/renewal-tasks/{accreditation}')->whereNumber('accreditation')->name('tasks.')->group(function () {
                Route::get('/', [InventoryWorkspaceController::class, 'show'])->name('show');
                Route::post('/', [InventoryWorkspaceController::class, 'save'])->name('save');
                Route::post('/import', [InventoryWorkspaceController::class, 'import'])->name('import');
                Route::post('/export', [InventoryWorkspaceController::class, 'export'])->name('export');
                Route::post('/signed', [InventoryWorkspaceController::class, 'upload'])->name('upload');
                Route::get('/signed', [InventoryWorkspaceController::class, 'file'])->name('file');
            });
        });

    /*
    |--------------------------------------------------------------------------
    | Permits & Licenses — Legacy Prototype URL Redirects
    |--------------------------------------------------------------------------
    */

    Route::middleware(['feature:permits_licenses', 'role:permits_licenses,system_admin'])
        ->prefix('permits-licenses/prototype')
        ->name('permits-licenses.prototype.')
        ->group(function () {
            Route::get('/', fn () => redirect()->route('permits-licenses.documents.index'))
                ->name('index');

            Route::get('/dashboard', fn () => redirect()->route('permits-licenses.dashboard'))
                ->name('dashboard');

            Route::get('/company-documents', fn () => redirect()->route('permits-licenses.documents.index'))
                ->name('company-documents.index');

            Route::get('/company-documents/{companyKey}', fn (string $companyKey) => redirect()->route('permits-licenses.company-documents.show', $companyKey))
                ->name('company-documents.show');

            Route::get('/dealer-compliance', fn () => redirect()->route('permits-licenses.dealer-compliance.index'))
                ->name('dealer-compliance.index');

            Route::get('/dealer-compliance/{dealerKey}', fn (string $dealerKey) => redirect()->route('permits-licenses.dealer-compliance.show', $dealerKey))
                ->name('dealer-compliance.show');

            Route::get('/renewals', fn () => redirect()->route('permits-licenses.renewals.index'))
                ->name('renewals.index');

        });

    /*
    |--------------------------------------------------------------------------
    | Notifications
    |--------------------------------------------------------------------------
    */

    Route::get('/notifications', [NotificationsController::class, 'index'])
        ->name('notifications.index');
    Route::get('/notifications/count', [NotificationsController::class, 'count'])
        ->name('notifications.count');
    Route::post('/notifications/{notificationId}/read', [NotificationsController::class, 'markRead'])
        ->name('notifications.item-read');
    Route::post('/notifications/read', [NotificationsController::class, 'markAllRead'])
        ->name('notifications.read');
    Route::put('/notifications/desktop', [BrowserPushController::class, 'update'])
        ->middleware('throttle:12,1')->name('notifications.desktop');

    /*
    |--------------------------------------------------------------------------
    | Profile
    |--------------------------------------------------------------------------
    */

    Route::get('/profile', [ProfileController::class, 'edit'])
        ->name('profile.edit');

    Route::patch('/profile', [ProfileController::class, 'update'])
        ->name('profile.update');

    Route::delete('/profile', [ProfileController::class, 'destroy'])
        ->name('profile.destroy');

    /*
    |--------------------------------------------------------------------------
    | Administration (System Administrators only)
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:system_admin')->group(function () {
        // User bulk operations & credentials
        Route::get('/admin/users/import-template', [UserManagementController::class, 'downloadImportTemplate'])
            ->name('admin.users.import-template');

        Route::post('/admin/users/import', [UserManagementController::class, 'import'])
            ->name('admin.users.import');

        Route::get('/admin/users/export-credentials', [UserManagementController::class, 'exportCredentials'])
            ->name('admin.users.export-credentials');

        // Administration tabs
        Route::get('/admin/roles', [AdministrationController::class, 'roles'])
            ->name('admin.roles.index');

        Route::get('/admin/audit-logs', [AdministrationController::class, 'auditLogs'])
            ->name('admin.audit-logs.index');

        Route::get('/admin/audit-logs/export', [AdministrationController::class, 'exportAuditLogs'])
            ->name('admin.audit-logs.export');

        Route::post('/admin/audit-logs/cleanup/review', [AuditLogCleanupController::class, 'review'])
            ->middleware('throttle:5,1')->block()->name('admin.audit-logs.cleanup.review');
        Route::post('/admin/audit-logs/cleanup', [AuditLogCleanupController::class, 'destroy'])
            ->block()->name('admin.audit-logs.cleanup.destroy');

        Route::get('/admin/settings', [AdministrationController::class, 'settings'])
            ->name('admin.settings.index');

        Route::post('/admin/database/reset/verify', [AdministrationController::class, 'verifyResetPassword'])
            ->middleware('throttle:5,1')->block()->name('admin.database.verify');
        Route::post('/admin/database/reset', [AdministrationController::class, 'resetDatabase'])
            ->block()->name('admin.database.reset');

        // Users and account access
        Route::get('/admin/users', [UserManagementController::class, 'index'])
            ->name('admin.users.index');

        Route::post('/admin/users', [UserManagementController::class, 'store'])
            ->name('admin.users.store');

        Route::get('/admin/users/{user}/edit', [UserManagementController::class, 'edit'])
            ->name('admin.users.edit');

        Route::put('/admin/users/{user}', [UserManagementController::class, 'update'])
            ->name('admin.users.update');

        Route::post('/admin/users/{user}/reset-password', [UserManagementController::class, 'resetPassword'])
            ->name('admin.users.reset-password');

        Route::patch('/admin/users/{user}/status', [UserManagementController::class, 'updateStatus'])
            ->name('admin.users.status');

        Route::get('/admin/users/{user}', [UserManagementController::class, 'show'])
            ->name('admin.users.show');

        // Areas, Brands & Branches
        Route::get('/admin/areas-branches', [AreaBranchController::class, 'index'])
            ->name('admin.areas-branches.index');

        Route::post('/admin/areas', [AreaBranchController::class, 'storeArea'])
            ->name('admin.areas.store');

        Route::post('/admin/brands', [AreaBranchController::class, 'storeBrand'])
            ->name('admin.brands.store');

        Route::post('/admin/branches', [AreaBranchController::class, 'storeBranch'])
            ->name('admin.branches.store');

        Route::get('/admin/branches/{branch}/edit', [AreaBranchController::class, 'edit'])
            ->name('admin.branches.edit');

        Route::put('/admin/branches/{branch}', [AreaBranchController::class, 'update'])
            ->name('admin.branches.update');

        Route::delete('/admin/branches/{branch}', [AreaBranchController::class, 'destroy'])
            ->name('admin.branches.destroy');

        Route::get('/admin/branches/{branch}', [AreaBranchController::class, 'show'])
            ->name('admin.branches.show');
    });
});

require __DIR__.'/auth.php';
