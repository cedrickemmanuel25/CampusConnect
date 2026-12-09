<?php

/* Routes centrales INST — groupe /central (auth:sanctum + context:central). */

use App\Http\Controllers\Api\V1\Institution\CentralInstitutionController;
use Illuminate\Support\Facades\Route;

Route::get('institutions', [CentralInstitutionController::class, 'index'])->middleware('permission:institution.manage,institution.decide');
Route::get('institutions/{id}', [CentralInstitutionController::class, 'show'])->whereNumber('id')->middleware('permission:institution.manage,institution.decide');
Route::post('institutions', [CentralInstitutionController::class, 'store'])->middleware(['permission:institution.manage', 'idempotent']);
Route::post('institutions/{id}/decisions', [CentralInstitutionController::class, 'decide'])->whereNumber('id')->middleware('permission:institution.decide');
Route::patch('institutions/{id}', [CentralInstitutionController::class, 'update'])->whereNumber('id')->middleware('permission:institution.manage,institution.decide');
