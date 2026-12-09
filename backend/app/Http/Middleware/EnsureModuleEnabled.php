<?php

namespace App\Http\Middleware;

use App\Domain\Central\Entitlements;
use App\Support\Api\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * T-CEN-02 : un module désactivé pour l'établissement refuse son API locale, même par lien
 * direct (403 MODULE_DISABLED). Les données restent conservées : aucune purge (F-CEN-02).
 */
class EnsureModuleEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $institution = $request->route('institution');
        $module = Entitlements::moduleOf($request->route()?->getControllerClass());
        if ($module !== null && $institution !== null && ! Entitlements::enabled((int) $institution, $module)) {
            throw ApiException::forbidden('Ce module n’est pas activé pour votre établissement.', 'MODULE_DISABLED');
        }

        return $next($request);
    }
}
