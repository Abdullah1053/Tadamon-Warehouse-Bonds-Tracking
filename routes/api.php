<?php

use App\Http\Controllers\Api\MobileSyncController;
use App\Http\Middleware\EnsureMobileSyncApiKey;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/sync')
    ->middleware(EnsureMobileSyncApiKey::class)
    ->group(function () {
        Route::get('/meta', [MobileSyncController::class, 'meta'])->name('api.v1.sync.meta');
        Route::get('/snapshot', [MobileSyncController::class, 'snapshot'])->name('api.v1.sync.snapshot');
        Route::get('/export-excel', [MobileSyncController::class, 'exportExcel'])->name('api.v1.sync.exportExcel');
    });
