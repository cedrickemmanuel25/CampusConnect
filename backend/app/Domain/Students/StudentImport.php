<?php

namespace App\Domain\Students;

use App\Domain\Audit\Audit;
use App\Models\ImportJob;
use App\Models\ImportRow;
use App\Models\StoredFile;
use App\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * F-ETU-01 : import contrôlé de dossiers étudiants (CSV UTF-8, séparateur « ; » ou « , »).
 * 1) analyse en zone de contrôle : chaque ligne est valide, rejetée, existante ou en conflit ;
 * 2) confirmation humaine : seules les lignes valides créent un dossier.
 * Rejouable par identifiant source : réimporter le même fichier ne crée aucun doublon (T-ETU-01) ;
 * aucune fusion automatique sur le nom seul.
 */
final class StudentImport
{
    public const QUEUED = 'queued';

    public const VALIDATED = 'validated';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    public const FIELDS = ['matricule', 'first_name', 'last_name', 'source_ref'];

    public static function analyse(ImportJob $job): void
    {
        $file = StoredFile::query()->find($job->source_file_id);
        $mapping = $job->summary['mapping'] ?? [];
        try {
            $rows = self::readCsv($file);
        } catch (\Throwable $e) {
            $job->update(['status' => self::FAILED, 'summary' => ['mapping' => $mapping, 'error' => 'Fichier illisible : CSV UTF-8 attendu.']]);

            return;
        }

        DB::transaction(function () use ($job, $rows, $mapping): void {
            ImportRow::query()->where('institution_id', $job->institution_id)->where('job_id', $job->id)->delete();
            $header = array_map(fn ($h) => trim((string) $h), array_shift($rows) ?? []);
            $index = [];
            foreach (self::FIELDS as $field) {
                $column = $mapping[$field] ?? null;
                $index[$field] = $column !== null ? array_search($column, $header, true) : false;
            }
            $counts = ['valid' => 0, 'rejected' => 0, 'existing' => 0, 'conflict' => 0];
            $seenMatricules = [];
            $seenRefs = [];

            foreach ($rows as $n => $cols) {
                $value = fn (string $f) => $index[$f] === false ? null : (trim((string) ($cols[$index[$f]] ?? '')) ?: null);
                $row = array_combine(self::FIELDS, array_map($value, self::FIELDS));
                $errors = [];
                foreach (['matricule' => 64, 'first_name' => 100, 'last_name' => 100] as $f => $max) {
                    if ($row[$f] === null) {
                        $errors[$f] = 'Valeur obligatoire manquante.';
                    } elseif (mb_strlen($row[$f]) > $max) {
                        $errors[$f] = "Au plus {$max} caractères.";
                    }
                }
                if ($row['source_ref'] !== null && mb_strlen($row['source_ref']) > 100) {
                    $errors['source_ref'] = 'Au plus 100 caractères.';
                }
                if ($row['matricule'] !== null && isset($seenMatricules[$row['matricule']])) {
                    $errors['matricule'] = 'Matricule en double dans le fichier (ligne '.$seenMatricules[$row['matricule']].').';
                }
                if ($row['source_ref'] !== null && isset($seenRefs[$row['source_ref']])) {
                    $errors['source_ref'] = 'Identifiant source en double dans le fichier.';
                }

                $status = 'valid';
                if ($errors !== []) {
                    $status = 'rejected';
                } else {
                    $seenMatricules[$row['matricule']] = $n + 2;
                    if ($row['source_ref'] !== null) {
                        $seenRefs[$row['source_ref']] = true;
                    }
                    $byRef = $row['source_ref'] !== null ? Student::query()->where('institution_id', $job->institution_id)->where('source_ref', $row['source_ref'])->first() : null;
                    $byMatricule = Student::query()->where('institution_id', $job->institution_id)->where('matricule', $row['matricule'])->first();
                    if ($byRef !== null && $byRef->matricule === $row['matricule']) {
                        $status = 'existing'; // déjà importé : rejouable sans doublon
                    } elseif ($byRef !== null || $byMatricule !== null) {
                        $status = 'conflict';
                        $errors['matricule'] = $byRef !== null
                            ? 'Identifiant source déjà associé à un autre matricule.'
                            : 'Matricule déjà attribué à un autre dossier.';
                    }
                }
                $counts[$status]++;
                ImportRow::query()->create([
                    'institution_id' => $job->institution_id, 'job_id' => $job->id, 'row_number' => $n + 2,
                    'source_ref' => $row['source_ref'] ?? $row['matricule'], 'status' => $status, 'errors' => $errors ?: null,
                ]);
            }
            $job->update(['status' => self::VALIDATED, 'summary' => ['mapping' => $mapping, 'counts' => $counts, 'rows' => count($rows)]]);
        });
    }

    /** Confirmation après contrôle humain : création des seules lignes valides. */
    public static function confirm(ImportJob $job, int $actorUserId): array
    {
        $file = StoredFile::query()->find($job->source_file_id);
        $rows = self::readCsv($file);
        $header = array_map(fn ($h) => trim((string) $h), array_shift($rows) ?? []);
        $mapping = $job->summary['mapping'] ?? [];
        $index = [];
        foreach (self::FIELDS as $field) {
            $index[$field] = isset($mapping[$field]) ? array_search($mapping[$field], $header, true) : false;
        }
        $created = 0;
        $valid = ImportRow::query()->where('institution_id', $job->institution_id)->where('job_id', $job->id)
            ->where('status', 'valid')->lockForUpdate()->get();
        foreach ($valid as $importRow) {
            $cols = $rows[$importRow->row_number - 2] ?? null;
            if ($cols === null) {
                continue;
            }
            $value = fn (string $f) => $index[$f] === false ? null : (trim((string) ($cols[$index[$f]] ?? '')) ?: null);
            $matricule = $value('matricule');
            if (Student::query()->where('institution_id', $job->institution_id)->where('matricule', $matricule)->exists()) {
                $importRow->update(['status' => 'conflict', 'errors' => ['matricule' => 'Matricule attribué depuis l\'analyse.']]);

                continue;
            }
            Student::query()->create([
                'institution_id' => $job->institution_id, 'matricule' => $matricule, 'first_name' => $value('first_name'),
                'last_name' => $value('last_name'), 'source_ref' => $value('source_ref'), 'status' => 'active',
            ]);
            $importRow->update(['status' => 'created']);
            $created++;
        }
        $summary = $job->summary;
        $summary['created'] = $created;
        $job->update(['status' => self::COMPLETED, 'summary' => $summary]);
        Audit::record('import.confirmed', 'import_job', $job->id, ['created' => $created], institutionId: $job->institution_id, actorId: $actorUserId);

        return $summary;
    }

    /** @return list<list<string>> */
    private static function readCsv(StoredFile $file): array
    {
        $content = Storage::disk(config('campus.files.disk'))->get($file->storage_key) ?? '';
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (! mb_check_encoding($content, 'UTF-8')) {
            throw new \RuntimeException('encodage');
        }
        $lines = preg_split('/\r\n|\n|\r/', trim($content));
        $delimiter = substr_count($lines[0] ?? '', ';') >= substr_count($lines[0] ?? '', ',') ? ';' : ',';

        return array_values(array_map(fn ($l) => str_getcsv($l, $delimiter, '"', ''), array_filter($lines, fn ($l) => trim($l) !== '')));
    }
}
