<?php

namespace App\Providers;

use App\Domain\Access\ContextService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Un seul résolveur par requête (cache des permissions par rôle).
        $this->app->scoped(ContextService::class);
    }

    public function boot(): void
    {
        // Un attribut inconnu ou une relation chargée paresseusement en boucle est une erreur en dev/test.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Débits (§11.3 : 429) : connexion et routes publiques limitées (F-AUTH-02/03, F-PUB-02, F-DOC-03).
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('login|'.mb_strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(30)->by('login-ip|'.$request->ip()),
        ]);
        RateLimiter::for('public', fn (Request $request) => Limit::perMinute(10)->by('public|'.$request->ip()));
        RateLimiter::for('public-read', fn (Request $request) => Limit::perMinute(120)->by('public-read|'.$request->ip()));
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(240)->by($request->user()?->id ?: $request->ip()));
    }
}
