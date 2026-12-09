<?php

namespace App\Domain\Access;

use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Canal authentifié, déduit du mécanisme établi par le serveur (§11.5) et jamais d'un champ
 * fourni par le client : session Web de première partie ou jeton natif Sanctum.
 */
enum Channel: string
{
    case Web = 'web';
    case Native = 'native';

    public static function of(Request $request): self
    {
        $user = $request->user();
        if ($user !== null && $user->currentAccessToken() instanceof PersonalAccessToken) {
            return self::Native;
        }

        return self::Web;
    }

    /** Au moment de la connexion : une requête Web de première partie possède une session. */
    public static function forLogin(Request $request): self
    {
        return $request->hasSession() ? self::Web : self::Native;
    }
}
