<?php

namespace App\Http\Controllers\Api\V1\Library;

use App\Domain\Audit\Audit;
use App\Domain\Files\FileStore;
use App\Domain\Library\LibraryAccess;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\LibraryItem;
use App\Support\Api\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * F-BIB-01 / F-BIB-02 — Catalogue numérique (RG-08). Fichier servi uniquement via
 * POST /files/{id}/access (resource_type = library_item), après contrôle LibraryAccess::canOpen.
 * Aucun prêt physique dans le périmètre initial.
 */
class LibraryController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100'], 'domain' => ['nullable', 'string', 'max:100']]);
        $ctx = $this->context();
        $query = $this->localQuery(LibraryItem::class)->where('status', 'published')
            ->when($request->query('domain'), fn ($q, $d) => $q->where('domain', $d))
            ->when($request->query('q'), fn ($q, $term) => $q->where(fn ($w) => $w->where('title', 'like', '%'.addcslashes($term, '%_\\').'%')
                ->orWhere('author', 'like', '%'.addcslashes($term, '%_\\').'%')))
            ->when(! $ctx->can('library.catalog.manage'), fn ($q) => $q->where(fn ($w) => $w
                ->whereJsonContains('access_rule->audience', 'institution')
                ->orWhereJsonContains('access_rule->roles', $ctx->role->code)))
            ->orderBy('title')->orderBy('id');
        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));
        $page = $query->cursorPaginate($perPage, ['*'], 'cursor', $request->query('cursor'));

        return new JsonResponse([
            'items' => collect($page->items())->filter(fn (LibraryItem $i) => LibraryAccess::canView($i, $ctx))->map(fn (LibraryItem $i) => $this->present($i))->values()->all(),
            'next_cursor' => $page->nextCursor()?->encode(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:191'],
            'author' => ['required', 'string', 'max:191'],
            'domain' => ['required', 'string', 'max:100'],
            'license' => ['required', 'string', 'max:191'],
            'file_id' => ['nullable', 'integer'],
            'external_url' => ['nullable', 'url:https', 'max:500'],
            'access_rule' => ['required', 'array'],
        ]);
        if (empty($data['file_id']) && empty($data['external_url'])) {
            throw ApiException::rule('LOCATION_REQUIRED', 'Fichier ou lien licite requis.', ['file_id' => ['Fichier ou lien requis.']]);
        }
        $rule = LibraryAccess::validateRule($data['access_rule']);
        FileStore::assertOwned($data['file_id'] ?? null, $request->user()->id, $this->institutionId(), 'file_id');

        $item = DB::transaction(function () use ($data, $rule) {
            $item = LibraryItem::query()->create(['institution_id' => $this->institutionId(), 'status' => 'published', 'access_rule' => $rule]
                + array_intersect_key($data, array_flip(['title', 'author', 'domain', 'license', 'file_id', 'external_url'])));
            Audit::record('library.item_published', 'library_item', $item->id, ['download' => $rule['download']], institutionId: $item->institution_id);

            return $item;
        });

        return $this->created(['item_id' => $item->id, 'status' => $item->status]);
    }

    /** Retrait sur demande fondée (F-BIB-01) : la notice et son fichier cessent d'être servis. */
    public function update(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['published', 'withdrawn'])], 'reason' => ['required', 'string', 'max:1000'],
            'access_rule' => ['sometimes', 'array']]);
        $item = DB::transaction(function () use ($data, $id) {
            $item = $this->local(LibraryItem::class, $id, true);
            $item->status = $data['status'];
            if (isset($data['access_rule'])) {
                $item->access_rule = LibraryAccess::validateRule($data['access_rule']);
            }
            $item->save();
            Audit::record('library.item_'.$item->status, 'library_item', $item->id, [], $data['reason'], $item->institution_id);

            return $item;
        });

        return new JsonResponse($this->present($item));
    }

    private function present(LibraryItem $i): array
    {
        return ['id' => $i->id, 'title' => $i->title, 'author' => $i->author, 'domain' => $i->domain, 'license' => $i->license,
            'external_url' => $i->external_url, 'has_file' => $i->file_id !== null, 'file_id' => $i->file_id,
            'can_download' => LibraryAccess::canOpen($i, $this->context()), 'status' => $i->status];
    }
}
