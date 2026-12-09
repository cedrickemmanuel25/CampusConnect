<?php

namespace App\Domain\Files;

use App\Domain\Central\Entitlements;
use App\Models\StoredFile;
use App\Support\Api\ApiException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Dépôt d'un fichier privé (RG-08) : identifiant de stockage non devinable, type réel contrôlé,
 * taille bornée, analyse. Un fichier n'est diffusable que si scan_status = clean ET si le droit
 * sur l'objet parent est vérifié (FileAccess).
 */
final class FileStore
{
    public const PENDING = 'pending';

    public const CLEAN = 'clean';

    public const REJECTED = 'rejected';

    public static function put(UploadedFile $upload, int $ownerUserId, ?int $institutionId): StoredFile
    {
        // Type réel détecté sur le contenu (finfo), jamais sur l'en-tête ou l'extension fournis par le client.
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($upload->getRealPath());
        $allowed = config('campus.files.mimes');
        $extension = mb_strtolower($upload->getClientOriginalExtension());
        if (! isset($allowed[$mime])) {
            throw ApiException::rule('FILE_TYPE_REFUSED', 'Type de fichier non autorisé.', ['file' => ["Type détecté : {$mime}."]]);
        }

        // F-CEN-02 : un quota de stockage atteint bloque tout nouveau dépôt, jamais l'accès aux fichiers existants.
        $limit = $institutionId ? Entitlements::storageLimit($institutionId) : null;
        if ($limit !== null && (int) StoredFile::query()->where('institution_id', $institutionId)->sum('size_bytes') + $upload->getSize() > $limit) {
            throw ApiException::rule('STORAGE_LIMIT_REACHED', 'Quota de stockage de l’établissement atteint.', ['file' => ['Quota atteint.']]);
        }

        $key = ($institutionId ? "i{$institutionId}" : 'global').'/'.now()->format('Y/m').'/'.Str::uuid()->toString();
        Storage::disk(config('campus.files.disk'))->putFileAs(dirname($key), $upload, basename($key));

        $file = StoredFile::query()->create([
            'institution_id' => $institutionId,
            'owner_user_id' => $ownerUserId,
            'storage_key' => $key,
            'original_name' => mb_substr(self::safeName($upload->getClientOriginalName()), 0, 191),
            'mime' => $mime,
            'size_bytes' => $upload->getSize(),
            'scan_status' => self::PENDING,
        ]);

        $file->scan_status = self::scan($file, $extension) ? self::CLEAN : self::REJECTED;
        $file->save();

        return $file;
    }

    /**
     * Analyseur « basic » : cohérence type réel / extension. Un analyseur antivirus (ClamAV…) se
     * branche ici ; tant qu'il n'existe pas, le contrôle se limite au type.
     */
    private static function scan(StoredFile $file, string $extension): bool
    {
        return match (config('campus.files.scanner')) {
            'basic' => in_array($extension, config('campus.files.mimes')[$file->mime] ?? [], true),
            default => false,
        };
    }

    /**
     * Pièce jointe référencée par un formulaire : fichier propre déposé par l'acteur lui-même dans
     * l'institution du contexte. Sinon 422 sur le champ concerné (aucune divulgation du fichier).
     */
    public static function assertOwned(?int $fileId, int $userId, ?int $institutionId, string $field): void
    {
        if ($fileId === null) {
            return;
        }
        $ok = StoredFile::query()->whereKey($fileId)->where('owner_user_id', $userId)
            ->where('institution_id', $institutionId)->where('scan_status', self::CLEAN)->exists();
        if (! $ok) {
            throw ApiException::rule('INVALID_FILE', 'Pièce jointe inconnue ou non analysée.', [$field => ['Fichier invalide.']]);
        }
    }

    private static function safeName(string $name): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '_', $name) ?? 'fichier';

        return trim($name) !== '' ? $name : 'fichier';
    }

    public static function download(StoredFile $file): StreamedResponse
    {
        return Storage::disk(config('campus.files.disk'))->download($file->storage_key, $file->original_name, [
            'Content-Type' => $file->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
