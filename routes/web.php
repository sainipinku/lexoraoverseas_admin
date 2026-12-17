<?php

use App\Http\Controllers\Web\ApprovalController;
use App\Http\Controllers\Web\AuditController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\CuttingController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\DeliveryPersonController;
use App\Http\Controllers\Web\DepartmentController;
use App\Http\Controllers\Web\HouseController;
use App\Http\Controllers\Web\MachineController;
use App\Http\Controllers\Web\PartyController;
use App\Http\Controllers\Web\PermissionController;
use App\Http\Controllers\Web\ProductController;
use App\Http\Controllers\Web\ProductImportController;
use App\Http\Controllers\Web\ScanController;
use App\Http\Controllers\Web\StockController;
use App\Http\Controllers\Web\UserController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Root handles both guest sign-in preview (HTTP 200) and authenticated Home
Route::get('/', [DashboardController::class, 'index'])->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:15,1')->name('login.store');
});

Route::middleware(['auth', 'platform:web'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/house-filter', [AuthController::class, 'selectHouse'])->name('house.select');
    Route::get('/no-access', fn () => Inertia::render('Dashboard/NoAccess'))->name('no-access');
    Route::get('/scan/lookup', [ScanController::class, 'lookup'])
        ->middleware('permission:scan_lookup')
        ->name('scan.lookup');

    // Approvals
    Route::prefix('approvals')->name('approvals.')
        ->middleware('permission:approve_slips,approve_part')
        ->group(function (): void {
            Route::get('/', [ApprovalController::class, 'index'])->name('index');
            Route::get('/slips/{slip}', [ApprovalController::class, 'show'])->name('show');
            Route::post('/slips/{slip}/decide', [ApprovalController::class, 'decide'])->name('decide');
        });

    // Stock & Ledger
    Route::prefix('stock')->name('stock.')->group(function (): void {
        Route::get('/receipts', [StockController::class, 'receipts'])
            ->middleware('permission:see_receipts,record_check_in')
            ->name('receipts');
        Route::post('/receipts', [StockController::class, 'storeReceipt'])
            ->middleware('permission:record_check_in')
            ->name('receipts.store');

        Route::get('/raw', [StockController::class, 'rawStock'])
            ->middleware('permission:see_raw_stock,manage_raw_stock')
            ->name('raw');
        Route::middleware('permission:manage_raw_stock')->group(function (): void {
            Route::post('/raw', [StockController::class, 'storeRawStock'])->name('raw.store');
            Route::put('/raw/adjust', [StockController::class, 'adjustRawStock'])->name('raw.adjust');
            Route::delete('/raw/clear', [StockController::class, 'clearRawStock'])->name('raw.clear');
        });

        Route::get('/history', [StockController::class, 'history'])
            ->middleware('permission:see_stock_history,post_ledger_correction')
            ->name('history');
        Route::post('/history/correction', [StockController::class, 'storeCorrection'])
            ->middleware('permission:post_ledger_correction')
            ->name('history.correction');

        Route::get('/mix-batches', [StockController::class, 'mixBatches'])
            ->middleware('permission:see_mix_batches')
            ->name('mix-batches');

        Route::get('/cutting', [CuttingController::class, 'index'])
            ->middleware('permission:see_cutting_tasks,manage_cutting_tasks,transfer_house_work')
            ->name('cutting');
        Route::post('/cutting', [CuttingController::class, 'store'])
            ->middleware('permission:manage_cutting_tasks')
            ->name('cutting.store');
        Route::post('/cutting/{cuttingTask}/complete', [CuttingController::class, 'complete'])
            ->middleware('permission:manage_cutting_tasks')
            ->name('cutting.complete');
        Route::post('/cutting/{cuttingTask}/transfer-house-work', [CuttingController::class, 'transferToHouseWork'])
            ->middleware('permission:transfer_house_work')
            ->name('cutting.transfer-house-work');

        Route::get('/transfers', [StockController::class, 'transfers'])
            ->middleware('permission:see_transfers,record_check_out,confirm_transfers_web')
            ->name('transfers');
        Route::post('/transfers', [StockController::class, 'storeTransfer'])
            ->middleware('permission:record_check_out')
            ->name('transfers.store');
        Route::post('/transfers/{transfer}/confirm', [StockController::class, 'confirmTransfer'])
            ->middleware('permission:confirm_transfers_web')
            ->name('transfers.confirm');
    });

    // Masters
    Route::prefix('masters')->name('masters.')->group(function (): void {
        Route::get('/products', [ProductController::class, 'index'])
            ->middleware('permission:see_products,manage_products,import_excel')
            ->name('products.index');
        Route::middleware('permission:manage_products')->group(function (): void {
            Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
            Route::post('/products', [ProductController::class, 'store'])->name('products.store');
            Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
            Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
            Route::patch('/products/{product}/status', [ProductController::class, 'toggleStatus'])->name('products.status');
            Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
            Route::post('/products/{product}/restore', [ProductController::class, 'restore'])->withTrashed()->name('products.restore');
        });

        Route::middleware('permission:import_excel')->group(function (): void {
            Route::get('/products/import', [ProductImportController::class, 'show'])->name('products.import.show');
            Route::post('/products/import/upload', [ProductImportController::class, 'upload'])->name('products.import.upload');
            Route::post('/products/import/{batch}/preview', [ProductImportController::class, 'preview'])->name('products.import.preview');
            Route::post('/products/import/{batch}/confirm', [ProductImportController::class, 'confirm'])->name('products.import.confirm');
            Route::get('/products/import/{batch}/errors', [ProductImportController::class, 'downloadErrors'])->name('products.import.errors');
        });

        Route::get('/parties', [PartyController::class, 'index'])
            ->middleware('permission:see_parties,manage_parties')
            ->name('parties.index');
        Route::middleware('permission:manage_parties')->group(function (): void {
            Route::post('/parties', [PartyController::class, 'store'])->name('parties.store');
            Route::put('/parties/{party}', [PartyController::class, 'update'])->name('parties.update');
            Route::patch('/parties/{party}/status', [PartyController::class, 'toggleStatus'])->name('parties.status');
            Route::delete('/parties/{party}', [PartyController::class, 'destroy'])->name('parties.destroy');
            Route::post('/parties/{party}/restore', [PartyController::class, 'restore'])->withTrashed()->name('parties.restore');
        });

        Route::get('/delivery-persons', [DeliveryPersonController::class, 'index'])
            ->middleware('permission:see_delivery_persons,manage_delivery_persons')
            ->name('delivery-persons.index');
        Route::middleware('permission:manage_delivery_persons')->group(function (): void {
            Route::post('/delivery-persons', [DeliveryPersonController::class, 'store'])->name('delivery-persons.store');
            Route::put('/delivery-persons/{deliveryPerson}', [DeliveryPersonController::class, 'update'])->name('delivery-persons.update');
            Route::patch('/delivery-persons/{deliveryPerson}/status', [DeliveryPersonController::class, 'toggleStatus'])->name('delivery-persons.status');
            Route::delete('/delivery-persons/{deliveryPerson}', [DeliveryPersonController::class, 'destroy'])->name('delivery-persons.destroy');
            Route::post('/delivery-persons/{deliveryPerson}/restore', [DeliveryPersonController::class, 'restore'])->withTrashed()->name('delivery-persons.restore');
        });

        Route::get('/machines', [MachineController::class, 'index'])
            ->middleware('permission:see_machines,manage_machines')
            ->name('machines.index');
        Route::middleware('permission:manage_machines')->group(function (): void {
            Route::post('/machines', [MachineController::class, 'store'])->name('machines.store');
            Route::put('/machines/{machine}', [MachineController::class, 'update'])->name('machines.update');
            Route::patch('/machines/{machine}/status', [MachineController::class, 'toggleStatus'])->name('machines.status');
            Route::delete('/machines/{machine}', [MachineController::class, 'destroy'])->name('machines.destroy');
            Route::post('/machines/{machine}/restore', [MachineController::class, 'restore'])->withTrashed()->name('machines.restore');
        });
    });

    // People & Places
    Route::prefix('people')->name('people.')->group(function (): void {
        Route::get('/users', [UserController::class, 'index'])
            ->middleware('permission:see_users,manage_users')
            ->name('users.index');
        Route::middleware('permission:manage_users')->group(function (): void {
            Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
            Route::post('/users', [UserController::class, 'store'])->name('users.store');
            Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
            Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
            Route::patch('/users/{user}/status', [UserController::class, 'toggleStatus'])->name('users.status');
            Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
            Route::post('/users/{user}/restore', [UserController::class, 'restore'])->withTrashed()->name('users.restore');
            Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
        });

        Route::middleware('permission:change_permissions')->group(function (): void {
            Route::get('/permissions', [PermissionController::class, 'index'])->name('permissions.index');
            Route::put('/permissions/role', [PermissionController::class, 'updateRoleMatrix'])->name('permissions.role');
            Route::put('/permissions/user', [PermissionController::class, 'updateUserOverrides'])->name('permissions.user');
            Route::put('/permissions/house', [PermissionController::class, 'updateHouseOverrides'])->name('permissions.house');
        });

        Route::get('/houses', [HouseController::class, 'index'])
            ->middleware('permission:see_houses,manage_houses')
            ->name('houses.index');
        Route::middleware('permission:manage_houses')->group(function (): void {
            Route::post('/houses', [HouseController::class, 'store'])->name('houses.store');
            Route::put('/houses/{house}', [HouseController::class, 'update'])->name('houses.update');
            Route::patch('/houses/{house}/status', [HouseController::class, 'toggleStatus'])->name('houses.status');
            Route::delete('/houses/{house}', [HouseController::class, 'destroy'])->name('houses.destroy');
            Route::post('/houses/{house}/restore', [HouseController::class, 'restore'])->withTrashed()->name('houses.restore');
        });

        Route::get('/departments', [DepartmentController::class, 'index'])
            ->middleware('permission:see_departments,manage_departments')
            ->name('departments.index');
        Route::middleware('permission:manage_departments')->group(function (): void {
            Route::post('/departments', [DepartmentController::class, 'store'])->name('departments.store');
            Route::put('/departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');
            Route::patch('/departments/{department}/status', [DepartmentController::class, 'toggleStatus'])->name('departments.status');
            Route::delete('/departments/{department}', [DepartmentController::class, 'destroy'])->name('departments.destroy');
            Route::post('/departments/{department}/restore', [DepartmentController::class, 'restore'])->withTrashed()->name('departments.restore');
            Route::put('/tl-links/{user}', [DepartmentController::class, 'updateTlLinks'])->name('tl-links.update');
        });
    });

    // History / Who Did What
    Route::get('/history', [AuditController::class, 'index'])
        ->middleware('permission:see_audit_logs')
        ->name('history.index');
});
