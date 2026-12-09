<?php

namespace App\Domain\Library;

use App\Domain\Access\ActiveContext;
use App\Models\LibraryItem;
use App\Support\Api\ApiException;

/**
 * Droits documentaires d'une notice (RG-08, T-BIB-01/02). access_rule (proposition de schéma) :
 * {
 *   "audience": "institution" | "roles",  // public de la notice
 *   "roles": ["student", "teacher"],       // si audience = roles : codes de rôle local autorisés
 *   "download": true | false              // false : notice ou lien seulement, aucune copie servie
 * }
 */
final class LibraryAccess
{
    public static function validateRule(mixed $rule): array
    {
        $errors = [];
        if (! is_array($rule) || ! in_array($rule['audience'] ?? null, ['institution', 'roles'], true)) {
            $errors['access_rule.audience'] = ['Valeurs admises : institution, roles.'];
        } elseif ($rule['audience'] === 'roles' && (! is_array($rule['roles'] ?? null) || $rule['roles'] === []
            || array_diff($rule['roles'], array_keys(array_filter(config('campus.roles'), fn ($r) => $r['scope'] === 'local'))) !== [])) {
            $errors['access_rule.roles'] = ['Liste de rôles locaux connus requise.'];
        }
        if (! is_bool($rule['download'] ?? null)) {
            $errors['access_rule.download'] = ['Booléen requis.'];
        }
        if ($errors !== []) {
            throw ApiException::rule('ACCESS_RULE_INVALID', 'Règle d\'accès invalide.', $errors);
        }

        return ['audience' => $rule['audience'], 'roles' => $rule['audience'] === 'roles' ? array_values($rule['roles']) : [], 'download' => $rule['download']];
    }

    /** La notice est visible dans le catalogue du contexte. */
    public static function canView(LibraryItem $item, ActiveContext $ctx): bool
    {
        if ($item->status !== 'published' || $item->institution_id !== $ctx->institutionId) {
            return false;
        }
        if ($ctx->can('library.catalog.manage')) {
            return true;
        }
        $rule = $item->access_rule;

        return ($rule['audience'] ?? null) === 'institution'
            || (($rule['audience'] ?? null) === 'roles' && in_array($ctx->role->code, $rule['roles'] ?? [], true));
    }

    /** Le fichier de la notice peut être servi au contexte (droit de diffusion + permission). */
    public static function canOpen(LibraryItem $item, ActiveContext $ctx): bool
    {
        return $item->file_id !== null && self::canView($item, $ctx)
            && ($ctx->can('library.catalog.manage') || (($item->access_rule['download'] ?? false) === true && $ctx->can('library.file.access')));
    }
}
