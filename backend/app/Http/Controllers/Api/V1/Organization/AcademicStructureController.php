<?php

namespace App\Http\Controllers\Api\V1\Organization;

use App\Http\Controllers\Api\V1\ApiController;
use App\Models\AcademicLevel;
use App\Models\AcademicYear;
use App\Models\ClassGroup;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Program;
use App\Models\Semester;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** F-ORG-01 : GET /institutions/{i}/academic-structure — vue d'ensemble de la structure locale. */
class AcademicStructureController extends ApiController
{
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate(['year_id' => ['nullable', 'integer']]);
        $yearId = $request->query('year_id');
        $cols = fn (string $model, array $columns) => $this->localQuery($model)->orderBy('code')->get($columns)->toArray();

        return new JsonResponse([
            'faculties' => $cols(Faculty::class, ['id', 'code', 'name', 'status']),
            'departments' => $cols(Department::class, ['id', 'faculty_id', 'code', 'name', 'status']),
            'programs' => $cols(Program::class, ['id', 'department_id', 'code', 'name', 'diploma', 'status']),
            'levels' => $cols(AcademicLevel::class, ['id', 'code', 'name']),
            'years' => $cols(AcademicYear::class, ['id', 'code', 'starts_on', 'ends_on', 'status']),
            'semesters' => $this->localQuery(Semester::class)->when($yearId, fn ($q) => $q->where('year_id', (int) $yearId))
                ->orderBy('starts_on')->get(['id', 'year_id', 'code', 'starts_on', 'ends_on'])->toArray(),
            'classes' => $this->localQuery(ClassGroup::class)->when($yearId, fn ($q) => $q->where('year_id', (int) $yearId))
                ->orderBy('code')->get(['id', 'year_id', 'curriculum_id', 'code', 'capacity', 'status'])->toArray(),
        ]);
    }
}
