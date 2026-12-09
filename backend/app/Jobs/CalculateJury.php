<?php

namespace App\Jobs;

use App\Domain\Audit\Audit;
use App\Domain\Grading\JuryCalculator;
use App\Models\GradingRule;
use App\Models\JuryDecision;
use App\Models\JurySession;
use App\Models\JuryUnitResult;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * F-LMD-02 étape 4 : calcule les propositions d'UE et de décisions sans publier. Les décisions
 * déjà saisies par le jury sont remplacées par les nouvelles propositions (nouvelle révision).
 */
class CalculateJury implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $juryId, public int $expectedRevision, public ?int $actorId = null) {}

    public function handle(): void
    {
        DB::transaction(function () {
            $jury = JurySession::query()->whereKey($this->juryId)->lockForUpdate()->first();
            if ($jury === null || $jury->status !== 'calculating' || $jury->revision !== $this->expectedRevision) {
                return; // demande obsolète : une autre opération a modifié la session
            }
            $rule = GradingRule::query()->find($jury->rule_id);
            $jury->source_hash = JuryCalculator::sourceHash($jury, $rule);
            $summary = ['enrollments' => 0, 'incomplete' => 0];
            foreach (JuryCalculator::enrollments($jury) as $enrollment) {
                $p = JuryCalculator::propose($jury, $rule, $enrollment);
                $decision = JuryDecision::query()->firstOrNew(['institution_id' => $jury->institution_id, 'jury_id' => $jury->id, 'enrollment_id' => $enrollment->id]);
                $decision->fill(['decision_code' => $p['decision_code'], 'reason' => null, 'credits_total' => $p['credits_total'],
                    'source_snapshot' => $p, 'status' => 'proposed', 'revision' => (int) $decision->revision + 1]);
                $decision->save();
                JuryUnitResult::query()->where('institution_id', $jury->institution_id)->where('decision_id', $decision->id)->delete();
                foreach ($p['period']['units'] as $u) {
                    JuryUnitResult::query()->create(['institution_id' => $jury->institution_id, 'decision_id' => $decision->id, 'unit_id' => $u['unit_id'],
                        'score' => $u['value'], 'credits_acquired' => $u['credits_acquired'], 'outcome' => $u['outcome'], 'source_snapshot' => $u]);
                }
                $summary['enrollments']++;
                $summary['incomplete'] += $p['proposal'] === 'incomplete' ? 1 : 0;
            }
            $jury->status = 'calculated';
            $jury->revision++;
            $jury->save();
            Audit::record('jury.calculated', 'jury_session', $jury->id, $summary + ['source_hash' => $jury->source_hash],
                institutionId: $jury->institution_id, actorId: $this->actorId);
        });
    }
}
