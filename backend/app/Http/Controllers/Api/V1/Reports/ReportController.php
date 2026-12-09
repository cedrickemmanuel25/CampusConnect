<?php

namespace App\Http\Controllers\Api\V1\Reports;

use App\Domain\Attendance\AttendancePolicy;
use App\Domain\Audit\Audit;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\InstitutionSetting;
use App\Support\Api\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * F-STA-01 / F-STA-02 — Rapports agrégés (RG-14). Chaque indicateur porte sa définition, sa
 * période et son dénominateur ; aucun nom ni score individuel ; un rapport local ne contient que
 * des lignes de l'établissement du contexte (T-STA-01) ; les petits groupes sont masqués sous le
 * seuil configuré (campus.reports.small_group_threshold, décision ouverte). Le MLD ne prévoit pas
 * de table de rapports : le résultat est conservé 24 h en cache, identifié par job_id.
 */
class ReportController extends ApiController
{
    public const KINDS = ['enrollments', 'attendance', 'results', 'service_requests'];

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(self::KINDS)],
            'period' => ['required', 'string', 'regex:/^\d{4}-\d{2}-\d{2}\/\d{4}-\d{2}-\d{2}$/'],
            'filters' => ['present', 'array:class_id,program_id'],
            'filters.class_id' => ['nullable', 'integer'],
            'filters.program_id' => ['nullable', 'integer'],
        ]);
        [$from, $to] = explode('/', $data['period']);
        if ($from > $to) {
            throw ApiException::rule('PERIOD_INVALID', 'Période invalide.', ['period' => ['Début postérieur à la fin.']]);
        }
        $i = $this->institutionId();
        $tz = InstitutionSetting::query()->where('institution_id', $i)->value('timezone') ?? config('app.timezone');
        $start = CarbonImmutable::parse($from, $tz)->startOfDay()->utc();
        $end = CarbonImmutable::parse($to, $tz)->addDay()->startOfDay()->utc();
        $classes = $this->classScope($i, $data['filters']);

        $result = match ($data['kind']) {
            'enrollments' => $this->enrollments($i, $classes, $from, $to),
            'attendance' => $this->attendance($i, $classes, $start, $end),
            'results' => $this->results($i, $classes, $start, $end),
            'service_requests' => $this->serviceRequests($i, $start, $end),
        };
        $id = (string) Str::uuid();
        $report = ['job_id' => $id, 'institution_id' => $i, 'status' => 'completed', 'kind' => $data['kind'], 'period' => $data['period'],
            'filters' => $data['filters'], 'generated_at' => now()->toIso8601String(), 'result' => $result];
        Cache::put("report:{$i}:{$id}", $report, now()->addDay());
        Audit::record('report.generated', 'report', null, ['kind' => $data['kind'], 'period' => $data['period'], 'filters' => $data['filters']], institutionId: $i);

        return $this->accepted(['job_id' => $id, 'status' => 'completed']);
    }

    public function show(int $institution, string $id): JsonResponse
    {
        $report = Cache::get("report:{$this->institutionId()}:{$id}") ?? throw ApiException::notFound();
        unset($report['institution_id']);

        return new JsonResponse($report + ['download_url' => null]);
    }

    /** Indicateurs nationaux agrégés, sans donnée nominative (T-STA-02). */
    public function metrics(Request $request): JsonResponse
    {
        $data = $request->validate([
            'period' => ['required', 'string', 'regex:/^\d{4}-\d{2}-\d{2}\/\d{4}-\d{2}-\d{2}$/'],
            'institution_id' => ['nullable', 'integer'],
        ]);
        [$from, $to] = explode('/', $data['period']);
        $start = CarbonImmutable::parse($from)->startOfDay();
        $end = CarbonImmutable::parse($to)->addDay()->startOfDay();
        $inst = $data['institution_id'] ?? null;
        $scope = fn ($q, string $column = 'institution_id') => $inst ? $q->where($column, $inst) : $q;

        $metrics = [
            'institutions_by_status' => $scope(DB::table('institutions'), 'id')->groupBy('status')->selectRaw('status, count(*) as n')->pluck('n', 'status'),
            'active_memberships' => $scope(DB::table('institution_users')->where('status', 'active'))->count(),
            'accounts_with_active_membership' => $scope(DB::table('institution_users')->where('status', 'active'))->distinct()->count('user_id'),
            'active_enrollments' => $scope(DB::table('enrollments')->where('status', 'active'))->count(),
            'sessions_published' => $scope(DB::table('schedules')->where('status', 'published')->whereBetween('starts_at', [$start, $end]))->count(),
            'grade_batches_published' => $scope(DB::table('grade_batches')->where('status', 'published')->whereBetween('published_at', [$start, $end]))->count(),
            'service_requests_created' => $scope(DB::table('service_requests')->whereBetween('created_at', [$start, $end]))->count(),
            'native_sessions_used' => DB::table('personal_access_tokens')->whereBetween('last_used_at', [$start, $end])->distinct()->count('tokenable_id'),
        ];
        Audit::record('central.metrics_read', 'metrics', null, ['period' => $data['period'], 'institution_id' => $inst]);

        return new JsonResponse(['period' => $data['period'], 'institution_id' => $inst, 'aggregated_metrics' => $metrics,
            'definitions' => [
                'native_sessions_used' => 'Comptes distincts ayant utilisé un jeton mobile sur la période (toutes institutions).',
                'sessions_published' => 'Séances publiées dont le début est dans la période.',
            ]]);
    }

    /* ---------------------------------------------------------------- indicateurs locaux */

    private function classScope(int $i, array $filters): array
    {
        return DB::table('classes')->where('classes.institution_id', $i)
            ->when($filters['class_id'] ?? null, fn ($q, $c) => $q->where('classes.id', $c))
            ->when($filters['program_id'] ?? null, fn ($q, $p) => $q->join('curricula as cu', 'cu.id', '=', 'classes.curriculum_id')->where('cu.program_id', $p))
            ->pluck('classes.id')->all();
    }

    private function mask(int $count): ?int
    {
        $threshold = config('campus.reports.small_group_threshold');

        return $threshold !== null && $count > 0 && $count < (int) $threshold ? null : $count;
    }

    private function enrollments(int $i, array $classes, string $from, string $to): array
    {
        $rows = DB::table('enrollments')->where('institution_id', $i)->whereIn('class_id', $classes)
            ->where('starts_on', '<=', $to)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $from))
            ->groupBy('class_id', 'status')->selectRaw('class_id, status, count(*) as n')->get();

        return ['definition' => 'Inscriptions dont la période recoupe la période du rapport, par groupe et statut.',
            'rows' => $rows->map(fn ($r) => ['class_id' => $r->class_id, 'status' => $r->status, 'count' => $this->mask((int) $r->n)])->all(),
            'total' => $rows->sum('n')];
    }

    private function attendance(int $i, array $classes, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $counts = DB::table('attendance_records as r')->join('attendance_sheets as sh', 'sh.id', '=', 'r.sheet_id')->where('sh.status', 'submitted')
            ->join('schedules as s', 's.id', '=', 'sh.schedule_id')->where('s.status', 'published')->whereBetween('s.starts_at', [$start, $end])
            ->join('course_assignments as ca', 'ca.id', '=', 's.assignment_id')->whereIn('ca.class_id', $classes)
            ->where('r.institution_id', $i)->groupBy('r.status')->selectRaw('r.status, count(*) as n')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();
        $counts['cancelled'] = DB::table('schedules as s')->join('course_assignments as ca', 'ca.id', '=', 's.assignment_id')
            ->where('s.institution_id', $i)->whereIn('ca.class_id', $classes)->where('s.status', 'cancelled')->whereBetween('s.starts_at', [$start, $end])->count();

        return ['definition' => 'Taux = (présents + retards selon politique) / lignes renseignées non annulées × 100 (§10.8).',
            'summary' => AttendancePolicy::rate($counts, AttendancePolicy::for($i)), 'counts' => $counts];
    }

    private function results(int $i, array $classes, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $rows = DB::table('result_publications as p')->join('enrollments as e', 'e.id', '=', 'p.enrollment_id')
            ->where('p.institution_id', $i)->whereIn('e.class_id', $classes)->whereBetween('p.published_at', [$start, $end])
            ->get(['p.enrollment_id', 'p.semester_id', 'p.revision', 'p.result_data'])
            ->groupBy(fn ($r) => $r->enrollment_id.'-'.$r->semester_id)->map(fn ($g) => $g->sortByDesc('revision')->first());
        $averages = $rows->map(fn ($r) => json_decode($r->result_data, true)['period']['average'] ?? null)->filter(fn ($v) => $v !== null)->values();
        $n = $averages->count();

        return ['definition' => 'Dernière révision publiée par inscription et semestre ; moyenne des moyennes de période calculables.',
            'published_records' => $this->mask($rows->count()), 'computable' => $this->mask($n),
            'mean_period_average' => $n > 0 && $this->mask($n) !== null ? round($averages->avg(), 2) : null];
    }

    private function serviceRequests(int $i, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $rows = DB::table('service_requests')->where('institution_id', $i)->whereBetween('created_at', [$start, $end])
            ->groupBy('status')->selectRaw('status, count(*) as n')->pluck('n', 'status')->map(fn ($n) => (int) $n);

        return ['definition' => 'Demandes déposées dans la période, par statut actuel.', 'by_status' => $rows->all(), 'total' => $rows->sum()];
    }
}
