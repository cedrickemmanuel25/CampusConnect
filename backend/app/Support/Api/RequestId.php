<?php

namespace App\Support\Api;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Identifiant de corrélation de la requête (en-tête X-Request-Id, journal d'audit, erreurs). */
final class RequestId
{
    public const ATTRIBUTE = 'cc.request_id';

    public static function current(?Request $request = null): string
    {
        $request ??= request();
        $id = $request->attributes->get(self::ATTRIBUTE);
        if (! $id) {
            $incoming = (string) $request->headers->get('X-Request-Id', '');
            $id = preg_match('/^[A-Za-z0-9._-]{8,64}$/', $incoming) ? $incoming : (string) Str::uuid();
            $request->attributes->set(self::ATTRIBUTE, $id);
        }

        return $id;
    }
}
