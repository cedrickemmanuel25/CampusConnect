<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Base commune des modèles CAMPUS CONNECT.
 *
 * - Horodatages DATETIME(6) en UTC (MPD §13.5) ;
 * - sérialisation ISO 8601 UTC (« Z ») : l'affichage dans le fuseau de l'établissement
 *   (Africa/Abidjan pour le pilote) est fait par les clients (§10.6) ;
 * - seul « id » est protégé : les contrôleurs n'écrivent que des données validées (Form Requests)
 *   et fixent institution_id depuis le contexte serveur, jamais depuis le corps de la requête.
 */
abstract class BaseModel extends Model
{
    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function serializeDate(DateTimeInterface $date): string
    {
        return Carbon::instance($date)->utc()->format('Y-m-d\TH:i:s.v\Z');
    }
}
