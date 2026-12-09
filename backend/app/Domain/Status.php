<?php

namespace App\Domain;

/**
 * Valeurs d'état validées par l'application (§13.6 : « chaînes validées par un enum applicatif »).
 * Les cycles de vie suivent le chapitre 10 (RG-03, §10.4, §10.7, §10.8) ; les états d'un module
 * sont regroupés ici pour être partagés par services, requêtes et tests.
 */
final class Status
{
    // Établissement — RG-03 : brouillon → en attente → actif ou refusé ; actif → suspendu ; archivage.
    public const INSTITUTION_DRAFT = 'draft';
    public const INSTITUTION_PENDING = 'pending';
    public const INSTITUTION_ACTIVE = 'active';
    public const INSTITUTION_REFUSED = 'refused';
    public const INSTITUTION_SUSPENDED = 'suspended';
    public const INSTITUTION_ARCHIVED = 'archived';

    // Rattachement (institution_users) — F-AUTH-01.
    public const MEMBERSHIP_PENDING = 'pending';
    public const MEMBERSHIP_ACTIVE = 'active';
    public const MEMBERSHIP_REFUSED = 'refused';
    public const MEMBERSHIP_SUSPENDED = 'suspended';

    // Entreprise et recruteurs — RG-14 (entreprise vérifiée avant publication).
    public const COMPANY_PENDING = 'pending';
    public const COMPANY_VERIFIED = 'verified';
    public const COMPANY_REJECTED = 'rejected';
    public const COMPANY_SUSPENDED = 'suspended'; // F-PRO-01 : entreprise suspendue ne publie plus.
    public const COMPANY_USER_ACTIVE = 'active';
    public const COMPANY_USER_REVOKED = 'revoked';

    // Référentiels (facultés, filières, groupes, salles, années…) : actifs ou archivés (RG-04 :
    // une référence historique utilisée n'est jamais supprimée).
    public const REF_ACTIVE = 'active';
    public const REF_ARCHIVED = 'archived';

    public const INSTITUTION_STATUSES = [
        self::INSTITUTION_DRAFT, self::INSTITUTION_PENDING, self::INSTITUTION_ACTIVE,
        self::INSTITUTION_REFUSED, self::INSTITUTION_SUSPENDED, self::INSTITUTION_ARCHIVED,
    ];
}
