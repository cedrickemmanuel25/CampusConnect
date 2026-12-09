<?php

namespace App\Domain\Grading;

use App\Domain\Access\LocalScope;
use App\Models\Enrollment;
use App\Models\GradingRule;
use App\Models\JuryDecision;
use App\Models\JurySession;
use Illuminate\Support\Facades\DB;

/**
 * Dossier de calcul d'une session de jury (F-LMD-02, RG-28 à RG-30).
 * - notes des lots validés ou publiés uniquement, instantané des inscriptions, UE et révisions ;
 * - une donnée manquante bloque la proposition concernée (décision « incomplete ») ;
 * - empreinte des sources (source_hash) : toute modification invalide l'instantané non publié ;
 * - relancer avec les mêmes données et la même règle produit les mêmes propositions (T-LMD-02) ;
 * - session rectificative : seules les inscriptions éligibles ; les évaluations de rattrapage
 *   listées remplacent ou complètent les notes initiales selon rule_data.retake.mode.
 */
final class JuryCalculator
{
    /** @return list<Enrollment> inscriptions délibérées par la session */
    public static function enrollments(JurySession $jury): array
    {
        if ($jury->original_jury_id !== null) {
            $ids = JuryDecision::query()->where('institution_id', $jury->institution_id)->where('jury_id', $jury->id)->pluck('enrollment_id');

            return Enrollment::query()->where('institution_id', $jury->institution_id)->whereIn('id', $ids)->orderBy('id')->get()->all();
        }
        $semester = DB::table('semesters')->where('id', $jury->semester_id)->first();

        return Enrollment::query()->where('institution_id', $jury->institution_id)->where('class_id', $jury->class_id)
            ->whereIn('status', [LocalScope::ENROLLMENT_ACTIVE, 'completed'])
            ->where('starts_on', '<=', $semester->ends_on)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $semester->starts_on))
            ->orderBy('id')->get()->all();
    }

    /** Évaluations de rattrapage d'une session rectificative (mémorisées dans l'instantané d'éligibilité). */
    public static function retakeAssessmentIds(JurySession $jury, int $enrollmentId): array
    {
        if ($jury->original_jury_id === null) {
            return [];
        }
        $snapshot = JuryDecision::query()->where('institution_id', $jury->institution_id)->where('jury_id', $jury->id)
            ->where('enrollment_id', $enrollmentId)->value('source_snapshot');
        $snapshot = is_string($snapshot) ? json_decode($snapshot, true) : $snapshot;

        return array_map('intval', $snapshot['retake_assessment_ids'] ?? []);
    }

    /**
     * Sources d'une inscription : matières du semestre couvertes par le contrat, notes des lots
     * validés/publiés.
     *
     * @return array{subjects: array<int, array>, grades: list<object>}
     */
    public static function sources(JurySession $jury, Enrollment $enrollment): array
    {
        $subjects = DB::table('course_assignments as ca')
            ->join('curriculum_subjects as cs', 'cs.id', '=', 'ca.curriculum_subject_id')
            ->where('ca.institution_id', $jury->institution_id)->where('ca.class_id', $jury->class_id)
            ->where('ca.semester_id', $jury->semester_id)->where('ca.status', '<>', 'cancelled')
            ->orderBy('cs.id')->get(['cs.id', 'cs.unit_id', 'cs.coefficient', 'cs.credits'])
            ->unique('id')
            ->filter(fn ($cs) => LocalScope::enrollmentCoversSubject($enrollment, (int) $cs->id))
            ->keyBy('id')->all();
        $grades = DB::table('grades')
            ->join('grade_batches as gb', 'gb.id', '=', 'grades.batch_id')
            ->join('assessments as a', 'a.id', '=', 'gb.assessment_id')
            ->join('course_assignments as ca', 'ca.id', '=', 'a.assignment_id')
            ->where('grades.institution_id', $jury->institution_id)->where('grades.enrollment_id', $enrollment->id)
            ->whereIn('gb.status', ['validated', 'published'])
            ->where('ca.class_id', $jury->class_id)->where('ca.semester_id', $jury->semester_id)
            ->orderBy('grades.id')
            ->get(['grades.id', 'grades.revision', 'grades.score', 'grades.absence_status', 'a.id as assessment_id', 'a.max_score', 'a.weight',
                'ca.curriculum_subject_id as cs_id'])
            ->all();

        return ['subjects' => $subjects, 'grades' => $grades];
    }

    /** Empreinte des sources de toute la session (règle, inscriptions, contrats, notes et révisions). */
    public static function sourceHash(JurySession $jury, GradingRule $rule): string
    {
        $parts = ['rule' => [$rule->id, $rule->revision]];
        foreach (self::enrollments($jury) as $e) {
            $src = self::sources($jury, $e);
            $parts['e'.$e->id] = [
                'status' => $e->status,
                'subjects' => array_keys($src['subjects']),
                'grades' => array_map(fn ($g) => [$g->id, (int) $g->revision, $g->score === null ? null : (string) (float) $g->score, $g->absence_status], $src['grades']),
                'retake' => self::retakeAssessmentIds($jury, $e->id),
            ];
        }

        return hash('sha256', json_encode($parts));
    }

    /** Proposition pour une inscription (aucune publication). */
    public static function propose(JurySession $jury, GradingRule $rule, Enrollment $enrollment): array
    {
        $ruleData = $rule->rule_data;
        $src = self::sources($jury, $enrollment);
        $retakeIds = self::retakeAssessmentIds($jury, $enrollment->id);
        $byCs = collect($src['grades'])->groupBy('cs_id');
        $subjects = [];
        foreach ($src['subjects'] as $csId => $cs) {
            $rows = $byCs->get($csId, collect());
            $map = fn ($r) => ['score' => $r->score, 'absence_status' => $r->absence_status, 'max_score' => $r->max_score, 'weight' => $r->weight];
            $normal = $rows->reject(fn ($r) => in_array((int) $r->assessment_id, $retakeIds, true));
            $retake = $rows->filter(fn ($r) => in_array((int) $r->assessment_id, $retakeIds, true));
            $avg = $normal->isEmpty() ? ['status' => Calculator::NO_DATA, 'value' => null, 'reason' => 'no_grades'] : Calculator::subjectAverage($normal->map($map)->values()->all(), $ruleData);
            if ($retake->isNotEmpty()) {
                $mode = $ruleData['retake']['mode'] ?? null;
                $second = Calculator::subjectAverage($retake->map($map)->values()->all(), $ruleData);
                $avg = match (true) {
                    $mode === null => ['status' => Calculator::BLOCKED, 'value' => null, 'reason' => 'retake_rule_missing'],
                    $mode === 'replace' || $avg['status'] !== Calculator::OK => $second,
                    $second['status'] !== Calculator::OK => $second,
                    default => $second['value'] > $avg['value'] ? $second : $avg,
                };
            }
            $subjects[] = ['curriculum_subject_id' => (int) $csId, 'unit_id' => (int) $cs->unit_id, 'coefficient' => (float) $cs->coefficient,
                'credits' => (float) $cs->credits, 'status' => $avg['status'], 'value' => $avg['value'], 'reason' => $avg['reason'] ?? null];
        }
        $units = collect($subjects)->groupBy('unit_id')->map(function ($list, $unitId) {
            $avg = Calculator::unitAverage($list->map(fn ($s) => ['status' => $s['status'], 'value' => $s['value'], 'coefficient' => $s['coefficient']])->all());

            return ['unit_id' => (int) $unitId, 'status' => $avg['status'], 'value' => $avg['value'], 'credits' => $list->sum('credits')];
        })->sortKeys()->values()->all();
        $period = Calculator::period($units, $ruleData);

        $proposal = match (true) {
            $period['status'] !== Calculator::OK => 'incomplete',
            collect($period['units'])->contains(fn ($u) => $u['outcome'] === 'no_rule') => 'review',
            collect($period['units'])->every(fn ($u) => in_array($u['outcome'], ['acquired', 'compensated'], true)) => 'pass',
            default => 'fail',
        };
        $code = $proposal === 'incomplete' ? 'incomplete' : ($ruleData['jury']['decision_codes'][$proposal] ?? $proposal);

        return [
            'proposal' => $proposal,
            'decision_code' => $code,
            'credits_total' => $period['credits_acquired'],
            'period' => $period,
            'subjects' => array_map(fn ($s) => array_merge($s, ['value' => $s['value'] === null ? null : Calculator::round($s['value'], $ruleData)]), $subjects),
            'retake_assessment_ids' => $retakeIds,
        ];
    }

    /** Empreinte de l'ensemble de décisions soumis à approbation (F-LMD-03). */
    public static function decisionSetHash(JurySession $jury): string
    {
        $rows = JuryDecision::query()->where('institution_id', $jury->institution_id)->where('jury_id', $jury->id)->orderBy('enrollment_id')
            ->get(['enrollment_id', 'decision_code', 'credits_total', 'reason'])
            ->map(fn ($d) => [$d->enrollment_id, $d->decision_code, (string) (float) $d->credits_total, $d->reason])->all();

        return hash('sha256', json_encode(['source' => $jury->source_hash, 'decisions' => $rows]));
    }
}
