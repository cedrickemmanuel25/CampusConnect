<?php

namespace App\Domain\Notifications;

use App\Models\DeviceToken;
use App\Models\NotificationDelivery;
use App\Models\NotificationPreference;
use App\Models\OutboxEvent;
use App\Models\UserNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * F-NTF-01 / RG-11 — Diffusion après transaction métier. Pour chaque événement de l'outbox :
 * 1. une notification interne par destinataire (unicité user_id + event_key : un rejeu ne crée
 *    pas de doublon, T-NTF-01) — conservée quel que soit le sort des canaux externes ;
 * 2. une livraison par canal externe activé (unicité notification + canal). Aucun fournisseur
 *    push ni e-mail de notification n'est configuré à ce stade (décision ouverte) : la livraison
 *    est consignée « skipped » avec le motif, sans perdre la notification interne.
 * Aucune donnée sensible : la notification ne porte que type, cible et clé.
 */
final class OutboxProcessor
{
    public const CHANNELS = ['push', 'email'];

    /** @return array{processed: int, failed: int} */
    public static function run(int $limit = 200): array
    {
        $done = ['processed' => 0, 'failed' => 0];
        // Comparaison à la microseconde : la liaison par défaut tronque now() à la seconde (DATETIME(6)).
        $ids = OutboxEvent::query()->where('status', Outbox::PENDING)->where('available_at', '<=', now()->format('Y-m-d H:i:s.u'))
            ->orderBy('id')->limit($limit)->pluck('id');
        foreach ($ids as $id) {
            try {
                DB::transaction(function () use ($id) {
                    $event = OutboxEvent::query()->whereKey($id)->where('status', Outbox::PENDING)->lockForUpdate()->first();
                    if ($event === null) {
                        return;
                    }
                    foreach ($event->payload['recipients'] ?? [] as $userId) {
                        self::deliver($event, (int) $userId);
                    }
                    $event->status = Outbox::PROCESSED;
                    $event->save();
                });
                $done['processed']++;
            } catch (Throwable $e) {
                OutboxEvent::query()->whereKey($id)->update(['status' => Outbox::FAILED, 'updated_at' => now()]);
                report($e);
                $done['failed']++;
            }
        }

        return $done;
    }

    private static function deliver(OutboxEvent $event, int $userId): void
    {
        try {
            $notification = UserNotification::query()->firstOrCreate(
                ['user_id' => $userId, 'event_key' => $event->event_key],
                ['institution_id' => $event->institution_id, 'kind' => $event->kind,
                    'target_type' => $event->payload['target_type'] ?? 'unknown', 'target_id' => (int) ($event->payload['target_id'] ?? 0)],
            );
        } catch (UniqueConstraintViolationException) {
            return; // déjà créée par un traitement concurrent
        }
        foreach (self::CHANNELS as $channel) {
            if (! self::enabled($userId, $event->kind, $channel)) {
                continue;
            }
            $reason = match ($channel) {
                'push' => DeviceToken::query()->where('user_id', $userId)->whereNull('revoked_at')->exists()
                    ? 'Aucun fournisseur push configuré.' : 'Aucun appareil enregistré.',
                'email' => 'Envoi e-mail des notifications non configuré.',
            };
            NotificationDelivery::query()->firstOrCreate(['notification_id' => $notification->id, 'channel' => $channel],
                ['status' => 'skipped', 'attempts' => 0, 'last_error' => $reason]);
        }
    }

    /** Préférence du compte ; par défaut, push activé et e-mail désactivé (proposition, D-NTF). */
    public static function enabled(int $userId, string $kind, string $channel): bool
    {
        $pref = NotificationPreference::query()->where('user_id', $userId)->where('kind', $kind)->where('channel', $channel)->value('enabled');

        return $pref === null ? $channel === 'push' : (bool) $pref;
    }
}
