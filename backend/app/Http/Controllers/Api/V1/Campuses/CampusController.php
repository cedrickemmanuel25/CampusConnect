<?php

namespace App\Http\Controllers\Api\V1\Campuses;

use App\Domain\Audit\Audit;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\Campus;
use App\Models\CampusTravelTime;
use App\Models\ClassCampus;
use App\Models\ClassGroup;
use App\Models\Classroom;
use App\Models\ClassroomCampus;
use App\Models\Program;
use App\Models\ProgramCampus;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use App\Support\Api\Revision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * F-CAM-01 / F-CAM-02 — Organisation multi-campus (§10.7, RG-22, RG-23).
 * Un campus appartient à une institution ; code unique dans l'institution (T-CAM-01 : deux
 * institutions peuvent employer le même code). Un site avec séance future n'est pas archivable
 * sans réaffectation. Les affectations retirées sont désactivées, jamais supprimées.
 */
class CampusController extends ApiController
{
    private const STATUSES = ['active', 'archived'];

    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(self::STATUSES)]]);
        $query = $this->localQuery(Campus::class)->when($request->query('status'), fn ($q, $s) => $q->where('status', $s));

        return new JsonResponse(Paginator::cursor($query, $request, fn (Campus $c) => $this->present($c)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9._-]+$/'],
            'name' => ['required', 'string', 'max:191'],
            'city' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:255'],
            'timezone' => ['required', 'timezone:all'],
        ]);

        $campus = DB::transaction(function () use ($data) {
            $i = $this->institutionId();
            if ($this->localQuery(Campus::class)->where('code', $data['code'])->lockForUpdate()->exists()) {
                throw ApiException::rule('DUPLICATE_CODE', 'Ce code de campus existe déjà dans l\'établissement.', ['code' => ['Code déjà utilisé.']]);
            }
            $campus = Campus::query()->create(['institution_id' => $i, 'status' => 'active', 'revision' => 1] + $data);
            Audit::record('campus.created', 'campus', $campus->id, ['code' => $campus->code], institutionId: $i);

            return $campus;
        });

        return $this->created(['campus_id' => $campus->id, 'status' => $campus->status, 'revision' => $campus->revision]);
    }

    public function update(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer'],
            'name' => ['sometimes', 'string', 'max:191'],
            'city' => ['sometimes', 'string', 'max:100'],
            'address' => ['sometimes', 'string', 'max:255'],
            'status' => ['sometimes', Rule::in(self::STATUSES)],
        ]);

        $campus = DB::transaction(function () use ($data, $id) {
            $campus = $this->local(Campus::class, $id, true);
            Revision::check($campus, $data['revision']);
            if (($data['status'] ?? null) === 'archived' && $campus->status !== 'archived' && $this->hasFutureSessions($campus->id)) {
                throw ApiException::conflict('CAMPUS_IN_USE', 'Des séances futures sont prévues sur ce site : réaffectez-les avant archivage.');
            }
            $campus->fill(array_intersect_key($data, array_flip(['name', 'city', 'address', 'status'])));
            Revision::bump($campus);
            $campus->save();
            Audit::record('campus.updated', 'campus', $campus->id, ['fields' => array_keys(array_diff_key($data, ['revision' => 1]))], institutionId: $campus->institution_id);

            return $campus;
        });

        return new JsonResponse(['campus' => $this->present($campus), 'revision' => $campus->revision]);
    }

    /**
     * F-CAM-02 : sites d'un programme, site principal d'un groupe et site d'une salle, délai de
     * déplacement entre les sites listés. La révision est celle du programme (horodatage).
     * Le groupe et la salle sont rattachés au premier site de campus_ids (site principal).
     */
    public function assign(Request $request): JsonResponse
    {
        $data = $request->validate([
            'program_id' => ['required', 'integer'],
            'campus_ids' => ['required', 'array', 'min:1', 'max:20'],
            'campus_ids.*' => ['integer', 'distinct'],
            'class_id' => ['nullable', 'integer'],
            'classroom_id' => ['nullable', 'integer'],
            'travel_buffer_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'revision' => ['required', 'integer'],
        ]);

        $result = DB::transaction(function () use ($data) {
            $i = $this->institutionId();
            $program = $this->localQuery(Program::class)->whereKey($data['program_id'])->lockForUpdate()->first()
                ?? throw ApiException::rule('INVALID_REFERENCE', 'Programme inconnu.', ['program_id' => ['Valeur inconnue.']]);
            Revision::checkStamp($program, $data['revision']);
            $campuses = $this->localQuery(Campus::class)->whereIn('id', $data['campus_ids'])->where('status', 'active')->pluck('id')->all();
            if (count($campuses) !== count($data['campus_ids'])) {
                throw ApiException::rule('INVALID_REFERENCE', 'Site inconnu ou archivé.', ['campus_ids' => ['Sites actifs de l\'établissement uniquement.']]);
            }
            $primary = (int) $data['campus_ids'][0];
            $refs = [];

            // 1. Présence du programme sur les sites (retrait = désactivation, historique conservé).
            foreach ($data['campus_ids'] as $campusId) {
                $link = ProgramCampus::query()->firstOrNew(['institution_id' => $i, 'program_id' => $program->id, 'campus_id' => $campusId]);
                $link->status = 'active';
                $link->save();
                $refs[] = ['type' => 'program_campus', 'id' => $link->id, 'campus_id' => (int) $campusId];
            }
            ProgramCampus::query()->where('institution_id', $i)->where('program_id', $program->id)
                ->whereNotIn('campus_id', $data['campus_ids'])->where('status', 'active')
                ->update(['status' => 'inactive', 'updated_at' => now()]);

            // 2. Site principal du groupe annuel (le groupe doit relever du programme).
            if (! empty($data['class_id'])) {
                $class = $this->localQuery(ClassGroup::class)->whereKey($data['class_id'])
                    ->whereHas('curriculum', fn ($q) => $q->where('program_id', $program->id))->lockForUpdate()->first()
                    ?? throw ApiException::rule('INVALID_REFERENCE', 'Groupe inconnu pour ce programme.', ['class_id' => ['Valeur inconnue.']]);
                $refs[] = $this->attach(ClassCampus::class, 'class_id', $class->id, $primary, 'class');
            }
            // 3. Site de la salle.
            if (! empty($data['classroom_id'])) {
                $room = $this->localQuery(Classroom::class)->whereKey($data['classroom_id'])->lockForUpdate()->first()
                    ?? throw ApiException::rule('INVALID_REFERENCE', 'Salle inconnue.', ['classroom_id' => ['Valeur inconnue.']]);
                $refs[] = $this->attach(ClassroomCampus::class, 'classroom_id', $room->id, $primary, 'classroom');
            }
            // 4. Délai de déplacement entre chaque paire de sites listés (contrôlé par SchedulePlanner).
            if (isset($data['travel_buffer_minutes']) && count($campuses) > 1) {
                $ids = array_map('intval', $data['campus_ids']);
                sort($ids);
                foreach ($ids as $a) {
                    foreach ($ids as $b) {
                        if ($a < $b) {
                            CampusTravelTime::query()->updateOrCreate(['institution_id' => $i, 'from_campus_id' => $a, 'to_campus_id' => $b],
                                ['minutes' => $data['travel_buffer_minutes']]);
                        }
                    }
                }
            }
            $program->touch();
            Audit::record('campus.assignment', 'program', $program->id, ['campus_ids' => $data['campus_ids'], 'class_id' => $data['class_id'] ?? null,
                'classroom_id' => $data['classroom_id'] ?? null, 'travel_buffer_minutes' => $data['travel_buffer_minutes'] ?? null], institutionId: $i);

            return ['assignment_refs' => $refs, 'revision' => Revision::stamp($program->refresh())];
        });

        return new JsonResponse($result);
    }

    /** Rattache un groupe ou une salle à un site ; changement refusé si des séances futures en dépendent. */
    private function attach(string $model, string $column, int $id, int $campusId, string $type): array
    {
        $i = $this->institutionId();
        $link = $model::query()->where('institution_id', $i)->where($column, $id)->lockForUpdate()->first();
        if ($link !== null && (int) $link->campus_id !== $campusId) {
            $future = DB::table('schedules')->where('schedules.institution_id', $i)->whereIn('schedules.status', ['draft', 'published'])
                ->where('schedules.starts_at', '>', now())
                ->when($type === 'classroom', fn ($q) => $q->where('classroom_id', $id))
                ->when($type === 'class', fn ($q) => $q->join('course_assignments as ca', 'ca.id', '=', 'schedules.assignment_id')->where('ca.class_id', $id))
                ->exists();
            if ($future) {
                throw ApiException::conflict('CAMPUS_ASSIGNMENT_IN_USE', 'Des séances futures dépendent du site actuel : réaffectez-les d\'abord.', [$column => ['Séances futures planifiées.']]);
            }
        }
        $link ??= new $model(['institution_id' => $i, $column => $id]);
        $link->campus_id = $campusId;
        $link->save();

        return ['type' => $type.'_campus', 'id' => $link->id, 'campus_id' => $campusId];
    }

    private function hasFutureSessions(int $campusId): bool
    {
        $i = $this->institutionId();
        $rooms = ClassroomCampus::query()->where('institution_id', $i)->where('campus_id', $campusId)->pluck('classroom_id');
        $classes = ClassCampus::query()->where('institution_id', $i)->where('campus_id', $campusId)->pluck('class_id');

        return DB::table('schedules')->where('schedules.institution_id', $i)->whereIn('schedules.status', ['draft', 'published'])
            ->where('schedules.starts_at', '>', now())
            ->join('course_assignments as ca', 'ca.id', '=', 'schedules.assignment_id')
            ->where(fn ($q) => $q->whereIn('schedules.classroom_id', $rooms)
                ->orWhere(fn ($w) => $w->whereNull('schedules.classroom_id')->whereIn('ca.class_id', $classes)))
            ->exists();
    }

    private function present(Campus $c): array
    {
        return ['id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'city' => $c->city, 'address' => $c->address,
            'timezone' => $c->timezone, 'status' => $c->status, 'revision' => $c->revision];
    }
}
