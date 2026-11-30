<?php

use Illuminate\Support\Facades\Route;
use S3Transfer\Http\Controllers\TransferController;

// Final URLs: /api/client/servers/{server}/extensions/s3-transfer/...
Route::post('/upload', [TransferController::class, 'upload']);
Route::post('/upload/{transfer}/parts', [TransferController::class, 'uploadParts']);
Route::post('/upload/{transfer}/abort', [TransferController::class, 'uploadAbort']);
Route::post('/upload/{transfer}/complete', [TransferController::class, 'uploadComplete']);
Route::post('/download', [TransferController::class, 'download']);
Route::get('/downloads', [TransferController::class, 'downloads']);
Route::get('/transfers/{transfer}', [TransferController::class, 'status']);
