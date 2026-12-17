<?php

use App\Http\Controllers\Api\V1\TlAuthController;
use App\Http\Controllers\Api\V1\TlOperationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', fn () => response()->json([
        'status' => 'ok',
        'app' => config('app.name'),
        'milestone' => 1,
    ]));

    Route::post('/auth/login', [TlAuthController::class, 'login'])->middleware('throttle:20,1');

    Route::middleware(['auth:sanctum', 'platform:mobile', 'throttle:60,1'])->prefix('tl')->group(function (): void {
        Route::post('/auth/logout', [TlAuthController::class, 'logout']);
        Route::get('/bootstrap', [TlOperationController::class, 'bootstrap']);
        Route::get('/receipts', [TlOperationController::class, 'receiptsIndex']);
        Route::post('/receipts', [TlOperationController::class, 'receiptsStore']);
        Route::get('/slips/scan/{slipNumber}', [TlOperationController::class, 'scanSlip']);
        Route::get('/mix-batches', [TlOperationController::class, 'mixBatchesIndex']);
        Route::post('/mix-batches', [TlOperationController::class, 'mixBatchesStore']);
        Route::get('/transfers', [TlOperationController::class, 'transfersIndex']);
        Route::post('/transfers', [TlOperationController::class, 'transfersStore']);
        Route::post('/transfers/{transfer}/confirm', [TlOperationController::class, 'confirmTransfer']);
        Route::get('/scan/{code}', [TlOperationController::class, 'scanLookup']);
        Route::get('/cutting-tasks', [TlOperationController::class, 'cuttingTasksIndex']);
        Route::post('/cutting-tasks', [TlOperationController::class, 'cuttingTasksStore']);
        Route::post('/cutting-tasks/{cuttingTask}/complete', [TlOperationController::class, 'cuttingTasksComplete']);
        Route::post('/cutting-tasks/{cuttingTask}/transfer-house-work', [TlOperationController::class, 'cuttingTasksTransferHouseWork']);
    });
});
