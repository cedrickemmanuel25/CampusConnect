<?php

namespace App\Domain\Central;

use App\Http\Controllers\Api\V1\Announcements\AnnouncementController;
use App\Http\Controllers\Api\V1\Attendance\AttendanceController;
use App\Http\Controllers\Api\V1\Campuses\CampusController;
use App\Http\Controllers\Api\V1\Community\CommunityController;
use App\Http\Controllers\Api\V1\Community\ModerationController;
use App\Http\Controllers\Api\V1\Documents\DocumentController;
use App\Http\Controllers\Api\V1\Library\LibraryController;
use App\Http\Controllers\Api\V1\Lmd\GradingRuleController;
use App\Http\Controllers\Api\V1\Lmd\JuryController;
use App\Http\Controllers\Api\V1\Messaging\MessagingController;
use App\Http\Controllers\Api\V1\Path\AdmissionController;
use App\Http\Controllers\Api\V1\Path\PathController;
use App\Http\Controllers\Api\V1\Reports\ReportController;
use App\Http\Controllers\Api\V1\Services\ServiceRequestController;
use App\Models\InstitutionEntitlement;
use Illuminate\Support\Collection;

/**
 * F-CEN-02 — modules et quotas par établissement. Chaque PUT écrit une nouvelle révision par
 * module (historique conservé) avec date d'effet. Sans ligne pour un module, il est actif
 * (aucune limitation tant que rien n'est configuré — décision ouverte, KNOWN_ISSUES).
 * Les modules socle (authentification, organisation, scolarité, enseignement, notes, emploi du
 * temps, notifications, support) ne sont pas désactivables (proposition).
 */
final class Entitlements
{
    /** Module désactivable → contrôleurs dont l'API locale est refusée (T-CEN-02, même par lien direct). */
    public const MODULES = [
        'PAR' => [AdmissionController::class, PathController::class],
        'CAM' => [CampusController::class],
        'ASS' => [AttendanceController::class],
        'LMD' => [GradingRuleController::class, JuryController::class],
        'BIB' => [LibraryController::class],
        'COM' => [CommunityController::class, ModerationController::class],
        'MSG' => [MessagingController::class],
        'ANN' => [AnnouncementController::class],
        'DEM' => [ServiceRequestController::class],
        'DOC' => [DocumentController::class],
        'STA' => [ReportController::class],
    ];

    public static function moduleOf(?string $controller): ?string
    {
        foreach (self::MODULES as $code => $controllers) {
            if (in_array($controller, $controllers, true)) {
                return $code;
            }
        }

        return null;
    }

    /** Dernière révision en vigueur par module. @return Collection<string, InstitutionEntitlement> */
    public static function current(int $institutionId): Collection
    {
        return InstitutionEntitlement::query()->where('institution_id', $institutionId)->where('effective_at', '<=', now()->format('Y-m-d H:i:s.u'))
            ->orderByDesc('revision')->get()->unique('module_code')->keyBy('module_code');
    }

    public static function enabled(int $institutionId, string $module): bool
    {
        $row = InstitutionEntitlement::query()->where('institution_id', $institutionId)->where('module_code', $module)
            ->where('effective_at', '<=', now()->format('Y-m-d H:i:s.u'))->orderByDesc('revision')->first();

        return $row === null || $row->enabled;
    }

    /** Révision de l'ensemble (contrôle optimiste du PUT) : plus haute révision écrite, 0 sinon. */
    public static function revision(int $institutionId): int
    {
        return (int) InstitutionEntitlement::query()->where('institution_id', $institutionId)->max('revision');
    }

    public static function storageLimit(int $institutionId): ?int
    {
        $row = InstitutionEntitlement::query()->where('institution_id', $institutionId)
            ->where('effective_at', '<=', now()->format('Y-m-d H:i:s.u'))->orderByDesc('revision')->first();

        return $row?->storage_limit_bytes;
    }
}
