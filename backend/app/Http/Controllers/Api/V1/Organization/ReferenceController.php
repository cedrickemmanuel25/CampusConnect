<?php

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Audit\Audit;
use App\Domain\Status;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\AcademicLevel;
use App\Models\AcademicYear;
use App\Models\BaseModel;
use App\Models\ClassGroup;
use App\Models\Classroom;
use App\Models\Curriculum;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Faculty;
use App\Models\Program;
use App\Models\Semester;
use App\Models\Subject;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * F-ORG-01 / F-ORG-02 : référentiels locaux (facultés, départements, filières, niveaux, années,
 * semestres, matières, groupes annuels, salles). RG-04 : tout appartient à la même institution,
 * codes uniques localement, aucune suppression — archivage d'une référence utilisée. Les CRUD des
 * référentiels sont des compléments prévus par le §11.8 ; POST /programs figure au catalogue.
 */
class ReferenceController extends ApiController
{
    /** @var array<string, class-string<BaseModel>> */
    private const MODELS = [
        'faculties' => Faculty::class,
        'departments' => Department::class,
        'programs' => Program::class,
        'academic-levels' => AcademicLevel::class,
        'academic-years' => AcademicYear::class,
        'semesters' => Semester::class,
        'subjects' => Subject::class,
        'classes' => ClassGroup::class,
        'classrooms' => Classroom::class,
    ];

    /** Référentiels possédant une colonne status (actif / archivé). */
    private const WITH_STATUS = ['faculties', 'departments', 'programs', 'academic-years', 'classes', 'classrooms'];

    public function index(Request $request, int $institution, string $resource): JsonResponse
    {
        $model = $this->model($resource);
        $query = $this->localQuery($model)
            ->when(in_array($resource, self::WITH_STATUS, true) && $request->query('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($resource === 'semesters' && $request->query('year_id'), fn ($q) => $q->where('year_id', (int) $request->query('year_id')))
            ->when($resource === 'classes' && $request->query('year_id'), fn ($q) => $q->where('year_id', (int) $request->query('year_id')))
            ->orderBy('id');

        return new JsonResponse(Paginator::cursor($query, $request, fn (BaseModel $m) => $this->present($m)));
    }

    public function store(Request $request, int $institution, string $resource): JsonResponse
    {
        $model = $this->model($resource);
        $data = $request->validate($this->rules($resource, null));

        $record = DB::transaction(function () use ($resource, $model, $data) {
            $this->checkRelations($resource, $data, null);
            $attributes = ['institution_id' => $this->institutionId()] + $data;
            if (in_array($resource, self::WITH_STATUS, true)) {
                $attributes['status'] = Status::REF_ACTIVE;
            }
            $record = $model::query()->create($attributes);
            Audit::record("reference.{$resource}.created", $record->getTable(), $record->id, ['code' => $data['code'] ?? null], institutionId: $this->institutionId());

            return $record;
        });

        return $this->created(['id' => $record->id, 'status' => $record->getAttribute('status') ?? 'active'] + $this->present($record));
    }

    public function update(Request $request, int $institution, string $resource, string $id): JsonResponse
    {
        $model = $this->model($resource);
        $rules = $this->rules($resource, (int) $id);
        $data = $request->validate(array_map(fn ($r) => array_merge(['sometimes'], array_diff($r, ['required'])), $rules)
            + (in_array($resource, self::WITH_STATUS, true) ? ['status' => ['sometimes', 'in:active,archived']] : []));

        $record = DB::transaction(function () use ($resource, $model, $data, $id) {
            $record = $this->local($model, $id, lock: true);
            // Une référence utilisée ne change pas de rattachement (RG-04 : historique protégé).
            foreach (['department_id', 'faculty_id', 'year_id', 'curriculum_id'] as $parent) {
                if (array_key_exists($parent, $data) && (int) $data[$parent] !== (int) $record->getAttribute($parent) && $this->isUsed($resource, $record)) {
                    throw ApiException::conflict('REFERENCE_IN_USE', 'Cette référence est utilisée : son rattachement ne peut plus changer.');
                }
            }
            $this->checkRelations($resource, $data + array_intersect_key($record->attributesToArray(), array_flip(['year_id', 'starts_on', 'ends_on'])), $record);
            $record->fill($data)->save();
            Audit::record("reference.{$resource}.updated", $record->getTable(), $record->id, ['fields' => array_keys($data)], institutionId: $this->institutionId());

            return $record;
        });

        return new JsonResponse($this->present($record));
    }

    /** @return class-string<BaseModel> */
    private function model(string $resource): string
    {
        return self::MODELS[$resource] ?? throw ApiException::notFound();
    }

    private function rules(string $resource, ?int $ignoreId): array
    {
        $i = $this->institutionId();
        $unique = fn (string $table, array $scope = []) => Rule::unique($table, 'code')
            ->where(fn ($q) => $q->where('institution_id', $i)->where($scope))->ignore($ignoreId);
        $code = fn (string $table, array $scope = []) => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9._-]+$/', $unique($table, $scope)];

        return match ($resource) {
            'faculties' => ['code' => $code('faculties'), 'name' => ['required', 'string', 'max:191']],
            'departments' => ['faculty_id' => ['nullable', 'integer'], 'code' => $code('departments'), 'name' => ['required', 'string', 'max:191']],
            'programs' => ['department_id' => ['required', 'integer'], 'code' => $code('programs'), 'name' => ['required', 'string', 'max:191'], 'diploma' => ['required', 'string', 'max:100']],
            'academic-levels' => ['code' => $code('academic_levels'), 'name' => ['required', 'string', 'max:100']],
            'academic-years' => ['code' => $code('academic_years'), 'starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date', 'after:starts_on']],
            'semesters' => ['year_id' => ['required', 'integer'], 'code' => ['required', 'string', 'max:32'], 'starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date', 'after:starts_on']],
            'subjects' => ['code' => $code('subjects'), 'name' => ['required', 'string', 'max:191']],
            'classes' => ['year_id' => ['required', 'integer'], 'curriculum_id' => ['required', 'integer'], 'code' => ['required', 'string', 'max:32'], 'capacity' => ['nullable', 'integer', 'min:1', 'max:100000']],
            'classrooms' => ['code' => $code('classrooms'), 'capacity' => ['required', 'integer', 'min:1', 'max:100000']],
        };
    }

    /** Appartenance locale des parents et cohérences de dates (T-ORG-01, F-ORG-02). */
    private function checkRelations(string $resource, array $data, ?BaseModel $record): void
    {
        $exists = fn (string $model, $id) => $id === null || $this->localQuery($model)->whereKey($id)->exists();
        $fail = fn (string $field) => throw ApiException::rule('INVALID_REFERENCE', 'Référence inconnue dans cet établissement.', [$field => ['Valeur inconnue.']]);

        if ($resource === 'departments' && ! $exists(Faculty::class, $data['faculty_id'] ?? null)) {
            $fail('faculty_id');
        }
        if ($resource === 'programs' && isset($data['department_id']) && ! $exists(Department::class, $data['department_id'])) {
            $fail('department_id');
        }
        if ($resource === 'semesters' && isset($data['year_id'])) {
            $year = $this->localQuery(AcademicYear::class)->whereKey($data['year_id'])->first() ?? $fail('year_id');
            $start = $data['starts_on'] ?? null;
            $end = $data['ends_on'] ?? null;
            if ($start !== null && $end !== null) {
                if ($start < $year->starts_on->toDateString() || $end > $year->ends_on->toDateString()) {
                    throw ApiException::rule('DATES_OUTSIDE_YEAR', 'Le semestre doit être compris dans l\'année.', ['starts_on' => ['Hors de l\'année académique.']]);
                }
                $overlap = $this->localQuery(Semester::class)->where('year_id', $year->id)
                    ->when($record, fn ($q) => $q->whereKeyNot($record->id))
                    ->where('starts_on', '<=', $end)->where('ends_on', '>=', $start)->exists();
                if ($overlap) {
                    throw ApiException::rule('PERIOD_OVERLAP', 'Les périodes d\'une année ne se chevauchent pas.', ['starts_on' => ['Chevauche un autre semestre.']]);
                }
            }
            $duplicate = $this->localQuery(Semester::class)->where('year_id', $year->id)->where('code', $data['code'] ?? $record?->code)
                ->when($record, fn ($q) => $q->whereKeyNot($record->id))->exists();
            if ($duplicate) {
                throw ApiException::rule('DUPLICATE_CODE', 'Code déjà utilisé pour cette année.', ['code' => ['Code déjà utilisé.']]);
            }
        }
        if ($resource === 'classes') {
            if (isset($data['year_id']) && ! $exists(AcademicYear::class, $data['year_id'])) {
                $fail('year_id');
            }
            if (isset($data['curriculum_id'])) {
                $status = $this->localQuery(Curriculum::class)->whereKey($data['curriculum_id'])->value('status') ?? $fail('curriculum_id');
                if ($status !== 'published') {
                    // « Un groupe annuel utilise une version du programme » publiée (F-ORG-02 étape 4).
                    throw ApiException::rule('CURRICULUM_NOT_PUBLISHED', 'La version de programme doit être publiée.', ['curriculum_id' => ['Version non publiée.']]);
                }
            }
            $duplicate = $this->localQuery(ClassGroup::class)->where('year_id', $data['year_id'] ?? $record?->year_id)
                ->where('code', $data['code'] ?? $record?->code)->when($record, fn ($q) => $q->whereKeyNot($record->id))->exists();
            if ($duplicate) {
                throw ApiException::rule('DUPLICATE_CODE', 'Code de groupe déjà utilisé pour cette année.', ['code' => ['Code déjà utilisé.']]);
            }
        }
    }

    private function isUsed(string $resource, BaseModel $record): bool
    {
        return match ($resource) {
            'classes' => Enrollment::query()->where('institution_id', $record->institution_id)->where('class_id', $record->id)->exists(),
            'programs' => Curriculum::query()->where('institution_id', $record->institution_id)->where('program_id', $record->id)->exists(),
            'departments' => Program::query()->where('institution_id', $record->institution_id)->where('department_id', $record->id)->exists(),
            'academic-years' => Semester::query()->where('institution_id', $record->institution_id)->where('year_id', $record->id)->exists(),
            default => true,
        };
    }

    private function present(BaseModel $m): array
    {
        return collect($m->attributesToArray())->except(['institution_id', 'created_at', 'updated_at'])->all();
    }
}
