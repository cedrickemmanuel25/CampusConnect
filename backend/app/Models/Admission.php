<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table admissions [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class Admission extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'admissions';

    protected function casts(): array
    {
        return [
            'decision_date' => 'date:Y-m-d',
            'revision' => 'integer',
            'decided_by' => 'integer',
        ];
    }

    /** student_id → students.id */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    /** program_id → programs.id */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class, 'program_id');
    }

    /** year_id → academic_years.id */
    public function year(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'year_id');
    }

    /** decided_by → institution_users.id */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'decided_by');
    }

    /** evidence_file_id → files.id */
    public function evidenceFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'evidence_file_id');
    }
}
