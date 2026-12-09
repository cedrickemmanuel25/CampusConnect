<?php

namespace App\Http\Controllers\Api\V1\Community;

use App\Domain\Access\Audience;
use App\Domain\Audit\Audit;
use App\Domain\Files\FileStore;
use App\Domain\Notifications\Outbox;
use App\Domain\Notifications\Recipients;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\ClassGroup;
use App\Models\Comment;
use App\Models\CommunityGroup;
use App\Models\GroupMember;
use App\Models\Post;
use App\Models\Program;
use App\Models\Reaction;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * F-COM-01 / F-COM-02 — Groupes communautaires locaux (RG-09). Adhésion active contrôlée avant
 * lecture et écriture ; un non-membre ne lit pas une publication privée (T-COM-01) ; un groupe
 * public se lit dans son audience (groupe annuel ou programme le cas échéant).
 */
class CommunityController extends ApiController
{
    public const POST_KINDS = ['discussion', 'revision', 'classified'];

    public function index(Request $request): JsonResponse
    {
        $ctx = $this->context();
        $mine = GroupMember::query()->where('institution_id', $ctx->institutionId)->where('membership_id', $ctx->membershipId)
            ->whereIn('status', ['active', 'pending'])->pluck('status', 'group_id');
        $query = $this->localQuery(CommunityGroup::class)->where('status', 'active')
            ->where(fn ($q) => $q->whereIn('id', $mine->keys())->orWhere(fn ($w) => $this->audienceScope($w)->where('visibility', 'public')));

        return new JsonResponse(Paginator::cursor($query, $request, fn (CommunityGroup $g) => $this->present($g) + ['my_status' => $mine[$g->id] ?? null]));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'kind' => ['required', Rule::in(['official', 'revision'])],
            'visibility' => ['required', Rule::in(['public', 'private'])],
            'class_id' => ['nullable', 'integer'],
            'program_id' => ['nullable', 'integer'],
        ]);
        $ctx = $this->context();
        if ($data['kind'] === 'official' && ! $ctx->can('community.groups.manage')) {
            throw ApiException::forbidden('Seule l\'administration crée un groupe officiel.');
        }
        if (! empty($data['class_id'])) {
            $this->local(ClassGroup::class, $data['class_id']);
            if (! $ctx->can('community.groups.manage') && ! in_array((int) $data['class_id'], Audience::classIds($ctx), true)) {
                throw ApiException::rule('OUT_OF_SCOPE', 'Groupe annuel hors de votre périmètre.', ['class_id' => ['Hors périmètre.']]);
            }
        }
        if (! empty($data['program_id'])) {
            $this->local(Program::class, $data['program_id']);
            if (! $ctx->can('community.groups.manage') && ! in_array((int) $data['program_id'], Audience::programIds($ctx), true)) {
                throw ApiException::rule('OUT_OF_SCOPE', 'Programme hors de votre périmètre.', ['program_id' => ['Hors périmètre.']]);
            }
        }

        $group = DB::transaction(function () use ($data, $ctx) {
            $group = CommunityGroup::query()->create(['institution_id' => $ctx->institutionId, 'status' => 'active',
                'class_id' => $data['class_id'] ?? null, 'program_id' => $data['program_id'] ?? null] + array_intersect_key($data, array_flip(['name', 'kind', 'visibility'])));
            GroupMember::query()->create(['institution_id' => $ctx->institutionId, 'group_id' => $group->id, 'membership_id' => $ctx->membershipId, 'status' => 'active']);
            Audit::record('community.group_created', 'community_group', $group->id, ['kind' => $group->kind, 'visibility' => $group->visibility], institutionId: $ctx->institutionId);

            return $group;
        });

        return $this->created(['group_id' => $group->id, 'status' => $group->status]);
    }

    /** join / leave pour soi ; approve / reject d'une demande pour la gestion des groupes. */
    public function membership(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['join', 'leave', 'approve', 'reject'])],
            'membership_id' => ['required_if:action,approve,reject', 'nullable', 'integer'],
        ]);
        $ctx = $this->context();

        $member = DB::transaction(function () use ($data, $id, $ctx) {
            // Un groupe privé de l'audience reste joignable (demande en attente) sans être lisible.
            $group = $this->local(CommunityGroup::class, $id, true);
            if ($group->status !== 'active') {
                throw ApiException::notFound();
            }
            if (in_array($data['action'], ['approve', 'reject'], true)) {
                if (! $ctx->can('community.groups.manage')) {
                    throw ApiException::forbidden();
                }
                $member = GroupMember::query()->where('institution_id', $group->institution_id)->where('group_id', $group->id)
                    ->where('membership_id', $data['membership_id'])->where('status', 'pending')->lockForUpdate()->first() ?? throw ApiException::notFound();
                $member->status = $data['action'] === 'approve' ? 'active' : 'rejected';
                $member->save();

                return $member;
            }
            $member = GroupMember::query()->firstOrNew(['institution_id' => $group->institution_id, 'group_id' => $group->id, 'membership_id' => $ctx->membershipId]);
            if ($data['action'] === 'leave') {
                if (! $member->exists) {
                    throw ApiException::notFound();
                }
                $member->status = 'left'; // départ : plus de nouveaux contenus ni de lecture privée
            } elseif (! in_array($member->status, ['active', 'pending'], true)) {
                if (! $this->inAudience($group)) {
                    throw ApiException::notFound();
                }
                $member->status = $group->visibility === 'public' ? 'active' : 'pending';
            }
            $member->save();

            return $member;
        });

        return new JsonResponse(['status' => $member->status]);
    }

    public function posts(Request $request, int $institution, string $id): JsonResponse
    {
        $request->validate(['kind' => ['nullable', Rule::in(self::POST_KINDS)]]);
        $group = $this->readableGroup($id);
        $query = $this->localQuery(Post::class)->where('group_id', $group->id)->where('status', 'published')
            ->when($request->query('kind'), fn ($q, $k) => $q->where('kind', $k))->orderByDesc('id');

        return new JsonResponse(Paginator::cursor($query, $request, fn (Post $p) => $this->presentPost($p)));
    }

    public function storePost(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(self::POST_KINDS)],
            'body' => ['required', 'string', 'max:10000'],
            'file_id' => ['nullable', 'integer'],
        ]);
        FileStore::assertOwned($data['file_id'] ?? null, $request->user()->id, $this->institutionId(), 'file_id');
        $post = DB::transaction(function () use ($data, $id) {
            $group = $this->activeMemberGroup($id);
            $post = Post::query()->create(['institution_id' => $group->institution_id, 'group_id' => $group->id, 'author_id' => $this->membershipId(),
                'kind' => $data['kind'], 'body' => $data['body'], 'file_id' => $data['file_id'] ?? null, 'status' => 'published']);
            $members = GroupMember::query()->where('institution_id', $group->institution_id)->where('group_id', $group->id)->where('status', 'active')
                ->where('membership_id', '<>', $this->membershipId())->pluck('membership_id')->all();
            Outbox::emit('community.post', "post.{$post->id}", Recipients::memberships($members), 'post', $post->id, $group->institution_id);

            return $post;
        });

        return $this->created(['post_id' => $post->id, 'status' => $post->status]);
    }

    public function comment(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        $comment = DB::transaction(function () use ($data, $id) {
            $post = $this->local(Post::class, $id);
            if ($post->status !== 'published') {
                throw ApiException::notFound();
            }
            $this->activeMemberGroup((string) $post->group_id);

            return Comment::query()->create(['institution_id' => $post->institution_id, 'post_id' => $post->id, 'author_id' => $this->membershipId(),
                'body' => $data['body'], 'status' => 'published']);
        });

        return $this->created(['comment_id' => $comment->id]);
    }

    public function comments(Request $request, int $institution, string $id): JsonResponse
    {
        $post = $this->local(Post::class, $id);
        $this->readableGroup((string) $post->group_id);
        if ($post->status !== 'published') {
            throw ApiException::notFound();
        }
        $query = $this->localQuery(Comment::class)->where('post_id', $post->id)->where('status', 'published');

        return new JsonResponse(Paginator::cursor($query, $request, fn (Comment $c) => ['id' => $c->id, 'author_id' => $c->author_id, 'body' => $c->body, 'created_at' => $c->created_at]));
    }

    /** Réaction unique par compte et type (F-COM-02) ; un second envoi est sans effet. */
    public function react(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate(['kind' => ['required', 'string', 'max:24', 'alpha_dash'], 'remove' => ['sometimes', 'boolean']]);
        $post = $this->local(Post::class, $id);
        if ($post->status !== 'published') {
            throw ApiException::notFound();
        }
        $this->activeMemberGroup((string) $post->group_id);
        $key = ['institution_id' => $post->institution_id, 'post_id' => $post->id, 'membership_id' => $this->membershipId(), 'kind' => $data['kind']];
        if (! empty($data['remove'])) {
            Reaction::query()->where($key)->delete();
        } else {
            try {
                Reaction::query()->firstOrCreate($key);
            } catch (UniqueConstraintViolationException) {
                // envoi concurrent : réaction déjà enregistrée
            }
        }

        return new JsonResponse(['post_id' => $post->id, 'counts' => Reaction::query()->where('institution_id', $post->institution_id)
            ->where('post_id', $post->id)->groupBy('kind')->selectRaw('kind, count(*) as n')->pluck('n', 'kind')->map(fn ($n) => (int) $n)]);
    }

    /* ---------------------------------------------------------------- internes */

    /** Groupe lisible : membre actif, ou groupe public dans l'audience. Sinon 404. */
    private function readableGroup(string $id): CommunityGroup
    {
        $group = $this->local(CommunityGroup::class, $id);
        if ($group->status !== 'active') {
            throw ApiException::notFound();
        }
        if ($this->isActiveMember($group) || ($group->visibility === 'public' && $this->inAudience($group))) {
            return $group;
        }
        throw ApiException::notFound();
    }

    private function activeMemberGroup(string $id): CommunityGroup
    {
        $group = $this->local(CommunityGroup::class, $id);
        if ($group->status !== 'active' || ! $this->isActiveMember($group)) {
            throw ApiException::notFound();
        }

        return $group;
    }

    private function isActiveMember(CommunityGroup $group): bool
    {
        return GroupMember::query()->where('institution_id', $group->institution_id)->where('group_id', $group->id)
            ->where('membership_id', $this->membershipId())->where('status', 'active')->exists();
    }

    private function inAudience(CommunityGroup $group): bool
    {
        $ctx = $this->context();

        return ($group->class_id === null || in_array($group->class_id, Audience::classIds($ctx), true) || $ctx->can('community.groups.manage'))
            && ($group->program_id === null || in_array($group->program_id, Audience::programIds($ctx), true) || $ctx->can('community.groups.manage'));
    }

    private function audienceScope($query)
    {
        $ctx = $this->context();
        if ($ctx->can('community.groups.manage')) {
            return $query;
        }

        return $query->where(fn ($q) => $q->whereNull('class_id')->orWhereIn('class_id', Audience::classIds($ctx)))
            ->where(fn ($q) => $q->whereNull('program_id')->orWhereIn('program_id', Audience::programIds($ctx)));
    }

    private function present(CommunityGroup $g): array
    {
        return ['id' => $g->id, 'name' => $g->name, 'kind' => $g->kind, 'visibility' => $g->visibility, 'class_id' => $g->class_id,
            'program_id' => $g->program_id, 'status' => $g->status];
    }

    private function presentPost(Post $p): array
    {
        return ['id' => $p->id, 'group_id' => $p->group_id, 'author_id' => $p->author_id, 'kind' => $p->kind, 'body' => $p->body,
            'has_file' => $p->file_id !== null, 'file_id' => $p->file_id, 'created_at' => $p->created_at,
            'comments' => Comment::query()->where('institution_id', $p->institution_id)->where('post_id', $p->id)->where('status', 'published')->count()];
    }
}
