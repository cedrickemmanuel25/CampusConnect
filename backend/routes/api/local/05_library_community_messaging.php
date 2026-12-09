<?php

/* Routes locales BIB / COM / MSG / ANN — groupe /institutions/{institution} (context:local). */

use App\Http\Controllers\Api\V1\Announcements\AnnouncementController;
use App\Http\Controllers\Api\V1\Community\CommunityController;
use App\Http\Controllers\Api\V1\Community\ModerationController;
use App\Http\Controllers\Api\V1\Library\LibraryController;
use App\Http\Controllers\Api\V1\Messaging\MessagingController;
use Illuminate\Support\Facades\Route;

// F-BIB-01 / F-BIB-02
Route::get('library-items', [LibraryController::class, 'index'])->middleware('permission:library.file.access,library.catalog.manage');
Route::post('library-items', [LibraryController::class, 'store'])->middleware(['permission:library.catalog.manage', 'idempotent']);
Route::patch('library-items/{id}', [LibraryController::class, 'update'])->whereNumber('id')->middleware('permission:library.catalog.manage');

// F-COM-01 à F-COM-03
Route::get('community-groups', [CommunityController::class, 'index'])->middleware('permission:community.participate,community.groups.manage');
Route::post('community-groups', [CommunityController::class, 'store'])->middleware(['permission:community.participate,community.groups.manage', 'idempotent']);
Route::post('community-groups/{id}/memberships', [CommunityController::class, 'membership'])->whereNumber('id')->middleware('permission:community.participate,community.groups.manage');
Route::get('community-groups/{id}/posts', [CommunityController::class, 'posts'])->whereNumber('id')->middleware('permission:community.participate,community.groups.manage');
Route::post('community-groups/{id}/posts', [CommunityController::class, 'storePost'])->whereNumber('id')->middleware(['permission:community.participate', 'idempotent']);
Route::get('posts/{id}/comments', [CommunityController::class, 'comments'])->whereNumber('id')->middleware('permission:community.participate,community.groups.manage');
Route::post('posts/{id}/comments', [CommunityController::class, 'comment'])->whereNumber('id')->middleware(['permission:community.participate', 'idempotent']);
Route::post('posts/{id}/reactions', [CommunityController::class, 'react'])->whereNumber('id')->middleware('permission:community.participate');
Route::post('moderation-reports', [ModerationController::class, 'store'])->middleware('permission:moderation.report');
Route::get('moderation-reports', [ModerationController::class, 'index'])->middleware('permission:moderation.review');
Route::get('moderation-reports/{id}', [ModerationController::class, 'show'])->whereNumber('id')->middleware('permission:moderation.review');
Route::post('moderation-reports/{id}/decision', [ModerationController::class, 'decide'])->whereNumber('id')->middleware('permission:moderation.decide');

// F-MSG-01 à F-MSG-03
Route::get('conversations', [MessagingController::class, 'index'])->middleware('permission:messaging.use');
Route::post('conversations', [MessagingController::class, 'store'])->middleware('permission:messaging.use');
Route::get('conversations/{id}/messages', [MessagingController::class, 'messages'])->whereNumber('id')->middleware('permission:messaging.use');
Route::post('conversations/{id}/messages', [MessagingController::class, 'send'])->whereNumber('id')->middleware('permission:messaging.use');
Route::delete('conversations/{id}/membership', [MessagingController::class, 'leave'])->whereNumber('id')->middleware('permission:messaging.use');
Route::post('contact-blocks', [MessagingController::class, 'block'])->middleware('permission:messaging.use');

// F-ANN-01 / F-ANN-02
Route::post('announcements', [AnnouncementController::class, 'store'])->middleware(['permission:announcements.publish', 'idempotent']);
Route::post('announcements/{id}/withdraw', [AnnouncementController::class, 'withdraw'])->whereNumber('id')->middleware('permission:announcements.publish');
Route::get('me/announcements', [AnnouncementController::class, 'mine']);
Route::get('events', [AnnouncementController::class, 'events']);
Route::post('events', [AnnouncementController::class, 'storeEvent'])->middleware(['permission:events.manage', 'idempotent']);
Route::post('events/{id}/cancel', [AnnouncementController::class, 'cancelEvent'])->whereNumber('id')->middleware('permission:events.manage');
Route::post('events/{id}/registrations', [AnnouncementController::class, 'register'])->whereNumber('id')->middleware('permission:community.participate');
Route::delete('events/{id}/registrations', [AnnouncementController::class, 'unregister'])->whereNumber('id')->middleware('permission:community.participate');
