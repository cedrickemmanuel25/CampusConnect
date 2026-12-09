<?php

namespace App\Support\Api;

use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Pagination par curseur (§11.8 : « pagination curseur ») : {"items": [...], "next_cursor": ?string}. */
final class Paginator
{
    /**
     * @param  callable(mixed): array  $map  projection de chaque élément
     */
    public static function cursor(Builder $query, Request $request, callable $map, string $key = 'items'): array
    {
        $max = (int) config('campus.pagination.max', 100);
        $perPage = min($max, max(1, (int) $request->query('per_page', config('campus.pagination.default', 25))));
        $page = $query->cursorPaginate($perPage, ['*'], 'cursor', $request->query('cursor'));

        return [
            $key => array_map($map, $page->items()),
            'next_cursor' => $page->nextCursor()?->encode(),
        ];
    }
}
