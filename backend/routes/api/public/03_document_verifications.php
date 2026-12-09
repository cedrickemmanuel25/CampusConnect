<?php

/* Vérification publique d'un document officiel (F-DOC-03, RG-35) — tentatives limitées, réponse neutre. */

use App\Http\Controllers\Api\V1\Documents\DocumentController;
use Illuminate\Support\Facades\Route;

Route::post('public/document-verifications', [DocumentController::class, 'verify'])->middleware('throttle:public');
