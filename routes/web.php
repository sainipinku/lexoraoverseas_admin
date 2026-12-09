<?php

use App\Http\Controllers\Web\ApprovalController;
use App\Http\Controllers\Web\AuditController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\DeliveryPersonController;
use App\Http\Controllers\Web\DepartmentController;
use App\Http\Controllers\Web\HouseController;
use App\Http\Controllers\Web\PartyController;
use App\Http\Controllers\Web\PermissionController;
use App\Http\Controllers\Web\ProductController;
use App\Http\Controllers\Web\ProductImportController;
use App\Http\Controllers\Web\StockController;
use App\Http\Controllers\Web\UserController;
use Illuminate\Support\Facades\Route;

// Root handles both guest sign-in preview (HTTP 200) and authenticated Home
Route::get('/', [DashboardController::class, 'index'])->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:15,1')->name('login.store');
});

Route::middleware(['auth', 'platform:web'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/house-filter', [AuthController::class, 'selectHouse'])->name('house.select');

    // Approvals
    Route::prefix('approvals')->name('approvals.')->group(function (): void {
        Route::get('/', [ApprovalController::class, 'index'])->name('index');
        Route::get('/slips/{slip}', [ApprovalController::class, 'show'])->name('show');
        Route::post('/slips/{slip}/decide', [ApprovalController::class, 'decide'])->name('decide');
    });

    // Stock & Ledger
    Route::prefix('stock')->name('stock.')->group(function (): void {
        Route::get('/receipts', [StockController::class, 'receipts'])->name('receipts');
        Route::get('/raw', [StockController::class, 'rawStock'])->name('raw');
        Route::post('/raw', [StockController::class, 'storeRawStock'])->name('raw.store');
        Route::put('/raw/adjust', [StockController::class, 'adjustRawStock'])->name('raw.adjust');
        Route::delete('/raw/clear', [StockController::class, 'clearRawStock'])->name('raw.clear');
        Route::get('/history', [StockController::class, 'history'])->name('history');
        Route::post('/history/correction', [StockController::class, 'storeCorrection'])->name('history.correction');
        Route::get('/mix-batches', [StockController::class, 'mixBatches'])->name('mix-batches');
        Route::get('/transfers', [StockController::class, 'transfers'])->name('transfers');
    });

    // Masters
    Route::prefix('masters')->name('masters.')->group(function (): void {
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::middleware('permission:manage_masters')->group(function (): void {
            Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
            Route::post('/products', [ProductController::class, 'store'])->name('products.store');
            Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
            Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
        });

        Route::middleware('permission:import_excel')->group(function (): void {
            Route::get('/products/import', [ProductImportController::class, 'show'])->name('products.import.show');
            Route::post('/products/import/upload', [ProductImportController::class, 'upload'])->name('products.import.upload');
            Route::post('/products/import/{batch}/preview', [ProductImportController::class, 'preview'])->name('products.import.preview');
            Route::post('/products/import/{batch}/confirm', [ProductImportController::class, 'confirm'])->name('products.import.confirm');
            Route::get('/products/import/{batch}/errors', [ProductImportController::class, 'downloadErrors'])->name('products.import.errors');
        });

        Route::get('/parties', [PartyController::class, 'index'])->name('parties.index');
        Route::middleware('permission:manage_masters')->group(function (): void {
            Route::post('/parties', [PartyController::class, 'store'])->name('parties.store');
            Route::put('/parties/{party}', [PartyController::class, 'update'])->name('parties.update');
        });

        Route::get('/delivery-persons', [DeliveryPersonController::class, 'index'])->name('delivery-persons.index');
        Route::middleware('permission:manage_masters')->group(function (): void {
            Route::post('/delivery-persons', [DeliveryPersonController::class, 'store'])->name('delivery-persons.store');
            Route::put('/delivery-persons/{deliveryPerson}', [DeliveryPersonController::class, 'update'])->name('delivery-persons.update');
        });
    });

    // People & Places (SuperAdmin Only)
    Route::prefix('people')->name('people.')->middleware('role:super_admin')->group(function (): void {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::patch('/users/{user}/status', [UserController::class, 'toggleStatus'])->name('users.status');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        Route::post('/users/{user}/restore', [UserController::class, 'restore'])->withTrashed()->name('users.restore');
        Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');

        Route::get('/permissions', [PermissionController::class, 'index'])->name('permissions.index');
        Route::put('/permissions/role', [PermissionController::class, 'updateRoleMatrix'])->name('permissions.role');
        Route::put('/permissions/user', [PermissionController::class, 'updateUserOverrides'])->name('permissions.user');
        Route::put('/permissions/house', [PermissionController::class, 'updateHouseOverrides'])->name('permissions.house');

        Route::get('/houses', [HouseController::class, 'index'])->name('houses.index');
        Route::post('/houses', [HouseController::class, 'store'])->name('houses.store');
        Route::put('/houses/{house}', [HouseController::class, 'update'])->name('houses.update');
        Route::patch('/houses/{house}/status', [HouseController::class, 'toggleStatus'])->name('houses.status');
        Route::delete('/houses/{house}', [HouseController::class, 'destroy'])->name('houses.destroy');
        Route::post('/houses/{house}/restore', [HouseController::class, 'restore'])->withTrashed()->name('houses.restore');

        Route::get('/departments', [DepartmentController::class, 'index'])->name('departments.index');
        Route::post('/departments', [DepartmentController::class, 'store'])->name('departments.store');
        Route::put('/departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');
        Route::patch('/departments/{department}/status', [DepartmentController::class, 'toggleStatus'])->name('departments.status');
        Route::delete('/departments/{department}', [DepartmentController::class, 'destroy'])->name('departments.destroy');
        Route::post('/departments/{department}/restore', [DepartmentController::class, 'restore'])->withTrashed()->name('departments.restore');
        Route::put('/tl-links/{user}', [DepartmentController::class, 'updateTlLinks'])->name('tl-links.update');
    });

    // History / Who Did What
    Route::get('/history', [AuditController::class, 'index'])->name('history.index');
});
