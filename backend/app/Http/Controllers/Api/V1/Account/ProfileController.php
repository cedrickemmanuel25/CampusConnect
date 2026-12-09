<?php

namespace App\Http\Controllers\Api\V1\Account;

use App\Domain\Audit\Audit;
use App\Domain\Files\FileStore;
use App\Domain\Status;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Http\Controllers\Api\V1\Files\FileController;
use App\Models\StoredFile;
use App\Models\User;
use App\Notifications\VerifyEmailLink;
use App\Support\Api\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * ACC-09 Profil et sécurité (F-AUTH-03) — routes secondaires hors catalogue (KNOWN_ISSUES §H).
 *
 * Le titulaire modifie seulement ses coordonnées (adresse e-mail, téléphone) et sa photo : nom,
 * références et rôles sont gérés par le service habilité (maquette : « Informations protégées »).
 * Une nouvelle adresse doit être confirmée de nouveau. Les données institutionnelles sont lues
 * en lecture seule, références masquées.
 */
class ProfileController extends ApiController
{
    /** Types d'image acceptés pour la photo de profil. */
    private const AVATAR_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    /** GET /me/profile : identité, coordonnées et photo (URL temporaire signée). */
    public function show(Request $request): JsonResponse
    {
        return new JsonResponse(['profile' => self::present($request->user())]);
    }

    /** PATCH /me/profile : adresse e-mail et/ou téléphone. */
    public function update(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate([
            'email' => ['sometimes', 'required', 'string', 'email:rfc', 'max:191', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32', 'regex:/^\+?[0-9 ().-]{6,32}$/'],
        ], [
            'email.unique' => 'Cette adresse est déjà utilisée.',
            'email.email' => 'Renseignez une adresse e-mail valide.',
            'phone.regex' => 'Renseignez un numéro de téléphone valide.',
        ]);
        $emailChanged = array_key_exists('email', $data) && mb_strtolower($data['email']) !== mb_strtolower($user->email);
        DB::transaction(function () use ($user, $data, $emailChanged) {
            if (array_key_exists('phone', $data)) {
                $user->phone = $data['phone'] === null || trim($data['phone']) === '' ? null : trim($data['phone']);
            }
            if ($emailChanged) {
                // La nouvelle adresse sert d'identifiant : elle doit être confirmée de nouveau.
                $user->email = $data['email'];
                $user->email_verified_at = null;
            }
            $changed = array_keys($user->getDirty());
            $user->save();
            if ($changed !== []) {
                Audit::record('account.profile_updated', 'user', $user->id, ['fields' => array_values(array_diff($changed, ['updated_at']))], actorId: $user->id);
            }
        });
        if ($emailChanged) {
            $user->notify(new VerifyEmailLink(EmailVerificationController::tokenFor($user, time() + 86400)));
        }

        return new JsonResponse(['profile' => self::present($user->refresh()), 'email_verification_sent' => $emailChanged]);
    }

    /** PUT /me/avatar : photo choisie parmi les fichiers analysés du compte (POST /me/files). */
    public function avatar(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate(['file_id' => ['required', 'integer']]);
        $file = StoredFile::query()->whereKey($data['file_id'])->where('owner_user_id', $user->id)
            ->where('scan_status', FileStore::CLEAN)->first();
        if ($file === null) {
            throw ApiException::rule('FILE_NOT_FOUND', 'Fichier introuvable.', ['file_id' => ['Valeur inconnue.']]);
        }
        if (! in_array($file->mime, self::AVATAR_MIMES, true)) {
            throw ApiException::rule('AVATAR_TYPE', 'Choisissez une image JPG, PNG ou WebP.', ['file_id' => ['Type non accepté.']]);
        }
        $user->forceFill(['avatar_file_id' => $file->id])->save();
        Audit::record('account.avatar_updated', 'user', $user->id, ['file_id' => $file->id], actorId: $user->id);

        return new JsonResponse(['profile' => self::present($user)]);
    }

    /** DELETE /me/avatar */
    public function removeAvatar(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->avatar_file_id !== null) {
            $user->forceFill(['avatar_file_id' => null])->save();
            Audit::record('account.avatar_removed', 'user', $user->id, actorId: $user->id);
        }

        return new JsonResponse(['profile' => self::present($user)]);
    }

    /**
     * GET /me/memberships : rattachements actifs en lecture seule (« Rattachement institutionnel »).
     * Matricule et référence professionnelle masqués (4 derniers caractères), rôles actifs.
     */
    public function memberships(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $rows = DB::table('institution_users as m')->join('institutions as i', 'i.id', '=', 'm.institution_id')
            ->where('m.user_id', $userId)->where('m.status', Status::MEMBERSHIP_ACTIVE)
            ->orderBy('i.name')->get(['m.id', 'm.institution_id', 'i.name']);

        return new JsonResponse(['items' => $rows->map(function ($m) {
            $roles = DB::table('role_assignments as ra')->join('roles as r', 'r.id', '=', 'ra.role_id')
                ->where('ra.institution_id', $m->institution_id)->where('ra.membership_id', $m->id)
                ->where(fn ($q) => $q->whereNull('ra.expires_at')->orWhere('ra.expires_at', '>', now()))
                ->orderBy('r.label')->pluck('r.label')->unique()->values()->all();
            $student = DB::table('students')->where('institution_id', $m->institution_id)->where('membership_id', $m->id)->first(['id', 'matricule']);
            $teacher = $student ? null : DB::table('teachers')->where('institution_id', $m->institution_id)->where('membership_id', $m->id)->first(['professional_code', 'speciality']);
            $program = null;
            if ($student) {
                $program = DB::table('enrollments as e')->join('classes as c', 'c.id', '=', 'e.class_id')
                    ->join('curricula as cu', 'cu.id', '=', 'c.curriculum_id')->join('programs as p', 'p.id', '=', 'cu.program_id')
                    ->join('academic_levels as l', 'l.id', '=', 'cu.level_id')
                    ->where('e.institution_id', $m->institution_id)->where('e.student_id', $student->id)->where('e.status', 'active')
                    ->orderByDesc('e.starts_on')->selectRaw("concat(l.name, ' · ', p.name) as label")->value('label');
            }

            return [
                'institution' => ['id' => (int) $m->institution_id, 'name' => $m->name],
                'kind' => $student ? 'student' : ($teacher ? 'teacher' : 'member'),
                'reference' => self::mask($student->matricule ?? $teacher?->professional_code),
                'program' => $program,
                'speciality' => $teacher?->speciality,
                'roles' => $roles,
            ];
        })->all()]);
    }

    /** « •••• 2026 » : seuls les 4 derniers caractères restent visibles. */
    private static function mask(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return '•••• '.mb_substr($value, -4);
    }

    /** @return array<string, mixed> */
    public static function present(User $user): array
    {
        $avatar = null;
        if ($user->avatar_file_id !== null) {
            $file = StoredFile::query()->whereKey($user->avatar_file_id)->where('scan_status', FileStore::CLEAN)->first();
            $avatar = $file ? FileController::temporaryUrl($file) : null;
        }

        return [
            'id' => $user->id,
            'email' => $user->email,
            'email_verified' => $user->email_verified_at !== null,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'phone' => $user->phone,
            'avatar' => $avatar,
        ];
    }
}
