<?php

/* Routes du compte NTF / SUP — authentifiées, hors contexte d'établissement. */

use App\Http\Controllers\Api\V1\Notifications\NotificationController;
use App\Http\Controllers\Api\V1\Support\SupportController;
use Illuminate\Support\Facades\Route;

// F-NTF-01 / F-NTF-02
Route::get('me/notifications', [NotificationController::class, 'index']);
Route::post('me/notifications/{id}/read', [NotificationController::class, 'read'])->whereNumber('id');
// ACC-13 « Tout marquer comme lu » (route secondaire hors catalogue, KNOWN_ISSUES §K).
Route::post('me/notifications/read-all', [NotificationController::class, 'readAll']);
Route::get('me/notification-preferences', [NotificationController::class, 'preferences']);
Route::put('me/notification-preferences', [NotificationController::class, 'updatePreferences']);

// F-SUP-01 / F-SUP-02
Route::get('support/tickets', [SupportController::class, 'index']);
Route::post('support/tickets', [SupportController::class, 'store'])->middleware(['idempotent', 'throttle:public']);
Route::get('support/tickets/{id}', [SupportController::class, 'show']);
Route::post('support/tickets/{id}/events', [SupportController::class, 'event']);
