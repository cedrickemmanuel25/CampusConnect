<?php

namespace App\Http\Controllers\Api\V1\PublicSite;

use App\Domain\Audit\Audit;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\Institution;
use App\Models\PublicContactRequest;
use App\Models\PublicInstitutionProfile;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use App\Support\Api\Revision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * F-PUB-01 à F-PUB-03 — Frontière publique (RG-18). Projection explicite : fiche publiée d'un
 * établissement actif (nom d'affichage, ville, type, description, logo public). Aucune donnée
 * scolaire, clé privée ni contact personnel. Une suspension retire la fiche immédiatement
 * (filtre à la lecture). Demandes de contact : débit limité, une seule demande par clé
 * idempotente, aucune lecture publique par référence, aucune création automatique de compte.
 */
class PublicSiteController extends ApiController
{
    public const CONTACT_KINDS = ['demo', 'partnership', 'information', 'other'];

    public function index(Request $request): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100'], 'city' => ['nullable', 'string', 'max:100']]);
        $query = $this->published()
            ->when($request->query('city'), fn ($q, $c) => $q->where('i.city', $c))
            ->when($request->query('q'), fn ($q, $t) => $q->where('i.name', 'like', '%'.addcslashes($t, '%_\\').'%'))
            ->select(['public_institution_profiles.*', 'i.name', 'i.city', 'i.type']);

        return new JsonResponse(Paginator::cursor($query, $request, fn ($p) => $this->project($p), 'public_items'));
    }

    public function show(string $slug): JsonResponse
    {
        $profile = $this->published()->where('public_institution_profiles.slug', $slug)
            ->first(['public_institution_profiles.*', 'i.name', 'i.city', 'i.type']) ?? throw ApiException::notFound();

        return new JsonResponse(['public_profile' => $this->project($profile)]);
    }

    public function contact(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'email' => ['required', 'email', 'max:191'],
            'type' => ['required', Rule::in(self::CONTACT_KINDS)],
            'organisation' => ['nullable', 'string', 'max:191'],
            'function' => ['nullable', 'string', 'max:191'],
            'message' => ['required', 'string', 'max:5000'],
        ]);
        $key = $request->headers->get('Idempotency-Key');
        if ($key === null || ! preg_match('/^[A-Za-z0-9._:-]{8,100}$/', $key)) {
            throw ApiException::rule('IDEMPOTENCY_KEY_REQUIRED', 'Clé d\'idempotence requise.', ['Idempotency-Key' => ['En-tête requis (8 à 100 caractères).']]);
        }
        $keyHash = hash('sha256', $key);
        $payloadHash = hash('sha256', json_encode($data));

        [$contact, $created] = DB::transaction(function () use ($data, $keyHash, $payloadHash) {
            $existing = PublicContactRequest::query()->where('request_key_hash', $keyHash)->lockForUpdate()->first();
            if ($existing !== null) {
                if (! hash_equals($existing->payload_hash, $payloadHash)) {
                    throw ApiException::conflict('IDEMPOTENCY_KEY_REUSED', 'Cette clé a déjà servi pour une autre demande.');
                }

                return [$existing, false];
            }
            do {
                $reference = 'CT-'.strtoupper(Str::random(10));
            } while (PublicContactRequest::query()->where('reference', $reference)->exists());
            $contact = PublicContactRequest::query()->create(['reference' => $reference, 'request_key_hash' => $keyHash, 'payload_hash' => $payloadHash,
                'name' => $data['name'], 'email' => $data['email'], 'organization' => $data['organisation'] ?? null, 'job_title' => $data['function'] ?? null,
                'kind' => $data['type'], 'message' => $data['message'], 'status' => 'new', 'revision' => 1]);
            // Journal sans message ni adresse en clair (RG-18).
            Audit::record('public.contact_received', 'public_contact_request', $contact->id, ['kind' => $contact->kind]);

            return [$contact, true];
        });

        return new JsonResponse(['reference' => $contact->reference], $created ? 201 : 200);
    }

    /* ---------------------------------------------------------------- central */

    public function upsertProfile(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'description' => ['required', 'string', 'max:5000'],
            'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'asset_key' => ['nullable', 'string', 'max:191'],
            'action' => ['required', Rule::in(['save_draft', 'publish', 'withdraw'])],
            'revision' => ['required', 'integer', 'min:0'],
        ]);

        $profile = DB::transaction(function () use ($data, $id, $request) {
            $institution = Institution::query()->whereKey(ctype_digit($id) ? (int) $id : 0)->lockForUpdate()->first() ?? throw ApiException::notFound();
            $profile = PublicInstitutionProfile::query()->where('institution_id', $institution->id)->lockForUpdate()->first();
            if ((int) ($profile?->revision ?? 0) !== (int) $data['revision']) {
                throw ApiException::revisionConflict((int) ($profile?->revision ?? 0));
            }
            if (PublicInstitutionProfile::query()->where('slug', $data['slug'])->where('institution_id', '<>', $institution->id)->exists()) {
                throw ApiException::rule('DUPLICATE_SLUG', 'Adresse publique déjà utilisée.', ['slug' => ['Valeur déjà prise.']]);
            }
            if ($data['action'] === 'publish' && $institution->status !== 'active') {
                throw ApiException::rule('INSTITUTION_INACTIVE', 'Seul un établissement actif peut être publié.');
            }
            $profile ??= new PublicInstitutionProfile(['institution_id' => $institution->id, 'revision' => 0]);
            $profile->fill(['slug' => $data['slug'], 'description' => $data['description'], 'public_asset_key' => $data['asset_key'] ?? null,
                'status' => ['save_draft' => 'draft', 'publish' => 'published', 'withdraw' => 'withdrawn'][$data['action']]]);
            if ($data['action'] === 'publish') {
                $profile->published_by = $request->user()->id;
                $profile->published_at = now();
            }
            Revision::bump($profile);
            $profile->save();
            Audit::record('public.profile_'.$profile->status, 'public_institution_profile', $profile->id, ['institution_id' => $institution->id, 'revision' => $profile->revision]);

            return $profile;
        });

        return new JsonResponse(['status' => $profile->status, 'revision' => $profile->revision]);
    }

    public function contacts(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(['new', 'in_progress', 'closed', 'spam'])], 'type' => ['nullable', Rule::in(self::CONTACT_KINDS)]]);
        $query = PublicContactRequest::query()
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('type'), fn ($q, $t) => $q->where('kind', $t))->orderByDesc('id');

        return new JsonResponse(Paginator::cursor($query, $request, fn (PublicContactRequest $c) => ['id' => $c->id, 'reference' => $c->reference,
            'name' => $c->name, 'email' => $c->email, 'organisation' => $c->organization, 'function' => $c->job_title, 'type' => $c->kind,
            'message' => $c->message, 'status' => $c->status, 'assignee_id' => $c->assignee_id, 'revision' => $c->revision, 'created_at' => $c->created_at]));
    }

    public function updateContact(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['new', 'in_progress', 'closed', 'spam'])],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
            'revision' => ['required', 'integer'],
        ]);
        $contact = DB::transaction(function () use ($data, $id, $request) {
            $contact = PublicContactRequest::query()->whereKey(ctype_digit($id) ? (int) $id : 0)->lockForUpdate()->first() ?? throw ApiException::notFound();
            Revision::check($contact, $data['revision']);
            $contact->status = $data['status'];
            $contact->assignee_id = $data['assignee_id'] ?? $contact->assignee_id ?? $request->user()->id;
            $contact->closed_at = in_array($data['status'], ['closed', 'spam'], true) ? now() : null;
            Revision::bump($contact);
            $contact->save();
            Audit::record('public.contact_'.$contact->status, 'public_contact_request', $contact->id, ['assignee_id' => $contact->assignee_id]);

            return $contact;
        });

        return new JsonResponse(['status' => $contact->status, 'revision' => $contact->revision]);
    }

    /** Fiches publiées d'établissements actifs uniquement (retrait immédiat à la suspension). */
    private function published()
    {
        return PublicInstitutionProfile::query()->join('institutions as i', 'i.id', '=', 'public_institution_profiles.institution_id')
            ->where('public_institution_profiles.status', 'published')->where('i.status', 'active');
    }

    private function project($p): array
    {
        return ['institution_id' => (int) $p->institution_id, 'slug' => $p->slug, 'name' => $p->name, 'city' => $p->city, 'type' => $p->type, 'description' => $p->description,
            'logo_asset_key' => $p->public_asset_key, 'published_at' => $p->published_at];
    }
}
