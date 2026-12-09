<?php

/* Routes centrales PUB / STA — groupe /central (context:central). */

use App\Http\Controllers\Api\V1\PublicSite\PublicSiteController;
use App\Http\Controllers\Api\V1\Reports\ReportController;
use Illuminate\Support\Facades\Route;

// F-PUB-02 / F-PUB-03
Route::put('public-institutions/{id}', [PublicSiteController::class, 'upsertProfile'])->middleware('permission:public.profiles.manage');
Route::get('contact-requests', [PublicSiteController::class, 'contacts'])->middleware('permission:contact.manage');
Route::patch('contact-requests/{id}', [PublicSiteController::class, 'updateContact'])->middleware('permission:contact.manage');

// F-STA-02
Route::get('metrics', [ReportController::class, 'metrics'])->middleware('permission:central.metrics.read');
