<?php

/* Routes du compte (hors établissement) — groupe auth:sanctum. */

use App\Http\Controllers\Api\V1\Account\ProfileController;
use App\Http\Controllers\Api\V1\Files\FileController;
use Illuminate\Support\Facades\Route;

Route::post('me/files', [FileController::class, 'storeAccount']);

// ACC-09 Profil et sécurité — routes secondaires hors catalogue (KNOWN_ISSUES §H).
Route::get('me/profile', [ProfileController::class, 'show']);
Route::patch('me/profile', [ProfileController::class, 'update'])->middleware('throttle:public');
Route::put('me/avatar', [ProfileController::class, 'avatar']);
Route::delete('me/avatar', [ProfileController::class, 'removeAvatar']);
Route::get('me/memberships', [ProfileController::class, 'memberships']);
