<?php

namespace App\Domain\Files;

use App\Domain\Access\ActiveContext;
use App\Domain\Access\LocalScope;
use App\Domain\Library\LibraryAccess;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceJustification;
use App\Models\CommunityGroup;
use App\Models\ConversationMember;
use App\Models\CourseAssignment;
use App\Models\Enrollment;
use App\Models\GroupMember;
use App\Models\LibraryItem;
use App\Models\Message;
use App\Models\Post;
use App\Models\RequestAttachment;
use App\Models\ResourceSubmission;
use App\Models\ServiceRequest;
use App\Models\StoredFile;
use App\Models\TeachingResource;
use App\Models\User;

/**
 * Droit d'accès à un fichier privé = droit sur son parent métier, recontrôlé à chaque demande
 * (RG-08, F-RES-02 : « Droit parent recontrôlé »). Le fichier doit être réellement référencé par
 * le parent indiqué ; sinon refus (404 côté contrôleur).
 */
final class FileAccess
{
    public static function allows(string $type, int $resourceId, StoredFile $file, ActiveContext $ctx, User $user): bool
    {
        $i = $ctx->institutionId;

        return match ($type) {
            'teaching_resource' => self::teachingResource($i, $resourceId, $file, $ctx),
            'resource_submission' => self::submission($i, $resourceId, $file, $ctx),
            'library_item' => ($item = LibraryItem::query()->where('institution_id', $i)->whereKey($resourceId)->where('file_id', $file->id)->first()) !== null
                && LibraryAccess::canOpen($item, $ctx),
            'post' => self::post($i, $resourceId, $file, $ctx),
            'message' => ($m = Message::query()->where('institution_id', $i)->whereKey($resourceId)->where('file_id', $file->id)->where('status', 'sent')->first()) !== null
                && ConversationMember::query()->where('institution_id', $i)->where('conversation_id', $m->conversation_id)
                    ->where('membership_id', $ctx->membershipId)->where('status', 'active')->exists(),
            'service_request' => self::serviceRequest($i, $resourceId, $file, $ctx),
            'attendance_justification' => ($j = AttendanceJustification::query()->where('institution_id', $i)->whereKey($resourceId)->where('file_id', $file->id)->first()) !== null
                && ($j->requester_id === $ctx->membershipId || $ctx->can('attendance.justification.review')),
            'attendance_correction' => AttendanceCorrection::query()->where('institution_id', $i)->whereKey($resourceId)->where('evidence_file_id', $file->id)->exists()
                && $ctx->can('attendance.approve'),
            default => false,
        };
    }

    private static function teachingResource(int $i, int $id, StoredFile $file, ActiveContext $ctx): bool
    {
        $resource = TeachingResource::query()->where('institution_id', $i)->whereKey($id)->where('file_id', $file->id)->first();
        if ($resource === null) {
            return false;
        }
        if (LocalScope::assignedTeacherAssignment($ctx, $resource->assignment_id) !== null) {
            return true;
        }
        $assignment = CourseAssignment::query()->where('institution_id', $i)->find($resource->assignment_id);

        return $resource->status === 'published' && $assignment !== null && LocalScope::enrollmentForAssignment($ctx, $assignment) !== null;
    }

    private static function submission(int $i, int $id, StoredFile $file, ActiveContext $ctx): bool
    {
        $submission = ResourceSubmission::query()->where('institution_id', $i)->whereKey($id)->where('file_id', $file->id)->first();
        if ($submission === null) {
            return false;
        }
        $student = LocalScope::student($ctx);
        if ($student !== null && Enrollment::query()->where('institution_id', $i)->whereKey($submission->enrollment_id)->where('student_id', $student->id)->exists()) {
            return true;
        }
        $assignmentId = TeachingResource::query()->where('institution_id', $i)->whereKey($submission->resource_id)->value('assignment_id');

        return $assignmentId !== null && LocalScope::assignedTeacherAssignment($ctx, $assignmentId) !== null;
    }

    private static function post(int $i, int $id, StoredFile $file, ActiveContext $ctx): bool
    {
        $post = Post::query()->where('institution_id', $i)->whereKey($id)->where('file_id', $file->id)->where('status', 'published')->first();
        if ($post === null) {
            return false;
        }
        $group = CommunityGroup::query()->where('institution_id', $i)->find($post->group_id);

        return $group !== null && $group->status === 'active' && GroupMember::query()->where('institution_id', $i)
            ->where('group_id', $group->id)->where('membership_id', $ctx->membershipId)->where('status', 'active')->exists();
    }

    private static function serviceRequest(int $i, int $id, StoredFile $file, ActiveContext $ctx): bool
    {
        $request = ServiceRequest::query()->where('institution_id', $i)->find($id);
        if ($request === null) {
            return false;
        }
        $linked = (int) $request->result_file_id === $file->id
            || RequestAttachment::query()->where('institution_id', $i)->where('request_id', $request->id)->where('file_id', $file->id)->exists();
        if (! $linked) {
            return false;
        }
        if ($request->requester_id === $ctx->membershipId) {
            // Le demandeur lit ses pièces et le document final (T-DEM-02).
            return true;
        }

        // Agent assigné uniquement : un agent non affecté ne lit pas les pièces (T-DEM-02).
        return $ctx->can('service_requests.process') && $request->assigned_to === $ctx->membershipId;
    }
}
