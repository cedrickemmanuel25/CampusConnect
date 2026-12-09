<?php

/* Contenus publics publiés (F-CEN-04) — public uniquement, brouillons jamais servis. */

use App\Http\Controllers\Api\V1\Central\PublicContentController;
use Illuminate\Support\Facades\Route;

Route::get('public/content', [PublicContentController::class, 'published']);
