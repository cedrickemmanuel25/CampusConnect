<?php

namespace App\Http\Controllers\Api\V1\Path;

use App\Domain\Audit\Audit;
use App\Domain\Files\FileStore;
use App\Domain\Access\LocalScope;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\AcademicYear;
use App\Models\Admission;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Student;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use App\Support\Api\Revision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * F-PAR-01 — Admission institutionnelle (§10.7, RG-19, RG-20). CAMPUS CONNECT enregistre une
 * décision prise ailleurs : aucun concours en ligne ni admission automatique. Une même
 * référence source ne crée qu'une admission (T-PAR-01) ; un candidat non admis n'a aucun accès
 * académique (dossier « pending », non inscriptible).
 */
class AdmissionController extends ApiController
{
    private const STATUSES = ['recorded', 'approved', 'refused', 'cancelled'];

    public function index(Request $request): JsonResponse
    {
        $request->validate(['year_id' => ['nullable', 'integer'], 'status' => ['nullable', Rule::in(self::STATUSES)]]);
        $query = $this->localQuery(Admission::class)
            ->when($request->query('year_id'), fn ($q, $y) => $q->where('year_id', $y))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s));

        return new JsonResponse(Paginator::cursor($query, $request, fn (Admission $a) => $this->present($a)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['nullable', 'integer'],
            'identity' => ['required_without:student_id', 'array:matricule,first_name,last_name'],
            'identity.matricule' => ['required_with:identity', 'string', 'max:64'],
            'identity.first_name' => ['required_with:identity', 'string', 'max:100'],
            'identity.last_name' => ['required_with:identity', 'string', 'max:100'],
            'source_ref' => ['required', 'string', 'max:100'],
            'program_id' => ['required', 'integer'],
            'year_id' => ['required', 'integer'],
            'decision_date' => ['required', 'date'],
            'evidence_file_id' => ['nullable', 'integer'],
        ]);
        FileStore::assertOwned($data['evidence_file_id'] ?? null, $request->user()->id, $this->institutionId(), 'evidence_file_id');

        [$admission, $created, $matched] = DB::transaction(function () use ($data) {
            $i = $this->institutionId();
            $program = $this->localQuery(Program::class)->whereKey($data['program_id'])->where('status', 'active')->first()
                ?? throw ApiException::rule('INVALID_REFERENCE', 'Formation inconnue ou fermée.', ['program_id' => ['Valeur inconnue.']]);
            $year = $this->localQuery(AcademicYear::class)->whereKey($data['year_id'])->where('status', 'active')->first()
                ?? throw ApiException::rule('INVALID_REFERENCE', 'Année inconnue ou fermée.', ['year_id' => ['Valeur inconnue.']]);

            // Rapprochement : un dossier existant n'est jamais écrasé.
            $matched = false;
            if (! empty($data['student_id'])) {
                $student = $this->local(Student::class, $data['student_id'], true);
            } else {
                $student = $this->localQuery(Student::class)->where('matricule', $data['identity']['matricule'])->lockForUpdate()->first();
                $matched = $student !== null;
                $student ??= Student::query()->create(['institution_id' => $i, 'status' => 'pending', 'source_ref' => $data['source_ref']]
                    + $data['identity']);
            }

            $existing = $this->localQuery(Admission::class)->where('source_ref', $data['source_ref'])->lockForUpdate()->first();
            if ($existing !== null) {
                // T-PAR-01 : même référence → même admission ; référence réutilisée pour autre chose → conflit.
                if ($existing->student_id !== $student->id || $existing->program_id !== $program->id || $existing->year_id !== $year->id) {
                    throw ApiException::conflict('ADMISSION_CONFLICT', 'Cette référence source correspond déjà à une autre admission.', ['source_ref' => ['Référence déjà utilisée.']]);
                }

                return [$existing, false, true];
            }
            $admission = Admission::query()->create([
                'institution_id' => $i, 'student_id' => $student->id, 'program_id' => $program->id, 'year_id' => $year->id,
                'source_ref' => $data['source_ref'], 'decision_date' => $data['decision_date'],
                'evidence_file_id' => $data['evidence_file_id'] ?? null, 'status' => 'recorded', 'revision' => 1,
            ]);
            Audit::record('admission.recorded', 'admission', $admission->id, ['student_id' => $student->id, 'matched_existing' => $matched], institutionId: $i);

            return [$admission, true, $matched];
        });

        return new JsonResponse(['admission_id' => $admission->id, 'student_id' => $admission->student_id, 'status' => $admission->status,
            'revision' => $admission->revision, 'matched_existing_record' => $matched], $created ? 201 : 200);
    }

    /** enregistrée → approuvée / refusée ; approuvée → annulée (motif obligatoire). */
    public function decide(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'refuse', 'cancel'])],
            'reason' => ['required', 'string', 'max:1000'],
            'revision' => ['required', 'integer'],
        ]);

        $admission = DB::transaction(function () use ($data, $id) {
            $admission = $this->local(Admission::class, $id, true);
            Revision::check($admission, $data['revision']);
            $allowed = ['recorded' => ['approve', 'refuse'], 'approved' => ['cancel']][$admission->status] ?? [];
            if (! in_array($data['decision'], $allowed, true)) {
                throw ApiException::conflict('INVALID_TRANSITION', 'Décision impossible dans l\'état actuel.', ['decision' => ["État : {$admission->status}."]]);
            }
            $student = Student::query()->whereKey($admission->student_id)->lockForUpdate()->first();
            if ($data['decision'] === 'cancel') {
                $active = Enrollment::query()->where('enrollments.institution_id', $admission->institution_id)->where('student_id', $student->id)
                    ->where('enrollments.status', LocalScope::ENROLLMENT_ACTIVE)
                    ->join('classes', 'classes.id', '=', 'enrollments.class_id')->where('classes.year_id', $admission->year_id)->exists();
                if ($active) {
                    throw ApiException::conflict('ENROLLMENT_ACTIVE', 'Clôturez d\'abord l\'inscription de l\'année par une transition.');
                }
            }
            if ($data['decision'] === 'approve' && $student->status === 'pending') {
                $student->status = 'active';
                $student->save();
            }
            $admission->status = ['approve' => 'approved', 'refuse' => 'refused', 'cancel' => 'cancelled'][$data['decision']];
            $admission->decided_by = $this->membershipId();
            Revision::bump($admission);
            $admission->save();
            Audit::record('admission.'.$admission->status, 'admission', $admission->id, [], $data['reason'], $admission->institution_id);

            return $admission;
        });

        return new JsonResponse(['admission_id' => $admission->id, 'status' => $admission->status, 'revision' => $admission->revision]);
    }

    private function present(Admission $a): array
    {
        return ['id' => $a->id, 'student_id' => $a->student_id, 'program_id' => $a->program_id, 'year_id' => $a->year_id,
            'source_ref' => $a->source_ref, 'decision_date' => $a->decision_date?->toDateString(), 'status' => $a->status,
            'has_evidence' => $a->evidence_file_id !== null, 'revision' => $a->revision];
    }
}
