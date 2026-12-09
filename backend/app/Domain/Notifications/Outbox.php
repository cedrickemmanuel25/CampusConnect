<?php

namespace App\Domain\Notifications;

use App\Models\OutboxEvent;
use Illuminate\Support\Facades\DB;

/**
 * Événements métier à diffuser après commit (§11.7, RG-12, §10.11).
 *
 * emit() doit être appelé dans la transaction métier : l'événement n'existe que si la
 * transaction est validée ; le worker (campus:outbox) ne traite que des événements committés.
 * La clé event_key est unique : un même événement n'est jamais diffusé deux fois.
 */
final class Outbox
{
    public const PENDING = 'pending';

    public const PROCESSED = 'processed';

    public const FAILED = 'failed';

    /**
     * @param  list<int>  $recipientUserIds  destinataires (comptes) — la cible réapplique les permissions
     */
    public static function emit(
        string $kind,
        string $eventKey,
        array $recipientUserIds,
        string $targetType,
        int $targetId,
        ?int $institutionId = null,
        array $extra = [],
    ): OutboxEvent {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Outbox::emit doit être appelé dans la transaction métier.');
        }

        return OutboxEvent::query()->create([
            'institution_id' => $institutionId,
            'event_key' => $eventKey,
            'kind' => $kind,
            'payload' => [
                'recipients' => array_values(array_unique($recipientUserIds)),
                'target_type' => $targetType,
                'target_id' => $targetId,
            ] + $extra,
            'status' => self::PENDING,
            'available_at' => now(),
        ]);
    }
}
