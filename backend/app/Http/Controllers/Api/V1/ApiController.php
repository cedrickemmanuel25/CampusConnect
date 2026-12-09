<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\ActiveContext;
use App\Http\Controllers\Controller;
use App\Models\BaseModel;
use App\Support\Api\ApiException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Base des contrôleurs de l'API v1 : contrôleurs minces (§11.2). Les objets locaux sont toujours
 * relus dans l'institution du contexte actif ; un objet d'un autre établissement est introuvable
 * (404, sans divulgation — §11.3).
 */
abstract class ApiController extends Controller
{
    protected function context(): ActiveContext
    {
        return request()->attributes->get(ActiveContext::class)
            ?? throw new \LogicException('Route sans middleware « context ».');
    }

    protected function institutionId(): int
    {
        return $this->context()->institutionId
            ?? throw ApiException::forbidden('Contexte local requis.', 'CONTEXT_MISMATCH');
    }

    /** Rattachement (institution_users.id) de l'acteur dans l'institution du contexte. */
    protected function membershipId(): int
    {
        return $this->context()->membershipId
            ?? throw ApiException::forbidden('Contexte local requis.', 'CONTEXT_MISMATCH');
    }

    /**
     * @template T of BaseModel
     *
     * @param  class-string<T>  $model
     * @return T
     */
    protected function local(string $model, int|string|null $id, bool $lock = false): BaseModel
    {
        if ($id === null || ! ctype_digit((string) $id)) {
            throw ApiException::notFound();
        }
        $query = $this->localQuery($model)->whereKey((int) $id);
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first() ?? throw ApiException::notFound();
    }

    /**
     * @param  class-string<BaseModel>  $model
     */
    protected function localQuery(string $model): Builder
    {
        return $model::query()->where((new $model)->qualifyColumn('institution_id'), $this->institutionId());
    }

    protected function created(array $data): JsonResponse
    {
        return new JsonResponse($data, 201);
    }

    protected function accepted(array $data = []): JsonResponse
    {
        return new JsonResponse($data, 202);
    }

    protected function noContent(): Response
    {
        return response()->noContent();
    }
}
