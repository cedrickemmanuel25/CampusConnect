<?php

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Access\LocalScope;
use App\Domain\Audit\Audit;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\ClassGroup;
use App\Models\CourseAssignment;
use App\Models\CurriculumSubject;
use App\Models\Semester;
use App\Models\Teacher;
use App\Models\TeachingUnit;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * F-ORG-03 : affecter un enseignement (groupe × matière du programme × période × enseignant).
 * Le remplacement clôt l'affectation passée et en crée une nouvelle (historique conservé).
 */
class CourseAssignmentController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = $this->localQuery(CourseAssignment::class)
            ->when($request->query('class_id'), fn ($q, $v) => $q->where('class_id', (int) $v))
            ->when($request->query('teacher_id'), fn ($q, $v) => $q->where('teacher_id', (int) $v))
            ->when($request->query('semester_id'), fn ($q, $v) => $q->where('semester_id', (int) $v))
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->orderBy('id');

        return new JsonResponse(Paginator::cursor($query, $request, fn (CourseAssignment $a) => self::present($a)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'class_id' => ['required', 'integer'],
            'curriculum_subject_id' => ['required', 'integer'],
            'teacher_id' => ['required', 'integer'],
            'semester_id' => ['required', 'integer'],
            'hours' => ['required', 'numeric', 'min:0', 'max:9999'],
        ]);

        $assignment = DB::transaction(function () use ($data) {
            $class = $this->localQuery(ClassGroup::class)->whereKey($data['class_id'])->where('status', 'active')->first()
                ?? throw ApiException::rule('INVALID_REFERENCE', 'Groupe inconnu ou archivé.', ['class_id' => ['Valeur inconnue.']]);
            $cs = $this->localQuery(CurriculumSubject::class)->whereKey($data['curriculum_subject_id'])->first()
                ?? throw ApiException::rule('INVALID_REFERENCE', 'Matière du programme inconnue.', ['curriculum_subject_id' => ['Valeur inconnue.']]);
            $curriculumId = $this->localQuery(TeachingUnit::class)->whereKey($cs->unit_id)->value('curriculum_id');
            if ((int) $curriculumId !== (int) $class->curriculum_id) {
                throw ApiException::rule('SUBJECT_NOT_IN_CURRICULUM', 'Cette matière n\'appartient pas au programme du groupe.', ['curriculum_subject_id' => ['Hors programme du groupe.']]);
            }
            $semester = $this->localQuery(Semester::class)->whereKey($data['semester_id'])->first()
                ?? throw ApiException::rule('INVALID_REFERENCE', 'Semestre inconnu.', ['semester_id' => ['Valeur inconnue.']]);
            if ((int) $semester->year_id !== (int) $class->year_id) {
                throw ApiException::rule('SEMESTER_NOT_IN_YEAR', 'Le semestre doit appartenir à l\'année du groupe.', ['semester_id' => ['Autre année.']]);
            }
            $teacher = $this->localQuery(Teacher::class)->whereKey($data['teacher_id'])->lockForUpdate()->first();
            if ($teacher === null || $teacher->status !== LocalScope::TEACHER_ACTIVE) {
                throw ApiException::rule('TEACHER_INACTIVE', 'L\'enseignant doit être actif.', ['teacher_id' => ['Enseignant inactif ou inconnu.']]);
            }
            $duplicate = $this->localQuery(CourseAssignment::class)->where('class_id', $class->id)
                ->where('curriculum_subject_id', $cs->id)->where('semester_id', $semester->id)
                ->where('status', LocalScope::ASSIGNMENT_ACTIVE)->lockForUpdate()->exists();
            if ($duplicate) {
                throw ApiException::conflict('ASSIGNMENT_EXISTS', 'Cette matière est déjà affectée pour ce groupe et cette période.');
            }

            $assignment = CourseAssignment::query()->create([
                'institution_id' => $this->institutionId(), 'class_id' => $class->id, 'curriculum_subject_id' => $cs->id,
                'teacher_id' => $teacher->id, 'semester_id' => $semester->id, 'hours' => $data['hours'],
                'status' => LocalScope::ASSIGNMENT_ACTIVE,
            ]);
            Audit::record('assignment.created', 'course_assignment', $assignment->id, ['teacher_id' => $teacher->id], institutionId: $this->institutionId());

            return $assignment;
        });

        return $this->created(['id' => $assignment->id, 'status' => $assignment->status]);
    }

    /** Clôture d'une affectation (remplacement : clôturer puis créer la nouvelle). */
    public function end(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $assignment = DB::transaction(function () use ($data, $id) {
            /** @var CourseAssignment $assignment */
            $assignment = $this->local(CourseAssignment::class, $id, lock: true);
            if ($assignment->status !== LocalScope::ASSIGNMENT_ACTIVE) {
                throw ApiException::conflict('INVALID_STATE', 'Cette affectation est déjà close.');
            }
            $assignment->status = 'ended';
            $assignment->save();
            Audit::record('assignment.ended', 'course_assignment', $assignment->id, [], $data['reason'], $this->institutionId());

            return $assignment;
        });

        return new JsonResponse(self::present($assignment));
    }

    public static function present(CourseAssignment $a): array
    {
        return [
            'id' => $a->id, 'class_id' => $a->class_id, 'curriculum_subject_id' => $a->curriculum_subject_id,
            'teacher_id' => $a->teacher_id, 'semester_id' => $a->semester_id, 'hours' => (float) $a->hours, 'status' => $a->status,
        ];
    }
}
