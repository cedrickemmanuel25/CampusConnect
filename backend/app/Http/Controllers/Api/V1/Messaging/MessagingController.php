<?php

namespace App\Http\Controllers\Api\V1\Messaging;

use App\Domain\Audit\Audit;
use App\Domain\Files\FileStore;
use App\Domain\Notifications\Outbox;
use App\Domain\Notifications\Recipients;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\CommunityGroup;
use App\Models\ContactBlock;
use App\Models\Conversation;
use App\Models\ConversationMember;
use App\Models\GroupMember;
use App\Models\Membership;
use App\Models\Message;
use App\Support\Api\ApiException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * F-MSG-01 à F-MSG-03 — Messagerie locale (RG-09). Seuls les membres actifs lisent et écrivent ;
 * une conversation inaccessible est introuvable (T-MSG-01). Conversation privée unique par paire
 * (private_pair_key). Envoi idempotent par clé client (T-MSG-02). Un compte bloqué ne peut ouvrir
 * de conversation privée avec le déclarant ni lui écrire (T-MSG-03).
 */
class MessagingController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $ids = ConversationMember::query()->where('institution_id', $this->institutionId())->where('membership_id', $this->membershipId())
            ->where('status', 'active')->pluck('conversation_id');
        $items = $this->localQuery(Conversation::class)->whereIn('id', $ids)->where('status', 'active')->orderByDesc('updated_at')->limit(100)->get()
            ->map(fn (Conversation $c) => ['id' => $c->id, 'kind' => $c->kind, 'group_id' => $c->group_id, 'updated_at' => $c->updated_at,
                'members' => ConversationMember::query()->where('institution_id', $c->institution_id)->where('conversation_id', $c->id)->where('status', 'active')->pluck('membership_id')->all()]);

        return new JsonResponse(['items' => $items->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['private', 'group'])],
            'member_ids' => ['required_if:kind,private', 'array', 'max:100'],
            'member_ids.*' => ['integer', 'distinct'],
            'group_id' => ['nullable', 'integer'],
        ]);
        $me = $this->membershipId();
        $i = $this->institutionId();
        $others = array_values(array_diff(array_map('intval', $data['member_ids'] ?? []), [$me]));

        [$conversation, $created] = DB::transaction(function () use ($data, $me, $i, $others) {
            if ($data['kind'] === 'private') {
                if (count($others) !== 1) {
                    throw ApiException::rule('MEMBERS_INVALID', 'Une conversation privée réunit exactement deux personnes.', ['member_ids' => ['Un destinataire.']]);
                }
                $this->assertContactable($others[0]);
                $pair = min($me, $others[0]).':'.max($me, $others[0]);
                $conversation = $this->localQuery(Conversation::class)->where('private_pair_key', $pair)->lockForUpdate()->first();
                $created = $conversation === null;
                $conversation ??= Conversation::query()->create(['institution_id' => $i, 'kind' => 'private', 'private_pair_key' => $pair, 'status' => 'active']);
                $members = [$me, $others[0]];
            } else {
                $members = array_merge([$me], $others);
                if (! empty($data['group_id'])) {
                    // Discussion d'un groupe communautaire : membres actifs du groupe uniquement.
                    $group = $this->local(CommunityGroup::class, $data['group_id']);
                    $active = GroupMember::query()->where('institution_id', $i)->where('group_id', $group->id)->where('status', 'active')->pluck('membership_id')->all();
                    if (! in_array($me, $active, true) || array_diff($members, $active) !== []) {
                        throw ApiException::rule('MEMBERS_INVALID', 'Participants hors du groupe.', ['member_ids' => ['Membres actifs du groupe uniquement.']]);
                    }
                }
                foreach ($others as $other) {
                    $this->assertContactable($other);
                }
                $conversation = Conversation::query()->create(['institution_id' => $i, 'kind' => 'group', 'group_id' => $data['group_id'] ?? null, 'status' => 'active']);
                $created = true;
            }
            foreach ($members as $membershipId) {
                $m = ConversationMember::query()->firstOrNew(['institution_id' => $i, 'conversation_id' => $conversation->id, 'membership_id' => $membershipId]);
                if ($m->status !== 'active') {
                    $m->status = 'active';
                    $m->save();
                }
            }

            return [$conversation, $created];
        });

        return new JsonResponse(['conversation_id' => $conversation->id], $created ? 201 : 200);
    }

    public function messages(Request $request, int $institution, string $id): JsonResponse
    {
        $conversation = $this->conversation($id);
        $perPage = min(100, max(1, (int) $request->query('per_page', 50)));
        $page = $this->localQuery(Message::class)->where('conversation_id', $conversation->id)->orderByDesc('id')
            ->cursorPaginate($perPage, ['*'], 'cursor', $request->query('cursor'));
        ConversationMember::query()->where('institution_id', $conversation->institution_id)->where('conversation_id', $conversation->id)
            ->where('membership_id', $this->membershipId())->update(['last_read_at' => now(), 'updated_at' => now()]);

        return new JsonResponse([
            'messages' => array_map(fn (Message $m) => ['id' => $m->id, 'sender_id' => $m->sender_id, 'status' => $m->status,
                'body' => $m->status === 'sent' ? $m->body : null, 'has_file' => $m->status === 'sent' && $m->file_id !== null,
                'file_id' => $m->status === 'sent' ? $m->file_id : null, 'created_at' => $m->created_at], $page->items()),
            'next_cursor' => $page->nextCursor()?->encode(),
        ]);
    }

    public function send(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000', 'required_without:file_id'],
            'file_id' => ['nullable', 'integer'],
            'client_key' => ['required', 'string', 'min:8', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        FileStore::assertOwned($data['file_id'] ?? null, $request->user()->id, $this->institutionId(), 'file_id');

        [$message, $created] = DB::transaction(function () use ($data, $id) {
            $conversation = $this->conversation($id, lock: true);
            $me = $this->membershipId();
            $existing = Message::query()->where('institution_id', $conversation->institution_id)->where('conversation_id', $conversation->id)
                ->where('sender_id', $me)->where('client_key', $data['client_key'])->first();
            if ($existing !== null) {
                return [$existing, false];
            }
            $recipients = ConversationMember::query()->where('institution_id', $conversation->institution_id)->where('conversation_id', $conversation->id)
                ->where('status', 'active')->where('membership_id', '<>', $me)->pluck('membership_id')->all();
            if ($conversation->kind === 'private') {
                foreach ($recipients as $other) {
                    $this->assertContactable($other);
                }
            }
            try {
                $message = Message::query()->create(['institution_id' => $conversation->institution_id, 'conversation_id' => $conversation->id,
                    'sender_id' => $me, 'body' => $data['body'] ?? null, 'file_id' => $data['file_id'] ?? null, 'client_key' => $data['client_key'], 'status' => 'sent']);
            } catch (UniqueConstraintViolationException) {
                return [Message::query()->where('institution_id', $conversation->institution_id)->where('conversation_id', $conversation->id)
                    ->where('sender_id', $me)->where('client_key', $data['client_key'])->first(), false];
            }
            $conversation->touch();
            // Seuls les membres actifs sont notifiés : un ancien membre ne reçoit rien (T-MSG-02).
            Outbox::emit('message.received', "message.{$message->id}", Recipients::memberships($recipients), 'message', $message->id, $conversation->institution_id);

            return [$message, true];
        });

        return new JsonResponse(['message_id' => $message->id, 'created_at' => $message->created_at], $created ? 201 : 200);
    }

    public function leave(int $institution, string $id): Response
    {
        DB::transaction(function () use ($id) {
            $conversation = $this->conversation($id, lock: true);
            ConversationMember::query()->where('institution_id', $conversation->institution_id)->where('conversation_id', $conversation->id)
                ->where('membership_id', $this->membershipId())->update(['status' => 'left', 'updated_at' => now()]);
        });

        return $this->noContent();
    }

    public function block(Request $request): JsonResponse
    {
        $data = $request->validate(['blocked_id' => ['required', 'integer']]);
        $i = $this->institutionId();
        $me = $this->membershipId();
        if ((int) $data['blocked_id'] === $me || ! Membership::query()->where('institution_id', $i)->whereKey($data['blocked_id'])->exists()) {
            throw ApiException::rule('INVALID_REFERENCE', 'Compte inconnu.', ['blocked_id' => ['Valeur inconnue.']]);
        }
        $block = ContactBlock::query()->firstOrCreate(['institution_id' => $i, 'blocker_id' => $me, 'blocked_id' => $data['blocked_id']]);
        Audit::record('messaging.blocked', 'contact_block', $block->id, [], institutionId: $i);

        return new JsonResponse(['block_id' => $block->id], $block->wasRecentlyCreated ? 201 : 200);
    }

    /** Conversation dont l'acteur est membre actif ; sinon 404 (aucune divulgation). */
    private function conversation(string $id, bool $lock = false): Conversation
    {
        $conversation = $this->local(Conversation::class, $id, $lock);
        $member = ConversationMember::query()->where('institution_id', $conversation->institution_id)->where('conversation_id', $conversation->id)
            ->where('membership_id', $this->membershipId())->where('status', 'active')->exists();
        if (! $member || $conversation->status !== 'active') {
            throw ApiException::notFound();
        }

        return $conversation;
    }

    /** Destinataire actif de la même institution, sans blocage dans un sens ou l'autre. */
    private function assertContactable(int $other): void
    {
        $i = $this->institutionId();
        $me = $this->membershipId();
        if (! Membership::query()->where('institution_id', $i)->whereKey($other)->where('status', 'active')->exists()) {
            throw ApiException::rule('INVALID_REFERENCE', 'Destinataire inconnu.', ['member_ids' => ['Destinataire hors périmètre.']]);
        }
        $blocked = ContactBlock::query()->where('institution_id', $i)
            ->where(fn ($q) => $q->where(['blocker_id' => $other, 'blocked_id' => $me])->orWhere(fn ($w) => $w->where(['blocker_id' => $me, 'blocked_id' => $other])))
            ->exists();
        if ($blocked) {
            throw ApiException::forbidden('Contact impossible avec ce compte.', 'CONTACT_BLOCKED');
        }
    }
}
