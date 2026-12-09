<?php

/*
 * Routes de compte PRO (F-PRO-01 à 03). Le contexte actif (entreprise, central ou aucun) est
 * réévalué par le contrôleur à chaque opération. Routes du catalogue : POST offers,
 * POST offers/{id}/applications, GET me/applications, POST companies/{id}/verification,
 * PUT me/professional-profile, POST applications/{id}/events. Les autres sont des routes
 * secondaires nécessaires aux écrans validés (ETU-27/29/30/32, OPS-05 à 09) — voir KNOWN_ISSUES.
 */

use App\Http\Controllers\Api\V1\Career\CareerController;
use Illuminate\Support\Facades\Route;

Route::post('companies', [CareerController::class, 'storeCompany'])->middleware('throttle:public');
Route::get('me/companies', [CareerController::class, 'myCompanies']);
Route::get('companies', [CareerController::class, 'companies']);
Route::post('companies/{id}/verification', [CareerController::class, 'verify'])->whereNumber('id');

Route::get('offers', [CareerController::class, 'offers']);
Route::get('offers/{id}', [CareerController::class, 'offer'])->whereNumber('id');
Route::post('offers', [CareerController::class, 'storeOffer']);
Route::post('offers/{id}/status', [CareerController::class, 'offerStatus'])->whereNumber('id');
Route::post('offers/{id}/applications', [CareerController::class, 'apply'])->whereNumber('id')->middleware('idempotent');

Route::get('me/professional-profile', [CareerController::class, 'profile']);
Route::put('me/professional-profile', [CareerController::class, 'updateProfile']);
Route::get('me/applications', [CareerController::class, 'applications']);
Route::post('applications/{id}/events', [CareerController::class, 'event'])->whereNumber('id');

Route::get('career-guides', [CareerController::class, 'guides']);
Route::post('career-guides', [CareerController::class, 'storeGuide']);
Route::post('career-guides/{id}/status', [CareerController::class, 'guideStatus'])->whereNumber('id');
