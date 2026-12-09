<?php

/*
| Routes locales INST / ORG / fichiers — incluses dans le groupe /institutions/{institution}
| (auth:sanctum + context:local), voir routes/api.php.
*/

use App\Http\Controllers\Api\V1\Files\FileController;
use App\Http\Controllers\Api\V1\Institution\SettingsController;
use App\Http\Controllers\Api\V1\Organization\AcademicStructureController;
use App\Http\Controllers\Api\V1\Organization\CourseAssignmentController;
use App\Http\Controllers\Api\V1\Organization\CurriculumController;
use App\Http\Controllers\Api\V1\Organization\ReferenceController;
use Illuminate\Support\Facades\Route;

// F-INST-03 (local)
Route::get('settings', [SettingsController::class, 'show'])->middleware('permission:institution.settings.manage');
Route::put('settings', [SettingsController::class, 'update'])->middleware('permission:institution.settings.manage');

// Fichiers privés (F-RES-02)
Route::post('files', [FileController::class, 'storeLocal']);
Route::post('files/{id}/access', [FileController::class, 'access'])->whereNumber('id');

// F-ORG-01 / F-ORG-02 — référentiels
$references = 'faculties|departments|programs|academic-levels|academic-years|semesters|subjects|classes|classrooms';
Route::get('academic-structure', AcademicStructureController::class)->middleware('permission:structure.read,structure.manage');
Route::get('{resource}', [ReferenceController::class, 'index'])->where('resource', $references)->middleware('permission:structure.read,structure.manage');
Route::post('{resource}', [ReferenceController::class, 'store'])->where('resource', $references)->middleware('permission:structure.manage');
Route::patch('{resource}/{id}', [ReferenceController::class, 'update'])->where('resource', $references)->whereNumber('id')->middleware('permission:structure.manage');

// F-ORG-02 — versions de programme
Route::get('curricula', [CurriculumController::class, 'index'])->middleware('permission:structure.read,curriculum.manage');
Route::get('curricula/{id}', [CurriculumController::class, 'show'])->whereNumber('id')->middleware('permission:structure.read,curriculum.manage');
Route::post('curricula', [CurriculumController::class, 'store'])->middleware('permission:curriculum.manage');
Route::post('curricula/{id}/publish', [CurriculumController::class, 'publish'])->whereNumber('id')->middleware('permission:curriculum.manage');

// F-ORG-03 — affectations
Route::get('course-assignments', [CourseAssignmentController::class, 'index'])->middleware('permission:assignment.manage');
Route::post('course-assignments', [CourseAssignmentController::class, 'store'])->middleware('permission:assignment.manage');
Route::post('course-assignments/{id}/end', [CourseAssignmentController::class, 'end'])->whereNumber('id')->middleware('permission:assignment.manage');
