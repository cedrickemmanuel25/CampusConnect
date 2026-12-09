<?php

/* Routes locales TAB / EDT / NOT / EXA / RES — groupe /institutions/{institution} (context:local). */

use App\Http\Controllers\Api\V1\Assessments\AssessmentController;
use App\Http\Controllers\Api\V1\Dashboard\DashboardController;
use App\Http\Controllers\Api\V1\Grades\GradeController;
use App\Http\Controllers\Api\V1\Resources\ResourceController;
use App\Http\Controllers\Api\V1\Scheduling\ScheduleController;
use Illuminate\Support\Facades\Route;

// F-TAB-01 / F-TAB-02
Route::get('me/dashboard', [DashboardController::class, 'show'])->middleware('permission:dashboard.self');
Route::get('me/dashboard/preferences', [DashboardController::class, 'preferences'])->middleware('permission:dashboard.self');
Route::put('me/dashboard/preferences', [DashboardController::class, 'updatePreferences'])->middleware('permission:dashboard.self');

// F-EDT-01 à F-EDT-03
Route::get('schedules', [ScheduleController::class, 'index'])->middleware('permission:schedule.manage,schedule.publish');
Route::post('schedules', [ScheduleController::class, 'store'])->middleware(['permission:schedule.manage', 'idempotent']);
Route::patch('schedules/{id}', [ScheduleController::class, 'update'])->whereNumber('id')->middleware('permission:schedule.publish');
Route::post('schedules/{id}/publish', [ScheduleController::class, 'publish'])->whereNumber('id')->middleware('permission:schedule.publish');
Route::post('schedules/{id}/cancel', [ScheduleController::class, 'cancel'])->whereNumber('id')->middleware('permission:schedule.publish');
Route::get('me/schedules', [ScheduleController::class, 'mine'])->middleware('permission:schedule.self.read');

// F-NOT-01 à F-NOT-04
Route::get('grade-batches', [GradeController::class, 'index'])->middleware('permission:grades.enter,grades.validate,grades.publish');
Route::get('grade-batches/{id}', [GradeController::class, 'show'])->whereNumber('id')->middleware('permission:grades.enter,grades.validate,grades.publish');
Route::put('grade-batches/{id}/grades', [GradeController::class, 'saveGrades'])->whereNumber('id')->middleware('permission:grades.enter');
Route::post('grade-batches/{id}/submit', [GradeController::class, 'submit'])->whereNumber('id')->middleware('permission:grades.submit');
Route::post('grade-batches/{id}/validate', [GradeController::class, 'validateBatch'])->whereNumber('id')->middleware('permission:grades.validate');
Route::post('grade-batches/{id}/publish', [GradeController::class, 'publish'])->whereNumber('id')->middleware('permission:grades.publish');
Route::post('grades/{id}/corrections', [GradeController::class, 'requestCorrection'])->whereNumber('id')->middleware('permission:grades.correction.request');
Route::get('grade-corrections', [GradeController::class, 'corrections'])->middleware('permission:grades.correction.decide');
Route::post('grade-corrections/{id}/decision', [GradeController::class, 'decideCorrection'])->whereNumber('id')->middleware('permission:grades.correction.decide');
Route::get('me/results', [GradeController::class, 'myResults'])->middleware('permission:student.self.read');

// F-EXA-01 à F-EXA-03
Route::get('assessments', [AssessmentController::class, 'index'])->middleware('permission:assessments.manage');
Route::post('assessments', [AssessmentController::class, 'store'])->middleware(['permission:assessments.manage', 'idempotent']);
Route::put('assessments/{id}/questions', [AssessmentController::class, 'putQuestions'])->whereNumber('id')->middleware('permission:assessments.manage');
Route::post('assessments/{id}/publish', [AssessmentController::class, 'publish'])->whereNumber('id')->middleware('permission:assessments.manage');
Route::post('assessments/{id}/attempts', [AssessmentController::class, 'startAttempt'])->whereNumber('id')->middleware('permission:student.self.read');
Route::post('quiz-attempts/{id}/submit', [AssessmentController::class, 'submitAttempt'])->whereNumber('id')->middleware('permission:student.self.read');

// F-RES-01 à F-RES-03
Route::post('teaching-resources', [ResourceController::class, 'store'])->middleware(['permission:resources.manage', 'idempotent']);
Route::post('teaching-resources/{id}/withdraw', [ResourceController::class, 'withdraw'])->whereNumber('id')->middleware('permission:resources.manage');
Route::get('me/courses', [ResourceController::class, 'myCourses'])->middleware('permission:resources.read');
Route::get('courses/{id}/resources', [ResourceController::class, 'courseResources'])->whereNumber('id')->middleware('permission:resources.read,resources.manage');
Route::post('resources/{id}/submissions', [ResourceController::class, 'submit'])->whereNumber('id')->middleware('permission:resources.read');
Route::get('resources/{id}/submissions', [ResourceController::class, 'submissions'])->whereNumber('id')->middleware('permission:submissions.read,resources.read');
Route::put('resource-submissions/{id}/feedback', [ResourceController::class, 'feedback'])->whereNumber('id')->middleware('permission:submissions.read');
