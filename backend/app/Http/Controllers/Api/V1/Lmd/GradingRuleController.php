<?php

namespace App\Http\Controllers\Api\V1\Lmd;

use App\Domain\Audit\Audit;
use App\Domain\Grading\Calculator;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\GradingRule;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * F-LMD-01 — Règlement de délibération versionné (RG-27). Chaque règle est une révision immuable
 * d'un programme (unicité curriculum + revision) ; l'approbation exige une personne distincte du
 * rédacteur ; une nouvelle règle ne modifie aucun résultat déjà délibéré (T-LMD-01) puisque
 * publications et jurys référencent la révision utilisée.
 */
class GradingRuleController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['curriculum_id' => ['nullable', 'integer'], 'status' => ['nullable', Rule::in(['draft', 'approved', 'refused'])]]);
        $query = $this->localQuery(GradingRule::class)
            ->when($request->query('curriculum_id'), fn ($q, $c) => $q->where('curriculum_id', $c))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s));

        return new JsonResponse(Paginator::cursor($query, $request, fn (GradingRule $r) => $this->present($r)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'curriculum_id' => ['required', 'integer'],
            'effective_year_id' => ['required', 'integer'],
            'rule_data' => ['required', 'array'],
            'source_reference' => ['required', 'string', 'max:191'],
        ]);
        Calculator::validateRule($data['rule_data']);

        $rule = DB::transaction(function () use ($data) {
            $i = $this->institutionId();
            $curriculum = $this->localQuery(Curriculum::class)->whereKey($data['curriculum_id'])->where('status', 'published')->lockForUpdate()->first()
                ?? throw ApiException::rule('INVALID_REFERENCE', 'Programme publié inconnu.', ['curriculum_id' => ['Valeur inconnue.']]);
            $this->localQuery(AcademicYear::class)->whereKey($data['effective_year_id'])->first()
                ?? throw ApiException::rule('INVALID_REFERENCE', 'Année inconnue.', ['effective_year_id' => ['Valeur inconnue.']]);
            $revision = (int) GradingRule::query()->where('institution_id', $i)->where('curriculum_id', $curriculum->id)->max('revision') + 1;
            $ruleData = $data['rule_data'];
            $ruleData['meta'] = ['effective_year_id' => (int) $data['effective_year_id'], 'source_reference' => $data['source_reference']];
            $rule = GradingRule::query()->create(['institution_id' => $i, 'curriculum_id' => $curriculum->id, 'revision' => $revision,
                'rule_data' => $ruleData, 'status' => 'draft']);
            Audit::record('grading_rule.created', 'grading_rule', $rule->id, ['curriculum_id' => $curriculum->id, 'revision' => $revision], institutionId: $i);

            return $rule;
        });

        return $this->created(['rule_id' => $rule->id, 'status' => $rule->status, 'revision' => $rule->revision]);
    }

    /**
     * Dossiers de référence (F-LMD-01 étape 2) : chaque cas décrit des UE (crédits) composées de
     * matières (coefficient) et d'évaluations ; le calcul utilise exactement le moteur de production.
     */
    public function simulate(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'example_cases' => ['required', 'array', 'min:1', 'max:50'],
            'example_cases.*.label' => ['nullable', 'string', 'max:100'],
            'example_cases.*.units' => ['required', 'array', 'min:1'],
            'example_cases.*.units.*.credits' => ['required', 'numeric', 'min:0'],
            'example_cases.*.units.*.subjects' => ['required', 'array', 'min:1'],
            'example_cases.*.units.*.subjects.*.coefficient' => ['required', 'numeric', 'gt:0'],
            'example_cases.*.units.*.subjects.*.evaluations' => ['required', 'array', 'min:1'],
            'example_cases.*.units.*.subjects.*.evaluations.*.score' => ['nullable', 'numeric', 'min:0'],
            'example_cases.*.units.*.subjects.*.evaluations.*.max_score' => ['required', 'numeric', 'gt:0'],
            'example_cases.*.units.*.subjects.*.evaluations.*.weight' => ['required', 'numeric', 'gt:0'],
            'example_cases.*.units.*.subjects.*.evaluations.*.absence_status' => ['required', Rule::in(['none', 'absent', 'exempt', 'missing'])],
        ]);
        $rule = $this->local(GradingRule::class, $id);
        $ruleData = $rule->rule_data;
        $results = [];
        foreach ($data['example_cases'] as $case) {
            $units = [];
            foreach ($case['units'] as $index => $unit) {
                $subjects = array_map(fn ($s) => Calculator::subjectAverage($s['evaluations'], $ruleData) + ['coefficient' => $s['coefficient']], $unit['subjects']);
                $units[] = ['unit_id' => $index + 1, 'credits' => (float) $unit['credits']] + Calculator::unitAverage($subjects);
            }
            $results[] = ['label' => $case['label'] ?? null, 'result' => Calculator::period($units, $ruleData)];
        }

        return new JsonResponse(['rule_id' => $rule->id, 'revision' => $rule->revision, 'results' => $results]);
    }

    public function approve(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer'],
            'source_reference' => ['required', 'string', 'max:191'],
            'decision' => ['required', Rule::in(['approve', 'refuse'])],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $rule = DB::transaction(function () use ($data, $id, $request) {
            $rule = $this->local(GradingRule::class, $id, true);
            if ($rule->revision !== (int) $data['revision']) {
                throw ApiException::revisionConflict($rule->revision);
            }
            if ($rule->status !== 'draft') {
                throw ApiException::conflict('INVALID_TRANSITION', 'Règle déjà décidée : une révision approuvée est immuable.');
            }
            if (($rule->rule_data['meta']['source_reference'] ?? null) !== $data['source_reference']) {
                throw ApiException::conflict('SOURCE_MISMATCH', 'La référence du texte ne correspond pas à la règle soumise.', ['source_reference' => ['Référence différente.']]);
            }
            $author = AuditLog::query()->where('institution_id', $rule->institution_id)->where('action', 'grading_rule.created')
                ->where('object_type', 'grading_rule')->where('object_id', $rule->id)->value('actor_id');
            if ($author !== null && (int) $author === $request->user()->id) {
                throw ApiException::forbidden('L\'approbation exige une personne distincte du rédacteur.', 'DISTINCT_APPROVER_REQUIRED');
            }
            Calculator::validateRule($rule->rule_data);
            $rule->status = $data['decision'] === 'approve' ? 'approved' : 'refused';
            $rule->save();
            Audit::record('grading_rule.'.$rule->status, 'grading_rule', $rule->id, ['revision' => $rule->revision], $data['reason'], $rule->institution_id);

            return $rule;
        });

        return new JsonResponse(['rule_id' => $rule->id, 'status' => $rule->status, 'revision' => $rule->revision]);
    }

    private function present(GradingRule $r): array
    {
        $data = $r->rule_data;
        $meta = $data['meta'] ?? [];
        unset($data['meta']);

        return ['id' => $r->id, 'curriculum_id' => $r->curriculum_id, 'revision' => $r->revision, 'status' => $r->status,
            'effective_year_id' => $meta['effective_year_id'] ?? null, 'source_reference' => $meta['source_reference'] ?? null,
            'rule_data' => $data, 'created_at' => $r->created_at];
    }
}
