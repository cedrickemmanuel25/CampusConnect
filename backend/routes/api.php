<?php

use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Http\Controllers\Api\V1\Auth\InvitationActivationController;
use App\Http\Controllers\Api\V1\Auth\MembershipRequestController;
use App\Http\Controllers\Api\V1\Auth\PasswordController;
use App\Http\Controllers\Api\V1\Auth\RegistrationController;
use App\Http\Controllers\Api\V1\Auth\RoleAssignmentController;
use App\Http\Controllers\Api\V1\HealthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API REST CAMPUS CONNECT — /api/v1 (cahier §11.3 à §11.8)
|--------------------------------------------------------------------------
| API commune au front Web (session Sanctum + CSRF) et à l'application Flutter (jeton Sanctum).
| - routes locales sous /institutions/{institution} : middleware context:local, qui compare
|   l'institution de l'URL au contexte actif ;
| - routes centrales sous /central : context:central ;
| - permissions : middleware permission:<code> (les permissions « web » sont refusées au jeton natif).
| Les modules sont déclarés dans routes/api/*.php.
*/

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('health', HealthController::class)->name('health');

    // --- AUTH (F-AUTH-01 à F-AUTH-05) -------------------------------------------------------
    Route::prefix('auth')->group(function (): void {
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
        Route::post('password/reset-requests', [PasswordController::class, 'requestReset'])->middleware('throttle:public');
        Route::post('password/reset', [PasswordController::class, 'reset'])->middleware('throttle:public');
        Route::post('email/verify', [EmailVerificationController::class, 'verify'])->middleware('throttle:public');
        // Option C (KNOWN_ISSUES §G1) : création de compte par l'étudiant, activation depuis le lien reçu.
        Route::post('register', [RegistrationController::class, 'register'])->middleware('throttle:public');
        Route::post('activate', [RegistrationController::class, 'activate'])->middleware('throttle:public');
        Route::post('invitations/preview', [InvitationActivationController::class, 'preview'])->middleware('throttle:public');
        Route::post('invitations/activate', [InvitationActivationController::class, 'activate'])->middleware('throttle:public');

        Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
            Route::post('logout', [AuthController::class, 'logout']);
            Route::get('contexts', [AuthController::class, 'contexts']);
            Route::post('context', [AuthController::class, 'selectContext']);
            Route::get('me', [AuthController::class, 'me']);
            Route::get('sessions', [AuthController::class, 'sessions']);
            Route::delete('sessions/{id}', [AuthController::class, 'revokeSession']);
            Route::post('devices', [AuthController::class, 'registerDevice']);
            Route::post('devices/revoke', [AuthController::class, 'revokeDevice']);
            Route::post('email/verification-notification', [EmailVerificationController::class, 'send'])->middleware('throttle:public');
            Route::get('membership-requests', [MembershipRequestController::class, 'mine']);
            Route::post('membership-requests', [MembershipRequestController::class, 'store'])->middleware('throttle:public');
        });
    });

    // --- Routes authentifiées avec contexte ---------------------------------------------------
    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
        // Routes locales : /institutions/{institution}/…
        Route::prefix('institutions/{institution}')->whereNumber('institution')
            ->middleware(['context:local', 'module'])->group(function (): void {
                Route::get('membership-requests', [MembershipRequestController::class, 'index'])->middleware('permission:membership.decide');
                Route::post('membership-requests/{id}/decisions', [MembershipRequestController::class, 'decide'])->middleware('permission:membership.decide');
                Route::get('role-assignments', [RoleAssignmentController::class, 'index'])->middleware('permission:roles.assign');
                Route::post('role-assignments', [RoleAssignmentController::class, 'store'])->middleware('permission:roles.assign');
                Route::delete('role-assignments/{id}', [RoleAssignmentController::class, 'destroy'])->middleware('permission:roles.assign');

                foreach (glob(__DIR__.'/api/local/*.php') as $file) {
                    require $file;
                }
            });

        // Routes centrales : /central/…
        Route::prefix('central')->middleware('context:central')->group(function (): void {
            foreach (glob(__DIR__.'/api/central/*.php') as $file) {
                require $file;
            }
        });

        // Routes du compte, hors établissement (notifications, carrière, support…)
        foreach (glob(__DIR__.'/api/account/*.php') as $file) {
            require $file;
        }
    });

    // Routes publiques (site public, vérification de documents) : débit limité.
    Route::middleware('throttle:public-read')->group(function (): void {
        foreach (glob(__DIR__.'/api/public/*.php') as $file) {
            require $file;
        }
    });
});
