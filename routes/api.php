<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ExcelController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;

Route::post('/login', [AuthController::class, 'login']);

Route::options('/{any}', function () {
    return response()->noContent();
})->where('any', '.*');

Route::middleware('api.token')->group(function () {
	Route::get('/me', [AuthController::class, 'me']);
	// Route::get('/token', [AuthController::class, 'token']);
	Route::post('/logout', [AuthController::class, 'apiLogout']);

	Route::post('/upload-excel', [ExcelController::class, 'upload']);
	Route::post('/run-script', [ExcelController::class, 'runScript']);
	Route::post('/delete-excel-data', [ExcelController::class, 'deleteExcelData']);
	Route::delete('/delete-excel-data', [ExcelController::class, 'deleteExcelData']);
});



