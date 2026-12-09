<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\Idempotency;
use App\Http\Middleware\RequirePermission;
use App\Http\Middleware\ResolveActiveContext;
use App\Support\Api\ErrorRenderer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum SPA : les requêtes du front Web de première partie (SANCTUM_STATEFUL_DOMAINS)
        // sont authentifiées par cookie de session + CSRF ; l'application mobile utilise un jeton.
        $middleware->statefulApi();

        // Identifiant de requête dans les journaux, l'audit et les réponses d'erreur (§11.3).
        $middleware->api(prepend: [AssignRequestId::class]);

        $middleware->alias([
            'context' => ResolveActiveContext::class,
            'permission' => RequirePermission::class,
            'idempotent' => Idempotency::class,
            'module' => \App\Http\Middleware\EnsureModuleEnabled::class,
        ]);

        // Une API ne redirige jamais vers une page de connexion : 401 JSON.
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Toujours répondre en JSON sur l'API (clients React et Flutter), au format d'erreur commun.
        // Une erreur métier (4xx au format du cahier) est une réponse attendue, pas un incident :
        // elle n'est pas écrite dans le journal applicatif (les actions sensibles sont dans audit_logs).
        $exceptions->dontReport(\App\Support\Api\ApiException::class);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );
        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return ErrorRenderer::render($e, $request);
            }

            return null;
        });
    })->create();
