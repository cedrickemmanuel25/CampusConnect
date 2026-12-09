<?php

namespace App\Http\Controllers\Api\V1\Central;

use App\Domain\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Models\PublicContent;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * F-CEN-04 — contenus publics (FAQ, landing, annonces de maintenance). Chaque enregistrement crée
 * une révision ; seule la révision publiée, dans sa fenêtre de dates et d'audience publique, est
 * servie par GET /public/content (T-CEN-04 : un brouillon ne s'affiche jamais). Corps structuré
 * JSON en texte brut : tout balisage HTML est refusé (pas de script non sûr).
 */
class PublicContentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['key' => ['nullable', 'string', 'max:64'], 'status' => ['nullable', Rule::in(['draft', 'published', 'archived', 'withdrawn'])]]);
        $query = PublicContent::query()
            ->when($request->query('key'), fn ($q, $k) => $q->where('content_key', $k))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s));

        return new JsonResponse(Paginator::cursor($query, $request, fn (PublicContent $c) => $this->view($c) + ['status' => $c->status, 'audience' => $c->audience]));
    }

    public function upsert(Request $request, string $key): JsonResponse
    {
        if (! preg_match('/^[a-z0-9._-]{1,64}$/', $key)) {
            throw ApiException::notFound();
        }
        $data = $request->validate([
            'action' => ['required', Rule::in(['save_draft', 'publish', 'withdraw'])],
            'locale' => ['required', 'regex:/^[a-z]{2}(-[A-Z]{2})?$/'],
            'body' => ['nullable', 'required_if:action,save_draft', 'array'],
            'audience' => ['nullable', 'required_with:body', 'regex:/^(public|users|institution:\d+)$/'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'revision' => ['required', 'integer'],
        ]);
        if (isset($data['body']) && ($unsafe = $this->unsafe($data['body'])) !== null) {
            throw ApiException::rule('UNSAFE_CONTENT', 'Le contenu ne doit pas contenir de balisage HTML.', ['body' => ["Champ « {$unsafe} »."]]);
        }

        $content = DB::transaction(function () use ($data, $key, $request) {
            $rows = PublicContent::query()->where('content_key', $key)->where('locale', $data['locale'])->lockForUpdate()->orderByDesc('revision')->get();
            $latest = $rows->first();
            if (($latest?->revision ?? 0) !== (int) $data['revision']) {
                throw ApiException::revisionConflict($latest?->revision ?? 0);
            }
            $published = $rows->firstWhere('status', 'published');

            if ($data['action'] === 'withdraw') {
                $published ?? throw ApiException::conflict('NOT_PUBLISHED', 'Aucune version publiée à retirer.');
                $published->status = 'withdrawn';
                $published->save();
                Audit::record('public_content.withdrawn', 'public_content', $published->id, ['key' => $key, 'locale' => $data['locale']]);

                return $published;
            }

            if (isset($data['body'])) {
                $content = PublicContent::query()->create([
                    'content_key' => $key, 'locale' => $data['locale'], 'body' => $data['body'], 'audience' => $data['audience'],
                    'starts_at' => $data['starts_at'] ?? null, 'ends_at' => $data['ends_at'] ?? null, 'status' => 'draft',
                    'revision' => ($latest?->revision ?? 0) + 1, 'author_id' => $request->user()->id,
                ]);
            } else {
                $content = $latest?->status === 'draft' ? $latest : throw ApiException::conflict('NO_DRAFT', 'Aucun brouillon à publier.');
            }
            if ($data['action'] === 'publish') {
                if ($published !== null) {
                    $published->status = 'archived';
                    $published->save();
                }
                $content->status = 'published';
                $content->save();
            }
            Audit::record("public_content.{$content->status}", 'public_content', $content->id, ['key' => $key, 'locale' => $data['locale'], 'revision' => $content->revision]);

            return $content;
        });

        return new JsonResponse(['content_id' => $content->id, 'status' => $content->status, 'revision' => $content->revision]);
    }

    /** GET /public/content — public uniquement : révisions publiées, audience publique, fenêtre en cours. */
    public function published(Request $request): JsonResponse
    {
        $data = $request->validate([
            'locale' => ['required', 'regex:/^[a-z]{2}(-[A-Z]{2})?$/'],
            'keys' => ['required', 'array', 'min:1', 'max:50'],
            'keys.*' => ['string', 'regex:/^[a-z0-9._-]{1,64}$/'],
        ]);
        $now = now()->format('Y-m-d H:i:s.u');
        $blocks = PublicContent::query()->where('status', 'published')->where('audience', 'public')->where('locale', $data['locale'])
            ->whereIn('content_key', $data['keys'])
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now))
            ->orderBy('content_key')->get()->map(fn (PublicContent $c) => $this->view($c));

        return new JsonResponse(['published_blocks' => $blocks->all()]);
    }

    private function view(PublicContent $c): array
    {
        return ['id' => $c->id, 'key' => $c->content_key, 'locale' => $c->locale, 'body' => $c->body, 'starts_at' => $c->starts_at,
            'ends_at' => $c->ends_at, 'revision' => $c->revision];
    }

    /** Premier chemin contenant du balisage HTML, null si le corps est sûr. */
    private function unsafe(array $body, string $path = ''): ?string
    {
        foreach ($body as $k => $v) {
            $p = $path === '' ? (string) $k : "{$path}.{$k}";
            if (is_array($v) && ($found = $this->unsafe($v, $p)) !== null) {
                return $found;
            }
            if (is_string($v) && preg_match('/<\s*\/?\s*[a-z!?]/i', $v)) {
                return $p;
            }
        }

        return null;
    }
}
