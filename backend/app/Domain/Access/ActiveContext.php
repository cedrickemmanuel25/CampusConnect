<?php

namespace App\Domain\Access;

use App\Models\Role;

/**
 * Espace actif d'une session : projection d'une habilitation valide (RG-17), jamais un rôle
 * choisi librement. Local = rattachement + rôle local ; central = habilitation centrale ;
 * company = adhésion à une entreprise vérifiée.
 */
final class ActiveContext
{
    /** @param list<string> $permissions permissions effectives pour le canal courant */
    public function __construct(
        public readonly string $id,
        public readonly string $scope,
        public readonly Role $role,
        public readonly Channel $channel,
        public readonly array $permissions,
        public readonly string $label,
        public readonly ?int $institutionId = null,
        public readonly ?int $membershipId = null,
        public readonly ?int $roleAssignmentId = null,
        public readonly ?int $centralAssignmentId = null,
        public readonly ?int $companyId = null,
        public readonly int $revision = 0,
    ) {}

    public function isLocal(): bool
    {
        return $this->scope === 'local';
    }

    public function isCentral(): bool
    {
        return $this->scope === 'central';
    }

    public function isCompany(): bool
    {
        return $this->scope === 'company';
    }

    public function can(string $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }

    public function withRevision(int $revision): self
    {
        $clone = clone $this;

        return new self(
            $clone->id, $clone->scope, $clone->role, $clone->channel, $clone->permissions, $clone->label,
            $clone->institutionId, $clone->membershipId, $clone->roleAssignmentId, $clone->centralAssignmentId,
            $clone->companyId, $revision,
        );
    }

    /** Projection client (GET /auth/contexts, /auth/me). Les capacités ne remplacent jamais une Policy. */
    public function toArray(bool $withCapabilities = true): array
    {
        $data = [
            'context_id' => $this->id,
            'scope' => $this->scope,
            'label' => $this->label,
            'role' => ['code' => $this->role->code, 'label' => $this->role->label],
            'channel' => $this->channel->value,
            'institution_id' => $this->institutionId,
            'company_id' => $this->companyId,
        ];
        if ($withCapabilities) {
            $data['capabilities'] = $this->permissions;
        } else {
            $data['capabilities_summary'] = count($this->permissions);
        }

        return $data;
    }
}
