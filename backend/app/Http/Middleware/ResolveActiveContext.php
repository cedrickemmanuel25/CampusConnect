<?php

namespace App\Http\Middleware;

use App\Domain\Access\ActiveContext;
use App\Domain\Access\ContextService;
use App\Models\Institution;
use App\Support\Api\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige un contexte actif revalidé (RG-17) et, selon le paramètre, son type :
 *   context            — tout contexte
 *   context:local      — contexte local dont l'institution est celle de /institutions/{institution}
 *   context:central    — contexte central (un contexte central n'ouvre pas les routes locales, §11.5)
 *   context:company    — contexte entreprise
 */
class ResolveActiveContext
{
    public function __construct(private readonly ContextService $contexts) {}

    public function handle(Request $request, Closure $next, ?string $scope = null): Response
    {
        $revoked = false;
        $suspended = false;
        $context = $this->contexts->resolve($request, $revoked, $suspended);
        if ($context === null) {
            throw match (true) {
                // ACC-14 « Espace indisponible » : rattachement ou établissement suspendu.
                $suspended => new ApiException(403, 'CONTEXT_SUSPENDED', 'Cet espace est actuellement suspendu. Choisissez un autre espace.'),
                $revoked => new ApiException(403, 'CONTEXT_REVOKED', 'Votre espace n\'est plus valide. Choisissez à nouveau un espace.'),
                default => new ApiException(403, 'CONTEXT_REQUIRED', 'Choisissez un espace avant de continuer.'),
            };
        }

        if ($scope !== null && $context->scope !== $scope) {
            throw new ApiException(403, 'CONTEXT_MISMATCH', 'Cette opération n\'est pas disponible dans l\'espace actif.');
        }

        if ($scope === 'local') {
            $institution = $request->route('institution');
            $institutionId = $institution instanceof Institution ? $institution->getKey() : (int) $institution;
            if ($context->institutionId !== (int) $institutionId) {
                // Le serveur compare l'institution de la route au rattachement réel (§11.3).
                throw new ApiException(403, 'CONTEXT_MISMATCH', 'Cet établissement ne correspond pas à l\'espace actif.');
            }
        }

        app()->instance(ActiveContext::class, $context);
        $request->attributes->set(ActiveContext::class, $context);

        return $next($request);
    }
}
