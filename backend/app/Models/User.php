<?php

namespace App\Models;

use DateTimeInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * Identité globale [G] — MPD §13.5 users (email, password_hash, first_name, last_name, phone?,
 * status, email_verified_at?). Une identité peut avoir plusieurs rattachements (RG-01).
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUSES = [self::STATUS_ACTIVE, self::STATUS_SUSPENDED];

    protected $table = 'users';

    protected $guarded = ['id'];

    protected $hidden = ['password_hash'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    /** Colonne du secret haché (MPD : password_hash). */
    protected $authPasswordName = 'password_hash';

    /** Pas de jeton « se souvenir de moi » : sessions Web et jetons natifs révocables (§11.2). */
    protected $rememberTokenName = '';

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'immutable_datetime',
            'password_hash' => 'hashed',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class, 'user_id');
    }

    public function centralAssignments(): HasMany
    {
        return $this->hasMany(CentralAssignment::class, 'user_id');
    }

    public function companyUsers(): HasMany
    {
        return $this->hasMany(CompanyUser::class, 'user_id');
    }

    protected function serializeDate(DateTimeInterface $date): string
    {
        return Carbon::instance($date)->utc()->format('Y-m-d\TH:i:s.v\Z');
    }
}
