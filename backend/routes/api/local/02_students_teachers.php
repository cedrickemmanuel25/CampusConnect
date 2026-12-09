<?php

/* Routes locales ETU / ENS — groupe /institutions/{institution} (context:local). */

use App\Http\Controllers\Api\V1\Students\ImportController;
use App\Http\Controllers\Api\V1\Students\StudentController;
use App\Http\Controllers\Api\V1\Teachers\TeacherController;
use Illuminate\Support\Facades\Route;

// F-ETU-01 à F-ETU-03
Route::get('students', [StudentController::class, 'index'])->middleware('permission:student.manage,student.read');
Route::post('students', [StudentController::class, 'store'])->middleware(['permission:student.manage', 'idempotent']);
Route::get('students/{id}', [StudentController::class, 'show'])->whereNumber('id');
Route::patch('students/{id}', [StudentController::class, 'update'])->whereNumber('id')->middleware('permission:student.manage');
Route::post('enrollments', [StudentController::class, 'enroll'])->middleware(['permission:student.manage,enrollment.manage', 'idempotent']);
Route::post('import-jobs', [ImportController::class, 'store'])->middleware('permission:student.manage');
Route::get('import-jobs/{id}', [ImportController::class, 'show'])->whereNumber('id')->middleware('permission:student.manage');
Route::post('import-jobs/{id}/confirm', [ImportController::class, 'confirm'])->whereNumber('id')->middleware('permission:student.manage');

// F-ENS-01 à F-ENS-04
Route::get('teachers', [TeacherController::class, 'index'])->middleware('permission:teacher.manage,assignment.manage');
Route::post('teacher-invitations', [TeacherController::class, 'invite'])->middleware('permission:teacher.manage');
Route::post('teachers/{id}/deactivate', [TeacherController::class, 'deactivate'])->whereNumber('id')->middleware('permission:teacher.manage');
Route::patch('teachers/{id}', [TeacherController::class, 'update'])->whereNumber('id')->middleware('permission:teacher.manage');
Route::get('me/teaching-groups', [TeacherController::class, 'teachingGroups'])->middleware('permission:teaching.self');
Route::get('course-assignments/{id}/roster', [TeacherController::class, 'roster'])->whereNumber('id')->middleware('permission:teaching.self');
Route::patch('me/teacher-profile', [TeacherController::class, 'updateOwnProfile'])->middleware('permission:teaching.self');
