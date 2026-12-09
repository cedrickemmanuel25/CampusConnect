<?php

namespace App\Http\Controllers\Api\V1\Career;

use App\Domain\Access\ActiveContext;
use App\Domain\Access\Channel;
use App\Domain\Access\ContextService;
use App\Domain\Audit\Audit;
use App\Domain\Files\FileStore;
use App\Domain\Notifications\Outbox;
use App\Domain\Status;
use App\Http\Controllers\Api\V1\Files\FileController;
use App\Http\Controllers\Controller;
use App\Models\ApplicationEvent;
use App\Models\CareerGuide;
use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\JobApplication;
use App\Models\Offer;
use App\Models\ProfessionalProfile;
use App\Models\Resume;
use App\Models\StoredFile;
use App\Models\User;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * PRO — carrière (F-PRO-01 à 03, règle « Carrière » §9.15) :
 *  - entreprise vérifiée avant publication ; une entreprise suspendue ne publie plus (T-PRO-01) ;
 *  - offre publiée avec échéance et propriétaire identifié ; expirée = fermée ;
 *  - une candidature transmet seulement les champs choisis et le CV désigné, au recruteur de
 *    l'offre uniquement ; le dossier académique reste séparé (T-PRO-02) ;
 *  - statut externe jamais déduit ; statut terminal protégé ; un recruteur n'agit que sur les
 *    offres de son entreprise (T-PRO-03).
 * Routes de compte : le contexte actif (entreprise, central ou aucun) détermine la vue.
 */
class CareerController extends Controller
{
    public const KINDS = ['internship', 'job'];

    /** Champs de profil transmissibles (choisis explicitement par le candidat). */
    public const SNAPSHOT_FIELDS = ['full_name', 'email', 'headline', 'skills', 'summary'];

    private const TERMINAL = ['accepted', 'rejected', 'withdrawn'];

    private const RECRUITER_FLOW = [
        'received' => ['reviewing', 'interview', 'accepted', 'rejected'],
        'reviewing' => ['interview', 'accepted', 'rejected'],
        'interview' => ['accepted', 'rejected'],
    ];

    /* ---------------------------------------------------------------- entreprises (F-PRO-01) */

    /** Soumission d'une organisation à vérification par un compte ; il en devient le recruteur une fois vérifiée. */
    public function storeCompany(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'registration_ref' => ['nullable', 'string', 'max:100'],
            'contact_email' => ['required', 'email', 'max:191'],
        ]);
        $company = DB::transaction(function () use ($data, $request) {
            $company = Company::query()->create($data + ['status' => Status::COMPANY_PENDING]);
            CompanyUser::query()->create(['company_id' => $company->id, 'user_id' => $request->user()->id, 'status' => Status::COMPANY_USER_ACTIVE]);
            Audit::record('company.submitted', 'company', $company->id, ['name' => $company->name]);

            return $company;
        });

        return new JsonResponse(['company_id' => $company->id, 'status' => $company->status], 201);
    }

    public function myCompanies(Request $request): JsonResponse
    {
        $items = Company::query()->whereIn('id', CompanyUser::query()->where('user_id', $request->user()->id)
            ->where('status', Status::COMPANY_USER_ACTIVE)->select('company_id'))->orderBy('name')->get()
            ->map(fn (Company $c) => $this->companyView($c));

        return new JsonResponse(['items' => $items->all()]);
    }

    public function companies(Request $request): JsonResponse
    {
        $this->central($request, 'career.company.review');
        $request->validate(['status' => ['nullable', Rule::in([Status::COMPANY_PENDING, Status::COMPANY_VERIFIED, Status::COMPANY_REJECTED, Status::COMPANY_SUSPENDED])]]);
        $query = Company::query()->when($request->query('status'), fn ($q, $s) => $q->where('status', $s));

        return new JsonResponse(Paginator::cursor($query, $request, fn (Company $c) => $this->companyView($c)));
    }

    public function verify(Request $request, string $id): JsonResponse
    {
        $this->central($request, 'career.company.review');
        $data = $request->validate([
            'decision' => ['required', Rule::in(['verify', 'reject', 'suspend'])],
            'reason' => ['nullable', 'required_unless:decision,verify', 'string', 'max:2000'],
        ]);
        $allowed = [
            'verify' => [Status::COMPANY_PENDING, Status::COMPANY_SUSPENDED],
            'reject' => [Status::COMPANY_PENDING],
            'suspend' => [Status::COMPANY_VERIFIED],
        ];

        $company = DB::transaction(function () use ($data, $id, $allowed, $request) {
            $company = Company::query()->lockForUpdate()->find($id) ?? throw ApiException::notFound();
            if (! in_array($company->status, $allowed[$data['decision']], true)) {
                throw ApiException::conflict('INVALID_TRANSITION', 'Décision impossible dans l’état actuel de l’entreprise.');
            }
            $company->status = ['verify' => Status::COMPANY_VERIFIED, 'reject' => Status::COMPANY_REJECTED, 'suspend' => Status::COMPANY_SUSPENDED][$data['decision']];
            $company->verified_by = $request->user()->id;
            $company->verified_at = now();
            $company->save();
            Audit::record("company.{$company->status}", 'company', $company->id, ['reason' => $data['reason'] ?? null]);
            Outbox::emit("company.{$company->status}", "company.{$company->id}.{$company->status}.".now()->format('YmdHisu'),
                $this->companyUserIds($company->id), 'company', $company->id);

            return $company;
        });

        return new JsonResponse(['company_id' => $company->id, 'status' => $company->status]);
    }

    /* ---------------------------------------------------------------- offres (F-PRO-01) */

    public function storeOffer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'title' => ['required', 'string', 'max:191'],
            'kind' => ['required', Rule::in(self::KINDS)],
            'location' => ['required', 'string', 'max:191'],
            'description' => ['required', 'string', 'max:20000'],
            'expires_at' => ['required', 'date', 'after:now'],
            'external_url' => ['nullable', 'url:https', 'max:500'],
            'publish' => ['sometimes', 'boolean'],
        ]);
        $this->assertOfferAuthor($request, (int) $data['company_id']);
        $company = Company::query()->find($data['company_id']) ?? throw ApiException::notFound();
        if ($company->status !== Status::COMPANY_VERIFIED) {
            throw ApiException::rule('COMPANY_NOT_VERIFIED', 'Une entreprise non vérifiée ne peut pas publier.', ['company_id' => ['Entreprise non vérifiée.']]);
        }
        $offer = DB::transaction(function () use ($data, $request) {
            $offer = Offer::query()->create([
                'company_id' => $data['company_id'], 'author_id' => $request->user()->id, 'title' => $data['title'], 'kind' => $data['kind'],
                'location' => $data['location'], 'description' => $data['description'], 'expires_at' => $data['expires_at'],
                'external_url' => $data['external_url'] ?? null, 'status' => ($data['publish'] ?? false) ? 'published' : 'draft',
            ]);
            Audit::record('offer.created', 'offer', $offer->id, ['company_id' => $offer->company_id, 'status' => $offer->status]);

            return $offer;
        });

        return new JsonResponse(['offer_id' => $offer->id, 'status' => $offer->status], 201);
    }

    /** Publication, fermeture (auteur de l'entreprise) ou retrait d'une offre illicite (référent). */
    public function offerStatus(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['published', 'closed', 'withdrawn'])],
            'reason' => ['nullable', 'required_if:status,withdrawn', 'string', 'max:2000'],
        ]);
        $offer = DB::transaction(function () use ($data, $id, $request) {
            $offer = Offer::query()->lockForUpdate()->find($id) ?? throw ApiException::notFound();
            if ($data['status'] === 'withdrawn') {
                $this->central($request, 'career.offers.publish');
            } else {
                $this->assertOfferAuthor($request, $offer->company_id);
            }
            $from = ['published' => ['draft'], 'closed' => ['published'], 'withdrawn' => ['draft', 'published', 'closed']][$data['status']];
            if (! in_array($offer->status, $from, true)) {
                throw ApiException::conflict('INVALID_TRANSITION', 'Changement de statut impossible pour cette offre.');
            }
            if ($data['status'] === 'published') {
                if (Company::query()->whereKey($offer->company_id)->value('status') !== Status::COMPANY_VERIFIED) {
                    throw ApiException::rule('COMPANY_NOT_VERIFIED', 'Une entreprise non vérifiée ou suspendue ne peut pas publier.');
                }
                if ($offer->expires_at->isPast()) {
                    throw ApiException::rule('OFFER_EXPIRED', 'La date limite est dépassée.', ['expires_at' => ['Date limite invalide.']]);
                }
            }
            $offer->status = $data['status'];
            $offer->save();
            Audit::record("offer.{$offer->status}", 'offer', $offer->id, ['reason' => $data['reason'] ?? null]);

            return $offer;
        });

        return new JsonResponse(['offer_id' => $offer->id, 'status' => $offer->status]);
    }

    public function offers(Request $request): JsonResponse
    {
        $request->validate(['kind' => ['nullable', Rule::in(self::KINDS)], 'q' => ['nullable', 'string', 'max:100'], 'location' => ['nullable', 'string', 'max:100']]);
        $ctx = $this->ctx($request);
        $query = Offer::query()
            ->when($request->query('kind'), fn ($q, $k) => $q->where('kind', $k))
            ->when($request->query('location'), fn ($q, $l) => $q->where('location', 'like', '%'.addcslashes($l, '%_\\').'%'))
            ->when($request->query('q'), fn ($q, $s) => $q->where('title', 'like', '%'.addcslashes($s, '%_\\').'%'));
        if ($ctx?->scope === 'company') {
            $query->where('company_id', $ctx->companyId);
            $map = fn (Offer $o) => $this->offerView($o) + ['applications_count' => JobApplication::query()->where('offer_id', $o->id)->count()];
        } elseif ($ctx !== null && $ctx->isCentral() && $ctx->can('career.offers.publish')) {
            $map = fn (Offer $o) => $this->offerView($o) + ['applications_count' => JobApplication::query()->where('offer_id', $o->id)->count()];
        } else {
            $this->assertStudent($request);
            $this->open($query);
            $map = fn (Offer $o) => $this->offerView($o);
        }

        return new JsonResponse(Paginator::cursor($query, $request, $map));
    }

    public function offer(Request $request, string $id): JsonResponse
    {
        $ctx = $this->ctx($request);
        $query = Offer::query()->whereKey($id);
        if ($ctx?->scope === 'company') {
            $query->where('company_id', $ctx->companyId);
        } elseif (! ($ctx !== null && $ctx->isCentral() && $ctx->can('career.offers.publish'))) {
            $this->assertStudent($request);
            $this->open($query);
        }
        $offer = $query->first() ?? throw ApiException::notFound();
        $mine = JobApplication::query()->where('offer_id', $offer->id)->where('user_id', $request->user()->id)->value('id');

        return new JsonResponse($this->offerView($offer, true) + ['my_application_id' => $mine]);
    }

    /* ---------------------------------------------------------------- profil et candidature (F-PRO-02) */

    public function profile(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = ProfessionalProfile::query()->where('user_id', $user->id)->first();
        $resumes = Resume::query()->where('user_id', $user->id)->orderByDesc('revision')->get()
            ->map(fn (Resume $r) => ['id' => $r->id, 'file_id' => $r->file_id, 'label' => $r->label, 'revision' => $r->revision, 'created_at' => $r->created_at]);

        return new JsonResponse(['profile' => $profile ? $this->profileView($profile) : null, 'resumes' => $resumes->all()]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'headline' => ['required', 'string', 'max:191'],
            'skills' => ['present', 'array', 'max:50'],
            'skills.*' => ['string', 'max:100', 'distinct'],
            'summary' => ['nullable', 'string', 'max:5000'],
        ]);
        $profile = ProfessionalProfile::query()->updateOrCreate(['user_id' => $request->user()->id],
            ['headline' => $data['headline'], 'skills' => array_values($data['skills']), 'summary' => $data['summary'] ?? null]);

        return new JsonResponse(['profile' => $this->profileView($profile)]);
    }

    public function apply(Request $request, string $id): JsonResponse
    {
        $this->assertStudent($request);
        $data = $request->validate([
            'cv_file_id' => ['required', 'integer'],
            'profile_snapshot' => ['required', 'array'],
            'profile_snapshot.full_name' => ['sometimes', 'string', 'max:191'],
            'profile_snapshot.email' => ['sometimes', 'email', 'max:191'],
            'profile_snapshot.headline' => ['sometimes', 'string', 'max:191'],
            'profile_snapshot.skills' => ['sometimes', 'array', 'max:50'],
            'profile_snapshot.skills.*' => ['string', 'max:100'],
            'profile_snapshot.summary' => ['sometimes', 'string', 'max:5000'],
            'message' => ['nullable', 'string', 'max:5000'],
            'consent' => ['required', 'accepted'],
        ]);
        $extra = array_diff(array_keys((array) $request->input('profile_snapshot')), self::SNAPSHOT_FIELDS);
        if ($extra !== []) {
            throw ApiException::rule('FIELD_NOT_ALLOWED', 'Champs non transmissibles.', ['profile_snapshot' => ['Non autorisés : '.implode(', ', $extra).'.']]);
        }
        $data['profile_snapshot'] = array_intersect_key($data['profile_snapshot'] ?? [], array_flip(self::SNAPSHOT_FIELDS));
        if ($data['profile_snapshot'] === []) {
            throw ApiException::rule('VALIDATION_FAILED', 'Choisissez au moins une information à transmettre.', ['profile_snapshot' => ['Vide.']]);
        }
        $user = $request->user();
        $file = StoredFile::query()->whereKey($data['cv_file_id'])->where('owner_user_id', $user->id)->where('scan_status', FileStore::CLEAN)->first()
            ?? throw ApiException::rule('INVALID_FILE', 'CV inconnu ou non analysé.', ['cv_file_id' => ['Fichier invalide.']]);

        $application = DB::transaction(function () use ($data, $id, $user, $file) {
            $offerQuery = Offer::query()->whereKey($id)->lockForUpdate();
            $offer = $offerQuery->first() ?? throw ApiException::notFound();
            if (! $this->isOpen($offer)) {
                throw ApiException::rule('OFFER_CLOSED', 'Cette offre ne reçoit plus de candidature.');
            }
            if (JobApplication::query()->where('offer_id', $offer->id)->where('user_id', $user->id)->exists()) {
                throw ApiException::conflict('ALREADY_APPLIED', 'Une candidature existe déjà pour cette offre ; consultez son suivi.');
            }
            // Instantané du CV : le fichier transmis est figé (les fichiers ne sont jamais réécrits).
            $resume = Resume::query()->where('user_id', $user->id)->where('file_id', $file->id)->first()
                ?? Resume::query()->create(['user_id' => $user->id, 'file_id' => $file->id, 'label' => $file->original_name,
                    'revision' => (int) Resume::query()->where('user_id', $user->id)->lockForUpdate()->max('revision') + 1]);
            $application = JobApplication::query()->create([
                'offer_id' => $offer->id, 'user_id' => $user->id, 'resume_id' => $resume->id, 'profile_snapshot' => $data['profile_snapshot'],
                'message' => $data['message'] ?? null, 'consent_at' => now(), 'status' => 'received',
            ]);
            ApplicationEvent::query()->create(['application_id' => $application->id, 'actor_id' => $user->id, 'status' => 'received']);
            Audit::record('application.submitted', 'application', $application->id, ['offer_id' => $offer->id, 'resume_id' => $resume->id,
                'fields' => array_keys($data['profile_snapshot'])]);
            Outbox::emit('application.received', "application.{$application->id}.received", $this->companyUserIds($offer->company_id), 'application', $application->id);

            return $application;
        });

        return new JsonResponse(['application_id' => $application->id, 'status' => $application->status], 201);
    }

    /* ---------------------------------------------------------------- suivi (F-PRO-03) */

    public function applications(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(['received', 'reviewing', 'interview', ...self::TERMINAL])], 'offer_id' => ['nullable', 'integer']]);
        $ctx = $this->ctx($request);
        $query = JobApplication::query()->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('offer_id'), fn ($q, $o) => $q->where('offer_id', $o));
        if ($ctx?->scope === 'company' && $ctx->can('company.applications.read')) {
            // Recruteur : uniquement les candidatures des offres de son entreprise, données transmises seulement.
            $query->whereIn('offer_id', Offer::query()->where('company_id', $ctx->companyId)->select('id'));
            $map = fn (JobApplication $a) => $this->applicationView($a) + [
                'profile_snapshot' => $a->profile_snapshot, 'message' => $a->message,
                'cv' => ($f = StoredFile::query()->find(Resume::query()->whereKey($a->resume_id)->value('file_id'))) ? FileController::temporaryUrl($f) : null,
            ];
        } else {
            $query->where('user_id', $request->user()->id);
            $map = fn (JobApplication $a) => $this->applicationView($a) + ['profile_snapshot' => $a->profile_snapshot, 'message' => $a->message];
        }

        return new JsonResponse(Paginator::cursor($query, $request, $map));
    }

    public function event(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['reviewing', 'interview', 'accepted', 'rejected', 'withdrawn'])],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);
        $ctx = $this->ctx($request);
        $user = $request->user();

        $application = DB::transaction(function () use ($data, $id, $ctx, $user) {
            $application = JobApplication::query()->lockForUpdate()->find($id) ?? throw ApiException::notFound();
            $companyId = Offer::query()->whereKey($application->offer_id)->value('company_id');
            $recruiter = $ctx?->scope === 'company' && $ctx->companyId === $companyId && $ctx->can('company.applications.read');
            $candidate = $application->user_id === $user->id && $ctx?->scope !== 'company';
            if (! $recruiter && ! $candidate) {
                throw ApiException::notFound(); // T-PRO-03 : aucune action sur la candidature d'une autre entreprise.
            }
            if (in_array($application->status, self::TERMINAL, true)) {
                throw ApiException::conflict('APPLICATION_TERMINAL', 'Le statut de cette candidature est définitif.');
            }
            $ok = $recruiter
                ? in_array($data['status'], self::RECRUITER_FLOW[$application->status] ?? [], true)
                : $data['status'] === 'withdrawn';
            if (! $ok) {
                throw ApiException::rule('INVALID_TRANSITION', 'Changement de statut non autorisé.', ['status' => ['Transition refusée.']]);
            }
            $application->status = $data['status'];
            $application->save();
            ApplicationEvent::query()->create(['application_id' => $application->id, 'actor_id' => $user->id,
                'status' => $data['status'], 'comment' => $data['comment'] ?? null]);
            Audit::record("application.{$data['status']}", 'application', $application->id, []);
            $recipients = $recruiter ? [$application->user_id] : $this->companyUserIds($companyId);
            Outbox::emit("application.{$data['status']}", "application.{$application->id}.{$data['status']}", $recipients, 'application', $application->id);

            return $application;
        });

        return new JsonResponse(['application_id' => $application->id, 'status' => $application->status]);
    }

    /* ---------------------------------------------------------------- conseils (F-PRO-03) */

    public function guides(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);
        $manager = $ctx !== null && $ctx->isCentral() && $ctx->can('career.guides.manage');
        if (! $manager) {
            $this->assertStudent($request);
        }
        $request->validate(['status' => ['nullable', Rule::in(['draft', 'published', 'withdrawn'])], 'q' => ['nullable', 'string', 'max:100']]);
        $query = CareerGuide::query()
            ->when(! $manager, fn ($q) => $q->where('status', 'published'))
            ->when($manager && $request->query('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->query('q'), fn ($q, $s) => $q->where('title', 'like', '%'.addcslashes($s, '%_\\').'%'));

        return new JsonResponse(Paginator::cursor($query, $request, fn (CareerGuide $g) => [
            'id' => $g->id, 'title' => $g->title, 'body' => $g->body, 'status' => $g->status, 'created_at' => $g->created_at, 'updated_at' => $g->updated_at,
        ]));
    }

    public function storeGuide(Request $request): JsonResponse
    {
        $this->central($request, 'career.guides.manage');
        $data = $request->validate(['title' => ['required', 'string', 'max:191'], 'body' => ['required', 'string', 'max:50000'], 'publish' => ['sometimes', 'boolean']]);
        $guide = CareerGuide::query()->create(['author_id' => $request->user()->id, 'title' => $data['title'], 'body' => $data['body'],
            'status' => ($data['publish'] ?? false) ? 'published' : 'draft']);
        Audit::record('career_guide.created', 'career_guide', $guide->id, ['status' => $guide->status]);

        return new JsonResponse(['guide_id' => $guide->id, 'status' => $guide->status], 201);
    }

    public function guideStatus(Request $request, string $id): JsonResponse
    {
        $this->central($request, 'career.guides.manage');
        $data = $request->validate(['status' => ['required', Rule::in(['published', 'withdrawn'])]]);
        $guide = CareerGuide::query()->find($id) ?? throw ApiException::notFound();
        $guide->status = $data['status'];
        $guide->save();
        Audit::record("career_guide.{$guide->status}", 'career_guide', $guide->id, []);

        return new JsonResponse(['guide_id' => $guide->id, 'status' => $guide->status]);
    }

    /* ---------------------------------------------------------------- interne */

    private function ctx(Request $request): ?ActiveContext
    {
        return app(ContextService::class)->resolve($request);
    }

    private function central(Request $request, string $permission): ActiveContext
    {
        $ctx = $this->ctx($request);
        if ($ctx === null || ! $ctx->isCentral() || ! $ctx->can($permission)) {
            throw ApiException::forbidden();
        }

        return $ctx;
    }

    /** Auteur habilité : recruteur de l'entreprise (contexte entreprise) ou référent insertion central. */
    private function assertOfferAuthor(Request $request, int $companyId): void
    {
        $ctx = $this->ctx($request);
        $ok = ($ctx?->scope === 'company' && $ctx->companyId === $companyId && $ctx->can('company.offers.manage'))
            || ($ctx !== null && $ctx->isCentral() && $ctx->can('career.offers.publish'));
        if (! $ok) {
            throw ApiException::forbidden();
        }
    }

    /** Lecture des offres et conseils : compte disposant d'un rattachement étudiant actif. */
    private function assertStudent(Request $request): void
    {
        /** @var User $user */
        $user = $request->user();
        $student = app(ContextService::class)->available($user, Channel::of($request))
            ->contains(fn (ActiveContext $c) => $c->scope === 'local' && $c->role->code === 'student');
        if (! $student) {
            throw ApiException::forbidden();
        }
    }

    private function open($query): void
    {
        $query->where('status', 'published')->where('expires_at', '>', now())
            ->whereIn('company_id', Company::query()->where('status', Status::COMPANY_VERIFIED)->select('id'));
    }

    private function isOpen(Offer $offer): bool
    {
        return $offer->status === 'published' && $offer->expires_at->isFuture()
            && Company::query()->whereKey($offer->company_id)->value('status') === Status::COMPANY_VERIFIED;
    }

    /** @return list<int> */
    private function companyUserIds(int $companyId): array
    {
        return CompanyUser::query()->where('company_id', $companyId)->where('status', Status::COMPANY_USER_ACTIVE)->pluck('user_id')->all();
    }

    private function companyView(Company $c): array
    {
        return ['id' => $c->id, 'name' => $c->name, 'registration_ref' => $c->registration_ref, 'contact_email' => $c->contact_email,
            'status' => $c->status, 'verified_at' => $c->verified_at, 'created_at' => $c->created_at];
    }

    private function offerView(Offer $o, bool $detail = false): array
    {
        $company = Company::query()->find($o->company_id);
        $view = ['id' => $o->id, 'title' => $o->title, 'kind' => $o->kind, 'location' => $o->location, 'expires_at' => $o->expires_at,
            'status' => $o->status === 'published' && $o->expires_at->isPast() ? 'closed' : $o->status,
            'company' => ['id' => $company?->id, 'name' => $company?->name, 'verified' => $company?->status === Status::COMPANY_VERIFIED]];

        return $detail ? $view + ['description' => $o->description, 'external_url' => $o->external_url] : $view;
    }

    private function profileView(ProfessionalProfile $p): array
    {
        return ['headline' => $p->headline, 'skills' => $p->skills, 'summary' => $p->summary, 'updated_at' => $p->updated_at];
    }

    private function applicationView(JobApplication $a): array
    {
        $offer = Offer::query()->find($a->offer_id);

        return [
            'id' => $a->id, 'status' => $a->status, 'consent_at' => $a->consent_at, 'created_at' => $a->created_at,
            'offer' => ['id' => $offer?->id, 'title' => $offer?->title, 'company' => Company::query()->whereKey($offer?->company_id)->value('name')],
            'events' => ApplicationEvent::query()->where('application_id', $a->id)->orderBy('id')->get()
                ->map(fn (ApplicationEvent $e) => ['status' => $e->status, 'comment' => $e->comment, 'created_at' => $e->created_at])->all(),
        ];
    }
}
