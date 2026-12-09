<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table notification_deliveries [G] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class NotificationDelivery extends BaseModel
{
    protected $table = 'notification_deliveries';

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
        ];
    }

    /** notification_id → notifications.id */
    public function notification(): BelongsTo
    {
        return $this->belongsTo(UserNotification::class, 'notification_id');
    }
}
