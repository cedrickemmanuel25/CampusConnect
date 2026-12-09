<?php

/* Téléchargement par URL signée temporaire (aucune session : le lien signé fait foi pendant sa durée). */

use App\Http\Controllers\Api\V1\Files\FileController;
use Illuminate\Support\Facades\Route;

Route::get('files/{id}/content', [FileController::class, 'download'])->whereNumber('id')->name('files.download');
