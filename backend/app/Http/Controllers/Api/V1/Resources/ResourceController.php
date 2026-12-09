<?php

namespace App\Http\Controllers\Api\V1\Resources;

use App\Domain\Access\LocalScope;
use App\Domain\Audit\Audit;
use App\Domain\Files\FileStore;
use App\Domain\Notifications\Outbox;
use App\Domain\Notifications\Recipients;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\CourseAssignment;
use App\Models\Enrollment;
use App\Models\ResourceSubmission;
use App\Models\StoredFile;
use App\Models\TeachingResource;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use App\Support\Api\Revision;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * F-RES-01 à F-RES-03 : supports et devoirs de l'enseignant affecté, cours de l'étudiant éligible,
 * remises horodatées par le serveur (rejouables sans doublon, T-RES-03).
 */
class ResourceController extends ApiController
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'assignment_id' => ['required', 'integer'],
            'title' => ['required', 'string', 'max:191'],
            'description' => ['required', 'string', 'max:20000'],
            'kind' => ['required', 'in:material,homework'],
            'file_id' => ['nullable', 'integer', 'required_without:external_url'],
            'external_url' => ['nullable', 'url:https', 'max:500'],
            'due_at' => ['nullable', 'date', 'after:now', 'required_if:kind,homework'],
        ]);
        $resource = DB::transaction(function () use ($data, $request) {
            $assignment = LocalScope::assignedTeacherAssignment($this->context(), (int) $data['assignment_id'])
                ?? throw ApiException::notFound(); // T-ORG-03 : enseignant non affecté
            if (isset($data['file_id'])) {
                $this->ownCleanFile((int) $data['file_id'], $request->user()->id, 'file_id');
            }
            $resource = TeachingResource::query()->create([
                'institution_id' => $this->institutionId(), 'assignment_id' => $assignment->id, 'author_id' => $this->membershipId(),
                'title' => $data['title'], 'description' => $data['description'], 'kind' => $data['kind'],
                'file_id' => $data['file_id'] ?? null, 'external_url' => $data['external_url'] ?? null, 'status' => 'published',
                'revision' => 1, 'due_at' => isset($data['due_at']) ? CarbonImmutable::parse($data['due_at'])->utc() : null,
            ]);
            Audit::record('resource.published', 'teaching_resource', $resource->id, [], institutionId: $resource->institution_id);
            Outbox::emit('resource.published', "resource.{$resource->id}.r1", Recipients::classStudents($resource->institution_id, $assignment->class_id),
                'teaching_resource', $resource->id, $resource->institution_id);

            return $resource;
        });

        return $this->created(['resource_id' => $resource->id, 'status' => $resource->status]);
    }

    /** Retrait d'une ressource : elle disparaît pour les étudiants (indisponibilité affichée). */
    public function withdraw(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate(['revision' => ['required', 'integer'], 'reason' => ['required', 'string', 'max:2000']]);
        $resource = DB::transaction(function () use ($data, $id) {
            /** @var TeachingResource $resource */
            $resource = $this->local(TeachingResource::class, $id, lock: true);
            if (LocalScope::assignedTeacherAssignment($this->context(), $resource->assignment_id) === null) {
                throw ApiException::notFound();
            }
            Revision::check($resource, $data['revision']);
            $resource->status = 'withdrawn';
            Revision::bump($resource);
            $resource->save();
            Audit::record('resource.withdrawn', 'teaching_resource', $resource->id, [], $data['reason'], $resource->institution_id);

            return $resource;
        });

        return new JsonResponse(['status' => $resource->status, 'revision' => $resource->revision]);
    }

    /** F-RES-02 : matières de l'inscription de l'étudiant. */
    public function myCourses(Request $request): JsonResponse
    {
        $request->validate(['semester_id' => ['nullable', 'integer']]);
        $assignments = LocalScope::studentAssignments($this->context(), $request->query('semester_id') ? (int) $request->query('semester_id') : null);
        $details = DB::table('course_assignments as ca')
            ->join('curriculum_subjects as cs', 'cs.id', '=', 'ca.curriculum_subject_id')
            ->join('subjects as s', 's.id', '=', 'cs.subject_id')
            ->join('teachers as t', 't.id', '=', 'ca.teacher_id')
            ->join('institution_users as iu', 'iu.id', '=', 't.membership_id')
            ->join('users as u', 'u.id', '=', 'iu.user_id')
            ->whereIn('ca.id', $assignments->pluck('id'))
            ->get(['ca.id', 'ca.semester_id', 'ca.class_id', 's.code', 's.name', 'cs.credits', 'cs.coefficient', 'u.first_name', 'u.last_name']);

        return new JsonResponse(['courses' => $details->map(fn ($c) => [
            'id' => (int) $c->id, 'semester_id' => (int) $c->semester_id, 'class_id' => (int) $c->class_id,
            'subject' => ['code' => $c->code, 'name' => $c->name], 'credits' => (float) $c->credits, 'coefficient' => (float) $c->coefficient,
            'teacher' => ['first_name' => $c->first_name, 'last_name' => $c->last_name],
        ])->values()->all()]);
    }

    /** F-RES-02 : ressources d'un cours (affectation) — enseignant affecté ou étudiant éligible (publiées). */
    public function courseResources(Request $request, int $institution, string $id): JsonResponse
    {
        $assignment = $this->readableAssignment($id);
        $isTeacher = LocalScope::assignedTeacherAssignment($this->context(), $assignment->id) !== null;
        $query = $this->localQuery(TeachingResource::class)->where('assignment_id', $assignment->id)
            ->when(! $isTeacher, fn ($q) => $q->where('status', 'published'))
            ->orderByDesc('id');

        return new JsonResponse(Paginator::cursor($query, $request, fn (TeachingResource $r) => [
            'id' => $r->id, 'title' => $r->title, 'description' => $r->description, 'kind' => $r->kind,
            'file_id' => $r->file_id, 'external_url' => $r->external_url, 'status' => $r->status, 'due_at' => $r->due_at,
            'revision' => $r->revision, 'created_at' => $r->created_at,
        ], 'resources'));
    }

    /** F-RES-03 : remise d'un devoir par l'étudiant inscrit, avant l'échéance, idempotente. */
    public function submit(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate(['file_id' => ['required', 'integer'], 'client_key' => ['required', 'string', 'max:64']]);
        [$submission, $created] = DB::transaction(function () use ($data, $id, $request) {
            /** @var TeachingResource $resource */
            $resource = $this->local(TeachingResource::class, $id);
            $assignment = CourseAssignment::query()->find($resource->assignment_id);
            $enrollment = LocalScope::enrollmentForAssignment($this->context(), $assignment);
            if ($enrollment === null || $resource->status !== 'published' || $resource->kind !== 'homework') {
                throw ApiException::notFound();
            }
            $existing = ResourceSubmission::query()->where('institution_id', $resource->institution_id)->where('resource_id', $resource->id)
                ->where('enrollment_id', $enrollment->id)->lockForUpdate()->first();
            if ($existing !== null && (int) $existing->file_id === (int) $data['file_id']) {
                return [$existing, false]; // doublon réseau : une seule soumission
            }
            if ($resource->due_at !== null && now() > $resource->due_at) {
                throw ApiException::rule('DEADLINE_PASSED', 'L\'échéance du devoir est dépassée.');
            }
            $this->ownCleanFile((int) $data['file_id'], $request->user()->id, 'file_id');
            if ($existing !== null) {
                $existing->update(['file_id' => $data['file_id'], 'submitted_at' => now()]);

                return [$existing, false];
            }

            return [ResourceSubmission::query()->create([
                'institution_id' => $resource->institution_id, 'resource_id' => $resource->id, 'enrollment_id' => $enrollment->id,
                'file_id' => $data['file_id'], 'submitted_at' => now(),
            ]), true];
        });

        return new JsonResponse(['submission_id' => $submission->id, 'submitted_at' => $submission->submitted_at], $created ? 201 : 200);
    }

    /** F-RES-03 : remises — toutes pour l'enseignant affecté, la sienne pour l'étudiant. */
    public function submissions(Request $request, int $institution, string $id): JsonResponse
    {
        /** @var TeachingResource $resource */
        $resource = $this->local(TeachingResource::class, $id);
        $ctx = $this->context();
        $query = $this->localQuery(ResourceSubmission::class)->where('resource_id', $resource->id)->orderBy('id');
        if (LocalScope::assignedTeacherAssignment($ctx, $resource->assignment_id) === null) {
            $student = LocalScope::student($ctx) ?? throw ApiException::notFound();
            $query->whereIn('enrollment_id', Enrollment::query()->where('institution_id', $resource->institution_id)->where('student_id', $student->id)->select('id'));
        }

        return new JsonResponse(Paginator::cursor($query, $request, fn (ResourceSubmission $s) => [
            'id' => $s->id, 'enrollment_id' => $s->enrollment_id, 'file_id' => $s->file_id, 'submitted_at' => $s->submitted_at,
            'late' => $resource->due_at !== null && $s->submitted_at > $resource->due_at, 'feedback' => $s->feedback,
        ]));
    }

    /** Appréciation de l'enseignant sur une remise (F-RES-03 étape 4). */
    public function feedback(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate(['feedback' => ['required', 'string', 'max:10000']]);
        /** @var ResourceSubmission $submission */
        $submission = $this->local(ResourceSubmission::class, $id);
        $assignmentId = TeachingResource::query()->whereKey($submission->resource_id)->value('assignment_id');
        if (LocalScope::assignedTeacherAssignment($this->context(), (int) $assignmentId) === null) {
            throw ApiException::notFound();
        }
        $submission->update(['feedback' => $data['feedback']]);

        return new JsonResponse(['id' => $submission->id, 'feedback' => $submission->feedback]);
    }

    private function readableAssignment(string $id): CourseAssignment
    {
        $ctx = $this->context();
        $assignment = ctype_digit($id) ? $this->localQuery(CourseAssignment::class)->whereKey((int) $id)->first() : null;
        if ($assignment === null || (LocalScope::assignedTeacherAssignment($ctx, $assignment->id) === null
            && LocalScope::enrollmentForAssignment($ctx, $assignment) === null)) {
            throw ApiException::notFound(); // T-RES-02
        }

        return $assignment;
    }

    private function ownCleanFile(int $fileId, int $userId, string $field): void
    {
        $ok = StoredFile::query()->whereKey($fileId)->where('institution_id', $this->institutionId())
            ->where('owner_user_id', $userId)->where('scan_status', FileStore::CLEAN)->exists();
        if (! $ok) {
            throw ApiException::rule('FILE_NOT_FOUND', 'Fichier introuvable ou non analysé.', [$field => ['Fichier invalide.']]);
        }
    }
}
