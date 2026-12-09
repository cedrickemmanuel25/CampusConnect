<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Access\InvitationAcceptance;
use App\Domain\Audit\Audit;
use App\Domain\Notifications\Outbox;
use App\Domain\Status;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\StoredFile;
use App\Models\Student;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * F-AUTH-01 : rattacher un compte à un établissement.
 *
 * La demande est un rattachement institution_users au statut « pending » (le MLD ne prévoit pas de
 * table de demande distincte) ; le dossier étudiant désigné par le matricule y est lié, et délié en
 * cas de refus. Une invitation nominative valide active directement le rattachement et le rôle
 * qu'elle accorde. La révision exposée est dérivée de updated_at (pas de colonne revision au MLD).
 */
class MembershipRequestController extends ApiController
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'institution_id' => ['required', 'integer'],
            'email' => ['required', 'string', 'email', 'max:191'],
            'matricule' => ['nullable', 'string', 'max:64', 'required_without:invitation_token'],
            'invitation_token' => ['nullable', 'string', 'max:128'],
            'evidence_file_id' => ['nullable', 'integer'],
        ]);
        $user = $request->user();
        if (mb_strtolower($data['email']) !== $user->email) {
            throw ApiException::rule('EMAIL_MISMATCH', 'L\'adresse doit être celle de votre compte.', ['email' => ['Adresse différente du compte connecté.']]);
        }
        $institution = Institution::query()->whereKey($data['institution_id'])->where('status', Status::INSTITUTION_ACTIVE)->first()
            ?? throw ApiException::rule('INSTITUTION_UNAVAILABLE', 'Cet établissement n\'accepte pas de rattachement.', ['institution_id' => ['Établissement indisponible.']]);
        if (isset($data['evidence_file_id'])
            && ! StoredFile::query()->whereKey($data['evidence_file_id'])->where('owner_user_id', $user->id)->exists()) {
            throw ApiException::rule('FILE_NOT_FOUND', 'Justificatif introuvable.', ['evidence_file_id' => ['Fichier inconnu.']]);
        }

        $membership = DB::transaction(function () use ($data, $user, $institution) {
            $membership = Membership::query()->where('institution_id', $institution->id)->where('user_id', $user->id)->lockForUpdate()->first();
            $withInvitation = ! empty($data['invitation_token']);
            if ($membership !== null) {
                match (true) {
                    $membership->status === Status::MEMBERSHIP_SUSPENDED => throw ApiException::forbidden('Votre rattachement est suspendu.', 'MEMBERSHIP_SUSPENDED'),
                    // Une invitation peut compléter un rattachement actif ou en attente (nouveau rôle, profil préparé).
                    $withInvitation => null,
                    $membership->status === Status::MEMBERSHIP_ACTIVE => throw ApiException::conflict('ALREADY_MEMBER', 'Votre compte est déjà rattaché à cet établissement.'),
                    $membership->status === Status::MEMBERSHIP_PENDING => throw ApiException::conflict('REQUEST_PENDING', 'Une demande est déjà en cours d\'examen.'),
                    default => null,
                };
            }

            if ($withInvitation) {
                $invitation = InvitationAcceptance::find($institution->id, $data['invitation_token'], lock: true)
                    ?? throw InvitationAcceptance::invalid();

                return InvitationAcceptance::accept($invitation, $user, $institution, $membership);
            }

            if ($user->email_verified_at === null) {
                throw ApiException::rule('EMAIL_NOT_VERIFIED', 'Confirmez d\'abord votre adresse e-mail.');
            }
            $student = Student::query()->where('institution_id', $institution->id)->where('matricule', $data['matricule'])->lockForUpdate()->first()
                ?? throw ApiException::rule('STUDENT_NOT_FOUND', 'Aucun dossier ne correspond à ce matricule.', ['matricule' => ['Matricule inconnu dans cet établissement.']]);

            $membership ??= new Membership(['institution_id' => $institution->id, 'user_id' => $user->id]);
            $membership->status = Status::MEMBERSHIP_PENDING;
            $membership->save();

            if ($student->membership_id !== null && $student->membership_id !== $membership->id) {
                // T-AUTH-01 : un matricule ne peut être rattaché deux fois dans le même établissement.
                throw ApiException::conflict('MATRICULE_ALREADY_LINKED', 'Ce dossier est déjà rattaché à un compte.');
            }
            $student->membership_id = $membership->id;
            $student->save();

            Audit::record('membership.requested', 'membership', $membership->id, [
                'student_id' => $student->id, 'evidence_file_id' => $data['evidence_file_id'] ?? null,
            ], institutionId: $institution->id);

            return $membership;
        });

        return $this->created(['request_id' => $membership->id, 'status' => $membership->status]);
    }

    /**
     * Suivi de ses propres demandes (ACC-08). Route secondaire hors catalogue (KNOWN_ISSUES G).
     * Ne révèle aucune donnée du dossier scolaire : statut, établissement, dates et motif communiqué.
     */
    public function mine(Request $request): JsonResponse
    {
        $memberships = Membership::query()->where('user_id', $request->user()->id)
            ->with('institution')->orderByDesc('updated_at')->get();
        $logs = AuditLog::query()->where('object_type', 'membership')->whereIn('object_id', $memberships->pluck('id'))
            ->whereIn('action', ['membership.requested', 'membership.approved', 'membership.refused', 'invitation.accepted'])
            ->orderBy('id')->get()->groupBy('object_id');

        return new JsonResponse(['items' => $memberships->map(function (Membership $m) use ($logs) {
            $events = $logs->get($m->id, collect());
            $requested = $events->where('action', 'membership.requested')->last();
            $decision = $events->whereIn('action', ['membership.approved', 'membership.refused'])
                ->filter(fn ($e) => $requested === null || $e->id > $requested->id)->last();

            return [
                'request_id' => $m->id,
                'reference' => sprintf('RAT-%s-%04d', $m->created_at->format('Y'), $m->id),
                'status' => $m->status,
                'institution' => ['id' => $m->institution_id, 'name' => $m->institution?->name],
                'requested_at' => self::iso($requested?->created_at ?? $m->created_at),
                'decided_at' => self::iso($decision?->created_at),
                'reason' => $m->status === Status::MEMBERSHIP_REFUSED ? $decision?->reason : null,
                'updated_at' => self::iso($m->updated_at),
            ];
        })->values()]);
    }

    private static function iso($date): ?string
    {
        return $date?->copy()->utc()->format('Y-m-d\TH:i:s.v\Z');
    }

    /** Liste des demandes à examiner (complément secondaire de F-AUTH-01, §11.8). */
    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status', Status::MEMBERSHIP_PENDING);
        $query = $this->localQuery(Membership::class)
            ->when(in_array($status, [Status::MEMBERSHIP_PENDING, Status::MEMBERSHIP_REFUSED, Status::MEMBERSHIP_ACTIVE], true),
                fn (Builder $q) => $q->where('status', $status))
            ->with('user')
            ->orderBy('id');

        return new JsonResponse(Paginator::cursor($query, $request, function (Membership $m) {
            $student = Student::query()->where('institution_id', $m->institution_id)->where('membership_id', $m->id)->first();

            return [
                'id' => $m->id,
                'status' => $m->status,
                'revision' => self::revisionOf($m),
                'account' => ['first_name' => $m->user->first_name, 'last_name' => $m->user->last_name, 'email' => $m->user->email],
                'student' => $student ? [
                    'id' => $student->id, 'matricule' => $student->matricule,
                    'first_name' => $student->first_name, 'last_name' => $student->last_name,
                ] : null,
                'requested_at' => $m->updated_at,
            ];
        }));
    }

    public function decide(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,refuse'],
            'reason' => ['required_if:decision,refuse', 'nullable', 'string', 'max:2000'],
            'revision' => ['required', 'integer'],
        ]);

        $membership = DB::transaction(function () use ($data, $id) {
            /** @var Membership $membership */
            $membership = $this->local(Membership::class, $id, lock: true);
            if (self::revisionOf($membership) !== (int) $data['revision']) {
                throw ApiException::revisionConflict(self::revisionOf($membership));
            }
            if ($membership->status !== Status::MEMBERSHIP_PENDING) {
                throw ApiException::conflict('INVALID_STATE', 'Cette demande a déjà été traitée.');
            }
            $student = Student::query()->where('institution_id', $membership->institution_id)
                ->where('membership_id', $membership->id)->lockForUpdate()->first();

            if ($data['decision'] === 'approve') {
                if ($student === null) {
                    throw ApiException::rule('NO_STUDENT_RECORD', 'Aucun dossier étudiant n\'est lié à cette demande.');
                }
                $membership->status = Status::MEMBERSHIP_ACTIVE;
                InvitationAcceptance::grantRole($membership, 'student');
            } else {
                $membership->status = Status::MEMBERSHIP_REFUSED;
                if ($student !== null) {
                    $student->membership_id = null;
                    $student->save();
                }
            }
            $membership->save();

            Audit::record('membership.'.$data['decision'].'d', 'membership', $membership->id,
                ['student_id' => $student?->id], $data['reason'] ?? null, $membership->institution_id);
            Outbox::emit('membership.decided', "membership.{$membership->id}.decided.{$membership->status}",
                [$membership->user_id], 'membership', $membership->id, $membership->institution_id);

            return $membership;
        });

        return new JsonResponse(['id' => $membership->id, 'status' => $membership->status, 'revision' => self::revisionOf($membership)]);
    }

    public static function revisionOf(Membership $membership): int
    {
        return (int) $membership->updated_at->format('Uu');
    }
}
