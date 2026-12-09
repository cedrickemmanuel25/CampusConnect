<?php

namespace App\Http\Controllers\Api\V1\Support;

use App\Domain\Access\ActiveContext;
use App\Domain\Access\ContextService;
use App\Domain\Audit\Audit;
use App\Domain\Notifications\Outbox;
use App\Http\Controllers\Controller;
use App\Models\StoredFile;
use App\Models\SupportTicket;
use App\Models\TicketEvent;
use App\Support\Api\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * F-SUP-01 / F-SUP-02 — Support (RG-13). Un utilisateur ne voit que ses tickets ; un agent
 * (contexte central avec permission support) n'accède qu'aux tickets qui lui sont assignés
 * (T-SUP-01). Ne jamais demander de mot de passe ; le support ne modifie aucune décision
 * académique. Changements de statut audités (T-SUP-02). Catégorie « security » : priorité haute.
 */
class SupportController extends Controller
{
    public const CATEGORIES = ['access', 'technical', 'functional', 'security', 'other'];

    public const STATUSES = ['open', 'pending', 'escalated', 'resolved', 'closed'];

    public function index(Request $request): JsonResponse
    {
        // Filtre de statut : un statut ou une liste séparée par des virgules (filtres d'ACC-12, KNOWN_ISSUES §L1).
        $statuses = array_values(array_filter(explode(',', (string) $request->query('status', ''))));
        validator(['status' => $statuses], ['status.*' => [Rule::in(self::STATUSES)]])->validate();
        $agent = $this->agentContext($request, 'support.ticket.read');
        $tickets = SupportTicket::query()->with('institution:id,name')
            ->when($agent, fn ($q) => $q->where('assigned_to', $request->user()->id), fn ($q) => $q->where('requester_id', $request->user()->id))
            ->when($statuses !== [], fn ($q) => $q->whereIn('status', $statuses))
            ->orderByDesc('id')->cursorPaginate(min(100, max(1, (int) $request->query('per_page', 25))), ['*'], 'cursor', $request->query('cursor'));

        return new JsonResponse(['tickets' => array_map(fn (SupportTicket $t) => $this->present($t), $tickets->items()), 'next_cursor' => $tickets->nextCursor()?->encode()]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        [$ticket, $agent] = $this->readable($request, $id);
        $userId = $request->user()->id;
        $events = TicketEvent::query()->where('ticket_id', $ticket->id)->when(! $agent, fn ($q) => $q->where('visibility', 'public'))
            ->orderBy('id')->get(['id', 'actor_id', 'body', 'status', 'visibility', 'file_id', 'created_at'])
            // `mine` : message de l'utilisateur connecté (« Vous » dans le fil d'ACC-12).
            ->map(fn (TicketEvent $e) => $e->toArray() + ['mine' => $e->actor_id === $userId]);

        return new JsonResponse($this->present($ticket) + ['events' => $events->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'institution_id' => ['nullable', 'integer'],
            'category' => ['required', Rule::in(self::CATEGORIES)],
            'subject' => ['required', 'string', 'max:191'],
            'body' => ['required', 'string', 'max:10000'],
            'file_id' => ['nullable', 'integer'],
        ]);
        $user = $request->user();
        if (! empty($data['institution_id']) && ! DB::table('institution_users')->where('user_id', $user->id)->where('institution_id', $data['institution_id'])->where('status', 'active')->exists()) {
            throw ApiException::rule('INVALID_REFERENCE', 'Établissement hors de vos rattachements.', ['institution_id' => ['Valeur inconnue.']]);
        }
        $this->assertOwnFile($data['file_id'] ?? null, $user->id);

        $ticket = DB::transaction(function () use ($data, $user) {
            do {
                $reference = 'SUP-'.strtoupper(Str::random(8));
            } while (SupportTicket::query()->where('reference', $reference)->exists());
            $ticket = SupportTicket::query()->create(['institution_id' => $data['institution_id'] ?? null, 'requester_id' => $user->id,
                'assigned_to' => $this->router(), 'reference' => $reference, 'category' => $data['category'],
                'priority' => $data['category'] === 'security' ? 'high' : 'normal', 'subject' => $data['subject'], 'status' => 'open']);
            TicketEvent::query()->create(['ticket_id' => $ticket->id, 'actor_id' => $user->id, 'body' => $data['body'], 'status' => 'open',
                'visibility' => 'public', 'file_id' => $data['file_id'] ?? null]);
            if ($ticket->assigned_to !== null) {
                Outbox::emit('support.assigned', "support_ticket.{$ticket->id}.assigned", [$ticket->assigned_to], 'support_ticket', $ticket->id);
            }
            Audit::record('support.ticket_opened', 'support_ticket', $ticket->id, ['category' => $ticket->category, 'priority' => $ticket->priority],
                institutionId: $ticket->institution_id);

            return $ticket;
        });

        return new JsonResponse(['reference' => $ticket->reference, 'ticket_id' => $ticket->id, 'status' => $ticket->status], 201);
    }

    public function event(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            // Clôture confirmée par le demandeur : message facultatif (ACC-12, KNOWN_ISSUES §L1).
            'body' => ['required_unless:status,closed', 'nullable', 'string', 'max:10000'],
            'status' => ['required', Rule::in(self::STATUSES)],
            'visibility' => ['required', Rule::in(['public', 'internal'])],
            'file_id' => ['nullable', 'integer'],
        ]);
        $this->assertOwnFile($data['file_id'] ?? null, $request->user()->id);

        $ticket = DB::transaction(function () use ($data, $request, $id) {
            [$ticket, $agent] = $this->readable($request, $id, lock: true);
            $previous = $ticket->status;
            if ($agent) {
                if (! $this->agentContext($request, 'support.ticket.respond')) {
                    throw ApiException::forbidden();
                }
                if ($data['status'] === 'escalated' && $previous !== 'escalated' && ! $this->agentContext($request, 'support.escalate')) {
                    throw ApiException::forbidden('Escalade non autorisée.');
                }
            } elseif ($data['visibility'] !== 'public' || ! in_array($data['status'], [$previous, 'closed'], true) || $previous === 'closed') {
                // Le demandeur répond publiquement ou confirme la clôture ; il ne change pas le routage.
                throw ApiException::forbidden('Action réservée à l\'agent assigné.');
            }
            TicketEvent::query()->create(['ticket_id' => $ticket->id, 'actor_id' => $request->user()->id, 'body' => $data['body'] ?? '',
                'status' => $data['status'], 'visibility' => $data['visibility'], 'file_id' => $data['file_id'] ?? null]);
            $ticket->status = $data['status'];
            $ticket->save();
            if ($agent && $data['visibility'] === 'public') {
                Outbox::emit('support.reply', "support_ticket.{$ticket->id}.".TicketEvent::query()->where('ticket_id', $ticket->id)->max('id'),
                    [$ticket->requester_id], 'support_ticket', $ticket->id);
            }
            if ($previous !== $data['status']) {
                Audit::record('support.status_changed', 'support_ticket', $ticket->id, ['from' => $previous, 'to' => $data['status']], institutionId: $ticket->institution_id);
            }

            return $ticket;
        });

        return new JsonResponse(['ticket_id' => $ticket->id, 'status' => $ticket->status]);
    }

    /** @return array{0: SupportTicket, 1: bool} ticket du demandeur ou de l'agent assigné, sinon 404. */
    private function readable(Request $request, string $id, bool $lock = false): array
    {
        $query = SupportTicket::query()->whereKey(ctype_digit($id) ? (int) $id : 0);
        $ticket = ($lock ? $query->lockForUpdate() : $query)->first() ?? throw ApiException::notFound();
        $userId = $request->user()->id;
        if ($ticket->assigned_to === $userId && $this->agentContext($request, 'support.ticket.read')) {
            return [$ticket, true];
        }
        if ($ticket->requester_id === $userId) {
            return [$ticket, false];
        }
        throw ApiException::notFound();
    }

    /** Contexte central actif portant la permission (agent), sinon null : simple demandeur. */
    private function agentContext(Request $request, string $permission): ?ActiveContext
    {
        $ctx = app(ContextService::class)->resolve($request);

        return $ctx !== null && $ctx->isCentral() && $ctx->can($permission) ? $ctx : null;
    }

    /** Routage : agent support actif ayant le moins de tickets ouverts. */
    private function router(): ?int
    {
        $agents = DB::table('central_assignments as ca')->join('roles as r', 'r.id', '=', 'ca.role_id')->where('r.code', 'support_agent')
            ->where(fn ($q) => $q->whereNull('ca.expires_at')->orWhere('ca.expires_at', '>', now()))->pluck('ca.user_id')->unique();
        if ($agents->isEmpty()) {
            return null;
        }
        $load = SupportTicket::query()->whereIn('assigned_to', $agents)->whereNotIn('status', ['resolved', 'closed'])
            ->groupBy('assigned_to')->selectRaw('assigned_to, count(*) as n')->pluck('n', 'assigned_to');

        return (int) $agents->sortBy(fn ($id) => [(int) ($load[$id] ?? 0), $id])->first();
    }

    private function assertOwnFile(?int $fileId, int $userId): void
    {
        if ($fileId !== null && ! StoredFile::query()->whereKey($fileId)->where('owner_user_id', $userId)->where('scan_status', 'clean')->exists()) {
            throw ApiException::rule('INVALID_FILE', 'Pièce jointe inconnue ou non analysée.', ['file_id' => ['Fichier invalide.']]);
        }
    }

    private function present(SupportTicket $t): array
    {
        return ['id' => $t->id, 'reference' => $t->reference, 'institution_id' => $t->institution_id, 'category' => $t->category,
            'priority' => $t->priority, 'subject' => $t->subject, 'status' => $t->status, 'created_at' => $t->created_at, 'updated_at' => $t->updated_at,
            // Contexte affiché par ACC-12 (null : demande hors établissement).
            'institution_name' => $t->institution?->name];
    }
}
