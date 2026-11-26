<?php

use App\Http\Controllers\Admin\AdministrationController;
use App\Http\Controllers\Admin\AreaBranchController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\Auth\ChangePasswordController;
use App\Http\Controllers\ComplianceShellController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationsController;
use App\Http\Controllers\ProfileController;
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
    | Notifications Shell
    |--------------------------------------------------------------------------
    */

    Route::get('/notifications', [NotificationsController::class, 'index'])
        ->name('notifications.index');
    Route::get('/notifications/count', [NotificationsController::class, 'count'])
        ->name('notifications.count');
    Route::post('/notifications/read', [NotificationsController::class, 'markAllRead'])
        ->name('notifications.read');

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

        Route::get('/admin/settings', [AdministrationController::class, 'settings'])
            ->name('admin.settings.index');

        Route::post('/admin/database/reset', [AdministrationController::class, 'resetDatabase'])
            ->name('admin.database.reset');

        // User Management CRUD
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

        Route::delete('/admin/users/{user}', [UserManagementController::class, 'destroy'])
            ->name('admin.users.destroy');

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
