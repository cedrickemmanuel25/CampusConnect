<?php

namespace App\Http\Controllers\Api\V1\Dashboard;

use App\Domain\Access\LocalScope;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Api\V1\Scheduling\ScheduleController;
use App\Models\Assessment;
use App\Models\GradeBatch;
use App\Models\NotificationPreference;
use App\Models\ResultPublication;
use App\Models\Schedule;
use App\Models\TeachingResource;
use App\Models\UserNotification;
use App\Support\Api\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * F-TAB-01 / F-TAB-02 : accueil projeté selon le rôle actif (jamais de brouillon ni d'élément d'un
 * autre groupe, T-TAB-01) et raccourcis du compte.
 *
 * Les raccourcis sont conservés dans notification_preferences (kind « shortcut:<code> », canal
 * « dashboard ») : le MLD ne prévoit pas de table dédiée — point consigné dans KNOWN_ISSUES.
 */
class DashboardController extends ApiController
{
    public const SHORTCUTS = ['schedule', 'courses', 'results', 'announcements', 'messages', 'services', 'library', 'community', 'attendance', 'documents'];

    public function show(Request $request): JsonResponse
    {
        $request->validate(['date' => ['nullable', 'date'], 'semester_id' => ['nullable', 'integer']]);
        $ctx = $this->context();
        $from = $request->query('date') ? CarbonImmutable::parse($request->query('date'))->startOfDay()->utc() : CarbonImmutable::now();
        $teacher = LocalScope::teacher($ctx);
        $assignmentIds = $teacher !== null ? LocalScope::teacherAssignmentIds($ctx) : LocalScope::studentAssignments($ctx)->pluck('id')->all();

        $nextSessions = $this->localQuery(Schedule::class)->whereIn('assignment_id', $assignmentIds)
            ->whereIn('status', ['published', 'cancelled'])->where('ends_at', '>', $from)
            ->orderBy('starts_at')->limit(5)->get()->map(fn (Schedule $s) => ScheduleController::present($s, withDetails: true))->all();

        $alerts = [];
        $unread = UserNotification::query()->where('user_id', $request->user()->id)->whereNull('read_at')->count();
        if ($unread > 0) {
            $alerts[] = ['kind' => 'notifications_unread', 'count' => $unread];
        }
        if ($teacher !== null) {
            $drafts = GradeBatch::query()->where('institution_id', $ctx->institutionId)->where('status', 'draft')
                ->whereIn('assessment_id', Assessment::query()->whereIn('assignment_id', $assignmentIds)->where('status', 'published')->select('id'))->count();
            if ($drafts > 0) {
                $alerts[] = ['kind' => 'grade_batches_to_submit', 'count' => $drafts];
            }
        } elseif (($student = LocalScope::student($ctx)) !== null) {
            $due = TeachingResource::query()->where('institution_id', $ctx->institutionId)->whereIn('assignment_id', $assignmentIds)
                ->where('status', 'published')->where('kind', 'homework')->where('due_at', '>', now())->where('due_at', '<', now()->addDays(7))->count();
            if ($due > 0) {
                $alerts[] = ['kind' => 'homework_due_soon', 'count' => $due];
            }
            $latest = ResultPublication::query()->where('institution_id', $ctx->institutionId)
                ->whereIn('enrollment_id', DB::table('enrollments')->where('student_id', $student->id)->select('id'))->max('published_at');
            if ($latest !== null) {
                $alerts[] = ['kind' => 'results_published', 'at' => CarbonImmutable::parse($latest)->utc()->format('Y-m-d\TH:i:s.v\Z')];
            }
        }
        [$shortcuts] = $this->shortcuts($request->user()->id);

        return new JsonResponse(['next_sessions' => $nextSessions, 'alerts' => $alerts, 'shortcuts' => $shortcuts]);
    }

    public function preferences(Request $request): JsonResponse
    {
        [$shortcuts, $revision] = $this->shortcuts($request->user()->id);

        return new JsonResponse(['preferences' => ['shortcuts' => $shortcuts], 'revision' => $revision]);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $data = $request->validate([
            'shortcuts' => ['present', 'array', 'max:'.count(self::SHORTCUTS)],
            'shortcuts.*' => ['string', 'distinct', 'in:'.implode(',', self::SHORTCUTS)],
            'revision' => ['required', 'integer'],
        ]);
        $userId = $request->user()->id;
        DB::transaction(function () use ($data, $userId): void {
            NotificationPreference::query()->where('user_id', $userId)->where('channel', 'dashboard')->lockForUpdate()->get();
            [, $revision] = $this->shortcuts($userId);
            if ($revision !== (int) $data['revision']) {
                throw ApiException::revisionConflict($revision);
            }
            NotificationPreference::query()->where('user_id', $userId)->where('channel', 'dashboard')->delete();
            foreach (array_values($data['shortcuts']) as $n => $code) {
                NotificationPreference::query()->create([
                    'user_id' => $userId, 'kind' => sprintf('shortcut:%02d:%s', $n, $code), 'channel' => 'dashboard', 'enabled' => true,
                ]);
            }
        });
        [$shortcuts, $revision] = $this->shortcuts($userId);

        return new JsonResponse(['preferences' => ['shortcuts' => $shortcuts], 'revision' => $revision]);
    }

    /** @return array{0: list<string>, 1: int} */
    private function shortcuts(int $userId): array
    {
        $rows = NotificationPreference::query()->where('user_id', $userId)->where('channel', 'dashboard')->orderBy('kind')->get();

        return [
            $rows->map(fn ($r) => substr($r->kind, strlen('shortcut:00:')))->values()->all(),
            $rows->count() * 1000 + (int) ($rows->max('id') ?? 0),
        ];
    }
}
