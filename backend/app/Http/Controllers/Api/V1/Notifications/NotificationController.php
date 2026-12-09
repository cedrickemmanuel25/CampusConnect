<?php

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Domain\Notifications\OutboxProcessor;
use App\Http\Controllers\Controller;
use App\Models\NotificationPreference;
use App\Models\UserNotification;
use App\Support\Api\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * F-NTF-01 / F-NTF-02 — Notifications du compte. Pas d'API client d'envoi : la génération est
 * interne (outbox). La notification interne est toujours conservée (alerte obligatoire, non
 * désactivable) ; les préférences ne portent que sur les canaux externes. Une notification ne
 * contient que type et cible : l'ouverture de la cible réapplique les permissions actuelles
 * (T-NTF-02) ; une notification d'un établissement sans rattachement actif est « unavailable ».
 */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['unread' => ['nullable', 'boolean']]);
        $user = $request->user();
        $active = DB::table('institution_users')->where('user_id', $user->id)->where('status', 'active')->pluck('institution_id')->map(fn ($i) => (int) $i)->all();
        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));
        $page = UserNotification::query()->where('user_id', $user->id)
            ->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))
            ->orderByDesc('id')->cursorPaginate($perPage, ['*'], 'cursor', $request->query('cursor'));

        return new JsonResponse([
            'items' => array_map(fn (UserNotification $n) => ['id' => $n->id, 'kind' => $n->kind, 'institution_id' => $n->institution_id,
                'target_type' => $n->target_type, 'target_id' => $n->target_id, 'read_at' => $n->read_at, 'created_at' => $n->created_at,
                'available' => $n->institution_id === null || in_array($n->institution_id, $active, true)], $page->items()),
            'next_cursor' => $page->nextCursor()?->encode(),
            'unread_count' => UserNotification::query()->where('user_id', $user->id)->whereNull('read_at')->count(),
        ]);
    }

    public function read(Request $request, string $id): Response
    {
        $updated = UserNotification::query()->where('user_id', $request->user()->id)->whereKey((int) $id)
            ->update(['read_at' => DB::raw('coalesce(read_at, now(6))'), 'updated_at' => now()]);
        if ($updated === 0) {
            throw ApiException::notFound();
        }

        return response()->noContent();
    }

    /** ACC-13 « Tout marquer comme lu » : seules les notifications du compte, non encore lues. */
    public function readAll(Request $request): JsonResponse
    {
        $updated = UserNotification::query()->where('user_id', $request->user()->id)->whereNull('read_at')
            ->update(['read_at' => DB::raw('now(6)'), 'updated_at' => now()]);

        return new JsonResponse(['marked' => $updated, 'unread_count' => 0]);
    }

    public function preferences(Request $request): JsonResponse
    {
        return new JsonResponse(['preferences' => $this->list($request->user()->id), 'channels' => OutboxProcessor::CHANNELS,
            'mandatory' => ['in_app' => 'La notification interne est toujours conservée.']]);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $data = $request->validate([
            'preferences' => ['present', 'array', 'max:200'],
            'preferences.*.kind' => ['required', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_.]*$/'],
            'preferences.*.channel' => ['required', Rule::in(OutboxProcessor::CHANNELS)],
            'preferences.*.enabled' => ['required', 'boolean'],
        ]);
        $userId = $request->user()->id;
        DB::transaction(function () use ($data, $userId) {
            foreach ($data['preferences'] as $p) {
                NotificationPreference::query()->updateOrCreate(['user_id' => $userId, 'kind' => $p['kind'], 'channel' => $p['channel']], ['enabled' => $p['enabled']]);
            }
        });

        return new JsonResponse(['preferences' => $this->list($userId)]);
    }

    private function list(int $userId): array
    {
        return NotificationPreference::query()->where('user_id', $userId)->whereIn('channel', OutboxProcessor::CHANNELS)->orderBy('kind')->orderBy('channel')
            ->get(['kind', 'channel', 'enabled'])->map(fn ($p) => ['kind' => $p->kind, 'channel' => $p->channel, 'enabled' => (bool) $p->enabled])->all();
    }
}
