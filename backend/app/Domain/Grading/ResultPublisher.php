<?php

namespace App\Domain\Grading;

use App\Domain\Access\LocalScope;
use App\Models\Enrollment;
use App\Models\GradingRule;
use App\Models\ResultPublication;
use Illuminate\Support\Facades\DB;

/**
 * Instantané publié des résultats d'une inscription pour un semestre (result_publications) :
 * calcul reproductible à partir de la règle enregistrée (T-NOT-02), nouvelle révision à chaque
 * publication ou correction approuvée ; les révisions antérieures restent identifiables (T-NOT-03).
 */
final class ResultPublisher
{
    /** Notes publiées d'une inscription pour un semestre, groupées par matière du programme. */
    public static function evaluations(Enrollment $enrollment, int $semesterId): array
    {
        $rows = DB::table('grades')
            ->join('grade_batches as gb', 'gb.id', '=', 'grades.batch_id')
            ->join('assessments as a', 'a.id', '=', 'gb.assessment_id')
            ->join('course_assignments as ca', 'ca.id', '=', 'a.assignment_id')
            ->join('curriculum_subjects as cs', 'cs.id', '=', 'ca.curriculum_subject_id')
            ->join('subjects as s', 's.id', '=', 'cs.subject_id')
            ->join('teaching_units as tu', 'tu.id', '=', 'cs.unit_id')
            ->where('grades.institution_id', $enrollment->institution_id)
            ->where('grades.enrollment_id', $enrollment->id)
            ->where('gb.status', 'published')
            ->where('ca.semester_id', $semesterId)
            ->orderBy('a.id')
            ->get(['grades.id as grade_id', 'grades.score', 'grades.absence_status', 'grades.revision as grade_revision',
                'a.id as assessment_id', 'a.title', 'a.max_score', 'a.weight', 'a.session',
                'cs.id as cs_id', 'cs.coefficient', 'cs.credits', 's.code as subject_code', 's.name as subject_name',
                'tu.id as unit_id', 'tu.code as unit_code', 'tu.name as unit_name']);

        return $rows->filter(fn ($r) => LocalScope::enrollmentCoversSubject($enrollment, (int) $r->cs_id))->values()->all();
    }

    public static function compute(Enrollment $enrollment, int $semesterId, GradingRule $rule): array
    {
        $ruleData = $rule->rule_data;
        $bySubject = collect(self::evaluations($enrollment, $semesterId))->groupBy('cs_id');
        $subjects = [];
        foreach ($bySubject as $csId => $rows) {
            $first = $rows->first();
            $avg = Calculator::subjectAverage($rows->map(fn ($r) => [
                'score' => $r->score, 'absence_status' => $r->absence_status, 'max_score' => $r->max_score, 'weight' => $r->weight,
            ])->all(), $ruleData);
            $subjects[] = [
                'curriculum_subject_id' => (int) $csId, 'unit_id' => (int) $first->unit_id, 'code' => $first->subject_code,
                'name' => $first->subject_name, 'coefficient' => (float) $first->coefficient, 'credits' => (float) $first->credits,
                'status' => $avg['status'], 'value' => $avg['value'], 'blocking_reason' => $avg['reason'],
                'grades' => $rows->map(fn ($r) => [
                    'grade_id' => (int) $r->grade_id, 'assessment_id' => (int) $r->assessment_id, 'title' => $r->title,
                    'session' => $r->session, 'score' => $r->score === null ? null : (float) $r->score, 'max_score' => (float) $r->max_score,
                    'weight' => (float) $r->weight, 'absence_status' => $r->absence_status, 'revision' => (int) $r->grade_revision,
                ])->values()->all(),
            ];
        }
        $units = collect($subjects)->groupBy('unit_id')->map(function ($list, $unitId) {
            $avg = Calculator::unitAverage($list->map(fn ($s) => ['status' => $s['status'], 'value' => $s['value'], 'coefficient' => $s['coefficient']])->all());

            return ['unit_id' => (int) $unitId, 'status' => $avg['status'], 'value' => $avg['value'], 'credits' => $list->sum('credits')];
        })->values()->all();
        $period = Calculator::period($units, $ruleData);

        return [
            'rule' => ['id' => $rule->id, 'revision' => $rule->revision],
            'subjects' => array_map(fn ($s) => array_merge($s, ['value' => $s['value'] === null ? null : Calculator::round($s['value'], $ruleData)]), $subjects),
            'period' => $period,
        ];
    }

    public static function publish(Enrollment $enrollment, int $semesterId, GradingRule $rule, int $publishedByMembershipId): ResultPublication
    {
        $revision = (int) ResultPublication::query()->where('institution_id', $enrollment->institution_id)
            ->where('enrollment_id', $enrollment->id)->where('semester_id', $semesterId)->lockForUpdate()->max('revision') + 1;

        return ResultPublication::query()->create([
            'institution_id' => $enrollment->institution_id, 'enrollment_id' => $enrollment->id, 'semester_id' => $semesterId,
            'rule_id' => $rule->id, 'revision' => $revision, 'result_data' => self::compute($enrollment, $semesterId, $rule),
            'published_at' => now(), 'published_by' => $publishedByMembershipId,
        ]);
    }
}
