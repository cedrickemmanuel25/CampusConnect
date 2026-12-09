<?php

namespace App\Http\Controllers\Api\V1\Announcements;

use App\Domain\Access\Audience;
use App\Domain\Audit\Audit;
use App\Domain\Notifications\Outbox;
use App\Domain\Notifications\Recipients;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\Announcement;
use App\Models\CampusEvent;
use App\Models\ClassGroup;
use App\Models\EventRegistration;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * F-ANN-01 / F-ANN-02 — Annonces et événements (RG-10). Audience explicite : institution ou
 * groupe annuel au niveau local (le national relève du central). Un enseignant ne publie que
 * pour ses groupes. Annonce expirée : archivée, ni affichée ni poussée. Inscription à un
 * événement unique par compte, capacité vérifiée sous verrou (T-ANN-02).
 */
class AnnouncementController extends ApiController
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:191'],
            'body' => ['required', 'string', 'max:10000'],
            'audience' => ['required', Rule::in(['institution', 'class'])],
            'class_id' => ['required_if:audience,class', 'nullable', 'integer'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);
        $classId = $data['audience'] === 'class' ? (int) $data['class_id'] : null;
        $this->assertAudience($classId);

        $announcement = DB::transaction(function () use ($data, $classId, $request) {
            $i = $this->institutionId();
            $announcement = Announcement::query()->create(['institution_id' => $i, 'class_id' => $classId, 'author_id' => $request->user()->id,
                'title' => $data['title'], 'body' => $data['body'], 'audience' => $data['audience'], 'status' => 'published',
                'published_at' => now(), 'expires_at' => isset($data['expires_at']) ? CarbonImmutable::parse($data['expires_at'])->utc() : null]);
            Outbox::emit('announcement.published', "announcement.{$announcement->id}", Audience::userIds($i, $classId), 'announcement', $announcement->id, $i);
            Audit::record('announcement.published', 'announcement', $announcement->id, ['audience' => $data['audience'], 'class_id' => $classId], institutionId: $i);

            return $announcement;
        });

        return $this->created(['announcement_id' => $announcement->id, 'status' => $announcement->status]);
    }

    public function withdraw(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $announcement = DB::transaction(function () use ($data, $id, $request) {
            $announcement = $this->local(Announcement::class, $id, true);
            if ($announcement->author_id !== $request->user()->id && ! $this->context()->can('institution.settings.manage')) {
                throw ApiException::notFound();
            }
            $announcement->status = 'withdrawn';
            $announcement->save();
            Audit::record('announcement.withdrawn', 'announcement', $announcement->id, [], $data['reason'], $announcement->institution_id);

            return $announcement;
        });

        return new JsonResponse(['announcement_id' => $announcement->id, 'status' => $announcement->status]);
    }

    /** Annonces visibles : nationales, de l'institution, ou des groupes de l'acteur ; non expirées. */
    public function mine(Request $request): JsonResponse
    {
        $ctx = $this->context();
        $classes = Audience::classIds($ctx);
        $query = Announcement::query()->where('status', 'published')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->where(fn ($q) => $q->where('audience', 'national')
                ->orWhere(fn ($w) => $w->where('institution_id', $ctx->institutionId)->where('audience', 'institution'))
                ->orWhere(fn ($w) => $w->where('institution_id', $ctx->institutionId)->where('audience', 'class')->whereIn('class_id', $classes)))
            ->orderByDesc('id');

        return new JsonResponse(Paginator::cursor($query, $request, fn (Announcement $a) => ['id' => $a->id, 'title' => $a->title, 'body' => $a->body,
            'audience' => $a->audience, 'class_id' => $a->class_id, 'published_at' => $a->published_at, 'expires_at' => $a->expires_at]));
    }

    /* ---------------------------------------------------------------- événements */

    public function events(Request $request): JsonResponse
    {
        $ctx = $this->context();
        $query = $this->localQuery(CampusEvent::class)->where('status', 'published')->where('ends_at', '>', now())
            ->where(fn ($q) => $q->whereNull('class_id')->orWhereIn('class_id', Audience::classIds($ctx)))->orderBy('starts_at')->orderBy('id');

        return new JsonResponse(Paginator::cursor($query, $request, fn (CampusEvent $e) => $this->presentEvent($e)));
    }

    public function storeEvent(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:191'],
            'description' => ['required', 'string', 'max:10000'],
            'venue' => ['required', 'string', 'max:255'],
            'starts_at' => ['required', 'date', 'after:now'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'class_id' => ['nullable', 'integer'],
            'registration_closes_at' => ['nullable', 'date', 'before_or_equal:starts_at'],
        ]);
        if (! empty($data['class_id'])) {
            $this->local(ClassGroup::class, $data['class_id']);
        }
        $event = DB::transaction(function () use ($data) {
            $i = $this->institutionId();
            $utc = fn ($v) => $v === null ? null : CarbonImmutable::parse($v)->utc();
            $event = CampusEvent::query()->create(['institution_id' => $i, 'class_id' => $data['class_id'] ?? null, 'organizer_id' => $this->membershipId(),
                'title' => $data['title'], 'description' => $data['description'], 'venue' => $data['venue'],
                'starts_at' => $utc($data['starts_at']), 'ends_at' => $utc($data['ends_at']), 'capacity' => $data['capacity'] ?? null,
                'registration_closes_at' => $utc($data['registration_closes_at'] ?? null), 'status' => 'published']);
            Outbox::emit('event.published', "event.{$event->id}", Audience::userIds($i, $event->class_id), 'event', $event->id, $i);
            Audit::record('event.published', 'event', $event->id, ['capacity' => $event->capacity], institutionId: $i);

            return $event;
        });

        return $this->created(['event_id' => $event->id, 'status' => $event->status]);
    }

    public function cancelEvent(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $event = DB::transaction(function () use ($data, $id) {
            $event = $this->local(CampusEvent::class, $id, true);
            if ($event->status !== 'published') {
                throw ApiException::conflict('INVALID_TRANSITION', 'Événement déjà annulé.');
            }
            $event->status = 'cancelled';
            $event->save();
            // L'annulation informe les inscrits (F-ANN-02).
            $registrants = EventRegistration::query()->where('institution_id', $event->institution_id)->where('event_id', $event->id)
                ->where('status', 'confirmed')->pluck('membership_id')->all();
            Outbox::emit('event.cancelled', "event.{$event->id}.cancelled", Recipients::memberships($registrants), 'event', $event->id, $event->institution_id);
            Audit::record('event.cancelled', 'event', $event->id, [], $data['reason'], $event->institution_id);

            return $event;
        });

        return new JsonResponse(['event_id' => $event->id, 'status' => $event->status]);
    }

    public function register(Request $request, int $institution, string $id): JsonResponse
    {
        $request->validate(['client_key' => ['required', 'string', 'min:8', 'max:64']]);
        [$registration, $created] = DB::transaction(function () use ($id) {
            $event = $this->local(CampusEvent::class, $id, true); // verrou : capacité contrôlée en série
            if ($event->status !== 'published' || ($event->class_id !== null && ! in_array($event->class_id, Audience::classIds($this->context()), true))) {
                throw ApiException::notFound();
            }
            $closes = $event->registration_closes_at ?? $event->starts_at;
            if ($closes->isPast()) {
                throw ApiException::rule('REGISTRATION_CLOSED', 'Les inscriptions sont closes.');
            }
            $registration = EventRegistration::query()->firstOrNew(['institution_id' => $event->institution_id, 'event_id' => $event->id, 'membership_id' => $this->membershipId()]);
            if ($registration->exists && $registration->status === 'confirmed') {
                return [$registration, false];
            }
            if ($event->capacity !== null) {
                $taken = EventRegistration::query()->where('institution_id', $event->institution_id)->where('event_id', $event->id)->where('status', 'confirmed')->count();
                if ($taken >= $event->capacity) {
                    throw ApiException::conflict('EVENT_FULL', 'Événement complet.');
                }
            }
            $registration->status = 'confirmed';
            $registration->save();

            return [$registration, true];
        });

        return new JsonResponse(['registration_id' => $registration->id, 'status' => $registration->status], $created ? 201 : 200);
    }

    public function unregister(int $institution, string $id): Response
    {
        DB::transaction(function () use ($id) {
            $event = $this->local(CampusEvent::class, $id, true);
            EventRegistration::query()->where('institution_id', $event->institution_id)->where('event_id', $event->id)
                ->where('membership_id', $this->membershipId())->update(['status' => 'cancelled', 'updated_at' => now()]);
        });

        return $this->noContent();
    }

    /** Enseignant : seulement ses groupes ; autres rôles habilités : institution ou tout groupe local. */
    private function assertAudience(?int $classId): void
    {
        $ctx = $this->context();
        if ($classId !== null) {
            $this->local(ClassGroup::class, $classId);
        }
        if ($ctx->role->code === 'teacher' && ($classId === null || ! in_array($classId, Audience::classIds($ctx), true))) {
            throw ApiException::forbidden('Un enseignant publie uniquement pour ses groupes.', 'AUDIENCE_FORBIDDEN');
        }
    }

    private function presentEvent(CampusEvent $e): array
    {
        $taken = EventRegistration::query()->where('institution_id', $e->institution_id)->where('event_id', $e->id)->where('status', 'confirmed')->count();

        return ['id' => $e->id, 'title' => $e->title, 'description' => $e->description, 'venue' => $e->venue, 'starts_at' => $e->starts_at,
            'ends_at' => $e->ends_at, 'class_id' => $e->class_id, 'capacity' => $e->capacity, 'remaining' => $e->capacity === null ? null : max(0, $e->capacity - $taken),
            'registration_closes_at' => $e->registration_closes_at, 'status' => $e->status,
            'registered' => EventRegistration::query()->where('institution_id', $e->institution_id)->where('event_id', $e->id)
                ->where('membership_id', $this->membershipId())->where('status', 'confirmed')->exists()];
    }
}
