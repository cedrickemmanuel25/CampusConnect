<?php

/* F-CEN-02 — projection locale des modules et quotas, en lecture seule pour l'établissement. */

use App\Http\Controllers\Api\V1\Central\CommercialController;
use Illuminate\Support\Facades\Route;

Route::get('entitlements', [CommercialController::class, 'localEntitlements'])->middleware('permission:institution.settings.manage');
