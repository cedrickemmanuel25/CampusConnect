<?php

/* Routes locales CAM / PAR / ASS / LMD — groupe /institutions/{institution} (context:local). */

use App\Http\Controllers\Api\V1\Attendance\AttendanceController;
use App\Http\Controllers\Api\V1\Campuses\CampusController;
use App\Http\Controllers\Api\V1\Lmd\GradingRuleController;
use App\Http\Controllers\Api\V1\Lmd\JuryController;
use App\Http\Controllers\Api\V1\Path\AdmissionController;
use App\Http\Controllers\Api\V1\Path\PathController;
use Illuminate\Support\Facades\Route;

// F-CAM-01 / F-CAM-02
Route::get('campuses', [CampusController::class, 'index'])->middleware('permission:campus.manage,campus.assign,structure.read');
Route::post('campuses', [CampusController::class, 'store'])->middleware(['permission:campus.manage', 'idempotent']);
Route::patch('campuses/{id}', [CampusController::class, 'update'])->whereNumber('id')->middleware('permission:campus.manage');
Route::put('campus-assignments', [CampusController::class, 'assign'])->middleware('permission:campus.assign');

// F-PAR-01 à F-PAR-05
Route::get('admissions', [AdmissionController::class, 'index'])->middleware('permission:admission.manage');
Route::post('admissions', [AdmissionController::class, 'store'])->middleware(['permission:admission.manage', 'idempotent']);
Route::post('admissions/{id}/decisions', [AdmissionController::class, 'decide'])->whereNumber('id')->middleware('permission:admission.manage');
Route::get('enrollments/{id}/study-contract', [PathController::class, 'showContract'])->whereNumber('id');
Route::put('enrollments/{id}/study-contract', [PathController::class, 'putContract'])->whereNumber('id')->middleware('permission:enrollment.manage');
Route::get('students/{id}/transitions', [PathController::class, 'transitions'])->whereNumber('id')->middleware('permission:enrollment.transition');
Route::post('students/{id}/transitions', [PathController::class, 'transition'])->whereNumber('id')->middleware(['permission:enrollment.transition', 'idempotent']);
Route::get('me/academic-history', [PathController::class, 'history'])->middleware('permission:student.self.read');
Route::post('students/{id}/completion', [PathController::class, 'complete'])->whereNumber('id')->middleware('permission:student.complete');

// F-ASS-01 à F-ASS-04
Route::get('schedules/{id}/attendance', [AttendanceController::class, 'show'])->whereNumber('id')->middleware('permission:attendance.record,attendance.approve,attendance.report');
Route::put('schedules/{id}/attendance', [AttendanceController::class, 'save'])->whereNumber('id')->middleware(['permission:attendance.record', 'idempotent']);
Route::post('attendance-records/{id}/corrections', [AttendanceController::class, 'proposeCorrection'])->whereNumber('id')->middleware('permission:attendance.record');
Route::get('attendance-corrections', [AttendanceController::class, 'corrections'])->middleware('permission:attendance.approve');
Route::post('attendance-corrections/{id}/decision', [AttendanceController::class, 'decideCorrection'])->whereNumber('id')->middleware('permission:attendance.approve');
Route::get('me/attendance', [AttendanceController::class, 'mine'])->middleware('permission:student.self.read');
Route::post('me/attendance/justifications', [AttendanceController::class, 'justify'])->middleware(['permission:attendance.self.justify', 'idempotent']);
Route::get('attendance-justifications', [AttendanceController::class, 'justifications'])->middleware('permission:attendance.justification.review');
Route::post('attendance-justifications/{id}/decision', [AttendanceController::class, 'decideJustification'])->whereNumber('id')->middleware('permission:attendance.justification.review');
Route::get('attendance-reports', [AttendanceController::class, 'report'])->middleware('permission:attendance.report');

// F-LMD-01 à F-LMD-05
Route::get('grading-rules', [GradingRuleController::class, 'index'])->middleware('permission:lmd.rule.manage,lmd.rule.approve');
Route::post('grading-rules', [GradingRuleController::class, 'store'])->middleware('permission:lmd.rule.manage');
Route::post('grading-rules/{id}/simulate', [GradingRuleController::class, 'simulate'])->whereNumber('id')->middleware('permission:lmd.rule.manage');
Route::post('grading-rules/{id}/approve', [GradingRuleController::class, 'approve'])->whereNumber('id')->middleware('permission:lmd.rule.approve');
Route::get('jury-sessions', [JuryController::class, 'index'])->middleware('permission:jury.prepare,jury.decide');
Route::post('jury-sessions', [JuryController::class, 'store'])->middleware('permission:jury.prepare');
Route::get('jury-sessions/{id}', [JuryController::class, 'show'])->whereNumber('id')->middleware('permission:jury.prepare,jury.decide');
Route::post('jury-sessions/{id}/calculate', [JuryController::class, 'calculate'])->whereNumber('id')->middleware('permission:jury.prepare');
Route::put('jury-sessions/{id}/decisions', [JuryController::class, 'decisions'])->whereNumber('id')->middleware('permission:jury.decide');
Route::post('jury-sessions/{id}/approvals', [JuryController::class, 'approve'])->whereNumber('id')->middleware('permission:jury.decide');
Route::post('jury-sessions/{id}/publish', [JuryController::class, 'publish'])->whereNumber('id')->middleware('permission:jury.publish');
Route::post('jury-sessions/{id}/rectifications', [JuryController::class, 'rectify'])->whereNumber('id')->middleware('permission:jury.rectify');
Route::get('me/jury-decisions', [JuryController::class, 'mine'])->middleware('permission:student.self.read');
