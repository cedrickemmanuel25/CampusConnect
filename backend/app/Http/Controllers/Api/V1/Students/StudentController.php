<?php

namespace App\Http\Controllers\Api\V1\Students;

use App\Domain\Access\LocalScope;
use App\Domain\Audit\Audit;
use App\Domain\Students\Enrollments;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\AcademicYear;
use App\Models\ClassGroup;
use App\Models\Enrollment;
use App\Models\Student;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use App\Support\Api\Revision;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * F-ETU-01 à F-ETU-03 : dossiers étudiants et inscriptions annuelles (RG-02).
 * Matricule unique dans l'institution ; le dossier est distinct du compte et peut le précéder ;
 * une inscription terminée conserve l'historique. Dossier : actif → ancien étudiant / sorti ;
 * réactivation motivée (§10.7).
 */
class StudentController extends ApiController
{
    public const STUDENT_STATUSES = ['active', 'alumni', 'withdrawn'];

    public function index(Request $request): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100'], 'class_id' => ['nullable', 'integer']]);
        $query = $this->localQuery(Student::class)
            ->when($request->query('q'), function ($q, $term) {
                $like = '%'.addcslashes($term, '%_').'%';
                $q->where(fn ($w) => $w->where('matricule', $term)->orWhere('last_name', 'like', $like)->orWhere('first_name', 'like', $like));
            })
            ->when($request->query('class_id'), fn ($q, $c) => $q->whereIn('id', Enrollment::query()
                ->where('institution_id', $this->institutionId())->where('class_id', (int) $c)->select('student_id')))
            ->orderBy('id');

        return new JsonResponse(Paginator::cursor($query, $request, fn (Student $s) => $this->summary($s)));
    }

    /** Dossier : scolarité habilitée ou propriétaire (T-ETU-02 : aucun accès au dossier d'un tiers). */
    public function show(int $institution, string $id): JsonResponse
    {
        /** @var Student $student */
        $student = $this->local(Student::class, $id);
        $ctx = $this->context();
        $isOwner = $ctx->membershipId !== null && $student->membership_id === $ctx->membershipId;
        if (! $isOwner && ! $ctx->can('student.read') && ! $ctx->can('student.manage')) {
            throw ApiException::notFound();
        }

        return new JsonResponse($this->summary($student) + [
            'enrollments' => Enrollment::query()->where('institution_id', $student->institution_id)->where('student_id', $student->id)
                ->orderBy('starts_on')->get()->map(fn (Enrollment $e) => self::enrollment($e))->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $i = $this->institutionId();
        $data = $request->validate([
            'matricule' => ['required', 'string', 'max:64', Rule::unique('students')->where('institution_id', $i)],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'source_ref' => ['nullable', 'string', 'max:100', Rule::unique('students')->where('institution_id', $i)],
        ]);
        try {
            $student = DB::transaction(function () use ($data, $i) {
                $student = Student::query()->create(['institution_id' => $i, 'status' => 'active'] + $data);
                Audit::record('student.created', 'student', $student->id, ['matricule' => $student->matricule], institutionId: $i);

                return $student;
            });
        } catch (UniqueConstraintViolationException) {
            throw ApiException::conflict('DUPLICATE_STUDENT', 'Ce matricule ou cet identifiant source existe déjà.');
        }

        return $this->created(['student_id' => $student->id, 'status' => $student->status]);
    }

    /** F-ETU-03 : statut motivé (clôture → accès actifs fermés, historique conservé) et corrections validées. */
    public function update(Request $request, int $institution, string $id): JsonResponse
    {
        $i = $this->institutionId();
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(self::STUDENT_STATUSES)],
            'matricule' => ['sometimes', 'string', 'max:64', Rule::unique('students')->where('institution_id', $i)->ignore((int) $id)],
            'first_name' => ['sometimes', 'string', 'max:100'],
            'last_name' => ['sometimes', 'string', 'max:100'],
            'reason' => ['required', 'string', 'max:2000'],
            'revision' => ['required', 'integer'],
        ]);

        $student = DB::transaction(function () use ($data, $id, $i) {
            /** @var Student $student */
            $student = $this->local(Student::class, $id, lock: true);
            Revision::checkStamp($student, $data['revision']);
            $from = $student->status;
            $student->fill(collect($data)->only(['status', 'matricule', 'first_name', 'last_name'])->all());
            if ($from === 'active' && $student->status !== 'active') {
                // Clôture : les inscriptions actives se terminent ; les résultats restent consultables.
                Enrollment::query()->where('institution_id', $i)->where('student_id', $student->id)
                    ->where('status', LocalScope::ENROLLMENT_ACTIVE)
                    ->update(['status' => 'closed', 'ends_on' => now()->toDateString(), 'updated_at' => now()]);
            }
            $student->save();
            Audit::record('student.updated', 'student', $student->id, ['from' => $from, 'to' => $student->status, 'fields' => array_keys($data)], $data['reason'], $i);

            return $student;
        });

        return new JsonResponse($this->summary($student));
    }

    /** F-ETU-02 : inscription annuelle dans un groupe ouvert. */
    public function enroll(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'class_id' => ['required', 'integer'],
            'start_date' => ['required', 'date'],
        ]);

        $enrollment = DB::transaction(function () use ($data) {
            $i = $this->institutionId();
            $student = $this->localQuery(Student::class)->whereKey($data['student_id'])->lockForUpdate()->first()
                ?? throw ApiException::rule('INVALID_REFERENCE', 'Dossier inconnu.', ['student_id' => ['Valeur inconnue.']]);
            $class = $this->localQuery(ClassGroup::class)->whereKey($data['class_id'])->lockForUpdate()->first()
                ?? throw ApiException::rule('INVALID_REFERENCE', 'Groupe inconnu.', ['class_id' => ['Valeur inconnue.']]);
            $enrollment = Enrollments::open($student, $class, $data['start_date']);
            Audit::record('enrollment.created', 'enrollment', $enrollment->id, ['student_id' => $student->id, 'class_id' => $class->id], institutionId: $i);

            return $enrollment;
        });

        return $this->created(['enrollment_id' => $enrollment->id, 'status' => $enrollment->status]);
    }

    private function summary(Student $s): array
    {
        return [
            'id' => $s->id, 'matricule' => $s->matricule, 'first_name' => $s->first_name, 'last_name' => $s->last_name,
            'source_ref' => $s->source_ref, 'status' => $s->status, 'has_account' => $s->membership_id !== null,
            'revision' => Revision::stamp($s),
        ];
    }

    public static function enrollment(Enrollment $e): array
    {
        return [
            'id' => $e->id, 'class_id' => $e->class_id, 'starts_on' => $e->starts_on?->toDateString(),
            'ends_on' => $e->ends_on?->toDateString(), 'status' => $e->status,
        ];
    }
}
