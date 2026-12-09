<?php

/* Routes publiques PUB (F-PUB-01 / F-PUB-02) — projection publique uniquement. */

use App\Http\Controllers\Api\V1\PublicSite\PublicSiteController;
use Illuminate\Support\Facades\Route;

Route::get('public/institutions', [PublicSiteController::class, 'index']);
Route::get('public/institutions/{slug}', [PublicSiteController::class, 'show'])->where('slug', '[a-z0-9-]+');
Route::post('public/contact-requests', [PublicSiteController::class, 'contact'])->middleware('throttle:public');
