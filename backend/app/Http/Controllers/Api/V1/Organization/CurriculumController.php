<?php

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Audit\Audit;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\AcademicLevel;
use App\Models\Curriculum;
use App\Models\CurriculumSubject;
use App\Models\Program;
use App\Models\Subject;
use App\Models\TeachingUnit;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * F-ORG-02 : version de programme (filière × niveau × révision) composée d'unités et de matières
 * avec crédits et coefficients. Brouillon puis publication séparée ; une version publiée n'est
 * plus modifiée (T-ORG-02 : deux cohortes gardent des versions différentes).
 */
class CurriculumController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = $this->localQuery(Curriculum::class)
            ->when($request->query('program_id'), fn ($q, $p) => $q->where('program_id', (int) $p))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderBy('id');

        return new JsonResponse(Paginator::cursor($query, $request, fn (Curriculum $c) => [
            'id' => $c->id, 'program_id' => $c->program_id, 'level_id' => $c->level_id, 'revision' => $c->revision, 'status' => $c->status,
        ]));
    }

    public function show(int $institution, string $id): JsonResponse
    {
        /** @var Curriculum $curriculum */
        $curriculum = $this->local(Curriculum::class, $id);

        return new JsonResponse($this->present($curriculum));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'program_id' => ['required', 'integer'],
            'level_id' => ['required', 'integer'],
            'revision' => ['required', 'integer', 'min:1'],
            'units' => ['required', 'array', 'min:1', 'max:60'],
            'units.*.code' => ['required', 'string', 'max:32', 'distinct'],
            'units.*.name' => ['required', 'string', 'max:191'],
            'units.*.semester_number' => ['required', 'integer', 'min:1', 'max:20'],
            'units.*.subjects' => ['required', 'array', 'min:1', 'max:40'],
            'units.*.subjects.*.subject_id' => ['required', 'integer'],
            'units.*.subjects.*.credits' => ['required', 'numeric', 'min:0', 'max:999'],
            'units.*.subjects.*.coefficient' => ['required', 'numeric', 'gt:0', 'max:999'],
        ]);

        $curriculum = DB::transaction(function () use ($data) {
            $i = $this->institutionId();
            if (! $this->localQuery(Program::class)->whereKey($data['program_id'])->where('status', 'active')->exists()) {
                throw ApiException::rule('INVALID_REFERENCE', 'Filière inconnue ou archivée.', ['program_id' => ['Valeur inconnue.']]);
            }
            if (! $this->localQuery(AcademicLevel::class)->whereKey($data['level_id'])->exists()) {
                throw ApiException::rule('INVALID_REFERENCE', 'Niveau inconnu.', ['level_id' => ['Valeur inconnue.']]);
            }
            $subjectIds = collect($data['units'])->flatMap(fn ($u) => array_column($u['subjects'], 'subject_id'))->unique();
            if ($this->localQuery(Subject::class)->whereIn('id', $subjectIds)->count() !== $subjectIds->count()) {
                throw ApiException::rule('INVALID_REFERENCE', 'Matière inconnue dans cet établissement.', ['units' => ['Matière inconnue.']]);
            }
            $exists = $this->localQuery(Curriculum::class)->where('program_id', $data['program_id'])
                ->where('level_id', $data['level_id'])->where('revision', $data['revision'])->exists();
            if ($exists) {
                throw ApiException::conflict('DUPLICATE_REVISION', 'Cette révision du programme existe déjà.', ['revision' => ['Révision déjà utilisée.']]);
            }

            $curriculum = Curriculum::query()->create([
                'institution_id' => $i, 'program_id' => $data['program_id'], 'level_id' => $data['level_id'],
                'revision' => $data['revision'], 'status' => 'draft',
            ]);
            foreach ($data['units'] as $u) {
                $unit = TeachingUnit::query()->create([
                    'institution_id' => $i, 'curriculum_id' => $curriculum->id, 'code' => $u['code'],
                    'name' => $u['name'], 'semester_number' => $u['semester_number'],
                ]);
                $seen = [];
                foreach ($u['subjects'] as $s) {
                    if (isset($seen[$s['subject_id']])) {
                        throw ApiException::rule('DUPLICATE_SUBJECT', 'Une matière figure deux fois dans une unité.', ['units' => ["Doublon dans {$u['code']}."]]);
                    }
                    $seen[$s['subject_id']] = true;
                    CurriculumSubject::query()->create([
                        'institution_id' => $i, 'unit_id' => $unit->id, 'subject_id' => $s['subject_id'],
                        'credits' => $s['credits'], 'coefficient' => $s['coefficient'],
                    ]);
                }
            }
            Audit::record('curriculum.created', 'curriculum', $curriculum->id, ['revision' => $data['revision']], institutionId: $i);

            return $curriculum;
        });

        return $this->created(['id' => $curriculum->id, 'status' => $curriculum->status]);
    }

    /** Publication séparée (F-ORG-02 étape 4) : la version devient utilisable par les groupes et figée. */
    public function publish(int $institution, string $id): JsonResponse
    {
        $curriculum = DB::transaction(function () use ($id) {
            /** @var Curriculum $curriculum */
            $curriculum = $this->local(Curriculum::class, $id, lock: true);
            if ($curriculum->status !== 'draft') {
                throw ApiException::conflict('INVALID_STATE', 'Seule une version brouillon peut être publiée.');
            }
            $curriculum->status = 'published';
            $curriculum->save();
            Audit::record('curriculum.published', 'curriculum', $curriculum->id, institutionId: $this->institutionId());

            return $curriculum;
        });

        return new JsonResponse(['id' => $curriculum->id, 'status' => $curriculum->status]);
    }

    private function present(Curriculum $c): array
    {
        $units = TeachingUnit::query()->where('institution_id', $c->institution_id)->where('curriculum_id', $c->id)->orderBy('semester_number')->orderBy('code')->get();
        $subjects = CurriculumSubject::query()->where('institution_id', $c->institution_id)->whereIn('unit_id', $units->pluck('id'))
            ->join('subjects', 'subjects.id', '=', 'curriculum_subjects.subject_id')
            ->get(['curriculum_subjects.*', 'subjects.code as subject_code', 'subjects.name as subject_name'])->groupBy('unit_id');

        return [
            'id' => $c->id, 'program_id' => $c->program_id, 'level_id' => $c->level_id, 'revision' => $c->revision, 'status' => $c->status,
            'units' => $units->map(fn (TeachingUnit $u) => [
                'id' => $u->id, 'code' => $u->code, 'name' => $u->name, 'semester_number' => $u->semester_number,
                'subjects' => ($subjects[$u->id] ?? collect())->map(fn ($s) => [
                    'id' => $s->id, 'subject_id' => $s->subject_id, 'code' => $s->subject_code, 'name' => $s->subject_name,
                    'credits' => (float) $s->credits, 'coefficient' => (float) $s->coefficient,
                ])->values()->all(),
            ])->all(),
        ];
    }
}
