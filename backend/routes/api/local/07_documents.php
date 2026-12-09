<?php

/* Routes locales DOC (F-DOC-01 à 04) — groupe /institutions/{institution} (context:local). */

use App\Http\Controllers\Api\V1\Documents\DocumentController;
use Illuminate\Support\Facades\Route;

Route::get('document-templates', [DocumentController::class, 'templates'])->middleware('permission:document.template.manage,document.template.approve');
Route::post('document-templates', [DocumentController::class, 'storeTemplate'])->middleware('permission:document.template.manage');
Route::post('document-templates/{id}/approve', [DocumentController::class, 'approveTemplate'])->whereNumber('id')->middleware('permission:document.template.approve');

Route::get('official-documents', [DocumentController::class, 'index'])->middleware('permission:document.issue,document.revoke');
Route::post('official-documents', [DocumentController::class, 'store'])->middleware(['permission:document.issue', 'idempotent']);
Route::post('official-documents/{id}/revoke', [DocumentController::class, 'revoke'])->whereNumber('id')->middleware('permission:document.revoke');
Route::post('official-documents/{id}/download', [DocumentController::class, 'download'])->whereNumber('id')->middleware('permission:student.self.read,document.issue');
Route::get('me/official-documents', [DocumentController::class, 'mine'])->middleware('permission:student.self.read');
