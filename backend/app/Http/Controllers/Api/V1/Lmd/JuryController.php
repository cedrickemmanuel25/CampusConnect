<?php

namespace App\Http\Controllers\Api\V1\Lmd;

use App\Domain\Access\LocalScope;
use App\Domain\Audit\Audit;
use App\Domain\Grading\JuryCalculator;
use App\Domain\Notifications\Outbox;
use App\Domain\Notifications\Recipients;
use App\Http\Controllers\Api\V1\ApiController;
use App\Jobs\CalculateJury;
use App\Models\Assessment;
use App\Models\ClassGroup;
use App\Models\Enrollment;
use App\Models\GradingRule;
use App\Models\JuryApproval;
use App\Models\JuryDecision;
use App\Models\JuryMember;
use App\Models\JurySession;
use App\Models\JuryUnitResult;
use App\Models\Membership;
use App\Models\Semester;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use App\Support\Api\Revision;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * F-LMD-02 à F-LMD-05 — Sessions de jury (RG-28 à RG-31).
 * draft → calculating → calculated → deliberating → published. Le jury approuve un ensemble figé
 * de décisions (decision_set_hash) ; la publication est atomique, journalisée, distincte de la
 * publication des notes, et refusée si les sources ont changé, si le quorum du règlement n'est
 * pas atteint ou si un membre a refusé. Une rectification crée une session liée et préserve les
 * décisions anciennes (T-LMD-05). Le premier membre désigné préside la session.
 */
class JuryController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['semester_id' => ['nullable', 'integer'], 'status' => ['nullable', 'string', 'max:24']]);
        $query = $this->localQuery(JurySession::class)
            ->when($request->query('semester_id'), fn ($q, $s) => $q->where('semester_id', $s))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s));

        return new JsonResponse(Paginator::cursor($query, $request, fn (JurySession $j) => $this->present($j)));
    }

    public function show(int $institution, string $id): JsonResponse
    {
        $jury = $this->local(JurySession::class, $id);
        $decisions = JuryDecision::query()->where('jury_decisions.institution_id', $jury->institution_id)->where('jury_id', $jury->id)
            ->join('enrollments as e', 'e.id', '=', 'jury_decisions.enrollment_id')
            ->join('students as s', 's.id', '=', 'e.student_id')
            ->orderBy('s.last_name')->get(['jury_decisions.*', 's.matricule', 's.first_name', 's.last_name']);

        return new JsonResponse($this->present($jury) + [
            'members' => JuryMember::query()->where('institution_id', $jury->institution_id)->where('jury_id', $jury->id)->get(['membership_id', 'function', 'status'])->all(),
            'decision_set_hash' => in_array($jury->status, ['calculated', 'deliberating', 'published'], true) ? JuryCalculator::decisionSetHash($jury) : null,
            'approvals' => JuryApproval::query()->where('institution_id', $jury->institution_id)->where('jury_id', $jury->id)
                ->get(['id', 'membership_id', 'decision', 'approved_hash', 'reason', 'approved_at'])->all(),
            'decisions' => $decisions->map(fn ($d) => ['id' => $d->id, 'enrollment_id' => $d->enrollment_id, 'matricule' => $d->matricule,
                'first_name' => $d->first_name, 'last_name' => $d->last_name, 'decision_code' => $d->decision_code, 'reason' => $d->reason,
                'credits_total' => (float) $d->credits_total, 'proposal' => $d->source_snapshot['proposal'] ?? null, 'status' => $d->status,
                'units' => $d->source_snapshot['period']['units'] ?? []])->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'semester_id' => ['required', 'integer'],
            'class_id' => ['required', 'integer'],
            'rule_id' => ['required', 'integer'],
            'session_code' => ['required', 'string', 'max:24', 'regex:/^[A-Za-z0-9._-]+$/'],
            'member_ids' => ['required', 'array', 'min:1', 'max:30'],
            'member_ids.*' => ['integer', 'distinct'],
        ]);

        $jury = DB::transaction(function () use ($data) {
            $i = $this->institutionId();
            $class = $this->localQuery(ClassGroup::class)->whereKey($data['class_id'])->lockForUpdate()->first()
                ?? throw ApiException::rule('INVALID_REFERENCE', 'Groupe inconnu.', ['class_id' => ['Valeur inconnue.']]);
            $this->localQuery(Semester::class)->whereKey($data['semester_id'])->where('year_id', $class->year_id)->first()
                ?? throw ApiException::rule('INVALID_REFERENCE', 'Semestre hors de l\'année du groupe.', ['semester_id' => ['Valeur inconnue.']]);
            $rule = $this->localQuery(GradingRule::class)->whereKey($data['rule_id'])->where('status', 'approved')
                ->where('curriculum_id', $class->curriculum_id)->first()
                ?? throw ApiException::rule('RULE_NOT_APPROVED', 'Règlement approuvé du programme requis.', ['rule_id' => ['Règle non approuvée ou d\'un autre programme.']]);
            if (! isset($rule->rule_data['jury']['quorum'])) {
                throw ApiException::rule('RULE_INCOMPLETE', 'Le règlement ne précise pas le quorum du jury.', ['rule_id' => ['rule_data.jury.quorum manquant.']]);
            }
            $this->assertMembers($data['member_ids']);
            if ($this->localQuery(JurySession::class)->where('class_id', $class->id)->where('semester_id', $data['semester_id'])
                ->where('session_code', $data['session_code'])->exists()) {
                throw ApiException::conflict('DUPLICATE_JURY', 'Une session de ce code existe déjà pour ce groupe et ce semestre.');
            }
            $jury = JurySession::query()->create(['institution_id' => $i, 'class_id' => $class->id, 'semester_id' => $data['semester_id'],
                'rule_id' => $rule->id, 'session_code' => $data['session_code'], 'status' => 'draft', 'source_hash' => '', 'revision' => 1]);
            $this->addMembers($jury, $data['member_ids']);
            Audit::record('jury.created', 'jury_session', $jury->id, ['class_id' => $class->id, 'rule_id' => $rule->id, 'members' => $data['member_ids']], institutionId: $i);

            return $jury;
        });

        return $this->created(['jury_id' => $jury->id, 'status' => $jury->status, 'revision' => $jury->revision]);
    }

    /** F-LMD-02 : contrôle de couverture puis calcul en tâche de fond (202). */
    public function calculate(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate(['revision' => ['required', 'integer']]);
        [$jury, $anomalies] = DB::transaction(function () use ($data, $id) {
            $jury = $this->local(JurySession::class, $id, true);
            Revision::check($jury, $data['revision']);
            if (! in_array($jury->status, ['draft', 'calculated', 'deliberating'], true)) {
                throw ApiException::conflict('INVALID_TRANSITION', 'Session déjà publiée ou en cours de calcul.');
            }
            $jury->status = 'calculating';
            Revision::bump($jury);
            $jury->save();

            return [$jury, $this->anomalies($jury)];
        });
        CalculateJury::dispatch($jury->id, $jury->revision, $request->user()->id);

        return $this->accepted(['job_id' => "jury-{$jury->id}-r{$jury->revision}", 'status' => 'calculating', 'anomalies' => $anomalies]);
    }

    /** F-LMD-03 : saisie des décisions ; tout écart à la proposition exige un motif (dérogation). */
    public function decisions(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer'],
            'decisions' => ['required', 'array', 'min:1'],
            'decisions.*.enrollment_id' => ['required', 'integer', 'distinct'],
            'decisions.*.decision_code' => ['required', 'string', 'max:32'],
            'decisions.*.reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $jury = DB::transaction(function () use ($data, $id) {
            $jury = $this->local(JurySession::class, $id, true);
            Revision::check($jury, $data['revision']);
            if (! in_array($jury->status, ['calculated', 'deliberating'], true)) {
                throw ApiException::conflict('INVALID_TRANSITION', 'Session non calculée ou déjà publiée.');
            }
            $this->assertMember($jury);
            $existing = JuryDecision::query()->where('institution_id', $jury->institution_id)->where('jury_id', $jury->id)->lockForUpdate()->get()->keyBy('enrollment_id');
            $errors = [];
            foreach ($data['decisions'] as $k => $row) {
                $decision = $existing->get($row['enrollment_id']);
                if ($decision === null) {
                    $errors["decisions.{$k}.enrollment_id"] = ['Inscription hors de la session.'];

                    continue;
                }
                $proposal = $decision->source_snapshot['decision_code'] ?? null;
                if ($proposal === 'incomplete' && $row['decision_code'] !== 'incomplete') {
                    $errors["decisions.{$k}.decision_code"] = ['Dossier incomplet : non délibérable.'];
                } elseif ($row['decision_code'] !== $proposal && empty($row['reason'])) {
                    $errors["decisions.{$k}.reason"] = ['Motif requis pour une décision différente de la proposition.'];
                }
                $decision->fill(['decision_code' => $row['decision_code'], 'reason' => $row['reason'] ?? null]);
                if ($decision->isDirty()) {
                    $decision->status = 'decided';
                    Revision::bump($decision);
                    $decision->save();
                }
            }
            if ($errors !== []) {
                throw ApiException::rule('DECISIONS_INVALID', 'Certaines décisions sont invalides.', $errors);
            }
            $jury->status = 'deliberating';
            Revision::bump($jury);
            $jury->save();
            Audit::record('jury.decisions_saved', 'jury_session', $jury->id, ['count' => count($data['decisions'])], institutionId: $jury->institution_id);

            return $jury;
        });

        return new JsonResponse(['revision' => $jury->revision, 'decision_set_hash' => JuryCalculator::decisionSetHash($jury)]);
    }

    public function approve(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'approved_hash' => ['required', 'string', 'size:64'],
            'decision' => ['required', Rule::in(['approve', 'refuse'])],
            'reason' => ['nullable', 'required_if:decision,refuse', 'string', 'max:2000'],
        ]);

        $approval = DB::transaction(function () use ($data, $id) {
            $jury = $this->local(JurySession::class, $id, true);
            if (! in_array($jury->status, ['calculated', 'deliberating'], true)) {
                throw ApiException::conflict('INVALID_TRANSITION', 'Session non délibérable.');
            }
            $this->assertMember($jury);
            if (! hash_equals(JuryCalculator::decisionSetHash($jury), $data['approved_hash'])) {
                throw ApiException::conflict('HASH_MISMATCH', 'L\'ensemble de décisions a changé : relire avant d\'approuver.');
            }
            try {
                $approval = JuryApproval::query()->create(['institution_id' => $jury->institution_id, 'jury_id' => $jury->id,
                    'membership_id' => $this->membershipId(), 'decision' => $data['decision'], 'approved_hash' => $data['approved_hash'],
                    'reason' => $data['reason'] ?? null, 'approved_at' => now()]);
            } catch (UniqueConstraintViolationException) {
                throw ApiException::conflict('ALREADY_APPROVED', 'Vous vous êtes déjà prononcé sur cet ensemble de décisions.');
            }
            Audit::record('jury.'.($data['decision'] === 'approve' ? 'approved' : 'refused'), 'jury_session', $jury->id,
                ['hash' => $data['approved_hash']], $data['reason'] ?? null, $jury->institution_id);

            return $approval;
        });

        return $this->created(['approval_ref' => $approval->id, 'status' => $approval->decision === 'approve' ? 'approved' : 'refused']);
    }

    public function publish(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer'],
            'approval_ref' => ['required', 'integer'],
            'decision_set_hash' => ['required', 'string', 'size:64'],
        ]);

        $jury = DB::transaction(function () use ($data, $id) {
            $jury = $this->local(JurySession::class, $id, true);
            Revision::check($jury, $data['revision']);
            if (! in_array($jury->status, ['calculated', 'deliberating'], true)) {
                throw ApiException::conflict('INVALID_TRANSITION', 'Session non publiable.');
            }
            $president = JuryMember::query()->where('institution_id', $jury->institution_id)->where('jury_id', $jury->id)
                ->where('membership_id', $this->membershipId())->where('function', 'president')->where('status', 'active')->exists();
            if (! $president) {
                throw ApiException::forbidden('Seul le président du jury publie.', 'JURY_PRESIDENT_REQUIRED');
            }
            $hash = JuryCalculator::decisionSetHash($jury);
            if (! hash_equals($hash, $data['decision_set_hash'])) {
                throw ApiException::conflict('HASH_MISMATCH', 'L\'ensemble de décisions a changé depuis l\'approbation.');
            }
            $rule = GradingRule::query()->find($jury->rule_id);
            if (! hash_equals($jury->source_hash, JuryCalculator::sourceHash($jury, $rule))) {
                throw ApiException::conflict('SOURCES_CHANGED', 'Les notes ou inscriptions ont changé : recalcul nécessaire.');
            }
            $approvals = JuryApproval::query()->where('institution_id', $jury->institution_id)->where('jury_id', $jury->id)->where('approved_hash', $hash)->get();
            if (! $approvals->contains('id', (int) $data['approval_ref'])) {
                throw ApiException::rule('APPROVAL_INVALID', 'Référence d\'approbation inconnue pour cet ensemble.', ['approval_ref' => ['Valeur inconnue.']]);
            }
            if ($approvals->contains('decision', 'refuse')) {
                throw ApiException::rule('JURY_REFUSED', 'Un membre du jury a refusé cet ensemble de décisions.');
            }
            $approvers = $approvals->where('decision', 'approve')->pluck('membership_id')->unique();
            $quorum = (int) $rule->rule_data['jury']['quorum'];
            if ($approvers->count() < $quorum) {
                throw ApiException::rule('QUORUM_NOT_REACHED', "Quorum non atteint ({$approvers->count()}/{$quorum}).");
            }
            if ($approvers->reject(fn ($m) => $m === $this->membershipId())->isEmpty()) {
                throw ApiException::rule('DISTINCT_APPROVAL_REQUIRED', 'Une approbation d\'un autre membre que le président est requise.');
            }
            $decisions = JuryDecision::query()->where('institution_id', $jury->institution_id)->where('jury_id', $jury->id)->get();
            foreach ($decisions as $decision) {
                $decision->status = $decision->decision_code === 'incomplete' ? 'withheld' : 'published';
                $decision->save();
            }
            $jury->status = 'published';
            $jury->published_at = now();
            Revision::bump($jury);
            $jury->save();
            $published = $decisions->where('status', 'published')->pluck('enrollment_id')->all();
            Outbox::emit('jury.published', "jury.{$jury->id}.published", Recipients::enrollmentUsers($jury->institution_id, $published),
                'jury_session', $jury->id, $jury->institution_id);
            Audit::record('jury.published', 'jury_session', $jury->id, ['hash' => $hash, 'source_hash' => $jury->source_hash,
                'published' => count($published), 'withheld' => $decisions->count() - count($published), 'approvals' => $approvers->values()->all()],
                institutionId: $jury->institution_id);

            return $jury;
        });

        return new JsonResponse(['jury_id' => $jury->id, 'publication_id' => $jury->id, 'status' => $jury->status]);
    }

    /** F-LMD-05 : session rectificative liée ; les décisions initiales restent publiées et consultables. */
    public function rectify(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
            'eligible_enrollment_ids' => ['required', 'array', 'min:1'],
            'eligible_enrollment_ids.*' => ['integer', 'distinct'],
            'assessment_ids' => ['present', 'array'],
            'assessment_ids.*' => ['integer', 'distinct'],
            'revision' => ['required', 'integer'],
        ]);

        $rectification = DB::transaction(function () use ($data, $id) {
            $original = $this->local(JurySession::class, $id, true);
            Revision::check($original, $data['revision']);
            if ($original->status !== 'published') {
                throw ApiException::conflict('INVALID_TRANSITION', 'Seule une session publiée peut être rectifiée.');
            }
            $i = $original->institution_id;
            $eligible = JuryDecision::query()->where('institution_id', $i)->where('jury_id', $original->id)
                ->whereIn('enrollment_id', $data['eligible_enrollment_ids'])->count();
            if ($eligible !== count($data['eligible_enrollment_ids'])) {
                throw ApiException::rule('INVALID_REFERENCE', 'Inscription absente de la session initiale.', ['eligible_enrollment_ids' => ['Valeur inconnue.']]);
            }
            $assessments = Assessment::query()->where('assessments.institution_id', $i)->whereIn('assessments.id', $data['assessment_ids'])
                ->join('course_assignments as ca', 'ca.id', '=', 'assessments.assignment_id')
                ->where('ca.class_id', $original->class_id)->where('ca.semester_id', $original->semester_id)->count();
            if ($assessments !== count($data['assessment_ids'])) {
                throw ApiException::rule('INVALID_REFERENCE', 'Évaluation hors du groupe et du semestre.', ['assessment_ids' => ['Valeur inconnue.']]);
            }
            $n = JurySession::query()->where('institution_id', $i)->where('original_jury_id', $original->id)->count() + 1;
            $rectification = JurySession::query()->create(['institution_id' => $i, 'class_id' => $original->class_id, 'semester_id' => $original->semester_id,
                'rule_id' => $original->rule_id, 'session_code' => substr($original->session_code, 0, 24)."-R{$n}", 'original_jury_id' => $original->id,
                'status' => 'draft', 'source_hash' => '', 'revision' => 1]);
            $members = JuryMember::query()->where('institution_id', $i)->where('jury_id', $original->id)->where('status', 'active')
                ->orderByRaw("`function` = 'president' desc")->orderBy('id')->pluck('membership_id')->all();
            $this->addMembers($rectification, $members);
            foreach ($data['eligible_enrollment_ids'] as $enrollmentId) {
                // Éligibilité figée : la décision vaut « pending » jusqu'au calcul.
                JuryDecision::query()->create(['institution_id' => $i, 'jury_id' => $rectification->id, 'enrollment_id' => $enrollmentId,
                    'decision_code' => 'pending', 'credits_total' => 0, 'status' => 'pending', 'revision' => 0,
                    'source_snapshot' => ['retake_assessment_ids' => array_map('intval', $data['assessment_ids'])]]);
            }
            Audit::record('jury.rectification_opened', 'jury_session', $rectification->id, ['original_jury_id' => $original->id,
                'enrollments' => $data['eligible_enrollment_ids'], 'assessments' => $data['assessment_ids']], $data['reason'], $i);

            return $rectification;
        });

        return $this->created(['rectification_jury_id' => $rectification->id, 'status' => $rectification->status, 'revision' => $rectification->revision]);
    }

    /** F-LMD-04 : décisions publiées uniquement ; une UE capitalisée n'est comptée qu'une fois (T-LMD-04). */
    public function mine(Request $request): JsonResponse
    {
        $request->validate(['year_id' => ['nullable', 'integer'], 'semester_id' => ['nullable', 'integer']]);
        $student = LocalScope::student($this->context()) ?? throw ApiException::notFound();
        $i = $student->institution_id;
        $enrollmentIds = Enrollment::query()->where('institution_id', $i)->where('student_id', $student->id)->pluck('id');
        $decisions = JuryDecision::query()->where('jury_decisions.institution_id', $i)->whereIn('jury_decisions.enrollment_id', $enrollmentIds)
            ->where('jury_decisions.status', 'published')
            ->join('jury_sessions as j', 'j.id', '=', 'jury_decisions.jury_id')
            ->join('semesters as sem', 'sem.id', '=', 'j.semester_id')
            ->when($request->query('semester_id'), fn ($q, $s) => $q->where('j.semester_id', $s))
            ->when($request->query('year_id'), fn ($q, $y) => $q->where('sem.year_id', $y))
            ->orderBy('j.published_at')
            ->get(['jury_decisions.*', 'j.semester_id', 'j.session_code', 'j.published_at', 'j.original_jury_id']);
        $units = JuryUnitResult::query()->where('jury_unit_results.institution_id', $i)->whereIn('decision_id', $decisions->pluck('id'))
            ->join('teaching_units as tu', 'tu.id', '=', 'jury_unit_results.unit_id')
            ->get(['jury_unit_results.*', 'tu.code', 'tu.name']);
        $pending = JuryDecision::query()->where('jury_decisions.institution_id', $i)->whereIn('jury_decisions.enrollment_id', $enrollmentIds)
            ->join('jury_sessions as j', 'j.id', '=', 'jury_decisions.jury_id')->whereNotNull('j.original_jury_id')
            ->where('j.status', '<>', 'published')->pluck('j.original_jury_id')->unique()->values()->all();

        $acquired = $units->groupBy('unit_id')->map(fn ($rows) => (float) $rows->max('credits_acquired'));

        return new JsonResponse([
            'decisions' => $decisions->map(fn ($d) => ['decision_id' => $d->id, 'jury_id' => $d->jury_id, 'semester_id' => $d->semester_id,
                'session_code' => $d->session_code, 'decision_code' => $d->decision_code, 'reason' => $d->reason, 'credits_total' => (float) $d->credits_total,
                'rectifies_jury_id' => $d->original_jury_id, 'retake_pending' => in_array($d->jury_id, $pending, true), 'published_at' => $d->published_at])->values()->all(),
            'unit_results' => $units->map(fn ($u) => ['decision_id' => $u->decision_id, 'unit_id' => $u->unit_id, 'code' => $u->code, 'name' => $u->name,
                'score' => $u->score === null ? null : (float) $u->score, 'credits_acquired' => (float) $u->credits_acquired, 'outcome' => $u->outcome])->values()->all(),
            'credits_summary' => ['acquired' => $acquired->sum(), 'units_counted' => $acquired->count()],
        ]);
    }

    /* ---------------------------------------------------------------- internes */

    private function assertMembers(array $membershipIds): void
    {
        $count = Membership::query()->where('institution_id', $this->institutionId())->whereIn('id', $membershipIds)->where('status', 'active')->count();
        if ($count !== count($membershipIds)) {
            throw ApiException::rule('INVALID_REFERENCE', 'Membre du jury inconnu ou inactif.', ['member_ids' => ['Rattachements actifs uniquement.']]);
        }
    }

    private function addMembers(JurySession $jury, array $membershipIds): void
    {
        foreach (array_values($membershipIds) as $index => $membershipId) {
            JuryMember::query()->create(['institution_id' => $jury->institution_id, 'jury_id' => $jury->id, 'membership_id' => $membershipId,
                'function' => $index === 0 ? 'president' : 'member', 'status' => 'active']);
        }
    }

    private function assertMember(JurySession $jury): void
    {
        $member = JuryMember::query()->where('institution_id', $jury->institution_id)->where('jury_id', $jury->id)
            ->where('membership_id', $this->membershipId())->where('status', 'active')->exists();
        if (! $member) {
            throw ApiException::forbidden('Réservé aux membres de ce jury.', 'NOT_JURY_MEMBER');
        }
    }

    /** Couverture (F-LMD-02 étapes 1-2) : lots non validés et corrections ouvertes. */
    private function anomalies(JurySession $jury): array
    {
        $assignments = DB::table('course_assignments')->where('institution_id', $jury->institution_id)
            ->where('class_id', $jury->class_id)->where('semester_id', $jury->semester_id)->pluck('id');
        $batches = DB::table('grade_batches as gb')->join('assessments as a', 'a.id', '=', 'gb.assessment_id')
            ->whereIn('a.assignment_id', $assignments)->whereIn('gb.status', ['draft', 'submitted'])->pluck('gb.id')->all();
        $corrections = DB::table('grade_corrections as gc')->join('grades as g', 'g.id', '=', 'gc.grade_id')
            ->join('grade_batches as gb', 'gb.id', '=', 'g.batch_id')->join('assessments as a', 'a.id', '=', 'gb.assessment_id')
            ->whereIn('a.assignment_id', $assignments)->where('gc.status', 'pending')->pluck('gc.id')->all();

        return ['unvalidated_batches' => $batches, 'pending_corrections' => $corrections];
    }

    private function present(JurySession $j): array
    {
        return ['id' => $j->id, 'class_id' => $j->class_id, 'semester_id' => $j->semester_id, 'rule_id' => $j->rule_id,
            'session_code' => $j->session_code, 'original_jury_id' => $j->original_jury_id, 'status' => $j->status,
            'revision' => $j->revision, 'published_at' => $j->published_at];
    }
}
