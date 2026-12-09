<?php

/* Routes locales DEM / STA — groupe /institutions/{institution} (context:local). */

use App\Http\Controllers\Api\V1\Reports\ReportController;
use App\Http\Controllers\Api\V1\Services\ServiceRequestController;
use Illuminate\Support\Facades\Route;

// F-DEM-01 / F-DEM-02
Route::get('service-types', [ServiceRequestController::class, 'types'])->middleware('permission:service_requests.create,service_requests.process');
Route::post('service-types', [ServiceRequestController::class, 'storeType'])->middleware('permission:institution.settings.manage');
Route::get('service-requests', [ServiceRequestController::class, 'index'])->middleware('permission:service_requests.create,service_requests.process');
Route::get('service-requests/{id}', [ServiceRequestController::class, 'show'])->whereNumber('id')->middleware('permission:service_requests.create,service_requests.process');
Route::post('service-requests', [ServiceRequestController::class, 'store'])->middleware(['permission:service_requests.create', 'idempotent']);
Route::post('service-requests/{id}/transitions', [ServiceRequestController::class, 'transition'])->whereNumber('id')->middleware('permission:service_requests.create,service_requests.process');

// F-STA-01
Route::post('reports', [ReportController::class, 'store'])->middleware('permission:reports.local');
Route::get('reports/{id}', [ReportController::class, 'show'])->middleware('permission:reports.local');
