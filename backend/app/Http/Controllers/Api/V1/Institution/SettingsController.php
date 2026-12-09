<?php

namespace App\Http\Controllers\Api\V1\Institution;

use App\Domain\Audit\Audit;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\StoredFile;
use App\Support\Api\ApiException;
use App\Support\Api\Revision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * F-INST-03 (local) : paramètres autorisés de l'établissement — nom d'affichage, logo autorisé,
 * contacts, fuseau horaire. Le statut de l'établissement relève du central.
 */
class SettingsController extends ApiController
{
    public function show(): JsonResponse
    {
        $setting = $this->setting();

        return new JsonResponse($this->present($setting));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer'],
            'timezone' => ['sometimes', 'timezone:all'],
            'settings' => ['required', 'array:display_name,logo_file_id,contact_email,contact_phone,website,attendance_policy'],
            'settings.display_name' => ['nullable', 'string', 'max:191'],
            'settings.logo_file_id' => ['nullable', 'integer'],
            'settings.contact_email' => ['nullable', 'email', 'max:191'],
            'settings.contact_phone' => ['nullable', 'string', 'max:32'],
            'settings.website' => ['nullable', 'url:https', 'max:255'],
            // Politique d'assiduité locale (§10.8 : seuil et délais fixés par l'établissement).
            'settings.attendance_policy' => ['nullable', 'array:late_counts_as_present,excused_in_denominator,justification_days,alert_threshold'],
            'settings.attendance_policy.late_counts_as_present' => ['sometimes', 'boolean'],
            'settings.attendance_policy.excused_in_denominator' => ['sometimes', 'boolean'],
            'settings.attendance_policy.justification_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'settings.attendance_policy.alert_threshold' => ['nullable', 'numeric', 'between:0,100'],
        ]);

        $setting = DB::transaction(function () use ($data, $request) {
            $setting = InstitutionSetting::query()->where('institution_id', $this->institutionId())->lockForUpdate()->first()
                ?? throw ApiException::notFound();
            Revision::checkStamp($setting, $data['revision']);
            if (! empty($data['settings']['logo_file_id'])) {
                $ok = StoredFile::query()->whereKey($data['settings']['logo_file_id'])
                    ->where('institution_id', $this->institutionId())->where('owner_user_id', $request->user()->id)
                    ->where('scan_status', 'clean')->exists();
                if (! $ok) {
                    throw ApiException::rule('FILE_NOT_FOUND', 'Logo introuvable ou non analysé.', ['settings.logo_file_id' => ['Fichier invalide.']]);
                }
            }
            $setting->settings = array_filter($data['settings'], fn ($v) => $v !== null);
            if (isset($data['timezone'])) {
                $setting->timezone = $data['timezone'];
            }
            $setting->save();
            Audit::record('institution.settings.updated', 'institution_setting', $setting->id,
                ['keys' => array_keys($setting->settings), 'timezone' => $setting->timezone], institutionId: $this->institutionId());

            return $setting;
        });

        return new JsonResponse($this->present($setting));
    }

    private function setting(): InstitutionSetting
    {
        return InstitutionSetting::query()->where('institution_id', $this->institutionId())->first() ?? throw ApiException::notFound();
    }

    private function present(InstitutionSetting $s): array
    {
        $institution = Institution::query()->find($s->institution_id);

        return [
            'institution' => ['id' => $institution->id, 'code' => $institution->code, 'name' => $institution->name, 'status' => $institution->status],
            'timezone' => $s->timezone,
            'settings' => (object) ($s->settings ?? []),
            'revision' => Revision::stamp($s),
        ];
    }
}
