<?php

/* Routes centrales CEN (F-CEN-01 à 07) — groupe /central (context:central). */

use App\Http\Controllers\Api\V1\Central\CentralRoleController;
use App\Http\Controllers\Api\V1\Central\CommercialController;
use App\Http\Controllers\Api\V1\Central\OperationsController;
use App\Http\Controllers\Api\V1\Central\PrivacyController;
use App\Http\Controllers\Api\V1\Central\PublicContentController;
use Illuminate\Support\Facades\Route;

// F-CEN-01
Route::get('commercial-plans', [CommercialController::class, 'plans'])->middleware('permission:central.contract.manage');
Route::post('commercial-plans', [CommercialController::class, 'storePlan'])->middleware('permission:central.contract.manage');
Route::patch('commercial-plans/{id}', [CommercialController::class, 'updatePlan'])->whereNumber('id')->middleware('permission:central.contract.manage');
Route::get('contracts', [CommercialController::class, 'contracts'])->middleware('permission:central.contract.manage');
Route::post('contracts', [CommercialController::class, 'storeContract'])->middleware(['permission:central.contract.manage', 'idempotent']);
Route::patch('contracts/{id}', [CommercialController::class, 'updateContract'])->whereNumber('id')->middleware('permission:central.contract.manage');

// F-CEN-02
Route::get('institutions/{id}/entitlements', [CommercialController::class, 'entitlements'])->whereNumber('id')->middleware('permission:central.entitlement.manage');
Route::put('institutions/{id}/entitlements', [CommercialController::class, 'updateEntitlements'])->whereNumber('id')->middleware('permission:central.entitlement.manage');

// F-CEN-03
Route::get('operations/health', [OperationsController::class, 'health'])->middleware('permission:central.ops.manage');
Route::post('operations/incidents', [OperationsController::class, 'storeIncident'])->middleware('permission:central.ops.manage');
Route::patch('operations/incidents/{id}', [OperationsController::class, 'updateIncident'])->whereNumber('id')->middleware('permission:central.ops.manage');

// F-CEN-04
Route::get('public-content', [PublicContentController::class, 'index'])->middleware('permission:central.content.publish');
Route::put('public-content/{key}', [PublicContentController::class, 'upsert'])->middleware('permission:central.content.publish');

// F-CEN-05
Route::get('import-jobs', [OperationsController::class, 'importJobs'])->middleware('permission:central.integration.retry');
Route::post('import-jobs/{id}/retry', [OperationsController::class, 'retryImport'])->whereNumber('id')->middleware(['permission:central.integration.retry', 'idempotent']);

// F-CEN-06
Route::get('privacy-requests', [PrivacyController::class, 'index'])->middleware('permission:central.privacy.review');
Route::post('privacy-requests', [PrivacyController::class, 'store'])->middleware('permission:central.privacy.review');
Route::post('privacy-requests/{id}/decision', [PrivacyController::class, 'decide'])->whereNumber('id')->middleware('permission:central.privacy.review');

// F-CEN-07
Route::get('role-approvals', [CentralRoleController::class, 'approvals'])->middleware('permission:central.roles.delegate,central.roles.approve');
Route::post('role-approvals', [CentralRoleController::class, 'requestApproval'])->middleware('permission:central.roles.delegate');
Route::post('role-approvals/{id}/decision', [CentralRoleController::class, 'decide'])->whereNumber('id')->middleware('permission:central.roles.approve');
Route::get('role-assignments', [CentralRoleController::class, 'assignments'])->middleware('permission:central.roles.delegate');
Route::post('role-assignments', [CentralRoleController::class, 'assign'])->middleware('permission:central.roles.delegate');
Route::delete('role-assignments/{id}', [CentralRoleController::class, 'revoke'])->whereNumber('id')->middleware('permission:central.roles.delegate');
