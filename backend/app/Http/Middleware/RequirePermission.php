<?php

namespace App\Http\Middleware;

use App\Domain\Access\ActiveContext;
use App\Domain\Access\Channel;
use App\Domain\Access\ContextService;
use App\Support\Api\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * permission:code1,code2 — au moins une permission du contexte actif (après ResolveActiveContext).
 * Les permissions « web » ne figurent jamais dans un contexte natif : le refus distingue ce cas
 * (WEB_ONLY) pour orienter le client vers le Web (RG-18, ACC-14). Contrôle d'objet en plus dans
 * les services et policies.
 */
class RequirePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        /** @var ActiveContext $context */
        $context = $request->attributes->get(ActiveContext::class)
            ?? throw new \LogicException('RequirePermission exige ResolveActiveContext.');

        foreach ($permissions as $permission) {
            if ($context->can($permission)) {
                return $next($request);
            }
        }

        if ($context->channel === Channel::Native) {
            $onWeb = app(ContextService::class)->permissionsFor($context->role, Channel::Web);
            if (array_intersect($permissions, $onWeb) !== []) {
                throw new ApiException(403, 'WEB_ONLY', 'Cette opération est disponible sur la plateforme Web.');
            }
        }

        throw ApiException::forbidden();
    }
}
