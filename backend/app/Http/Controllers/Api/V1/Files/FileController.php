<?php

namespace App\Http\Controllers\Api\V1\Files;

use App\Domain\Files\FileAccess;
use App\Domain\Files\FileStore;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\StoredFile;
use App\Support\Api\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Fichiers privés (RG-08, F-RES-02). Le dépôt crée un objet privé ; l'accès n'est accordé que par
 * POST …/files/{id}/access après contrôle du parent métier, sous forme d'URL signée temporaire.
 * Les dépôts sont des compléments techniques des opérations du catalogue qui référencent file_id.
 */
class FileController extends ApiController
{
    /** Dépôt dans l'établissement du contexte (support, remise, pièce, logo…). */
    public function storeLocal(Request $request): JsonResponse
    {
        return $this->store($request, $this->institutionId());
    }

    /** Dépôt rattaché au seul compte (CV, justificatif de rattachement, ticket support…). */
    public function storeAccount(Request $request): JsonResponse
    {
        return $this->store($request, null);
    }

    /** F-RES-02 : POST /institutions/{i}/files/{id}/access — URL temporaire si le parent est autorisé, 404 sinon. */
    public function access(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'resource_type' => ['required', 'string', 'max:32'],
            'resource_id' => ['required', 'integer'],
        ]);
        /** @var StoredFile $file */
        $file = $this->local(StoredFile::class, $id);
        if ($file->scan_status !== FileStore::CLEAN
            || ! FileAccess::allows($data['resource_type'], (int) $data['resource_id'], $file, $this->context(), $request->user())) {
            // T-RES-01 : non analysé, non publié ou parent non autorisé → introuvable.
            throw ApiException::notFound();
        }

        return new JsonResponse(self::temporaryUrl($file));
    }

    /** Téléchargement par URL signée temporaire (aucun lien permanent privé, F-RES-02). */
    public function download(Request $request, int $id): StreamedResponse
    {
        if (! $request->hasValidSignature()) {
            throw ApiException::forbidden('Lien expiré ou invalide.', 'LINK_EXPIRED');
        }
        $file = StoredFile::query()->whereKey($id)->where('scan_status', FileStore::CLEAN)->first() ?? throw ApiException::notFound();

        return FileStore::download($file);
    }

    /** @return array{url: string, expires_at: string} */
    public static function temporaryUrl(StoredFile $file): array
    {
        $expires = now()->addMinutes((int) config('campus.files.url_ttl_minutes', 10));

        return [
            'url' => URL::temporarySignedRoute('api.v1.files.download', $expires, ['id' => $file->id]),
            'expires_at' => $expires->utc()->format('Y-m-d\TH:i:s.v\Z'),
        ];
    }

    private function store(Request $request, ?int $institutionId): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:'.config('campus.files.max_kb')]]);
        $file = FileStore::put($request->file('file'), $request->user()->id, $institutionId);
        if ($file->scan_status !== FileStore::CLEAN) {
            throw ApiException::rule('FILE_REJECTED', 'Le fichier a été refusé par l\'analyse.', ['file' => ['Type ou extension incohérents.']]);
        }

        return $this->created([
            'file_id' => $file->id, 'original_name' => $file->original_name, 'mime' => $file->mime,
            'size_bytes' => $file->size_bytes, 'scan_status' => $file->scan_status,
        ]);
    }
}
