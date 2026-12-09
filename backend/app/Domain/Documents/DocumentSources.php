<?php

namespace App\Domain\Documents;

use App\Models\AcademicYear;
use App\Models\Assessment;
use App\Models\ClassGroup;
use App\Models\CourseAssignment;
use App\Models\Curriculum;
use App\Models\CurriculumSubject;
use App\Models\DocumentTemplate;
use App\Models\Enrollment;
use App\Models\GradingRule;
use App\Models\JuryDecision;
use App\Models\JurySession;
use App\Models\Program;
use App\Models\ResultPublication;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Support\Api\ApiException;
use Carbon\CarbonImmutable;

/**
 * RG-32 — chaque type de document dépend d'une source approuvée : certificat ← inscription,
 * relevé ← résultats publiés, attestation de réussite ← décision de jury publiée, convocation ←
 * épreuve planifiée, carte ← validité d'inscription, attestation de stage ← preuve validée.
 * Le diplôme officiel est hors émission automatique (F-DOC-01).
 *
 * resolve() contrôle l'éligibilité puis fige les données (source_snapshot, RG-33) : seules ces
 * données figées alimentent le PDF, jamais une relecture ultérieure de la base (T-DOC-01).
 */
final class DocumentSources
{
    /** type de document → source requise (RG-32). */
    public const TYPES = [
        'certificate' => 'enrollment',
        'transcript' => 'result_publication',
        'success_attestation' => 'jury_decision',
        'convocation' => 'assessment',
        'card' => 'enrollment',
        'internship_attestation' => 'internship_proof',
    ];

    private const IDENTITY = ['student_name', 'matricule', 'program', 'class', 'academic_year'];

    /** Champs autorisés par source (F-DOC-01 « champs autorisés »). */
    public const FIELDS = [
        'enrollment' => [...self::IDENTITY, 'starts_on', 'ends_on'],
        'result_publication' => [...self::IDENTITY, 'semester', 'subjects', 'average', 'credits_acquired', 'credits_total', 'published_at'],
        'jury_decision' => [...self::IDENTITY, 'semester', 'session_code', 'decision_code', 'credits_total', 'published_at'],
        'assessment' => [...self::IDENTITY, 'assessment_title', 'subject', 'opens_at', 'duration_minutes'],
        'internship_proof' => self::IDENTITY,
    ];

    /**
     * @return array{source_type:string, source_id:int, snapshot:array<string,mixed>, expires_at:?CarbonImmutable}
     */
    public static function resolve(DocumentTemplate $template, Enrollment $enrollment, string $sourceType, int $sourceId): array
    {
        $required = self::TYPES[$template->type] ?? null;
        if ($required === null || $sourceType !== $required || $template->required_source !== $required) {
            throw ApiException::rule('SOURCE_TYPE_MISMATCH', 'Ce type de document exige une autre source.', ['source_type' => ["Source attendue : {$required}."]]);
        }

        $i = $enrollment->institution_id;
        [$data, $sourceRevision] = match ($required) {
            'enrollment' => self::fromEnrollment($enrollment, $sourceId),
            'result_publication' => self::fromPublication($enrollment, $sourceId),
            'jury_decision' => self::fromJury($enrollment, $sourceId),
            'assessment' => self::fromAssessment($enrollment, $sourceId),
            // Aucune table de preuve de stage validée dans le MLD : émission impossible (KNOWN_ISSUES).
            'internship_proof' => throw ApiException::rule('SOURCE_UNAVAILABLE', 'Aucune preuve de stage validée ne peut être rattachée pour l’instant.'),
        };

        $snapshot = [
            'template' => ['id' => $template->id, 'type' => $template->type, 'revision' => $template->revision],
            'source' => ['type' => $required, 'id' => $sourceId, 'revision' => $sourceRevision],
            'data' => self::identity($enrollment) + $data,
        ];

        return [
            'source_type' => $required,
            'source_id' => $sourceId,
            'snapshot' => $snapshot,
            'expires_at' => self::expiry($template, $enrollment, $i),
        ];
    }

    /** @return array{0:array<string,mixed>,1:?int} */
    private static function fromEnrollment(Enrollment $enrollment, int $sourceId): array
    {
        if ($sourceId !== $enrollment->id) {
            throw ApiException::rule('SOURCE_MISMATCH', 'La source doit être l’inscription concernée.', ['source_id' => ['Inscription différente.']]);
        }
        if ($enrollment->status !== 'active') {
            throw ApiException::rule('NOT_ELIGIBLE', 'L’inscription n’est pas valide.', ['enrollment_id' => ['Inscription non active.']]);
        }

        return [['starts_on' => $enrollment->starts_on?->format('Y-m-d'), 'ends_on' => $enrollment->ends_on?->format('Y-m-d')], null];
    }

    private static function fromPublication(Enrollment $enrollment, int $sourceId): array
    {
        $publication = ResultPublication::query()->where('institution_id', $enrollment->institution_id)
            ->where('enrollment_id', $enrollment->id)->find($sourceId)
            ?? throw ApiException::rule('SOURCE_MISMATCH', 'Publication de résultats introuvable pour cette inscription.', ['source_id' => ['Source invalide.']]);
        $latest = (int) ResultPublication::query()->where('institution_id', $enrollment->institution_id)
            ->where('enrollment_id', $enrollment->id)->where('semester_id', $publication->semester_id)->max('revision');
        if ($publication->revision !== $latest) {
            throw ApiException::rule('SOURCE_SUPERSEDED', 'Une publication plus récente remplace cette source.', ['source_id' => ['Publication remplacée.']]);
        }
        $result = $publication->result_data ?? [];

        return [[
            'semester' => Semester::query()->whereKey($publication->semester_id)->value('code'),
            'subjects' => array_map(fn ($s) => ['name' => $s['name'] ?? null, 'value' => $s['value'] ?? null, 'status' => $s['status'] ?? null],
                $result['subjects'] ?? []),
            'average' => $result['period']['average'] ?? null,
            'credits_acquired' => $result['period']['credits_acquired'] ?? null,
            'credits_total' => $result['period']['credits_total'] ?? null,
            'published_at' => $publication->published_at?->format('Y-m-d'),
        ], $publication->revision];
    }

    private static function fromJury(Enrollment $enrollment, int $sourceId): array
    {
        $i = $enrollment->institution_id;
        $decision = JuryDecision::query()->where('institution_id', $i)->where('enrollment_id', $enrollment->id)
            ->where('status', 'published')->find($sourceId)
            ?? throw ApiException::rule('SOURCE_MISMATCH', 'Décision de jury publiée introuvable pour cette inscription.', ['source_id' => ['Source invalide.']]);
        $jury = JurySession::query()->where('institution_id', $i)->findOrFail($decision->jury_id);

        // Une décision rectifiée et republiée remplace la décision d'origine.
        $root = $jury->original_jury_id ?? $jury->id;
        $newer = JuryDecision::query()->where('jury_decisions.institution_id', $i)->where('jury_decisions.enrollment_id', $enrollment->id)
            ->where('jury_decisions.status', 'published')->where('jury_decisions.id', '<>', $decision->id)
            ->join('jury_sessions as j', 'j.id', '=', 'jury_decisions.jury_id')
            ->where(fn ($q) => $q->where('j.id', $root)->orWhere('j.original_jury_id', $root))
            ->where('j.published_at', '>', $jury->published_at)->exists();
        if ($newer) {
            throw ApiException::rule('SOURCE_SUPERSEDED', 'Une décision rectificative remplace cette décision.', ['source_id' => ['Décision remplacée.']]);
        }

        // Attestation de réussite : uniquement le code « réussite » du règlement approuvé.
        $rule = GradingRule::query()->where('institution_id', $i)->find($jury->rule_id);
        $passCode = $rule?->rule_data['jury']['decision_codes']['pass'] ?? null;
        if ($passCode === null || $decision->decision_code !== $passCode) {
            throw ApiException::rule('NOT_ELIGIBLE', 'La décision publiée ne correspond pas à une réussite.', ['source_id' => ['Décision non admise.']]);
        }

        return [[
            'semester' => Semester::query()->whereKey($jury->semester_id)->value('code'),
            'session_code' => $jury->session_code,
            'decision_code' => $decision->decision_code,
            'credits_total' => (float) $decision->credits_total,
            'published_at' => $jury->published_at?->format('Y-m-d'),
        ], $decision->revision];
    }

    private static function fromAssessment(Enrollment $enrollment, int $sourceId): array
    {
        $i = $enrollment->institution_id;
        $assessment = Assessment::query()->where('institution_id', $i)->find($sourceId)
            ?? throw ApiException::rule('SOURCE_MISMATCH', 'Épreuve introuvable.', ['source_id' => ['Source invalide.']]);
        $assignment = CourseAssignment::query()->where('institution_id', $i)->find($assessment->assignment_id);
        if ($assignment === null || $assignment->class_id !== $enrollment->class_id || $enrollment->status !== 'active') {
            throw ApiException::rule('NOT_ELIGIBLE', 'Cette épreuve ne concerne pas l’inscription.', ['source_id' => ['Épreuve hors classe.']]);
        }
        if ($assessment->status !== 'published' || $assessment->opens_at === null || $assessment->opens_at->isPast()) {
            throw ApiException::rule('NOT_ELIGIBLE', 'L’épreuve n’est pas planifiée à venir.', ['source_id' => ['Épreuve non planifiée.']]);
        }
        $subjectId = CurriculumSubject::query()->whereKey($assignment->curriculum_subject_id)->value('subject_id');

        return [[
            'assessment_title' => $assessment->title,
            'subject' => Subject::query()->whereKey($subjectId)->value('name'),
            'opens_at' => $assessment->opens_at->format('Y-m-d H:i'),
            'duration_minutes' => $assessment->duration_minutes,
        ], null];
    }

    /** @return array<string,mixed> */
    private static function identity(Enrollment $enrollment): array
    {
        $student = Student::query()->findOrFail($enrollment->student_id);
        $class = ClassGroup::query()->findOrFail($enrollment->class_id);
        $programId = Curriculum::query()->whereKey($class->curriculum_id)->value('program_id');

        return [
            'student_name' => trim($student->first_name.' '.$student->last_name),
            'matricule' => $student->matricule,
            'program' => Program::query()->whereKey($programId)->value('name'),
            'class' => $class->code,
            'academic_year' => AcademicYear::query()->whereKey($class->year_id)->value('code'),
        ];
    }

    /**
     * validity_policy : {"mode":"none"} | {"mode":"months","months":n} | {"mode":"enrollment_end"}
     * (proposition, KNOWN_ISSUES). La fin d'inscription vaut ends_on, sinon fin de l'année.
     */
    private static function expiry(DocumentTemplate $template, Enrollment $enrollment, int $i): ?CarbonImmutable
    {
        $policy = $template->validity_policy ?? [];

        return match ($policy['mode'] ?? 'none') {
            'months' => CarbonImmutable::now()->addMonths((int) $policy['months'])->endOfDay(),
            'enrollment_end' => CarbonImmutable::parse($enrollment->ends_on
                ?? AcademicYear::query()->where('institution_id', $i)
                    ->whereKey(ClassGroup::query()->whereKey($enrollment->class_id)->value('year_id'))->value('ends_on'))->endOfDay(),
            default => null,
        };
    }

    /** @return list<string> message d'erreur par champ, vide si valide */
    public static function validatePolicy(mixed $policy): array
    {
        if (! is_array($policy) || ! in_array($policy['mode'] ?? null, ['none', 'months', 'enrollment_end'], true)) {
            return ['mode attendu : none, months ou enrollment_end.'];
        }
        if ($policy['mode'] === 'months' && (! is_int($policy['months'] ?? null) || $policy['months'] < 1 || $policy['months'] > 120)) {
            return ['months doit être un entier entre 1 et 120.'];
        }

        return [];
    }
}
