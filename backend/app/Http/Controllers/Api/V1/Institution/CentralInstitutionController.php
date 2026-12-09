<?php

namespace App\Http\Controllers\Api\V1\Institution;

use App\Domain\Audit\Audit;
use App\Domain\Notifications\Outbox;
use App\Domain\Status;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Membership;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\StoredFile;
use App\Models\User;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use App\Support\Api\Revision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * F-INST-01 à F-INST-03 (central) : dossier d'établissement, décision d'ouverture, statut.
 * Cycle RG-03 : brouillon → en attente → actif ou refusé ; refus corrigé et resoumis ;
 * actif ↔ suspendu ; archivage. La suspension bloque les accès locaux sans détruire de données.
 */
class CentralInstitutionController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = Institution::query()
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($t, '%_').'%')->orWhere('code', $t)))
            ->orderBy('id');

        return new JsonResponse(Paginator::cursor($query, $request, fn (Institution $i) => $this->present($i)));
    }

    public function show(int $id): JsonResponse
    {
        return new JsonResponse($this->present(Institution::query()->findOrFail($id)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:191'],
            'type' => ['required', 'string', 'max:32'],
            'city' => ['required', 'string', 'max:100'],
            'contact_email' => ['required', 'email', 'max:191'],
            'evidence_file_ids' => ['present', 'array', 'max:20'],
            'evidence_file_ids.*' => ['integer', 'distinct'],
        ]);
        $this->assertOwnFiles($request, $data['evidence_file_ids']);

        $institution = DB::transaction(function () use ($data) {
            if (Institution::query()->where('code', $data['code'])->exists()) {
                throw ApiException::rule('DUPLICATE_CODE', 'Ce code d\'établissement existe déjà.', ['code' => ['Code déjà utilisé.']]);
            }
            $institution = Institution::query()->create([
                'code' => $data['code'], 'name' => $data['name'], 'type' => $data['type'], 'city' => $data['city'],
                'contact_email' => mb_strtolower($data['contact_email']), 'status' => Status::INSTITUTION_DRAFT,
            ]);
            Audit::record('institution.created', 'institution', $institution->id, ['evidence_file_ids' => $data['evidence_file_ids']]);

            return $institution;
        });

        return $this->created(['id' => $institution->id, 'status' => $institution->status, 'revision' => Revision::stamp($institution)]);
    }

    /** F-INST-02 : approuver (activation + paramètres + référent, en une transaction), refuser ou renvoyer. */
    public function decide(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,refuse,return'],
            'reason' => ['required', 'string', 'max:2000'],
            'referent_user_id' => ['required_if:decision,approve', 'nullable', 'integer'],
        ]);

        $institution = DB::transaction(function () use ($data, $id, $request) {
            $institution = Institution::query()->lockForUpdate()->findOrFail($id);
            if ($institution->status !== Status::INSTITUTION_PENDING) {
                throw ApiException::conflict('INVALID_STATE', 'Seul un dossier en attente peut être décidé.');
            }
            $author = AuditLog::query()->where('action', 'institution.created')->where('object_id', $institution->id)->value('actor_id');
            if ($author !== null && $author === $request->user()->id) {
                throw ApiException::forbidden('La décision exige un approbateur distinct de l\'auteur du dossier.', 'DISTINCT_APPROVER_REQUIRED');
            }

            if ($data['decision'] === 'approve') {
                $referent = User::query()->whereKey($data['referent_user_id'])->where('status', User::STATUS_ACTIVE)->first()
                    ?? throw ApiException::rule('REFERENT_INVALID', 'Le référent doit être un compte actif.', ['referent_user_id' => ['Compte introuvable ou inactif.']]);
                $institution->status = Status::INSTITUTION_ACTIVE;
                InstitutionSetting::query()->firstOrCreate(['institution_id' => $institution->id], [
                    'timezone' => config('campus.timezone_default'), 'settings' => [],
                ]);
                $membership = Membership::query()->firstOrCreate(
                    ['institution_id' => $institution->id, 'user_id' => $referent->id], ['status' => Status::MEMBERSHIP_ACTIVE]);
                $membership->update(['status' => Status::MEMBERSHIP_ACTIVE]);
                RoleAssignment::query()->create([
                    'institution_id' => $institution->id, 'membership_id' => $membership->id,
                    'role_id' => Role::query()->where('code', 'institution_admin')->value('id'),
                ]);
                Outbox::emit('institution.activated', "institution.{$institution->id}.activated", [$referent->id],
                    'institution', $institution->id, $institution->id);
            } else {
                $institution->status = $data['decision'] === 'refuse' ? Status::INSTITUTION_REFUSED : Status::INSTITUTION_DRAFT;
            }
            $institution->save();
            Audit::record('institution.decision.'.$data['decision'], 'institution', $institution->id,
                ['referent_user_id' => $data['referent_user_id'] ?? null], $data['reason'], $institution->id);

            return $institution;
        });

        return new JsonResponse(['id' => $institution->id, 'status' => $institution->status, 'revision' => Revision::stamp($institution)]);
    }

    /** F-INST-03 : soumission (brouillon/refusé → en attente), suspension, réactivation, archivage. */
    public function update(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:pending,active,suspended,archived'],
            'reason' => ['required', 'string', 'max:2000'],
            'revision' => ['required', 'integer'],
        ]);
        $context = $this->context();

        $institution = DB::transaction(function () use ($data, $id, $context) {
            $institution = Institution::query()->lockForUpdate()->findOrFail($id);
            Revision::checkStamp($institution, $data['revision']);
            $from = $institution->status;
            $to = $data['status'];
            $allowed = [
                Status::INSTITUTION_DRAFT => [Status::INSTITUTION_PENDING],
                Status::INSTITUTION_REFUSED => [Status::INSTITUTION_PENDING],
                Status::INSTITUTION_ACTIVE => [Status::INSTITUTION_SUSPENDED],
                Status::INSTITUTION_SUSPENDED => [Status::INSTITUTION_ACTIVE, Status::INSTITUTION_ARCHIVED],
            ];
            if (! in_array($to, $allowed[$from] ?? [], true)) {
                throw ApiException::conflict('INVALID_TRANSITION', "Transition {$from} → {$to} non autorisée.");
            }
            // Soumettre relève de la gestion du dossier ; suspendre/réactiver/archiver est une décision.
            $needed = $to === Status::INSTITUTION_PENDING ? 'institution.manage' : 'institution.decide';
            if (! $context->can($needed)) {
                throw ApiException::forbidden();
            }
            $institution->status = $to;
            $institution->save();
            Audit::record('institution.status', 'institution', $institution->id, ['from' => $from, 'to' => $to], $data['reason'], $institution->id);

            return $institution;
        });

        return new JsonResponse(['id' => $institution->id, 'status' => $institution->status, 'revision' => Revision::stamp($institution)]);
    }

    private function present(Institution $i): array
    {
        return [
            'id' => $i->id, 'code' => $i->code, 'name' => $i->name, 'type' => $i->type, 'city' => $i->city,
            'contact_email' => $i->contact_email, 'status' => $i->status, 'revision' => Revision::stamp($i),
            'created_at' => $i->created_at,
        ];
    }

    /** @param list<int> $ids */
    private function assertOwnFiles(Request $request, array $ids): void
    {
        if ($ids === []) {
            return;
        }
        $count = StoredFile::query()->whereIn('id', $ids)->where('owner_user_id', $request->user()->id)->count();
        if ($count !== count($ids)) {
            throw ApiException::rule('FILE_NOT_FOUND', 'Un justificatif est introuvable.', ['evidence_file_ids' => ['Fichier inconnu.']]);
        }
    }
}
