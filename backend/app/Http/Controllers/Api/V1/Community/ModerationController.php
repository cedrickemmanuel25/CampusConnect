<?php

namespace App\Http\Controllers\Api\V1\Community;

use App\Domain\Audit\Audit;
use App\Domain\Notifications\Outbox;
use App\Domain\Notifications\Recipients;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\Comment;
use App\Models\ConversationMember;
use App\Models\GroupMember;
use App\Models\Message;
use App\Models\ModerationReport;
use App\Models\Post;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * F-COM-03 — Signalement et modération (RG-09). Le déclarant doit avoir accès au contenu ; le
 * signalement est attribué à un modérateur de l'institution ; seul le modérateur attribué ouvre
 * le signalement et voit le seul contenu signalé (aucun accès général aux messages privés). Un
 * modérateur de A ne peut ouvrir un signalement de B (T-COM-03) ; décision et motif audités.
 */
class ModerationController extends ApiController
{
    private const TARGETS = ['post', 'comment', 'message'];

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'target_type' => ['required', Rule::in(self::TARGETS)],
            'target_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $report = DB::transaction(function () use ($data) {
            $i = $this->institutionId();
            $this->target($data['target_type'], (int) $data['target_id'], forReporter: true);
            $existing = $this->localQuery(ModerationReport::class)->where('reporter_id', $this->membershipId())
                ->where('target_type', $data['target_type'])->where('target_id', $data['target_id'])->whereIn('status', ['open'])->first();
            if ($existing !== null) {
                return $existing;
            }
            $moderator = DB::table('role_assignments as ra')->join('roles as r', 'r.id', '=', 'ra.role_id')
                ->join('institution_users as m', 'm.id', '=', 'ra.membership_id')
                ->where('ra.institution_id', $i)->where('r.code', 'moderator')->where('m.status', 'active')
                ->where(fn ($q) => $q->whereNull('ra.expires_at')->orWhere('ra.expires_at', '>', now()))
                ->orderBy('ra.id')->value('ra.membership_id');
            $report = ModerationReport::query()->create(['institution_id' => $i, 'reporter_id' => $this->membershipId(),
                'target_type' => $data['target_type'], 'target_id' => $data['target_id'], 'reason' => $data['reason'],
                'assigned_to' => $moderator, 'status' => 'open']);
            if ($moderator !== null) {
                Outbox::emit('moderation.assigned', "moderation_report.{$report->id}", Recipients::memberships([$moderator]), 'moderation_report', $report->id, $i);
            }
            Audit::record('moderation.reported', 'moderation_report', $report->id, ['target_type' => $data['target_type']], institutionId: $i);

            return $report;
        });

        return $this->created(['report_id' => $report->id, 'status' => $report->status]);
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(['open', 'decided'])]]);
        $query = $this->localQuery(ModerationReport::class)->where('assigned_to', $this->membershipId())
            ->where('status', $request->query('status', 'open'));

        return new JsonResponse(Paginator::cursor($query, $request, fn (ModerationReport $r) => $this->present($r)));
    }

    public function show(int $institution, string $id): JsonResponse
    {
        $report = $this->assigned($id);
        $target = $this->target($report->target_type, $report->target_id, forReporter: false);

        return new JsonResponse($this->present($report) + ['content' => ['body' => $target->body, 'status' => $target->status,
            'author_id' => $target->author_id ?? $target->sender_id, 'created_at' => $target->created_at]]);
    }

    public function decide(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['keep', 'hide'])], 'reason' => ['required', 'string', 'max:2000']]);

        $report = DB::transaction(function () use ($data, $id) {
            $report = $this->assigned($id, lock: true);
            if ($report->status !== 'open') {
                throw ApiException::conflict('INVALID_TRANSITION', 'Signalement déjà traité.');
            }
            if ($data['decision'] === 'hide') {
                $target = $this->target($report->target_type, $report->target_id, forReporter: false);
                $target->status = 'hidden'; // retiré du public ; preuve conservée
                $target->save();
            }
            $report->status = 'decided';
            $report->decision = $data['decision'];
            $report->save();
            // Le déclarant est informé du traitement, sans données privées.
            Outbox::emit('moderation.decided', "moderation_report.{$report->id}.decided", Recipients::memberships([$report->reporter_id]),
                'moderation_report', $report->id, $report->institution_id);
            Audit::record('moderation.'.$data['decision'], 'moderation_report', $report->id,
                ['target_type' => $report->target_type, 'target_id' => $report->target_id], $data['reason'], $report->institution_id);

            return $report;
        });

        return new JsonResponse(['status' => $report->status, 'decision' => $report->decision]);
    }

    private function assigned(string $id, bool $lock = false): ModerationReport
    {
        $report = $this->local(ModerationReport::class, $id, $lock);
        if ($report->assigned_to !== $this->membershipId()) {
            throw ApiException::notFound();
        }

        return $report;
    }

    /** Contenu ciblé ; pour un déclarant, il doit lui être accessible (sinon 404). */
    private function target(string $type, int $id, bool $forReporter): Post|Comment|Message
    {
        $i = $this->institutionId();
        $target = match ($type) {
            'post' => Post::query()->where('institution_id', $i)->find($id),
            'comment' => Comment::query()->where('institution_id', $i)->find($id),
            'message' => Message::query()->where('institution_id', $i)->find($id),
        } ?? throw ApiException::notFound();
        if (! $forReporter) {
            return $target;
        }
        $member = $this->membershipId();
        $ok = match ($type) {
            'post' => GroupMember::query()->where('institution_id', $i)->where('group_id', $target->group_id)->where('membership_id', $member)->where('status', 'active')->exists(),
            'comment' => GroupMember::query()->where('institution_id', $i)->where('membership_id', $member)->where('status', 'active')
                ->where('group_id', Post::query()->whereKey($target->post_id)->value('group_id'))->exists(),
            'message' => ConversationMember::query()->where('institution_id', $i)->where('conversation_id', $target->conversation_id)
                ->where('membership_id', $member)->where('status', 'active')->exists(),
        };
        if (! $ok) {
            throw ApiException::notFound();
        }

        return $target;
    }

    private function present(ModerationReport $r): array
    {
        return ['id' => $r->id, 'target_type' => $r->target_type, 'target_id' => $r->target_id, 'reason' => $r->reason,
            'status' => $r->status, 'decision' => $r->decision, 'created_at' => $r->created_at];
    }
}
